"""Mô-đun kiểm định liên kết YouTube / TikTok và tải video an toàn vào web-php/uploads/."""

from __future__ import annotations

import json
import os
import re
import secrets
import urllib.parse
import urllib.request
from pathlib import Path
from typing import Any
from urllib.parse import urlparse

try:
    import yt_dlp
except ImportError:
    from types import SimpleNamespace

    yt_dlp = SimpleNamespace(YoutubeDL=None)  # type: ignore[assignment]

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
ALLOWED_VIDEO_EXTENSIONS = ("mp4", "mkv", "avi", "mov", "webm", "m4a", "mp3", "wav", "ogg")
MAX_DOWNLOAD_BYTES = 200 * 1024 * 1024
SAFE_VIDEO_ID_RE = re.compile(r"^[a-zA-Z0-9_]{4,64}$")

_PRIMARY_YTDLP_FORMAT = (
    "bv*[ext=mp4][height<=720][filesize<180M]+ba[ext=m4a]/"
    "b[ext=mp4][height<=720][filesize<180M]/"
    "bv*[height<=720][filesize<180M]+ba/"
    "bv*[ext=mp4][height<=480]+ba[ext=m4a]/"
    "b[ext=mp4][height<=480]/b[height<=720]/b[ext=mp4]/"
    "bv*[height<=360]+ba/ba[ext=m4a]/b"
)
_COMPACT_FALLBACK_FORMAT = "b[height<=480][filesize<195M]/bv*[height<=360]+ba/ba[ext=m4a]/b[filesize<195M]"


def _find_downloaded_media(uploads_root: Path, chosen_id: str) -> Path | None:
    has_incomplete_part = any(
        item.name.lower().endswith((".part", ".ytdl"))
        for item in uploads_root.glob(f"{chosen_id}.*")
    )
    for ext in ALLOWED_VIDEO_EXTENSIONS:
        probe = (uploads_root / f"{chosen_id}.{ext}").resolve()
        if probe.is_file() and probe.is_relative_to(uploads_root) and probe.stat().st_size > 0:
            return probe
    # Nếu vẫn còn tệp .part/.ytdl (ví dụ stream 4K bị cắt giữa chừng) -> xem như tải/ghép chưa hoàn chỉnh!
    if has_incomplete_part:
        return None
    # Nếu yt-dlp giữ lại tên dạng <id>.f<format>.<ext> khi đã tải xong toàn vẹn không còn .part
    for item in sorted(uploads_root.glob(f"{chosen_id}.*")):
        ext_l = item.suffix.lstrip(".").lower()
        if ext_l in ALLOWED_VIDEO_EXTENSIONS and item.is_file() and item.stat().st_size > 0:
            target = (uploads_root / f"{chosen_id}.{ext_l}").resolve()
            if not target.exists():
                item.replace(target)
                return target
            return item.resolve()
    return None


def _cleanup_leftover_fragments(
    uploads_root: Path, chosen_id: str, keep_path: Path | None = None
) -> None:
    resolved_keep = keep_path.resolve() if keep_path is not None else None
    for item in uploads_root.glob(f"{chosen_id}.*"):
        try:
            if resolved_keep is not None and item.resolve() == resolved_keep:
                continue
            item.unlink(missing_ok=True)
        except Exception:
            pass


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
    if yt_dlp is None or getattr(yt_dlp, "YoutubeDL", None) is None:
        raise RuntimeError(
            "Chưa cài đặt thư viện yt-dlp. Hãy chạy: pip install -r python-api/requirements.txt"
        )
    return yt_dlp


_BOT_GATE_ERROR_MSG = (
    "YouTube đang yêu cầu xác minh người dùng (chống bot) với địa chỉ IP máy chủ đám mây. "
    "Vui lòng tải tệp video/âm thanh (.MP4/.M4A) về máy rồi tải lên trực tiếp, "
    "hoặc sử dụng ứng dụng chạy cục bộ trên máy của bạn."
)


def _is_bot_gate_error(err: Exception | str) -> bool:
    msg = str(err or "").lower()
    return any(
        marker in msg
        for marker in (
            "confirm you're not a bot",
            "confirm you’re not a bot",
            "sign in to confirm",
            "cookies-from-browser",
            "use --cookies",
        )
    )


def _apply_optional_cookiefile(ydl_opts: dict[str, Any]) -> None:
    cookie_path = os.environ.get("YTDLP_COOKIEFILE", "").strip()
    if cookie_path and Path(cookie_path).is_file():
        ydl_opts["cookiefile"] = cookie_path


