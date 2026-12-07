#!/bin/bash
awk '/^  php:/,/^  scheduler:/' /opt/attendance/docker/docker-compose.prod.yml
echo "=== Dockerfile.prod ==="
cat /opt/attendance/docker/php/Dockerfile.prod