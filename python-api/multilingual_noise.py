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
VIETNAMESE_UNIQUE_RE = re.compile(
    r"[ăâđơưẽĩũỹỳỷỵ"
    r"ạặậẹệịọộợụự"
    r"ảẳẩẻểỉỏổởủử"
    r"ắằẳẵặấầẩẫậếềểễệốồổỗộớờởỡợứừửữự]",
    re.IGNORECASE,
)
VIETNAMESE_COMMON_WORDS = {
    "xin", "chào", "của", "và", "các", "bạn", "nhóm", "chúng", "tôi", "trong",
    "video", "này", "phụ", "đề", "tiếng", "việt", "không", "được", "với", "một",
    "những", "người", "cho", "khi", "nếu", "thì", "mà", "đã", "đang", "sẽ",
    "anh", "em", "yêu", "thương", "nhớ", "mãi", "bên", "nhau", "đời", "tình",
    "lòng", "tim", "buồn", "vui", "đêm", "ngày", "mưa", "nắng", "gió", "mây",
    "xuân", "tết", "hoa", "lá", "mẹ", "cha", "ba", "con", "nhà", "quê",
    "hương", "về", "đi", "lại", "nào", "đâu", "sao", "vì", "còn", "cũng",
    "chỉ", "như", "là", "có", "chẳng", "đừng", "hãy", "ơi", "nhé", "nha",
    "rồi", "xong", "mất", "quá", "lắm", "thôi", "bao", "giờ", "hôm", "nay",
    "mai", "sau", "trước", "cùng", "mình", "ta", "ai", "gì", "thế", "vậy",
    "phải", "muốn", "biết", "thấy", "nghe", "nói", "cười", "khóc", "mơ",
    "hạnh", "phúc", "bình", "yên", "xa", "gần", "trời", "đất", "biển", "sông",
    "năm", "tháng", "tuổi", "lời", "hát", "bài", "nhạc", "chiều", "sáng", "tối",
    "đầu", "cuối", "giữa", "nước", "rõ", "ngõ", "cõi", "bão", "dõi", "nỗi",
}
FRENCH_MARKERS_RE = re.compile(
    r"\b(bonjour|merci|bienvenue|notre|projet|avec|pour|très|français|tous|salut|voici|c'est|vous|nous|suis|elle|toujours|demain)\b|[çœæëï]",
    re.IGNORECASE,
)
GERMAN_MARKERS_RE = re.compile(
    r"\b(hallo|guten|morgen|danke|bitte|ich|und|der|das|ist|nicht|eine|wie|wir|mit|für|sie|warum|heute)\b|[ßäö]",
    re.IGNORECASE,
)
SPANISH_MARKERS_RE = re.compile(
    r"\b(hola|gracias|buenos|días|como|está|estas|para|qué|una|los|las|muy|bien|pero|todo|quiero|siempre|corazón)\b|[¿¡ñ]",
    re.IGNORECASE,
)
PORTUGUESE_MARKERS_RE = re.compile(
    r"\b(olá|obrigado|obrigada|não|você|muito|tudo|bem|para|uma|coração|então|paixão|são|mãe)\b",
    re.IGNORECASE,
)
ITALIAN_MARKERS_RE = re.compile(
    r"\b(ciao|grazie|buongiorno|buonasera|sono|come|molto|bene|questo|questa|sempre|amore)\b",
    re.IGNORECASE,
)
INDONESIAN_MARKERS_RE = re.compile(
    r"\b(selamat|terima|kasih|apa|kabar|saya|kamu|tidak|bisa|yang|dan|ini|itu|untuk|dengan)\b",
    re.IGNORECASE,
)
VOCALIZATION_ONLY_RE = re.compile(
    r"^(?:oh+|ooh+|ah+|aah+|eh+|uh+|um+|hmm+|mm+|la+|na+|da+|ha+|bo+|bor+|yeah+|yea+|hey+|yo+|woah+)(?:[\s,!.-]+(?:oh+|ooh+|ah+|aah+|eh+|uh+|um+|hmm+|mm+|la+|na+|da+|ha+|bo+|bor+|yeah+|yea+|hey+|yo+|woah+))*[\s.!?,]*$",
    re.IGNORECASE,
)

