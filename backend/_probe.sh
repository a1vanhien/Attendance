#!/bin/bash
echo "=== compose labels ==="
docker inspect sap_php --format '{{json .Config.Labels}}'
echo
echo "=== compose files found ==="
ls -la /opt/attendance/docker/*.yml /opt/attendance/docker/*.yaml 2>/dev/null
echo
echo "=== running containers with project ==="
docker ps --format '{{.Names}} {{.Label "com.docker.compose.project"}} {{.Label "com.docker.compose.project.config_files"}}'
echo
echo "=== code inside container ==="
docker exec sap_php sh -c 'ls -la /var/www/html | head -20'
echo
echo "=== migrations visible in container ==="
docker exec sap_php sh -c 'ls /var/www/html/database/migrations | grep 2026_12_07_0000 | tail -20'