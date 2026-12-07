#!/bin/sh
# Double-click to start the review site (Mac).
cd "$(dirname "$0")"
if ! docker info >/dev/null 2>&1; then
  echo "Docker is not running. Open Docker Desktop, wait until it says it is running, then double-click this file again."
  read -r _; exit 1
fi
echo "Starting the site. The first start downloads about 1 GB and can take several minutes..."
docker compose up -d --wait || { echo "The site did not start. Send a photo of this window to the team."; read -r _; exit 1; }
if [ ! -f .review-ready ]; then
  docker compose exec -T app vendor/bin/drush user:password admin "review" >/dev/null && touch .review-ready
fi
open "http://localhost:8080/fnb"
echo "Site is running at http://localhost:8080/fnb (also /fnr and /darwinfm). Log in as admin with password: review"
echo "You can close this window. Double-click Stop.command when you are finished."