def _inspect_via_official_oembed(cleaned_url: str, platform: str) -> dict[str, Any] | None:
    """Fallback sang API oEmbed chính thức của YouTube/TikTok khi IP đám mây bị yt-dlp yêu cầu xác minh."""
    endpoint = (
        "https://www.youtube.com/oembed"
        if platform == "youtube"
        else "https://www.tiktok.com/oembed"
    )
    oembed_url = f"{endpoint}?{urllib.parse.urlencode({'url': cleaned_url, 'format': 'json'})}"
    try:
        req = urllib.request.Request(
            oembed_url,
            headers={"User-Agent": "Mozilla/5.0", "Accept": "application/json"},
        )
        with urllib.request.urlopen(req, timeout=10) as resp:
            data = json.loads(resp.read().decode("utf-8", errors="replace"))
        if not isinstance(data, dict) or not data.get("title"):
            return None
        return {
            "status": "success",
            "platform": platform,
            "title": str(data.get("title") or "Video không tiêu đề"),
            "duration": None,
            "duration_text": "--:--",
            "uploader": str(data.get("author_name") or ""),
            "thumbnail": str(data.get("thumbnail_url") or ""),
            "webpage_url": cleaned_url,
            "oembed_fallback": True,
        }
    except Exception:
        return None


def inspect_video_url(raw_url: str) -> dict[str, Any]:
    """Truy xuất nhanh tiêu đề, thời lượng, tác giả và ảnh thu nhỏ của video YouTube/TikTok."""
    cleaned_url, platform = validate_video_url(raw_url)
    ydl_mod = _require_yt_dlp()

    ydl_opts: dict[str, Any] = {
        "quiet": True,
        "no_warnings": True,
        "noplaylist": True,
        "skip_download": True,
        "socket_timeout": 20,
    }
    _apply_optional_cookiefile(ydl_opts)
    try:
        with ydl_mod.YoutubeDL(ydl_opts) as ydl:
            info = ydl.extract_info(cleaned_url, download=False)
            if not isinstance(info, dict):
                raise RuntimeError("Không thể đọc thông tin từ liên kết video này.")
    except Exception as err:
        oembed = _inspect_via_official_oembed(cleaned_url, platform)
        if oembed is not None:
            return oembed
        if _is_bot_gate_error(err):
            raise RuntimeError(_BOT_GATE_ERROR_MSG) from err
        raise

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

    ffmpeg_loc = (
        str(Path(find_ffmpeg_exe()).parent)
        if find_ffmpeg_exe is not None and find_ffmpeg_exe()
        else None
    )
    info: Any = None
    candidate: Path | None = None

    for fmt in (_PRIMARY_YTDLP_FORMAT, _COMPACT_FALLBACK_FORMAT):
        ydl_opts: dict[str, Any] = {
            "quiet": True,
            "no_warnings": True,
            "noplaylist": True,
            "max_filesize": MAX_DOWNLOAD_BYTES,
            "format": fmt,
            "merge_output_format": "mp4",
            "outtmpl": str(uploads_root / f"{chosen_id}.%(ext)s"),
            "socket_timeout": 30,
        }
        if ffmpeg_loc:
            ydl_opts["ffmpeg_location"] = ffmpeg_loc
        _apply_optional_cookiefile(ydl_opts)

        try:
            with ydl_mod.YoutubeDL(ydl_opts) as ydl:
                info = ydl.extract_info(cleaned_url, download=True)
        except Exception as err:
            _cleanup_leftover_fragments(uploads_root, chosen_id)
            if _is_bot_gate_error(err):
                raise RuntimeError(_BOT_GATE_ERROR_MSG) from err
            if fmt == _COMPACT_FALLBACK_FORMAT:
                raise
            continue

        candidate = _find_downloaded_media(uploads_root, chosen_id)
        if candidate is not None:
            break
        # Xóa mảnh .part bị kẹt max_filesize (vd stream 4K >200MB) trước khi thử bản 480p/m4a
        _cleanup_leftover_fragments(uploads_root, chosen_id)

    _cleanup_leftover_fragments(uploads_root, chosen_id, keep_path=candidate)

    if candidate is None:
        raise RuntimeError("Video vượt quá giới hạn 200 MB hoặc nguồn không hỗ trợ tải xuống định dạng hợp lệ.")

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
