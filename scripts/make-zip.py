#!/usr/bin/env python3

"""Package a fresh, verified backup with current authored deployment source."""
import hashlib
import importlib.util
import os
from pathlib import Path
import shutil
import subprocess
import sys
import tarfile
import tempfile
import uuid
import zipfile

ROOT = Path(__file__).resolve().parent.parent
CODE = ('composer.json', 'composer.lock', 'build', 'config', 'web/modules/custom',
        'web/themes/custom', 'web/sites/default/settings.php', 'scripts', 'docker',
        'backup.sh', 'rebuild-site.sh', 'make-zip.sh', 'restore.sh', 'start.sh', 'startup-site.sh',
        'shutdown-site.sh', 'compose.yaml', 'README.md', 'Dockerfile', '.dockerignore',
        'docs', 'deploy')
EXCLUDE = {'build/dependencies', 'docker/rds-global-bundle.pem'}


def helper(name):
    spec = importlib.util.spec_from_file_location(name.replace('-', '_'), ROOT / 'scripts' / (name + '.py'))
    module = importlib.util.module_from_spec(spec)
    spec.loader.exec_module(module)
    return module


def digest(path):
    value = hashlib.sha256()
    with path.open('rb') as stream:
        for chunk in iter(lambda: stream.read(1024 * 1024), b''):
            value.update(chunk)
    return value.hexdigest()


def source_files():
    def walk(path):
        relative = path.relative_to(ROOT)
        if (str(relative) in EXCLUDE or '__pycache__' in relative.parts
                or 'node_modules' in relative.parts or path.name == '.DS_Store'
                or path.suffix == '.pyc' or path.name.startswith('.rds-ca.')):
            return
        if path.is_symlink():
            raise ValueError('Refusing symlink in deployment source: ' + str(relative))
        if path.is_dir():
            for child in sorted(path.iterdir()):
                yield from walk(child)
        elif path.is_file():
            yield relative
        else:
            raise ValueError('Missing or unsupported deployment source: ' + str(relative))
    for item in CODE:
        yield from walk(ROOT / item)
    # Useful for a future checkout, but never a runtime prerequisite.
    if (ROOT / '.gitignore').is_file():
        yield from walk(ROOT / '.gitignore')


def checksum(path, name=None):
    return digest(path) + '  ' + (name or path.name) + '\n'


def main():
    os.chdir(ROOT)
    os.umask(0o077)
    if sys.version_info < (3, 9):
        raise ValueError('Python 3.9+ is required.')
    output = ROOT / 'fnb-drupal-website.zip'
    latest = ROOT / 'backups/fnb-site-latest.tar.gz'
    for path in [ROOT / 'backups', output, latest, output.with_suffix('.zip.sha256'), latest.with_suffix('.gz.sha256')]:
        if path.is_symlink():
            raise ValueError('Refusing symlink output: ' + str(path))
    (ROOT / 'backups').mkdir(exist_ok=True)
    validate = helper('prepare-restore')
    policy = helper('check-backup')
    name = 'transport-' + uuid.uuid4().hex
    fresh = ROOT / 'backups' / (name + '.tar.gz')
    # Keep prior successful outputs intact on any failure.
    try:
        with tempfile.TemporaryDirectory(prefix='.make-zip-', dir=ROOT) as temporary:
            temp = Path(temporary)
            source = temp / 'source'
            source.mkdir()
            files = list(source_files())
            before = {str(path): digest(ROOT / path) for path in files}
            for path in files:
                (source / path).parent.mkdir(parents=True, exist_ok=True)
                shutil.copy2(ROOT / path, source / path)
            subprocess.run(['sh', './backup.sh', name], check=True)
            unpacked = temp / 'unpacked'
            unpacked.mkdir()
            validate.unpack(fresh, unpacked)
            bundles = list(unpacked.glob('*/SHA256SUMS'))
            if len(bundles) != 1:
                raise ValueError('Expected one complete portable backup.')
            bundle = bundles[0].parent
            validate.verify(bundle)
            # Refuse to pair a database backup with unrelated core/vendor versions.
            policy.check(bundle)
            if before != {str(path): digest(ROOT / path) for path in source_files()}:
                raise ValueError('Source changed during packaging; rerun with editors/builds idle.')
            # The running image may predate local component changes. Restore the
            # snapshot of current source, not an older image's source archive.
            with tarfile.open(bundle / 'site-code.tar.gz', 'w:gz') as archive:
                for path in files:
                    archive.add(source / path, arcname=str(path), recursive=False)
            manifest = []
            for line in (bundle / 'SHA256SUMS').read_text().splitlines():
                _, filename = line.split(maxsplit=1)
                filename = filename.lstrip('*')
                manifest.append(checksum(bundle / filename, filename))
            (bundle / 'SHA256SUMS').write_text(''.join(manifest))
            validate.verify(bundle)
            policy.check(bundle)
            packed_backup = temp / latest.name
            with tarfile.open(packed_backup, 'w:gz') as archive:
                archive.add(bundle, arcname='fnb-site-latest')
            staged_backups = source / 'backups'
            staged_backups.mkdir()
            shutil.copy2(packed_backup, staged_backups / latest.name)
            backup_sum = checksum(packed_backup)
            (staged_backups / (latest.name + '.sha256')).write_text(backup_sum)
            packed_zip = temp / output.name
            with zipfile.ZipFile(packed_zip, 'w', zipfile.ZIP_DEFLATED, compresslevel=6) as archive:
                for path in sorted(source.rglob('*')):
                    if path.is_file():
                        # ZipFile.write preserves executable mode bits for unzip.
                        archive.write(path, str(Path('fnb-drupal-website') / path.relative_to(source)))
            with zipfile.ZipFile(packed_zip) as archive:
                if archive.testzip() is not None:
                    raise ValueError('ZIP verification failed.')
            zip_sum = checksum(packed_zip)
            latest_sum = temp / (latest.name + '.sha256')
            latest_sum.write_text(backup_sum)
            output_sum = temp / (output.name + '.sha256')
            output_sum.write_text(zip_sum)
            os.replace(packed_backup, latest)
            os.replace(latest_sum, latest.with_suffix('.gz.sha256'))
            os.replace(packed_zip, output)
            os.replace(output_sum, output.with_suffix('.zip.sha256'))
    finally:
        fresh.unlink(missing_ok=True)
        fresh.with_suffix('.gz.sha256').unlink(missing_ok=True)
    print('Created: ' + str(output))
    print('Latest backup: ' + str(latest))
    print('Unzip, cd fnb-drupal-website, then run ./startup-site.sh without arguments.')


if __name__ == '__main__':
    try:
        main()
    except (OSError, ValueError, subprocess.CalledProcessError, tarfile.TarError, zipfile.BadZipFile) as error:
        sys.exit(str(error))
