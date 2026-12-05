import hashlib
import json
import sys
from pathlib import Path
from zipfile import ZIP_DEFLATED, ZipFile, ZipInfo


def write(archive, name, data):
    entry = ZipInfo(name, (2026, 1, 1, 0, 0, 0))
    entry.compress_type = ZIP_DEFLATED
    entry.create_system = 3
    entry.external_attr = 0o100644 << 16
    archive.writestr(entry, data)


def replace_entries(source, target, replacements):
    with ZipFile(source) as base, ZipFile(target, 'w') as output:
        for entry in base.infolist():
            if entry.filename not in replacements:
                output.writestr(entry, base.read(entry))
        for name, data in sorted(replacements.items()):
            write(output, name, data)


root, full_base, update_base, overlay, target = (Path(name) for name in sys.argv[1:])
release = json.loads((root / 'updates/security-release.json').read_text(encoding='utf-8'))
version, base_version = release['version'], release['baseVersion']
if version != '1.6.163' or base_version != '1.6.162':
    raise SystemExit('Unexpected core-only release version')

allowed = {'app/version.php'}
files = {item.relative_to(overlay).as_posix(): item.read_bytes()
         for item in overlay.rglob('*') if item.is_file()}
if set(files) != allowed:
    raise SystemExit('Core overlay must contain only the version file')
if b"return '1.6.163';" not in files['app/version.php']:
    raise SystemExit('Overlay version does not match release metadata')

target.mkdir(parents=True, exist_ok=True)
with ZipFile(full_base) as base:
    base_index = base.read('php-site/admin/index.php')
with ZipFile(update_base) as base:
    if base.read('admin/index.php') != base_index:
        raise SystemExit('Base full and update archives disagree on administrator login code')
    base_manifest = json.loads(base.read('manifest.json'))
    if base_manifest.get('version') != base_version:
        raise SystemExit('Base update manifest does not match release metadata')
index_text = base_index.decode('utf-8')
newline = '\r\n' if '\r\n' in index_text else '\n'
normalized = index_text.replace('\r\n', '\n')
old = """        } elseif ($action === 'login' && $configured && !$loggedIn) {
            $username = trim(admin_input($_POST, 'username'));
            $password = admin_input($_POST, 'password');
            if ($password !== '' && password_verify($password, $auth['password']) && hash_equals($auth['user'], $username)) {
                admin_sign_in($auth, $chatgptSetupPending ? $aiUrl : ($installationPending ? $installationUrl : $adminUrl));
            }
            if (!$installationPending && ($legacyAdmin = admin_legacy_authenticate($username, $password)) !== null) {
                admin_sign_in_legacy($auth, $legacyAdmin, $adminUrl);
            }
            usleep(300000);
            $error = 'Неверный логин или пароль.';
"""
new = """        } elseif ($action === 'login' && $configured && !$loggedIn) {
            $username = trim(admin_input($_POST, 'username'));
            $password = admin_input($_POST, 'password');
            try {
                $rate = admin_login_rate_attempt();
            } catch (RuntimeException $exception) {
                error_log('Admin login rate limit storage failed: ' . $exception->getMessage());
                $error = 'Вход временно недоступен. Попробуйте позже.';
                $rate = null;
            }
            if (is_array($rate) && $rate['locked']) {
                $minutes = max(1, (int)ceil($rate['retry_after'] / 60));
                $error = 'Слишком много попыток входа. Попробуйте снова через ' . $minutes . ' мин.';
            } elseif (is_array($rate)) {
                if ($password !== '' && password_verify($password, $auth['password']) && hash_equals($auth['user'], $username)) {
                    try { admin_login_rate_reset(); } catch (RuntimeException $exception) { error_log('Admin login rate reset failed.'); }
                    admin_sign_in($auth, $chatgptSetupPending ? $aiUrl : ($installationPending ? $installationUrl : $adminUrl));
                }
                if (!$installationPending && ($legacyAdmin = admin_legacy_authenticate($username, $password)) !== null) {
                    try { admin_login_rate_reset(); } catch (RuntimeException $exception) { error_log('Admin login rate reset failed.'); }
                    admin_sign_in_legacy($auth, $legacyAdmin, $adminUrl);
                }
                usleep(max(300000, (int)$rate['delay_ms'] * 1000));
                $error = 'Неверный логин или пароль.';
            }
"""
if normalized.count(old) != 1:
    raise SystemExit('Administrator login patch does not match the base release')
patched_index = normalized.replace(old, new, 1).replace('\n', newline).encode('utf-8')
files['admin/index.php'] = patched_index
full_changes = {'php-site/' + path: data for path, data in files.items()}
replace_entries(full_base, target / 'php-site.zip', full_changes)

with ZipFile(update_base) as base:
    manifest = json.loads(base.read('manifest.json'))
if manifest.get('version') != base_version or not isinstance(manifest.get('files'), dict):
    raise SystemExit('Base update manifest does not match release metadata')
for path, data in files.items():
    if path not in manifest['files']:
        raise SystemExit('Engine overlay contains an unmanaged file: ' + path)
    manifest['files'][path] = hashlib.sha256(data).hexdigest()
manifest['files'] = dict(sorted(manifest['files'].items()))
manifest['version'] = version
replace_entries(update_base, target / 'php-site-update.zip',
                {**files, 'manifest.json': (json.dumps(manifest, ensure_ascii=False, indent=2) + '\n').encode()})

