#!/bin/sh
# Stop this checkout's Compose services without removing containers or volumes.
set -eu
cd "$(dirname "$0")"
if [ "${1:-}" = --help ] && [ "$#" -eq 1 ]; then
  echo 'Usage: ./shutdown-site.sh'
  echo 'Stops the site and database; preserves data. Restart with ./start.sh.'
  exit 0
fi
[ "$#" -eq 0 ] || { echo 'Usage: ./shutdown-site.sh' >&2; exit 1; }
./scripts/compose stop
echo 'Site stopped. Database and uploaded files are preserved. Restart with ./start.sh.'
