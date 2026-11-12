#!/usr/bin/env python3

"""Deploy reviewed local Compose patches without replacing persistent data."""
import argparse
import contextlib
import datetime
import fcntl
import hashlib
import importlib.util
import json
import os
from pathlib import Path
import re
import shutil
import stat
import subprocess
import sys
import uuid

ROOT = Path(__file__).resolve().parent.parent


def run(*args, capture=False):
    result = subprocess.run(list(args), cwd=ROOT, check=True, text=True,
                            stdout=subprocess.PIPE if capture else None)
    return result.stdout.strip() if capture else ''


def compose(*args, capture=False):
    return run(str(ROOT / 'scripts/compose'), *args, capture=capture)


def drush(*args, capture=False):
    return compose('exec', '-T', 'app', 'vendor/bin/drush', *args, capture=capture)


def preflight():
    runtime = json.loads((ROOT / '.secrets/runtime.json').read_text())
    if Path(runtime['root']).resolve() != ROOT:
        raise ValueError('Runtime belongs to another checkout.')
    name = runtime['name']
    if not re.fullmatch(r'[a-z][a-z0-9-]{0,62}', name):
        raise ValueError('Invalid Compose project name.')
    config = json.loads(compose('config', '--format', 'json', capture=True))
    if config['name'] != name or config['services']['app']['image'] != name + ':local':
        raise ValueError('Compose project/image does not match this local runtime.')
    running = set(compose('ps', '--services', '--status', 'running', capture=True).split())
    if not {'app', 'db'} <= running:
        raise ValueError('Start the existing app and database before rebuilding.')
    app = compose('ps', '-q', 'app', capture=True)
    containers = compose('ps', '-aq', capture=True).split()
    for item in json.loads(run('docker', 'inspect', *containers, capture=True)):
        labels = item['Config'].get('Labels') or {}
        if (labels.get('com.docker.compose.project') != name or
                Path(labels.get('com.docker.compose.project.working_dir', '')).resolve() != ROOT):
            raise ValueError('Container ownership does not match this checkout.')
    volumes = run('docker', 'volume', 'ls', '-q', '--filter',
                  'label=com.docker.compose.project=' + name, capture=True).split()
    for item in json.loads(run('docker', 'volume', 'inspect', *volumes, capture=True)) if volumes else []:
        if (item.get('Labels') or {}).get('io.trovio.site-root') != str(ROOT):
            raise ValueError('Volume ownership does not match this checkout.')
    old_image = run('docker', 'inspect', '--format', '{{.Image}}', app, capture=True)
    lock = json.loads((ROOT / 'composer.lock').read_text())
    core = next(p['version'] for p in lock['packages'] if p['name'] == 'drupal/core')
    provenance = json.loads((ROOT / 'build/provenance.json').read_text())
    images = re.findall(r'^FROM\s+(\S+)', (ROOT / 'Dockerfile').read_text(), re.M | re.I)
    if core != provenance['core_version'] or provenance['base_image'] not in images:
        raise ValueError('Review core/base-image provenance before rebuilding; only the lock hash is refreshed automatically.')
    return name, running, old_image, provenance


@contextlib.contextmanager
def rebuild_lock():
    private = ROOT / '.secrets'
    if private.is_symlink():
        raise ValueError('Refusing a symlink secrets directory.')
    fd = os.open(private / 'rebuild.lock', os.O_CREAT | os.O_RDWR | os.O_NOFOLLOW, 0o600)
    try:
        if not stat.S_ISREG(os.fstat(fd).st_mode):
            raise ValueError('Rebuild lock is not a regular file.')
        try:
            fcntl.flock(fd, fcntl.LOCK_EX | fcntl.LOCK_NB)
        except BlockingIOError:
            raise ValueError('Another rebuild is running.') from None
        yield
    finally:
        os.close(fd)


def fingerprint():
    spec = importlib.util.spec_from_file_location('rebuild_package', ROOT / 'scripts/make-zip.py')
    module = importlib.util.module_from_spec(spec)
    spec.loader.exec_module(module)
    return {str(p): hashlib.sha256((ROOT / p).read_bytes()).hexdigest()
            for p in module.source_files()}


def maintenance(enabled):
    drush('state:set', 'system.maintenance_mode', '1' if enabled else '0', '--input-format=integer')
    drush('cache:rebuild')


def idle_publisher():
    # Refuse to interrupt an accepted export or remote S3 sync.
    drush('php:eval', "if (class_exists('Drupal\\trovio_content\\Publishing\\PublishJobs')) { foreach (\\Drupal\\trovio_content\\Publishing\\PublishJobs::all() as $j) { if (in_array($j['status'], ['queued','running'], TRUE)) { throw new \\RuntimeException('Finish or resolve queued/running publication jobs first.'); } } }")


def preserve_zip(stamp):
    source = ROOT / 'trovio-drupal-website.zip'
    backups = ROOT / 'backups'
    if source.is_symlink() or backups.is_symlink():
        raise ValueError('Refusing a symlink archive or backups directory.')
    if source.exists():
        destination = backups / ('before-security-' + stamp + '.zip')
        with source.open('rb') as src, destination.open('xb') as dst:
            shutil.copyfileobj(src, dst)
        destination.chmod(0o600)
        digest = hashlib.sha256(destination.read_bytes()).hexdigest()
        destination.with_suffix('.zip.sha256').write_text(digest + '  ' + destination.name + '\n')
        print('Previous transport ZIP preserved:', destination, flush=True)


