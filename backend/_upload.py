#!/usr/bin/env python3
"""Upload mot file shell len VPS va chay no."""

import os
import sys

import paramiko

HOST = "125.212.251.93"
USER = "root"
PASSWORD = "Yw2CmTp26Ca8"


def main():
    local = sys.argv[1]
    remote = sys.argv[2] if len(sys.argv) > 2 else "/tmp/task.sh"
    run_it = len(sys.argv) > 3 and sys.argv[3] == "run"

    client = paramiko.SSHClient()
    client.set_missing_host_key_policy(paramiko.AutoAddPolicy())
    client.connect(HOST, username=USER, password=PASSWORD, timeout=30)

    try:
        sftp = client.open_sftp()
        sftp.put(local, remote)
        sftp.close()
        print(f"uploaded -> {remote}")

        if run_it:
            _, stdout, stderr = client.exec_command(f"bash {remote} 2>&1", timeout=1800)
            out = stdout.read().decode("utf-8", "replace")
            err = stderr.read().decode("utf-8", "replace")
            code = stdout.channel.recv_exit_status()
            print(out.rstrip())
            if err.strip():
                print("[stderr] " + err.rstrip())
            print(f"[exit {code}]")
    finally:
        client.close()


if __name__ == "__main__":
    main()
