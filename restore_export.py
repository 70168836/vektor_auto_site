"""Extract a Vektor project export into a NEW empty directory; standard library only."""
import base64
import json
import re
import sys
from pathlib import Path

def extract(source, destination):
    data = json.loads(Path(source).read_text(encoding='utf-8'))
    if data.get('format') != 'vektor-project-v2':
        raise ValueError('Expected vektor-project-v2 export')
    files = data['files']
    media = data['media_files']
    required = {'plugin/vektor-core/' + n for n in ['vektor-core.php', 'data-tools.php', 'import.php', 'update.php', 'export.php', 'data.json']}
    required |= {'theme/vektor-auto/' + n for n in ['header.php', 'footer.php', 'index.php', 'front-page.php', 'functions.php', 'style.css']}
    if set(files) != required:
        raise ValueError('Missing or unexpected source files')
    prepared = {}
    for name, content in files.items():
        if not isinstance(content, str):
            raise ValueError('Source file content must be text')
        prepared[name] = content.encode('utf-8')
    for name, content in media.items():
        if not re.fullmatch(r'theme/vektor-auto/assets/[a-f0-9]{32}\.jpg', name):
            raise ValueError('Invalid photo path')
        prepared[name] = base64.b64decode(content, validate=True)
    target = Path(destination)
    if target.exists() and any(target.iterdir()):
        raise ValueError('Destination must be empty; existing files are not overwritten')
    target.mkdir(parents=True, exist_ok=True)
    for name, content in prepared.items():
        output = target / name
        output.parent.mkdir(parents=True, exist_ok=True)
        output.write_bytes(content)
    return {'source_files': len(files), 'photos': len(media), 'records': len(data['records']), 'options': data['options']}

if __name__ == '__main__':
    if len(sys.argv) != 3:
        raise SystemExit('Usage: python restore_export.py project.json NEW_EMPTY_DIRECTORY')
    print(json.dumps(extract(sys.argv[1], sys.argv[2]), ensure_ascii=False, indent=2))
