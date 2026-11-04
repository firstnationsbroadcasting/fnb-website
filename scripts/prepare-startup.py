#!/usr/bin/env python3
"""Stage verified backup data for an existing Git checkout, preserving its code."""
import importlib.util
import pathlib
import shutil
import sys
import tarfile
import tempfile

spec = importlib.util.spec_from_file_location('prepare_restore', pathlib.Path(__file__).with_name('prepare-restore.py'))
backup = importlib.util.module_from_spec(spec)
spec.loader.exec_module(backup)


policy_spec = importlib.util.spec_from_file_location('check_backup', pathlib.Path(__file__).with_name('check-backup.py'))
policy = importlib.util.module_from_spec(policy_spec)
policy_spec.loader.exec_module(policy)

def check_tar(archive):
    with tarfile.open(archive, 'r:gz') as tar:
        for member in tar.getmembers():
            path = pathlib.PurePosixPath(member.name)
            if path.is_absolute() or '..' in path.parts or not (member.isfile() or member.isdir()):
                raise ValueError('Unsafe archive member: ' + member.name)


def main():
    root = pathlib.Path.cwd()
    source_arg = sys.argv[1] if len(sys.argv) > 1 else ''
    if source_arg:
        source = pathlib.Path(source_arg).resolve()
    else:
        candidates = sorted((root / 'backups').glob('*.tar.gz'))
        if len(candidates) != 1:
            raise ValueError('Specify a backup path: backups/ must contain exactly one .tar.gz for automatic selection.')
        source = candidates[0]
    # These locations are expected to be local storage in this local workflow.
    for path in [root / 'backups', root / '.secrets', root / '.secrets/hash_salt', root / 'private', root / 'web/sites/default/files']:
        if path.is_symlink():
            raise ValueError('Refusing symlink storage path: ' + str(path))
    with tempfile.TemporaryDirectory(prefix='site-startup-') as temp:
        temp = pathlib.Path(temp)
        if source.is_file():
            backup.unpack(source, temp)
            candidates = list(temp.glob('*/SHA256SUMS')) + list(temp.glob('SHA256SUMS'))
            if len(candidates) != 1:
                raise ValueError('Expected one portable backup directory.')
            bundle = candidates[0].parent
        elif source.is_dir():
            bundle = source
        else:
            raise ValueError('Backup not found: ' + str(source))
        backup.verify(bundle)
        for name in ['site-code.tar.gz', 'public-files.tar.gz', 'private-files.tar.gz']:
            check_tar(bundle / name)
        policy.check(bundle)
        salt = (bundle / 'hash_salt').read_bytes()
        if not salt.strip():
            raise ValueError('Backup hash salt is empty.')
        salt_path = root / '.secrets/hash_salt'
        if salt_path.exists() and salt_path.read_bytes() != salt:
            raise ValueError('Existing .secrets/hash_salt differs from backup; refusing to replace it.')
        # Existing public source images may be present in Git; do not follow links
        # while restoring backup files over them.
        for destination in [root / 'web/sites/default/files', root / 'private']:
            if destination.exists() and any(p.is_symlink() for p in destination.rglob('*')):
                raise ValueError('Refusing symlink inside file storage: ' + str(destination))
        (root / 'backups').mkdir(exist_ok=True)
        staged = pathlib.Path(tempfile.mkdtemp(prefix='.startup-', dir=root / 'backups'))
        for name in ['SHA256SUMS', 'config-export.tar.gz', 'database.sql.gz', 'public-files.tar.gz', 'private-files.tar.gz', 'site-code.tar.gz', 'hash_salt', 'provenance.json']:
            if (bundle / name).exists():
                shutil.copyfile(bundle / name, staged / name)
                (staged / name).chmod(0o600)
        salt_path.parent.mkdir(mode=0o700, exist_ok=True)
        if not salt_path.exists():
            with salt_path.open('xb') as stream:
                stream.write(salt)
            salt_path.chmod(0o600)
        (root / 'private').mkdir(mode=0o700, exist_ok=True)
        print(staged.relative_to(root))


if __name__ == '__main__':
    try:
        main()
    except (ValueError, OSError, KeyError, tarfile.TarError) as error:
        sys.exit(str(error))
