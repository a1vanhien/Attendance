#!/bin/bash
sed -n '/^  php:/,/^  [a-z]/p' /opt/attendance/docker/docker-compose.prod.yml
echo "=== scheduler ==="
sed -n '/^  scheduler:/,/^  [a-z]/p' /opt/attendance/docker/docker-compose.prod.yml