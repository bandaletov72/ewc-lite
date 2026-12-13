import hashlib
import json
import re
import sys
from pathlib import Path
from zipfile import ZIP_DEFLATED, ZipFile, ZipInfo


def json_bytes(data):
    return (json.dumps(data, ensure_ascii=False, indent=2) + '\n').encode()


def write(archive, name, data):
    entry = ZipInfo(name, (2026, 1, 1, 0, 0, 0))
    entry.compress_type = ZIP_DEFLATED
    entry.create_system = 3
    entry.external_attr = 0o100644 << 16
    archive.writestr(entry, data)


def overlay_zip(source, target, replacements, discard=lambda name: False):
    with ZipFile(source) as base, ZipFile(target, 'w') as archive:
        for entry in base.infolist():
            if entry.filename not in replacements and not discard(entry.filename):
                archive.writestr(entry, base.read(entry))
        for name, data in sorted(replacements.items()):
            write(archive, name, data)


def digests(files):
    return {name: hashlib.sha256(data).hexdigest() for name, data in sorted(files.items())}


private_paths = {
    'admin/arduino-import.php', 'app/extensions/arduino.php', 'app/extensions/arduino-font.php',
    'app/extensions/basic.php', 'app/basic-route.php', 'app/zx-media.php',
    'app/compat-ewc-old-arduino-compiler.php', 'app/compat-ewc-old-arduino-route.php',
    'app/compat-ewc-old-arduino-runtime.php', 'templates/arduino-basic.php', 'templates/zx-core.php',
    'docs/zx-spectrum.md', 'docs/licenses/minzx-LICENSE.txt', 'docs/licenses/zx-floppy-sound-NOTICE.txt',
    'docs/licenses/zx-rom-NOTICE.txt',
}

root, full_base, update_base, overlay, target = (Path(name) for name in sys.argv[1:])
release = json.loads((root / 'updates/release.json').read_text(encoding='utf-8'))
version, shop_version = release['version'], release['shopVersion']
if not all(re.fullmatch(r'\d+\.\d+\.\d+', value) for value in [version, shop_version]):
    raise SystemExit('Invalid release version')

module_pattern = re.compile(r'admin/shop/(?:\.htaccess|[a-z][a-z0-9-]*\.(?:php|css))')
engine_pattern = re.compile(
    r'(?:app/(?:extensions/)?|admin/)[a-z][a-z0-9_-]*\.php|templates/(?:(?:components|iblock)/)?[a-z][a-z0-9_-]*\.php'
    r'|templates/(?:css/site\.css|js/(?:site|admin)\.js)|form/index\.php|router\.php|update\.php|\.htaccess'
)
docs_pattern = re.compile(r'docs/(?:installation\.md|migration\.md|legacy-[a-z-]+\.md|content-api\.md|dezinfektori\.md|marketplace\.md|admin-faq(?:\.en)?\.md|zx-spectrum\.md|licenses/(?:minzx-LICENSE|zx-floppy-sound-NOTICE|zx-rom-NOTICE)\.txt|help/(?:[a-z]{2}/)?[A-Za-z0-9-]+\.md)|admin/languages/zh\.php|README\.md')
files = {file.relative_to(overlay).as_posix(): file.read_bytes() for file in overlay.rglob('*') if file.is_file()}
if private_paths.intersection(files):
    raise SystemExit('Private modules must not be included in the public CMS overlay')
if not all(path == 'shop/index.php' or any(regex.fullmatch(path)
           for regex in [module_pattern, engine_pattern, docs_pattern]) for path in files):
    raise SystemExit('Unexpected overlay path')
module = {path.removeprefix('admin/'): data for path, data in files.items() if module_pattern.fullmatch(path)}
if not module:
    # An engine-only overlay keeps the complete Marketplace module from its release base.
    with ZipFile(full_base) as base:
        for name in base.namelist():
            if name.startswith('php-site/') and module_pattern.fullmatch(name.removeprefix('php-site/')):
                module[name.removeprefix('php-site/admin/')] = base.read(name)

for path, data in module.items():
    if not path.endswith('.php'):
        continue
    for dependency in re.findall(rb"\brequire(?:_once)?\s*\(?\s*__DIR__\s*\.\s*['\"]/([^'\"]+)['\"]", data):
        required = 'shop/' + dependency.decode('utf-8')
        if required not in module:
            raise SystemExit(f'Marketplace package is missing {required}, required by {path}')
engine = {path: data for path, data in files.items() if engine_pattern.fullmatch(path) and path != 'update.php'}
for path, expected, data in [
    ('app/version.php', version, files.get('app/version.php', b'')),
    ('admin/shop/version.php', shop_version, module.get('shop/version.php', b'')),
]:
    if f"return '{expected}';".encode() not in data:
        raise SystemExit(f'Unexpected version in {path}')

target.mkdir(parents=True, exist_ok=True)
overlay_zip(full_base, target / 'php-site.zip', {'php-site/' + path: data for path, data in files.items()},
            lambda name: (name.startswith('php-site/shop/') and not name.endswith('/'))
            or (name.startswith('php-site/') and name[len('php-site/'):] in private_paths))
with ZipFile(update_base) as base:
    manifest = json.loads(base.read('manifest.json'))
manifest['files'].update(digests(engine))
manifest['files'].pop('update.php', None)
for path in private_paths:
    manifest['files'].pop(path, None)
manifest['files'] = dict(sorted(manifest['files'].items()))
manifest['version'] = version
overlay_zip(update_base, target / 'php-site-update.zip', {**engine, 'manifest.json': json_bytes(manifest)},
            lambda name: name == 'update.php' or name in private_paths)

with ZipFile(target / 'marketplace.zip', 'w') as archive:
    for name, data in sorted(module.items()):
        write(archive, name, data)
    write(archive, 'manifest.json', json_bytes({
        'module': 'shop', 'version': shop_version, 'layout': 2, 'files': digests(module)
    }))

presets = root / 'marketplace-integrations/presets.json'
if presets.is_file():
    modules = json.loads(presets.read_text(encoding='utf-8'))
    catalog = {}
    for addon_id, module in modules.items():
        driver, addon_version = module['driver'], module['version']
        if not all(re.fullmatch(r'[a-z0-9-]+', slug) for slug in [addon_id, driver]):
            raise SystemExit('Invalid integration identity')
        if not re.fullmatch(r'\d+\.\d+\.\d+', addon_version):
            raise SystemExit('Invalid integration version')
        directory = target / 'integrations' / addon_id
        directory.mkdir(parents=True, exist_ok=True)
        with ZipFile(directory / (addon_version + '.zip'), 'w') as addon:
            write(addon, 'integration.json', json_bytes({'id': addon_id, **module}))
        catalog[addon_id] = {'driver': driver, 'version': addon_version}
    (target / 'integrations/catalog.json').write_bytes(json_bytes({'schema': 1, 'modules': catalog}))