def rebuild(archive=False, check=False):
    name, running, old_image, provenance = preflight()
    print('Target:', ROOT, '\nProject:', name, flush=True)
    if check:
        print('Ownership and metadata checks passed. Rebuild will refresh the lock hash, build/audit a candidate, back up, recreate app/previously-running publisher, apply database updates and verify. Persistent volumes and database service are retained.')
        return
    stamp = datetime.datetime.now(datetime.timezone.utc).strftime('%Y%m%dT%H%M%SZ') + '-' + uuid.uuid4().hex[:8]
    candidate = name + ':patch-' + stamp
    rollback = name + ':before-patch-' + stamp
    before = 'before-security-' + stamp
    after = 'after-security-' + stamp
    provenance['composer_lock_sha256'] = hashlib.sha256((ROOT / 'composer.lock').read_bytes()).hexdigest()
    (ROOT / 'build/provenance.json').write_text(json.dumps(provenance, indent=2) + '\n')
    source = fingerprint()
    print('Keep editors, external cron, imports and other deployment commands idle until this command finishes.', flush=True)
    # Build and audit before touching the running services or their image tag.
    run('docker', 'build', '-t', candidate, '.')
    run('docker', 'run', '--rm', '-e', 'COMPOSER_HOME=/tmp/composer-home', '--entrypoint', 'sh', candidate, '-ec',
        'composer validate --no-check-publish --no-plugins; composer check-platform-reqs --no-dev; composer audit --locked --no-plugins')
    if fingerprint() != source:
        raise ValueError('Source changed during build; candidate was not deployed.')
    idle_publisher()
    prior_maintenance = json.loads(drush('php:eval', "echo json_encode((bool) \\Drupal::state()->get('system.maintenance_mode', FALSE));", capture=True))
    run('docker', 'tag', old_image, rollback)
    print('Previous image retained:', rollback, flush=True)
    touched = False
    deployed = False
    try:
        touched = True
        maintenance(True)
        if 'publisher' in running:
            compose('stop', 'publisher')
        idle_publisher()
        run('sh', './backup.sh', before)
        print('Recovery backup:', ROOT / 'backups' / (before + '.tar.gz'), flush=True)
        if fingerprint() != source:
            raise ValueError('Source changed before deployment.')
        run('docker', 'tag', candidate, name + ':local')
        deployed = True
        # No down, volume removal, DB recreation, restore, or config import.
        compose('up', '-d', '--no-deps', '--force-recreate', '--wait', 'app')
        drush('updatedb', '-y')
        drush('cache:rebuild')
        drush('status', '--fields=drupal-version,bootstrap,db-status,uri')
        compose('exec', '-T', 'app', 'curl', '--fail', '--silent', 'http://localhost:8080/healthz.php')
        actual = compose('exec', '-T', 'app', 'php', '-r', 'echo hash_file("sha256", "composer.lock");', capture=True)
        if actual != provenance['composer_lock_sha256']:
            raise ValueError('Running application dependency lock differs from reviewed source.')
        if fingerprint() != source:
            raise ValueError('Source changed during deployment; do not package it.')
        maintenance(prior_maintenance)
        if not prior_maintenance:
            run('python3', 'scripts/warm-site.py')
        # Capture normal maintenance state; editors/cron must still remain idle.
        run('sh', './backup.sh', after)
        if archive:
            preserve_zip(stamp)
            run('sh', './make-zip.sh')
        if 'publisher' in running:
            compose('up', '-d', '--no-deps', '--force-recreate', '--wait', 'publisher')
        print('Rebuild verified. New matching backup:', ROOT / 'backups' / (after + '.tar.gz'), flush=True)
        if archive:
            print('Updated transport:', ROOT / 'trovio-drupal-website.zip', flush=True)
    except BaseException:
        if touched:
            try:
                if deployed and 'publisher' in running:
                    compose('stop', 'publisher')
                maintenance(True if deployed else prior_maintenance)
                if not deployed and 'publisher' in running:
                    compose('up', '-d', '--no-deps', '--wait', 'publisher')
            except (OSError, subprocess.CalledProcessError):
                print('Could not restore maintenance/service state; inspect the selected project.', file=sys.stderr)
        if deployed:
            print('Rebuild incomplete. Maintenance is requested and publisher is left stopped. Do not automatically roll back only the image after database updates. Recovery backup: backups/' + before + '.tar.gz; previous image: ' + rollback, file=sys.stderr)
        raise


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--check', action='store_true', help='read-only ownership/metadata checks; no build or service changes')
    parser.add_argument('--archive', action='store_true', help='preserve prior ZIP and generate a fresh matching transport archive')
    args = parser.parse_args()
    os.umask(0o077)
    if args.check:
        rebuild(check=True)
    else:
        with rebuild_lock():
            rebuild(archive=args.archive)


if __name__ == '__main__':
    try:
        main()
    except (OSError, ValueError, KeyError, StopIteration, subprocess.CalledProcessError) as error:
        sys.exit(str(error))
