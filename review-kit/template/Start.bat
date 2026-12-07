@echo off
cd /d "%~dp0"
docker info >nul 2>&1
if errorlevel 1 (
  echo Docker is not running. Open Docker Desktop, wait until it says it is running, then double-click this file again.
  pause
  exit /b 1
)
echo Starting the site. The first start downloads about 1 GB and can take several minutes...
docker compose up -d --wait
if errorlevel 1 (
  echo The site did not start. Send a photo of this window to the team.
  pause
  exit /b 1
)
if not exist .review-ready (
  docker compose exec -T app vendor/bin/drush user:password admin "review" >nul && echo ready> .review-ready
)
start http://localhost:8080/fnb
echo Site is running at http://localhost:8080/fnb (also /fnr and /darwinfm). Log in as admin with password: review
echo You can close this window. Double-click Stop.bat when you are finished.
pause
