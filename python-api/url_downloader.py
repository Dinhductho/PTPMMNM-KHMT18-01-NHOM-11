"""Mô-đun kiểm định liên kết YouTube / TikTok và tải video an toàn vào web-php/uploads/."""

from __future__ import annotations

import re
import secrets
from pathlib import Path
from typing import Any
from urllib.parse import urlparse

try:
    import yt_dlp
except ImportError:
    yt_dlp = None  # type: ignore[assignment]

try:
    from multilingual_noise import find_ffmpeg_exe
except ImportError:
    find_ffmpeg_exe = None  # type: ignore[assignment]

YOUTUBE_HOSTS = {
    "youtube.com",
    "www.youtube.com",
    "m.youtube.com",
    "music.youtube.com",
    "youtu.be",
    "www.youtu.be",
}
TIKTOK_HOSTS = {
    "tiktok.com",
    "www.tiktok.com",
    "m.tiktok.com",
    "vm.tiktok.com",
    "vt.tiktok.com",
}
ALLOWED_VIDEO_EXTENSIONS = ("mp4", "mkv", "avi", "mov", "webm")
MAX_DOWNLOAD_BYTES = 200 * 1024 * 1024
SAFE_VIDEO_ID_RE = re.compile(r"^[a-zA-Z0-9_]{4,64}$")


def validate_video_url(raw_url: str) -> tuple[str, str]:
    """Kiểm định chặt liên kết chỉ thuộc YouTube hoặc TikTok (chống SSRF)."""
    cleaned = (raw_url or "").strip()
    if not cleaned:
        raise ValueError("Vui lòng nhập liên kết video YouTube hoặc TikTok.")

    parsed = urlparse(cleaned)
    if parsed.scheme.lower() not in ("http", "https"):
        raise ValueError("Liên kết phải bắt đầu bằng http:// hoặc https://.")
    if parsed.username or parsed.password:
        raise ValueError("Liên kết không hợp lệ.")

    host = (parsed.hostname or "").lower()
    if host in YOUTUBE_HOSTS:
        platform = "youtube"
    elif host in TIKTOK_HOSTS:
        platform = "tiktok"
    else:
        raise ValueError(
            "Chỉ hỗ trợ liên kết từ YouTube (youtube.com, youtu.be) hoặc TikTok (tiktok.com, vm.tiktok.com)."
        )

    if not parsed.path or parsed.path == "/":
        if not parsed.query:
            raise ValueError("Liên kết chưa trỏ tới video cụ thể.")

    return cleaned, platform


def format_duration(seconds: int | float | None) -> str:
    """Định dạng thời lượng video sang MM:SS hoặc HH:MM:SS."""
    if seconds is None:
        return "--:--"
    total = max(0, int(round(float(seconds))))
    h, rem = divmod(total, 3600)
    m, s = divmod(rem, 60)
    if h > 0:
        return f"{h:02d}:{m:02d}:{s:02d}"
    return f"{m:02d}:{s:02d}"


def _require_yt_dlp() -> Any:
    if yt_dlp is None:
        raise RuntimeError(
            "Chưa cài đặt thư viện yt-dlp. Hãy chạy: pip install -r python-api/requirements.txt"
        )
    return yt_dlp


def inspect_video_url(raw_url: str) -> dict[str, Any]:
    """Truy xuất nhanh tiêu đề, thời lượng, tác giả và ảnh thu nhỏ của video YouTube/TikTok."""
    cleaned_url, platform = validate_video_url(raw_url)
    ydl_mod = _require_yt_dlp()

    ydl_opts = {
        "quiet": True,
        "no_warnings": True,
        "noplaylist": True,
        "skip_download": True,
        "socket_timeout": 20,
    }
    with ydl_mod.YoutubeDL(ydl_opts) as ydl:
        info = ydl.extract_info(cleaned_url, download=False)
        if not isinstance(info, dict):
            raise RuntimeError("Không thể đọc thông tin từ liên kết video này.")

    return {
        "status": "success",
        "platform": platform,
        "title": str(info.get("title") or "Video không tiêu đề"),
        "duration": info.get("duration"),
        "duration_text": format_duration(info.get("duration")),
        "uploader": str(info.get("uploader") or info.get("channel") or ""),
        "thumbnail": str(info.get("thumbnail") or ""),
        "webpage_url": str(info.get("webpage_url") or cleaned_url),
    }


def download_video_from_url(
    raw_url: str, uploads_dir: Path, video_id: str | None = None
) -> tuple[Path, dict[str, Any]]:
    """Tải video YouTube/TikTok an toàn vào web-php/uploads/ với giới hạn <= 200MB."""
    cleaned_url, platform = validate_video_url(raw_url)
    chosen_id = (video_id or f"vid_{secrets.token_hex(8)}").strip()
    if not SAFE_VIDEO_ID_RE.match(chosen_id):
        raise ValueError("Mã định danh video không hợp lệ.")

    uploads_root = uploads_dir.resolve()
    uploads_root.mkdir(parents=True, exist_ok=True)
    ydl_mod = _require_yt_dlp()

    ydl_opts: dict[str, Any] = {
        "quiet": True,
        "no_warnings": True,
        "noplaylist": True,
        "max_filesize": MAX_DOWNLOAD_BYTES,
        "format": "bv*[ext=mp4]+ba[ext=m4a]/b[ext=mp4]/b",
        "merge_output_format": "mp4",
        "outtmpl": str(uploads_root / f"{chosen_id}.%(ext)s"),
        "socket_timeout": 30,
    }
    if find_ffmpeg_exe is not None:
        ffmpeg_bin = find_ffmpeg_exe()
        if ffmpeg_bin:
            ydl_opts["ffmpeg_location"] = str(Path(ffmpeg_bin).parent)

    with ydl_mod.YoutubeDL(ydl_opts) as ydl:
        info = ydl.extract_info(cleaned_url, download=True)

    candidate: Path | None = None
    for ext in ALLOWED_VIDEO_EXTENSIONS:
        probe = (uploads_root / f"{chosen_id}.{ext}").resolve()
        if probe.is_file() and probe.is_relative_to(uploads_root):
            candidate = probe
            break

    if candidate is None:
        raise RuntimeError("Tải video hoàn tất nhưng không tìm thấy tệp định dạng hợp lệ.")

    if candidate.stat().st_size > MAX_DOWNLOAD_BYTES:
        candidate.unlink(missing_ok=True)
        raise ValueError("Video từ liên kết vượt quá giới hạn dung lượng 200 MB.")

    meta = info if isinstance(info, dict) else {}
    return candidate, {
        "platform": platform,
        "title": str(meta.get("title") or chosen_id),
        "duration_text": format_duration(meta.get("duration")),
        "video_id": chosen_id,
        "ext": candidate.suffix.lstrip(".").lower(),
    }