# Nhận diện trực tiếp Unicode Script phi Latin để không bao giờ bỏ sót Tiếng Nhật, Hàn, Trung, Thái, Nga, Ả Rập, Hindi...
JA_KANA_RE = re.compile(r"[\u3040-\u309f\u30a0-\u30ff\uff65-\uff9f]")
KO_HANGUL_RE = re.compile(r"[\uac00-\ud7af\u1100-\u11ff\u3130-\u318f]")
CJK_HAN_RE = re.compile(r"[\u4e00-\u9fff\u3400-\u4dbf]")
THAI_RE = re.compile(r"[\u0e00-\u0e7f]")
CYRILLIC_RE = re.compile(r"[\u0400-\u04ff]")
ARABIC_RE = re.compile(r"[\u0600-\u06ff]")
DEVANAGARI_RE = re.compile(r"[\u0900-\u097f]")
GREEK_RE = re.compile(r"[\u0370-\u03ff]")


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
        "-sn",
        "-dn",
    ]
    if denoise:
        # Ở fast_mode: dùng bộ lọc thông dải 1 lượt siêu nhẹ (bỏ dynaudnorm đệm 31 khung hình gây chậm trên video >= 1 phút)
        filter_chain = (
            "highpass=f=110,lowpass=f=7500"
            if fast_mode
            else "highpass=f=140,lowpass=f=7200,equalizer=f=2400:t=q:w=1.2:g=4,afftdn=nf=-20,dynaudnorm=p=0.92"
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
        "highpass=f=170,lowpass=f=6800,equalizer=f=2200:t=q:w=1.2:g=5,equalizer=f=3600:t=q:w=1.3:g=4,dynaudnorm=p=0.92",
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
    """Nhận diện chính xác ngôn ngữ từng câu trên 16+ ngôn ngữ Á-Âu để không bỏ sót bất kỳ chữ nào."""
    cleaned = text.strip()
    if not cleaned:
        return default_lang

    # 1. Script đặc trưng Á-Âu (ưu tiên cao nhất, bất kể default_lang là vi hay auto)
    if JA_KANA_RE.search(cleaned):
        return "ja"
    if KO_HANGUL_RE.search(cleaned):
        return "ko"
    if CJK_HAN_RE.search(cleaned):
        return "zh-CN"
    if THAI_RE.search(cleaned):
        return "th"
    if CYRILLIC_RE.search(cleaned):
        return "ru"
    if ARABIC_RE.search(cleaned):
        return "ar"
    if DEVANAGARI_RE.search(cleaned):
        return "hi"
    if GREEK_RE.search(cleaned):
        return "el"

    words_lower = set(re.findall(r"\w+", cleaned.lower()))
    vi_word_hits = len(words_lower & VIETNAMESE_COMMON_WORDS)

    if VOCALIZATION_ONLY_RE.fullmatch(cleaned):
        return default_lang if default_lang in ("vi", "en", "ja", "ko", "zh-CN", "fr", "es", "de") else "en"

    # 2. Tiếng Việt có dấu riêng biệt (ă, â, đ, ơ, ư, thanh điệu nặng/hỏi/ngã/sắc/huyền...)
    if VIETNAMESE_UNIQUE_RE.search(cleaned):
        return "vi"

    if VIETNAMESE_DIACRITIC_RE.search(cleaned):
        if vi_word_hits >= 1:
            return "vi"
        if PORTUGUESE_MARKERS_RE.search(cleaned):
            return "pt"
        if FRENCH_MARKERS_RE.search(cleaned):
            return "fr"
        if SPANISH_MARKERS_RE.search(cleaned):
            return "es"
        if GERMAN_MARKERS_RE.search(cleaned):
            return "de"
        return "vi"

    if vi_word_hits >= 2:
        return "vi"
    all_words = re.findall(r"[^\W\d_]+", cleaned.lower(), flags=re.UNICODE)
    if all_words and len(all_words) <= 2 and vi_word_hits >= 1 and not (words_lower & {"video"}):
        return "vi"

    # 3. Các ngôn ngữ Latin phổ biến khác (chỉ bắt khi từ khóa rõ nét, không nhầm từ đơn tiếng Việt)
    if PORTUGUESE_MARKERS_RE.search(cleaned):
        return "pt"
    if FRENCH_MARKERS_RE.search(cleaned):
        return "fr"
    if GERMAN_MARKERS_RE.search(cleaned):
        return "de"
    if SPANISH_MARKERS_RE.search(cleaned):
        return "es"
    if ITALIAN_MARKERS_RE.search(cleaned):
        return "it"
    if INDONESIAN_MARKERS_RE.search(cleaned):
        return "id"

    # 4. Câu có ký tự Latin ASCII -> tuyệt đối không trả về 'vi' khi đã loại trừ dấu & từ vựng Việt
    if re.search(r"[a-zA-Z]", cleaned):
        return "en" if default_lang in ("vi", "auto", "") else default_lang

    return "auto" if default_lang == "vi" else (default_lang or "auto")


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
