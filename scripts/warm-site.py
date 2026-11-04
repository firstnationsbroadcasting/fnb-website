#!/usr/bin/env python3
"""Warm restored page caches sequentially before opening the site to traffic."""
import json
from pathlib import Path
import subprocess
import urllib.request
import urllib.parse

root = Path(__file__).resolve().parent.parent
config = json.loads((root / '.secrets/runtime.json').read_text())
query = 'echo json_encode(array_values(\\Drupal::database()->query("SELECT alias FROM path_alias WHERE status=1")->fetchCol()));'
result = subprocess.check_output([str(root / 'scripts/compose'), 'exec', '-T', 'app', 'vendor/bin/drush', 'php:eval', query], text=True)
paths = list(dict.fromkeys(['/'] + json.loads(result)))
for path in paths:
    if not path.startswith('/') or path.startswith('//'):
        raise ValueError('Unexpected local page path')
    with urllib.request.urlopen('http://127.0.0.1:' + str(config['port']) + urllib.parse.quote(path), timeout=30) as response:
        if response.status != 200:
            raise RuntimeError('Page warmup failed: ' + path)
        response.read()
print(f"Verified {len(paths)} pages. Site: {config['url']}")
