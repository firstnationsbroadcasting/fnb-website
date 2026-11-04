#!/bin/sh
set -eu
cd "$(dirname "$0")"
if [ -e .secrets/runtime.env ]; then
  echo 'Runtime already exists; use ./start.sh for normal restart.' >&2
  exit 1
fi
umask 077
mkdir -p .secrets
chmod 700 .secrets
php -r 'echo bin2hex(random_bytes(32)), "\n";' > .secrets/hash_salt
printf '%s\n' 'admin' > .secrets/initial_admin_password
chmod 600 .secrets/initial_admin_password
python3 scripts/configure-runtime.py fnb "${1:-8080}"
docker compose --env-file "$PWD/.secrets/runtime.env" -f "$PWD/compose.yaml" build app
docker compose --env-file "$PWD/.secrets/runtime.env" -f "$PWD/compose.yaml" up -d --wait db
docker compose --env-file "$PWD/.secrets/runtime.env" -f "$PWD/compose.yaml" run --rm --no-deps app vendor/bin/drush site:install standard --yes --db-url="mysql://site:$(cat .secrets/db_password)@db/site" --site-name="First Nations Broadcasting" --account-name=admin --account-pass="$(cat .secrets/initial_admin_password)"
docker compose --env-file "$PWD/.secrets/runtime.env" -f "$PWD/compose.yaml" run --rm --no-deps app vendor/bin/drush en fnb_site --yes
docker compose --env-file "$PWD/.secrets/runtime.env" -f "$PWD/compose.yaml" run --rm --no-deps app vendor/bin/drush en site_content --yes
docker compose --env-file "$PWD/.secrets/runtime.env" -f "$PWD/compose.yaml" run --rm --no-deps app vendor/bin/drush theme:enable fnb --yes
docker compose --env-file "$PWD/.secrets/runtime.env" -f "$PWD/compose.yaml" run --rm --no-deps app vendor/bin/drush config:set system.theme default fnb --yes
docker compose --env-file "$PWD/.secrets/runtime.env" -f "$PWD/compose.yaml" run --rm --no-deps app vendor/bin/drush cr
echo "Drupal installed. Open http://localhost:${1:-8080}/user/login. Default administrator username and password are both admin."
