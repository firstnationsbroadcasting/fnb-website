#!/bin/sh
# Replace this checkout's selected Compose site from a verified backup.
set -eu
cd "$(dirname "$0")"
if [ "${1:-}" = --help ]; then
  echo 'Usage: ./startup-site.sh [BACKUP.tar.gz_OR_DIRECTORY [SITE_NAME [HTTP_PORT]]]'
  echo 'Defaults: single archive in ./backups, fnb, port 8080. Requires Docker Compose and Python 3.9+.'
  echo 'Replaces the selected site: deletes its containers, database/files/publishing volumes and app image.'
  echo 'Backup validation and ownership checks run first. Use ./start.sh to retain existing data.'
  exit 0
fi
[ "$#" -le 3 ] || { echo 'Use ./startup-site.sh --help' >&2; exit 1; }
./scripts/compose --check
umask 077
BUNDLE="$(python3 scripts/prepare-startup.py "${1:-}")"
SITE_NAME="${2:-fnb}"
python3 scripts/configure-runtime.py "$SITE_NAME" "${3:-8080}"
# configure-runtime verifies that existing containers and volumes belong to this
# checkout. Validate the Compose model and Docker access before deleting anything.
./scripts/compose config --quiet
SITE_IMAGE="$SITE_NAME:local"
IMAGE_ID="$(docker image ls --quiet --filter "reference=$SITE_IMAGE")"
printf 'Replacing site %s from the verified backup. Existing database and uploaded/private files will be deleted.\n' "$SITE_NAME"
./scripts/compose down --volumes --remove-orphans
# The app and publisher share this site-specific image. Do not prune shared base
# images/build cache or force removal of an image still used by another site.
if [ -n "$IMAGE_ID" ]; then docker image rm "$SITE_IMAGE"; fi
./scripts/compose up -d --wait db
COUNT="$(./scripts/compose exec -T db sh -c 'MYSQL_PWD="$MARIADB_PASSWORD" mariadb -u "$MARIADB_USER" -N -B "$MARIADB_DATABASE" -e "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE();"')"
COUNT=$(printf '%s' "$COUNT" | tr -d '[:space:]')
[ "$COUNT" = 0 ] || { echo 'Fresh target database is unexpectedly nonempty after cleanup; refusing to import.' >&2; exit 1; }
./scripts/compose build app
# Stage only verified backup data in a short-lived restore container. No host
# backup directory or secrets are exposed in the running web service.
# Restore only the validated staged bundle.
set --
./scripts/compose run --rm --no-deps --user 0 -v "$PWD/$BUNDLE:/backup:ro" app sh -c '
  cp -a /backup /tmp/restore && chown -R 33:33 /tmp/restore &&
  exec su -s /bin/sh -c "exec sh scripts/restore /tmp/restore \"\$@\"" -- www-data restore "$@"
' sh "$@"
./scripts/compose up -d --wait
python3 scripts/warm-site.py
printf '\nRestore complete. Subsequent starts: ./start.sh\n'
