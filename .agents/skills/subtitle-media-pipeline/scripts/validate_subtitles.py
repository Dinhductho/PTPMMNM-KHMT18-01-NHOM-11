"""Cong cu kiem dinh dinh dang, thu tu timestamp va ma hoa UTF-8 khong BOM cho file .srt / .vtt."""

from __future__ import annotations

import re
import sys
from pathlib import Path

SRT_TIME_RE = re.compile(
    r"^(\d{2}):(\d{2}):(\d{2}),(\d{3})\s*-->\s*(\d{2}):(\d{2}):(\d{2}),(\d{3})$"
)
VTT_TIME_RE = re.compile(
    r"^(\d{2}):(\d{2}):(\d{2})\.(\d{3})\s*-->\s*(\d{2}):(\d{2}):(\d{2})\.(\d{3})(?:\s+.*)?$"
)


def to_millis(h: str, m: str, s: str, ms: str) -> int:
    return ((int(h) * 3600) + (int(m) * 60) + int(s)) * 1000 + int(ms)


def _read_utf8_no_bom(path: Path) -> tuple[str | None, list[str]]:
    errors: list[str] = []
    try:
        raw = path.read_bytes()
        if raw.startswith(b"\xef\xbb\xbf"):
            errors.append("File chua UTF-8 BOM (bat buoc luu UTF-8 khong BOM cho FFmpeg va WebVTT).")
            raw = raw[3:]
        content = raw.decode("utf-8")
        return content, errors
    except UnicodeDecodeError as exc:
        return None, [f"Loi ma hoa UTF-8: {exc}"]


def validate_srt(path: Path) -> list[str]:
    content, errors = _read_utf8_no_bom(path)
    if content is None:
        return errors

    stripped = content.strip()
    if not stripped:
        return errors

    blocks = re.split(r"\r?\n\r?\n+", stripped)
    prev_start = -1
    for expected_idx, block in enumerate(blocks, start=1):
        lines = re.split(r"\r?\n", block.strip())
        if len(lines) < 3:
            errors.append(f"Block #{expected_idx}: Thieu dong (can >= 3 dong: index, timestamp, text).")
            continue

        idx_str = lines[0].strip()
        if not idx_str.isdigit() or int(idx_str) != expected_idx:
            errors.append(f"Block #{expected_idx}: Chi so thu tu '{idx_str}' khong lien tuc (ky vong {expected_idx}).")

        match = SRT_TIME_RE.match(lines[1].strip())
        if not match:
            errors.append(f"Block #{expected_idx}: Sai dinh dang thoi gian SRT '{lines[1].strip()}'.")
            continue

        start_ms = to_millis(*match.groups()[:4])
        end_ms = to_millis(*match.groups()[4:])
        if start_ms >= end_ms:
            errors.append(f"Block #{expected_idx}: Thoi gian bat dau >= ket thuc ({lines[1].strip()}).")
        if start_ms < prev_start:
            errors.append(f"Block #{expected_idx}: Timestamp khong tang dan so voi block truoc.")
        if not any(line.strip() for line in lines[2:]):
            errors.append(f"Block #{expected_idx}: Noi dung van ban phu de bi rong.")
        prev_start = start_ms

    return errors


def validate_vtt(path: Path) -> list[str]:
    content, errors = _read_utf8_no_bom(path)
    if content is None:
        return errors

    lines_all = re.split(r"\r?\n", content.strip())
    if not lines_all or not lines_all[0].startswith("WEBVTT"):
        errors.append("Thieu dong tieu de bat buoc 'WEBVTT' o dau file.")
        return errors

    body = re.sub(r"^WEBVTT[^\r\n]*\r?\n*", "", content.strip()).strip()
    if not body:
        return errors

    blocks = re.split(r"\r?\n\r?\n+", body)
    prev_start = -1
    for cue_idx, block in enumerate(blocks, start=1):
        lines = re.split(r"\r?\n", block.strip())
        time_line = lines[0].strip()
        text_lines = lines[1:]
        if "-->" not in time_line and len(lines) >= 2:
            time_line = lines[1].strip()
            text_lines = lines[2:]

        match = VTT_TIME_RE.match(time_line)
        if not match:
            errors.append(f"Cue #{cue_idx}: Sai dinh dang thoi gian WebVTT '{time_line}' (phai dung dau cham '.').")
        else:
            start_ms = to_millis(*match.groups()[:4])
            end_ms = to_millis(*match.groups()[4:])
            if start_ms >= end_ms:
                errors.append(f"Cue #{cue_idx}: Thoi gian bat dau >= ket thuc ({time_line}).")
            if start_ms < prev_start:
                errors.append(f"Cue #{cue_idx}: Timestamp khong tang dan so voi cue truoc.")
            prev_start = start_ms

        if not any(line.strip() for line in text_lines):
            errors.append(f"Cue #{cue_idx}: Noi dung van ban phu de bi rong.")

    return errors


def collect_targets(target: Path) -> list[Path]:
    if target.is_file():
        return [target]
    if target.is_dir():
        return sorted([*target.glob("*.srt"), *target.glob("*.vtt")])
    return []


def main() -> int:
    if hasattr(sys.stdout, "reconfigure"):
        sys.stdout.reconfigure(encoding="utf-8", errors="replace")

    if len(sys.argv) < 2:
        print("Cach dung: python validate_subtitles.py <file.srt|file.vtt|thu_muc_uploads>")
        return 1

    target = Path(sys.argv[1]).resolve()
    files = collect_targets(target)
    if not files:
        print(f"[INFO] Khong tim thay file .srt hoac .vtt nao tai: {target}")
        return 0

    has_error = False
    for file_path in files:
        ext = file_path.suffix.lower()
        if ext == ".srt":
            errs = validate_srt(file_path)
        elif ext == ".vtt":
            errs = validate_vtt(file_path)
        else:
            continue

        if errs:
            has_error = True
            print(f"[FAIL] {file_path.name}:")
            for err in errs:
                print(f"   - {err}")
        else:
            print(f"[PASS] {file_path.name}: Hop le (UTF-8 khong BOM).")

    return 1 if has_error else 0


if __name__ == "__main__":
    raise SystemExit(main())
