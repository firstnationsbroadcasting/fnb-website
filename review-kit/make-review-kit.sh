#!/bin/sh
# Build the review kit zip from a backup. Run on your own computer (needs Docker, python3, zip).
# Usage: review-kit/make-review-kit.sh BACKUP.tar.gz [TAG] [--no-push]
#   One-time: docker login ghcr.io -u YOUR_GITHUB_USER   (password: a token with write:packages)
#   Afterwards make the package visible to reviewers: GitHub > Packages > fnb-website > Package settings.
set -eu
cd "$(dirname "$0")/.."
BACKUP="${1:?Usage: review-kit/make-review-kit.sh BACKUP.tar.gz [TAG] [--no-push]}"
TAG="${2:-review}"
PUSH=1; [ "${3:-}" = --no-push ] && PUSH=0
IMAGE="ghcr.io/firstnationsbroadcasting/fnb-website:$TAG"
WORK="$(mktemp -d)"
trap 'rm -rf "$WORK"' 0
OUT="dist/fnb-review-kit"
rm -rf "$OUT"; mkdir -p "$OUT/database" "$OUT/files" dist

echo "1/5 Unpacking the backup"
tar -xzf "$BACKUP" -C "$WORK"
B="$(dirname "$(find "$WORK" -name database.sql.gz | head -1)")"
[ -f "$B/database.sql.gz" ] || { echo 'No database.sql.gz in that backup.' >&2; exit 1; }

echo "2/5 Removing real accounts and email addresses from the database copy"
docker rm -f fnb-review-scrub >/dev/null 2>&1 || true
docker run -d --name fnb-review-scrub -e MARIADB_ROOT_PASSWORD=scrub -e MARIADB_DATABASE=site mariadb:11.4.13 >/dev/null
trap 'docker rm -f fnb-review-scrub >/dev/null 2>&1 || true; rm -rf "$WORK"' 0
until docker exec fnb-review-scrub mariadb -uroot -pscrub -e 'select 1' >/dev/null 2>&1; do sleep 2; done
gunzip -c "$B/database.sql.gz" | docker exec -i fnb-review-scrub mariadb -uroot -pscrub site
docker exec -i fnb-review-scrub mariadb -uroot -pscrub site <<'SQL'
UPDATE users_field_data SET mail=CONCAT('user', uid, '@example.invalid'), init=CONCAT('user', uid, '@example.invalid'), status=IF(uid=1, 1, 0) WHERE uid > 0;
TRUNCATE sessions;
TRUNCATE watchdog;
TRUNCATE flood;
SQL
docker exec fnb-review-scrub mariadb-dump -uroot -pscrub --single-transaction site | gzip -9 > "$OUT/database/init.sql.gz"

echo "3/5 Public files"
tar -xzf "$B/public-files.tar.gz" -C "$OUT/files"

echo "4/5 Building the image for Windows and Mac"
if [ "$PUSH" = 1 ]; then
  # The default Docker driver cannot build for two platforms; use a container builder.
  docker buildx inspect fnb-review >/dev/null 2>&1 || docker buildx create --name fnb-review --driver docker-container >/dev/null
  docker buildx build --builder fnb-review --platform linux/amd64,linux/arm64 -t "$IMAGE" --push .
else
  echo "   (skipped: --no-push)"
fi

echo "5/5 Writing the kit"
SALT="$(python3 -c 'import secrets; print(secrets.token_urlsafe(48))')"
sed -e "s#__IMAGE__#$IMAGE#" -e "s#__SALT__#$SALT#" review-kit/template/compose.yaml > "$OUT/compose.yaml"
cp review-kit/template/Start.* review-kit/template/Stop.* review-kit/template/READ-ME-FIRST.txt "$OUT/"
chmod +x "$OUT/Start.command" "$OUT/Stop.command"
(cd dist && rm -f fnb-review-kit.zip && zip -qr fnb-review-kit.zip fnb-review-kit)
echo "Done: $PWD/dist/fnb-review-kit.zip  (image $IMAGE)"
