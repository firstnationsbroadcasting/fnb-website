#!/bin/sh
# Standalone restore launcher: transport only this file and backups/.
# Extracts verified site code (including scripts/) before running its restore helper.
set -eu
if [ "${1:-}" = --help ]; then echo 'Usage: ./restore.sh BACKUP.tar.gz_OR_DIRECTORY NEW_DIRECTORY NEW_SITE_NAME [HTTP_PORT]'; exit 0; fi
[ "$#" -ge 3 ] && [ "$#" -le 4 ] || { echo 'Usage: ./restore.sh BACKUP.tar.gz_OR_DIRECTORY NEW_DIRECTORY NEW_SITE_NAME [HTTP_PORT]' >&2; exit 1; }
BACKUP="$1"
TARGET="$2"
NAME="$3"
PORT="${4:-8080}"
case "$NAME" in
  ''|[!a-z]*|*[!a-z0-9-]*) echo 'Use a lowercase site name starting with a letter.' >&2; exit 1 ;;
esac
[ ! -e "$TARGET" ] && [ ! -L "$TARGET" ] || { echo 'Destination already exists; choose a new directory.' >&2; exit 1; }
command -v python3 >/dev/null || { echo 'Python 3 is required.' >&2; exit 1; }
umask 077
# Bootstrap is embedded so no local scripts/, Composer files or site code are needed.
python3 - "$BACKUP" "$TARGET" <<'SITE_RESTORE_PYTHON'
#!/usr/bin/env python3
"""Validate and unpack a private portable backup; do not modify existing sites."""
import hashlib
import pathlib
import shutil
import sys
import tarfile
import tempfile


def unpack(archive, destination):
    with tarfile.open(archive, "r:gz") as tar:
        for member in tar.getmembers():
            path = pathlib.PurePosixPath(member.name)
            if path.is_absolute() or ".." in path.parts or not (member.isfile() or member.isdir()):
                raise ValueError("Unsafe archive member: " + member.name)
        # Only regular files/directories, with relative non-traversing names.
        tar.extractall(destination)


def verify(bundle):
    required = {"site-code.tar.gz", "database.sql.gz", "public-files.tar.gz", "private-files.tar.gz", "hash_salt", "provenance.json"}
    checked = set()
    for line in (bundle / "SHA256SUMS").read_text().splitlines():
        expected, filename = line.split(maxsplit=1)
        filename = filename.lstrip("*")
        path = pathlib.PurePosixPath(filename)
        if path.is_absolute() or ".." in path.parts:
            raise ValueError("Unsafe checksum path")
        source = bundle / filename
        if source.is_symlink() or not source.resolve().is_relative_to(bundle.resolve()):
            raise ValueError("Unsafe backup file")
        digest = hashlib.sha256()
        with source.open("rb") as stream:
            for chunk in iter(lambda: stream.read(1024 * 1024), b""):
                digest.update(chunk)
        if digest.hexdigest() != expected:
            raise ValueError("Checksum failed: " + filename)
        checked.add(filename)
    if not required <= checked:
        raise ValueError("Backup is missing required checksums")


def main():
    source = pathlib.Path(sys.argv[1]).resolve()
    target = pathlib.Path(sys.argv[2]).absolute()
    if target.exists() or target.is_symlink():
        raise ValueError("Destination already exists")
    with tempfile.TemporaryDirectory(prefix="site-restore-") as temporary:
        staging = pathlib.Path(temporary)
        if source.is_file():
            unpack(source, staging)
            candidates = list(staging.glob("*/SHA256SUMS")) + list(staging.glob("SHA256SUMS"))
            if len(candidates) != 1:
                raise ValueError("Expected one portable backup directory")
            bundle = candidates[0].parent
        else:
            bundle = source
        verify(bundle)
        code = staging / "validated-code"
        code.mkdir()
        unpack(bundle / "site-code.tar.gz", code)
        if not (code / "composer.lock").is_file() or not (code / "scripts/restore").is_file():
            raise ValueError("Site code is incomplete")
        if not (code / "compose.yaml").is_file() or not (code / "scripts/compose").is_file():
            raise ValueError("This launcher requires a Compose-based backup. For historical backups, use their original restore launcher in a compatible environment.")
        target.mkdir(parents=True, exist_ok=False)
        shutil.copytree(code, target, dirs_exist_ok=True)
        shutil.copytree(bundle, target / "backups/restore")
        (target / ".secrets").mkdir(mode=0o700)
        shutil.copyfile(bundle / "hash_salt", target / ".secrets/hash_salt")
        (target / ".secrets/hash_salt").chmod(0o600)
        (target / "private").mkdir(exist_ok=True)
    print("Backup verified; source, files and database staged in " + str(target))


if __name__ == "__main__":
    try:
        main()
    except (ValueError, OSError, tarfile.TarError) as error:
        sys.exit(str(error))
SITE_RESTORE_PYTHON
cd "$TARGET"
./startup-site.sh backups/restore "$NAME" "$PORT"
printf '\nRestored in %s\n' "$PWD"
