#!/bin/bash
set -e

COMPOSE="docker compose -f /opt/attendance/docker/docker-compose.prod.yml"

echo "=== 1. Pull code moi ==="
cd /opt/attendance
git pull --ff-only
git log --oneline -1

echo
echo "=== 2. Rebuild image php (scheduler dung chung Dockerfile) ==="
cd /opt/attendance/docker
$COMPOSE build php

echo
echo "=== 3. Restart containers php + scheduler ==="
$COMPOSE up -d --no-deps php
$COMPOSE up -d --no-deps scheduler

echo
echo "=== 4. Cho container kip thoi gian khoi dong ==="
sleep 12

echo
echo "=== 5. Verify code moi trong container ==="
docker exec sap_php sh -c 'ls /var/www/html/database/migrations | grep 2026_12_07_0000 | tail -20'

echo
echo "=== 6. Migrate ==="
docker exec sap_php php artisan migrate --force --no-interaction

echo
echo "=== 7. Optimize ==="
docker exec sap_php php artisan config:cache
docker exec sap_php php artisan route:cache
docker exec sap_php php artisan view:cache

echo
echo "=== 8. Container status ==="
docker ps --format '{{.Names}}\t{{.Status}}' | grep sap_

echo
echo "=== 9. Health check ==="
curl -s -o /dev/null -w 'landing: HTTP %{http_code}\n' https://attendance.vanhiendev.ap.vn/
curl -s -o /dev/null -w 'login:   HTTP %{http_code}\n' https://attendance.vanhiendev.ap.vn/login
curl -s -o /dev/null -w 'api:     HTTP %{http_code}\n' https://attendance.vanhiendev.ap.vn/api/v1/auth/login