"""Mo-dun xu ly am thanh tap va da ngon ngu pha tron (Anh - Viet - Phap...) - Dinh Duc Tho (Nhiem vu 5)."""

from __future__ import annotations

import re
import shutil
import subprocess
import tempfile
from pathlib import Path

VIETNAMESE_DIACRITIC_RE = re.compile(
    r"[àáạảãâầấậẩẫăằắặẳẵèéẹẻẽêềếệểễìíịỉĩòóọỏõôồốộổỗơờớợởỡùúụủũưừứựửữỳýỵỷỹđ]",
    re.IGNORECASE,
)
VIETNAMESE_COMMON_WORDS = {
    "xin", "chào", "của", "và", "các", "bạn", "nhóm", "chúng", "tôi", "trong",
    "video", "này", "phụ", "đề", "tiếng", "việt", "không", "được", "với", "một",
}
FRENCH_MARKERS_RE = re.compile(
    r"\b(bonjour|merci|bienvenue|dans|notre|projet|avec|pour|très| français|tous|salut|voici|c'est|les|des|est)\b|[çœæëïü]",
    re.IGNORECASE,
)


def find_ffmpeg_exe() -> str | None:
    ffmpeg = shutil.which("ffmpeg")
    if ffmpeg:
        return ffmpeg
    import os

    local_app_data = os.environ.get("LOCALAPPDATA")
    if local_app_data:
        pkg_dir = Path(local_app_data) / "Microsoft" / "WinGet" / "Packages"
        if pkg_dir.is_dir():
            matches = list(pkg_dir.glob("Gyan.FFmpeg*/ffmpeg-*/bin/ffmpeg.exe"))
            if matches:
                return str(matches[0])
    return None


def extract_fast_audio_wav(video_path: Path, denoise: bool = False, fast_mode: bool = True) -> Path | None:
    """Trich xuat am thanh 16kHz mono PCM (.wav) sieu nhanh bang FFmpeg da luong de giam tai cho Whisper."""
    ffmpeg_bin = find_ffmpeg_exe()
    if not ffmpeg_bin or not video_path.is_file():
        return None

    tmp_wav = Path(tempfile.gettempdir()) / f"clean_{video_path.stem}.wav"
    cmd = [
        ffmpeg_bin,
        "-y",
        "-threads",
        "0",
        "-i",
        str(video_path),
        "-vn",
    ]
    if denoise:
        filter_chain = (
            "highpass=f=85,lowpass=f=7800"
            if fast_mode
            else "highpass=f=85,lowpass=f=7800,afftdn=nf=-20,dynaudnorm=p=0.9"
        )
        cmd.extend(["-af", filter_chain])
    cmd.extend(["-ac", "1", "-ar", "16000", str(tmp_wav)])
    try:
        completed = subprocess.run(
            cmd, capture_output=True, timeout=120, check=False
        )
        if completed.returncode == 0 and tmp_wav.is_file() and tmp_wav.stat().st_size > 256:
            return tmp_wav
    except Exception:
        pass
    tmp_wav.unlink(missing_ok=True)
    return None


def denoise_mixed_audio(video_path: Path, fast_mode: bool = False) -> Path | None:
    """Loc tap am nen (tieng on, tieng re) bang bo loc tan so thoai + FFT denoise cua FFmpeg."""
    return extract_fast_audio_wav(video_path, denoise=True, fast_mode=fast_mode)


def extract_vocal_segment_wav(
    source_path: Path, start_sec: float, end_sec: float, seg_index: int = 0
) -> Path | None:
    """Trich xuat va tang cuong dai tan giong hat (120Hz-5500Hz) cho doan nhac de Whisper nghe ro loi hat."""
    ffmpeg_bin = find_ffmpeg_exe()
    if not ffmpeg_bin or not source_path.is_file() or end_sec <= start_sec:
        return None

    tmp_wav = Path(tempfile.gettempdir()) / f"vocal_{source_path.stem}_{seg_index}.wav"
    cmd = [
        ffmpeg_bin,
        "-y",
        "-threads",
        "0",
        "-ss",
        f"{max(0.0, start_sec):.3f}",
        "-to",
        f"{end_sec:.3f}",
        "-i",
        str(source_path),
        "-vn",
        "-af",
        "highpass=f=120,lowpass=f=5500,equalizer=f=1800:t=q:w=1.0:g=5,equalizer=f=3000:t=q:w=1.2:g=3,dynaudnorm=p=0.92",
        "-ac",
        "1",
        "-ar",
        "16000",
        str(tmp_wav),
    ]
    try:
        completed = subprocess.run(
            cmd, capture_output=True, timeout=60, check=False
        )
        if completed.returncode == 0 and tmp_wav.is_file() and tmp_wav.stat().st_size > 256:
            return tmp_wav
    except Exception:
        pass
    tmp_wav.unlink(missing_ok=True)
    return None


def detect_segment_language(text: str, default_lang: str = "auto") -> str:
    """Nhan dien ngon ngu tren tung cau phu de khi video pha tron Anh - Viet - Phap."""
    cleaned = text.strip()
    if not cleaned:
        return default_lang

    # Kiem tra dau tieng Viet hoac tu vung tieng Viet dac trung
    if VIETNAMESE_DIACRITIC_RE.search(cleaned):
        words = set(re.findall(r"\w+", cleaned.lower()))
        # Tranh nham voi dau tieng Phap (é, è, ê, à, ù, ô)
        if FRENCH_MARKERS_RE.search(cleaned) and not (words & VIETNAMESE_COMMON_WORDS):
            if not re.search(r"[ăâđơưạảấầẩẫậắằẳẵặẹẻẽếềểễệỉịọỏốồổỗộớờởỡợụủứừửữựỳỵỷỹ]", cleaned, re.IGNORECASE):
                return "fr"
        return "vi"

    words_lower = set(re.findall(r"\w+", cleaned.lower()))
    if len(words_lower & VIETNAMESE_COMMON_WORDS) >= 2:
        return "vi"

    if FRENCH_MARKERS_RE.search(cleaned):
        return "fr"

    # Mac dinh neu cau toan ky tu ASCII Latin khong dau -> tieng Anh (hoac ngon ngu phat hien chung)
    if re.search(r"[a-zA-Z]", cleaned):
        return "en" if default_lang in ("vi", "auto", "") else default_lang

    return default_lang


def needs_vietnamese_translation(text: str, seg_lang: str) -> bool:
    """Chi dich cac doan khong phai tieng Viet va khong phai nhan am thanh [Am nhac]/[Tieng dong vat]."""
    stripped = text.strip()
    if not stripped:
        return False
    if stripped.startswith("♪") and stripped.endswith("♪") and "[" in stripped:
        return False
    if stripped.startswith("[Tiếng ") or stripped.startswith("[Âm nhạc"):
        return False
    return seg_lang != "vi"
