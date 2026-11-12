#!/bin/sh
# Fresh database/files backup plus current authored source, ready to transport.
set -eu
cd "$(dirname "$0")"
if [ "${1:-}" = --help ]; then
  echo 'Usage: ./make-zip.sh'
  echo 'Creates fnb-drupal.zip and replaces backups/fnb-drupal-latest.tar.gz.'
  echo 'Requires the running local site, Docker Compose and Python 3.9+.'
  echo 'On the target: unzip, cd trovio-drupal-website, then run ./startup-site.sh without arguments.'
  exit 0
fi
[ "$#" -eq 0 ] || { echo 'Use ./make-zip.sh --help' >&2; exit 1; }
command -v python3 >/dev/null || { echo 'Python 3.9+ is required.' >&2; exit 1; }
umask 077
exec python3 scripts/make-zip.py
