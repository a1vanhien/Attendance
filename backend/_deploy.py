#!/usr/bin/env python3
"""
Deploy backend lên VPS bằng paramiko (SSH password auth).

Cách dùng:
    python _deploy.py <remote_dir> [thao_tac_...]

Thao tac chay tren VPS (theo thu tu):
    pull        -> git pull (dung remote co san)
    composer    -> composer install --no-dev --optimize-autoloader
    dump        -> php artisan migrate --force
    cache       -> php artisan config:cache && route:cache && view:cache
    clear       -> php artisan optimize:clear
    restart     -> supervisorctl restart <service> (neu co)
    status      -> php artisan migrate:status | tail
"""

import os
import sys

import paramiko

HOST = "125.212.251.93"
USER = "root"
PASSWORD = "Yw2CmTp26Ca8"
TIMEOUT = 30


def run(client, command, timeout=TIMEOUT):
    """Chay 1 lenh tren VPS, in output, tra ve exit code."""
    print(f"\n$ {command}")
    _, stdout, stderr = client.exec_command(command, timeout=timeout)
    out = stdout.read().decode("utf-8", "replace")
    err = stderr.read().decode("utf-8", "replace")
    code = stdout.channel.recv_exit_status()
    if out:
        print(out.rstrip())
    if err:
        print("[stderr] " + err.rstrip())
    print(f"[exit {code}]")
    return code


def main():
    remote_dir = sys.argv[1] if len(sys.argv) > 1 else "/var/www/attendance/backend"
    steps = sys.argv[2:] or ["pull", "composer", "dump", "cache", "restart"]

    client = paramiko.SSHClient()
    client.set_missing_host_key_policy(paramiko.AutoAddPolicy())
    print(f"Connecting to {USER}@{HOST}...")
    client.connect(HOST, username=USER, password=PASSWORD, timeout=TIMEOUT)

    try:
        run(client, f"cd {remote_dir} && pwd && ls -la | head -20")

        for step in steps:
            if step == "pull":
                run(client, f"cd {remote_dir} && git pull --ff-only")
            elif step == "composer":
                run(client, f"cd {remote_dir} && composer install --no-dev --optimize-autoloader --no-interaction", timeout=600)
            elif step == "dump":
                run(client, f"cd {remote_dir} && php artisan migrate --force --no-interaction", timeout=600)
            elif step == "cache":
                run(client, f"cd {remote_dir} && php artisan config:cache && php artisan route:cache && php artisan view:cache", timeout=300)
            elif step == "clear":
                run(client, f"cd {remote_dir} && php artisan optimize:clear", timeout=300)
            elif step == "restart":
                run(client, "supervisorctl restart all || systemctl restart php-fpm || true")
            elif step == "status":
                run(client, f"cd {remote_dir} && php artisan migrate:status | tail -20")
            else:
                run(client, step)
    finally:
        client.close()
        print("\nDone.")


if __name__ == "__main__":
    main()
