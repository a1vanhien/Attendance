#!/usr/bin/env python3
"""Chay mot lenh shell tren VPS (doc input tu file args, tranh loi quote PowerShell)."""

import sys

import paramiko

HOST = "125.212.251.93"
USER = "root"
PASSWORD = "Yw2CmTp26Ca8"


def main():
    command = sys.argv[1]

    client = paramiko.SSHClient()
    client.set_missing_host_key_policy(paramiko.AutoAddPolicy())
    client.connect(HOST, username=USER, password=PASSWORD, timeout=30)

    try:
        _, stdout, stderr = client.exec_command(command, timeout=900)
        out = stdout.read().decode("utf-8", "replace")
        err = stderr.read().decode("utf-8", "replace")
        code = stdout.channel.recv_exit_status()

        print(out.rstrip())
        if err:
            print("[stderr] " + err.rstrip())
        print(f"[exit {code}]")
    finally:
        client.close()


if __name__ == "__main__":
    main()
