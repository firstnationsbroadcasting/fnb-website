#!/bin/sh
# Double-click to stop the review site (Mac). Your changes are kept.
cd "$(dirname "$0")"
docker compose stop
echo "Stopped."
