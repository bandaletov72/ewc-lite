import hashlib
import json
import re
import sys
from pathlib import Path
from zipfile import ZipFile, ZipInfo, ZIP_DEFLATED

root = Path('forum')
release = json.loads((root / 'release.json').read_text(encoding='utf-8'))
version = release.get('version')
if not isinstance(version, str) or not re.fullmatch(r'[0-9]+\.[0-9]+\.[0-9]+', version):
    raise SystemExit('Invalid forum version')
names = ['version.php', 'module.php', 'import.php', 'extension.php', 'route.php', 'smileys.php']
files = {'forum/' + name: (root / 'source' / name).read_bytes() for name in names}
if ("return '" + version + "';").encode() not in files['forum/version.php']:
    raise SystemExit('Forum version does not match release metadata')
manifest = {'module': 'forum', 'version': version,
            'files': {name: hashlib.sha256(data).hexdigest() for name, data in sorted(files.items())}}
with ZipFile(sys.argv[1], 'w') as archive:
    for name, data in list(sorted(files.items())) + [('manifest.json', (json.dumps(manifest, ensure_ascii=False, indent=2) + '\n').encode())]:
        entry = ZipInfo(name, (2026, 1, 1, 0, 0, 0))
        entry.compress_type = ZIP_DEFLATED
        entry.create_system = 3
        entry.external_attr = 0o100644 << 16
        archive.writestr(entry, data)
