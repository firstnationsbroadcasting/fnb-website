#!/bin/sh
# Export a portable backup from the image-based runtime.
set -eu
cd "$(dirname "$0")"
umask 077
NAME="${1:-fnb-$(date -u +%Y%m%dT%H%M%SZ)}"
case "$NAME" in
  ''|[!a-zA-Z0-9]*|*[!a-zA-Z0-9._-]*) echo 'Use a simple backup name, not a path.' >&2; exit 1 ;;
esac
mkdir -p backups
[ ! -e "backups/$NAME.tar.gz" ] || { echo 'Backup already exists; choose another name.' >&2; exit 1; }
echo 'Keep editorial changes, imports and cron stopped until this backup completes.'
./scripts/compose exec -T app sh scripts/backup "/tmp/$NAME"
TEMP="$(mktemp "backups/.backup-XXXXXX")"
trap 'rm -f "$TEMP"' 0
./scripts/compose exec -T app tar -czf - -C /tmp "$NAME" > "$TEMP"
mv "$TEMP" "backups/$NAME.tar.gz"
python3 - "$NAME" <<'PYTHON'
import hashlib, pathlib, sys
p=pathlib.Path('backups')/(sys.argv[1]+'.tar.gz')
h=hashlib.sha256()
with p.open('rb') as stream:
    for data in iter(lambda:stream.read(1024*1024),b''):h.update(data)
p.with_suffix(p.suffix+'.sha256').write_text(h.hexdigest()+'  '+p.name+'\n')
PYTHON
./scripts/compose exec -T app rm -rf "/tmp/$NAME"
echo "Backup: $PWD/backups/$NAME.tar.gz"
