#!/bin/sh
set -eu
cd "$(dirname "$0")"
if [ "${1:-}" = --help ]; then echo 'Usage: ./start.sh [--install|--build]'; exit 0; fi
[ "$#" -eq 0 ] || { [ "$#" -eq 1 ] && { [ "$1" = --install ] || [ "$1" = --build ]; }; } || { echo 'Use ./start.sh --help' >&2; exit 1; }
[ -s .secrets/runtime.env ] || { echo 'Run ./startup-site.sh with a backup first.' >&2; exit 1; }
if [ "$#" -eq 1 ]; then ./scripts/compose build app; fi
./scripts/compose up -d --wait
if [ "$#" -eq 1 ]; then ./scripts/compose exec -T app vendor/bin/drush cr; fi
./scripts/compose exec -T app vendor/bin/drush status --fields=drupal-version,bootstrap,db-status,uri
python3 scripts/warm-site.py
