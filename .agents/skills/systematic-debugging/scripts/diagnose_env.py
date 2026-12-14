"""Cong cu chan doan moi truong tu dong cho Subtitle App (FastAPI + PHP + FFmpeg)."""

from __future__ import annotations

import importlib.util
import os
import shutil
import socket
import sys
from pathlib import Path


def resolve_project_root() -> Path:
    return Path(__file__).resolve().parents[4]


def check_port(port: int) -> bool:
    with socket.socket(socket.AF_INET, socket.SOCK_STREAM) as sock:
        return sock.connect_ex(("127.0.0.1", port)) == 0


def find_php_binary() -> str | None:
    php = shutil.which("php")
    if php:
        return php
    candidates: list[Path] = []
    local_app_data = os.environ.get("LOCALAPPDATA")
    if local_app_data:
        pkg_dir = Path(local_app_data) / "Microsoft" / "WinGet" / "Packages"
        if pkg_dir.is_dir():
            candidates.extend(pkg_dir.glob("PHP.PHP*/*/php.exe"))
            candidates.extend(pkg_dir.glob("PHP.PHP*/php.exe"))
    candidates.append(Path("C:/xampp/php/php.exe"))
    laragon_dir = Path("C:/laragon/bin/php")
    if laragon_dir.is_dir():
        candidates.extend(laragon_dir.glob("php-*/php.exe"))
    for candidate in candidates:
        if candidate.is_file():
            return str(candidate)
    return None


def find_ffmpeg_binary() -> str | None:
    ffmpeg = shutil.which("ffmpeg")
    if ffmpeg:
        return ffmpeg
    local_app_data = os.environ.get("LOCALAPPDATA")
    if local_app_data:
        pkg_dir = Path(local_app_data) / "Microsoft" / "WinGet" / "Packages"
        if pkg_dir.is_dir():
            matches = list(pkg_dir.glob("Gyan.FFmpeg*/ffmpeg-*/bin/ffmpeg.exe"))
            if matches:
                return str(matches[0])
    return None


def main() -> int:
    if hasattr(sys.stdout, "reconfigure"):
        sys.stdout.reconfigure(encoding="utf-8", errors="replace")

    root = resolve_project_root()
    api_root = root / "python-api"
    web_root = root / "web-php"
    venv_python = api_root / ".venv" / "Scripts" / "python.exe"

    print("=== CHAN DOAN MOI TRUONG SUBTITLE APP ===")
    print(f"Project Root : {root}")
    print(f"Active Python: {sys.executable} (v{sys.version.split()[0]})")
    print(f"Venv Python  : {'[CO] ' + str(venv_python) if venv_python.is_file() else '[CHUA TAO] ' + str(venv_python)}")

    print("\n--- 1. Kiem tra thu vien Python (trong interpreter hien tai) ---")
    required_modules = [
        ("fastapi", "fastapi"),
        ("uvicorn", "uvicorn"),
        ("faster-whisper", "faster_whisper"),
        ("av", "av"),
        ("deep-translator", "deep_translator"),
        ("pydantic", "pydantic"),
    ]
    for pkg_name, mod_name in required_modules:
        installed = importlib.util.find_spec(mod_name) is not None
        status = "[OK]" if installed else "[MISSING]"
        print(f"  {status:9} {pkg_name}")

    print("\n--- 2. Kiem tra PHP & FFmpeg ---")
    php_bin = find_php_binary()
    ffmpeg_bin = find_ffmpeg_binary()
    print(f"  PHP 8+ : {'[OK] ' + php_bin if php_bin else '[MISSING] Khong tim thay php.exe'}")
    print(f"  FFmpeg : {'[OK] ' + ffmpeg_bin if ffmpeg_bin else '[MISSING] Khong tim thay ffmpeg.exe'}")

    print("\n--- 3. Kiem tra trang thai Cong mang (127.0.0.1) ---")
    for port, service in ((8000, "Python FastAPI"), (8080, "PHP Built-in Web")):
        in_use = check_port(port)
        state = "DANG MO (co tien trinh dang lang nghe)" if in_use else "TRONG (san sang khoi dong)"
        print(f"  Port {port} ({service}): {state}")

    print("\n--- 4. Kiem tra thu muc uploads ---")
    uploads_dir = web_root / "uploads"
    if uploads_dir.is_dir():
        writable = os.access(uploads_dir, os.W_OK)
        files_count = len(list(uploads_dir.iterdir()))
        print(f"  web-php/uploads: [TON TAI] Writable={writable}, So file={files_count}")
    else:
        parent_writable = os.access(web_root, os.W_OK)
        print(f"  web-php/uploads: [CHUA TAO] (se duoc process.php tao tu dong, web-php Writable={parent_writable})")

    return 0


if __name__ == "__main__":
    raise SystemExit(main())
