#!/usr/bin/env python3
"""Configure a local Compose instance without sharing another checkout's data."""
import json
import os
from pathlib import Path
import re
import secrets
import subprocess
import sys

root = Path(__file__).resolve().parent.parent
private = root / '.secrets'

def docker(*args):
    return subprocess.check_output(['docker', *args], text=True).strip()

def main():
    name = sys.argv[1] if len(sys.argv) > 1 else 'fnb'
    port = int(sys.argv[2]) if len(sys.argv) > 2 else 8080
    if not re.fullmatch(r'[a-z][a-z0-9-]{0,62}', name) or not 1024 <= port <= 65535:
        raise ValueError('Use a lowercase site name and a port from 1024 to 65535.')
    if private.is_symlink():
        raise ValueError('Refusing symlink secrets directory')
    for filename in ['runtime.json', 'runtime.env', 'db_password', 'db_root_password', 'hash_salt']:
        if (private / filename).is_symlink():
            raise ValueError('Refusing symlink secret: ' + filename)
    prior = private / 'runtime.json'
    if prior.exists() and json.loads(prior.read_text())['name'] != name:
        raise ValueError('This checkout already has a runtime name; use a separate checkout for another site.')
    containers = docker('ps', '-aq', '--filter', 'label=com.docker.compose.project=' + name).split()
    if containers:
        for container in json.loads(docker('inspect', *containers)):
            folder = container['Config']['Labels'].get('com.docker.compose.project.working_dir', '')
            if Path(folder).resolve() != root:
                raise ValueError('Compose name belongs to another checkout; choose a different name.')
    volumes = docker('volume', 'ls', '-q', '--filter', 'label=com.docker.compose.project=' + name).split()
    if volumes:
        for volume in json.loads(docker('volume', 'inspect', *volumes)):
            if (volume.get('Labels') or {}).get('io.site.site-root') != str(root):
                raise ValueError('Existing data volumes belong to another checkout; choose a different name.')
    salt = (private / 'hash_salt').read_text().strip()
    if not salt or '\n' in salt or '\r' in salt:
        raise ValueError('Missing or invalid hash salt.')
    private.mkdir(mode=0o700, exist_ok=True)
    private.chmod(0o700)
    values = {}
    for filename, key in [('db_password', 'DB_PASSWORD'), ('db_root_password', 'DB_ROOT_PASSWORD')]:
        path = private / filename
        if not path.exists():
            with path.open('x') as stream:
                stream.write(secrets.token_hex(32))
        path.chmod(0o600)
        value = path.read_text().strip()
        if not re.fullmatch(r'[0-9a-f]{64}', value):
            raise ValueError('Invalid local database secret: ' + filename)
        values[key] = value
    values.update(COMPOSE_PROJECT_NAME=name, SITE_HTTP_PORT=str(port),
                  SITE_SITE_ROOT=str(root), DRUPAL_HASH_SALT=salt,
                  DRUPAL_TRUSTED_HOSTS='localhost,127.0.0.1')
    def quote(value):
        return "'" + value.replace("'", "\\'") + "'"
    env = private / 'runtime.env'
    env.write_text(''.join(key + '=' + quote(value) + '\n' for key, value in values.items()))
    env.chmod(0o600)
    prior.write_text(json.dumps({'name': name, 'port': port, 'url': f'http://localhost:{port}', 'root': str(root)}, indent=2) + '\n')
    prior.chmod(0o600)
    print('Configured local Compose runtime on port ' + str(port) + '.')

if __name__ == '__main__':
    os.umask(0o077)
    try:
        main()
    except (OSError, ValueError, KeyError, subprocess.SubprocessError) as error:
        sys.exit(str(error))
