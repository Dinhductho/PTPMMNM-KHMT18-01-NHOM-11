"""Tăng cường nhận diện giọng nói Tiếng Anh & Tiếng Việt, cắt đoạn theo khoảng lặng và chuẩn hóa bản dịch.

Học hỏi các kỹ thuật thực chiến từ Speech-To-Text:
1. Hỗ trợ tệp ghi âm điện thoại/máy tính (.m4a, .mp3, .wav, .ogg, .aac, .flac) bên cạnh video.
2. Phân đoạn theo khoảng lặng (silence-based chunking ~ -35dB / 0.9s + đệm 0.3s) và chia đoạn tối đa 40s
   bằng FFmpeg silencedetect (tương thích Python 3.12+ & Linux container, không phụ thuộc audioop).
3. Khóa ngữ cảnh ngôn ngữ nguồn (vi / en / mixed / auto) với initial_prompt song ngữ chuẩn dấu.
4. Dự phòng nhận diện Google Web Speech khi đoạn hội thoại tiếng Việt/Anh bị Whisper bỏ sót.
5. Chuẩn hóa ngữ pháp & từ vựng Anh-Việt, tránh lỗi dịch thô, bảo toàn câu Tiếng Việt đã chuẩn dấu.
"""

from __future__ import annotations

import json
import re
import shutil
import subprocess
import tempfile
import urllib.parse
import urllib.request
from dataclasses import dataclass
from pathlib import Path
from typing import Any, Callable, Sequence

AUDIO_ONLY_EXTENSIONS: frozenset[str] = frozenset(
    {"m4a", "mp3", "wav", "ogg", "aac", "flac"}
)
SUPPORTED_MEDIA_EXTENSIONS: frozenset[str] = frozenset(
    {"mp4", "mkv", "avi", "mov", "webm", *AUDIO_ONLY_EXTENSIONS}
)
VALID_SOURCE_LANGS: frozenset[str] = frozenset(
    {
        "auto", "en", "vi", "mixed",
        "ja", "ko", "zh-cn", "zh", "fr", "de", "es", "ru", "th", "pt", "it", "id", "ar", "hi",
    }
)
VALID_SPLIT_MODES: frozenset[str] = frozenset({"auto", "silence", "fixed", "vocal"})

_NON_LATIN_SCRIPT_RE = re.compile(
    r"[\u3040-\u309f\u30a0-\u30ff\uac00-\ud7af\u4e00-\u9fff\u0e00-\u0e7f\u0400-\u04ff\u0600-\u06ff\u0900-\u097f]"
)

_GOOGLE_SOURCE_CODE_MAP: dict[str, str] = {
    "auto": "auto",
    "mixed": "auto",
    "zh": "zh-CN",
    "zh-cn": "zh-CN",
    "zh-tw": "zh-TW",
    "jp": "ja",
    "kr": "ko",
}

_LANGUAGE_WHISPER_PROMPTS: dict[str, tuple[str | None, str]] = {
    "vi": ("vi", "Xin chào, hội thoại tiếng Việt chuẩn dấu."),
    "en": ("en", "Hello, natural English."),
    "mixed": (None, "Trao đổi song ngữ Việt và English."),
    "ja": ("ja", "こんにちは。自然な日本語。"),
    "ko": ("ko", "안녕하세요. 자연스러운 한국어."),
    "zh-cn": ("zh", "你好，标准中文语音。"),
    "fr": ("fr", "Bonjour, français naturel."),
    "de": ("de", "Hallo, natürliches Deutsch."),
    "es": ("es", "Hola, español natural."),
    "ru": ("ru", "Привет, естественная русская речь."),
    "th": ("th", "สวัสดี ภาษาไทยชัดเจน"),
    "pt": ("pt", "Olá, português natural."),
    "it": ("it", "Ciao, italiano naturale."),
    "id": ("id", "Halo, bahasa Indonesia."),
}

# Dấu tiếng Việt đầy đủ (giúp phân biệt tiếng Việt thật với tiếng Anh/Pháp)
VI_DIACRITIC_RE = re.compile(
    r"[àáạảãâầấậẩẫăằắặẳẵèéẹẻẽêềếệểễìíịỉĩ"
    r"òóọỏõôồốộổỗơờớợởỡùúụủũưừứựửữỳýỵỷỹđ"
    r"ÀÁẠẢÃÂẦẤẬẨẪĂẰẮẶẲẴÈÉẸẺẼÊỀẾỆỂỄÌÍỊỈĨ"
    r"ÒÓỌỎÕÔỒỐỘỔỖƠỜỚỢỞỠÙÚỤỦŨƯỪỨỰỬỮỲÝỴỶỸĐ]"
)

# Từ nối / đại từ / hư từ tiếng Anh thường gặp
EN_FUNCTION_WORDS_RE = re.compile(
    r"\b(?:the|is|are|was|were|am|will|would|could|should|can|do|does|did|"
    r"have|has|had|this|that|these|those|with|from|into|about|because|while|"
    r"when|where|what|which|who|whom|whose|why|how|you|your|they|their|we|"
    r"our|she|her|he|his|it's|i'm|don't|didn't|won't|can't|let's|gonna|wanna)\b",
    re.IGNORECASE,
)

# Chuẩn hóa viết tắt / lặp từ nhẹ trong phụ đề Anh-Việt
DUPLICATE_WORD_RE = re.compile(r"\b([A-Za-z]{2,})\s+\1\b", re.IGNORECASE)
SPACE_BEFORE_PUNCT_RE = re.compile(r"\s+([,.!?;:])")
MULTI_SPACE_RE = re.compile(r"\s{2,}")

# Các mẫu tiếng Anh -> tiếng Việt dễ bị dịch máy thô hoặc cụt nghĩa
_EN_VI_POST_FIXUPS: tuple[tuple[re.Pattern[str], str], ...] = (
    (re.compile(r"\bCảm ơn bạn rất nhiều vì đã xem\b", re.IGNORECASE), "Cảm ơn bạn rất nhiều vì đã theo dõi"),
    (re.compile(r"\bXin chào mọi người chào mừng đến với\b", re.IGNORECASE), "Xin chào mọi người, chào mừng đến với"),
)


@dataclass
class SpeechWindow:
    start: float
    end: float


def normalize_source_lang(source_lang: str | None) -> str:
    val = (source_lang or "auto").strip().lower()
    if val == "zh":
        return "zh-cn"
    return val if val in VALID_SOURCE_LANGS else "auto"


def to_google_source_code(source_lang: str | None) -> str:
    """Chuyển mã ngôn ngữ nội bộ sang mã nguồn chuẩn cho GoogleTranslator."""
    raw = (source_lang or "auto").strip().lower()
    if raw in _GOOGLE_SOURCE_CODE_MAP:
        return _GOOGLE_SOURCE_CODE_MAP[raw]
    if raw in VALID_SOURCE_LANGS:
        return raw
    return "auto"


def normalize_split_mode(split_mode: str | None) -> str:
    val = (split_mode or "auto").strip().lower()
    return val if val in VALID_SPLIT_MODES else "auto"


def build_bilingual_whisper_options(
    base_kwargs: dict[str, Any],
    source_lang: str | None = "auto",
) -> dict[str, Any]:
    """Bổ sung ngôn ngữ nguồn & initial_prompt cho 16+ ngôn ngữ giúp Whisper không sót âm tiết."""
    opts = dict(base_kwargs)
    lang_mode = normalize_source_lang(source_lang)

    if lang_mode in _LANGUAGE_WHISPER_PROMPTS:
        whisper_lang, prompt = _LANGUAGE_WHISPER_PROMPTS[lang_mode]
        if whisper_lang is not None:
            opts["language"] = whisper_lang
        else:
            opts.pop("language", None)
        opts["initial_prompt"] = prompt
    elif lang_mode != "auto":
        opts["language"] = lang_mode[:2]
        opts.pop("initial_prompt", None)
    else:
        # Chế độ auto: không cài prompt để tránh Whisper thiên vị tiếng Việt ở intro nhạc hay nhái câu prompt
        opts.pop("language", None)
        opts.pop("initial_prompt", None)

    return opts


def _find_ffmpeg_path() -> str | None:
    try:
        from multilingual_noise import find_ffmpeg_exe

        found = find_ffmpeg_exe()
        if found:
            return found
    except Exception:
        pass
    return shutil.which("ffmpeg")


def probe_audio_duration(audio_path: str | Path, ffmpeg_exe: str | None = None) -> float:
    """Đo nhanh thời lượng media bằng FFmpeg (trả về 0.0 nếu không đo được)."""
    ffmpeg = ffmpeg_exe or _find_ffmpeg_path()
    if not ffmpeg:
        return 0.0
    try:
        proc = subprocess.run(
            [ffmpeg, "-hide_banner", "-i", str(audio_path)],
            capture_output=True,
            text=True,
            encoding="utf-8",
            errors="replace",
            timeout=15,
            check=False,
        )
        m = re.search(r"Duration:\s*(\d+):(\d+):(\d+(?:\.\d+)?)", proc.stderr or "")
        if m:
            h, mins, secs = int(m.group(1)), int(m.group(2)), float(m.group(3))
            return round(h * 3600 + mins * 60 + secs, 3)
    except Exception:
        return 0.0
    return 0.0


def parse_silencedetect_stderr(
    stderr_text: str,
    total_duration: float,
    keep_silence: float = 0.3,
    max_chunk_sec: float = 40.0,
) -> list[SpeechWindow]:
    """Chuyển log ffmpeg silencedetect thành các cửa sổ lời nói hợp lệ, kèm đệm & giới hạn 40s."""
    if total_duration <= 0.1:
        return []

    silences: list[tuple[float, float]] = []
    pending_start: float | None = None

    for line in (stderr_text or "").splitlines():
        start_m = re.search(r"silence_start:\s*([0-9]+(?:\.[0-9]+)?)", line)
        if start_m:
            pending_start = float(start_m.group(1))
            continue
        end_m = re.search(r"silence_end:\s*([0-9]+(?:\.[0-9]+)?)", line)
        if end_m:
            s_end = float(end_m.group(1))
            s_start = pending_start if pending_start is not None else max(0.0, s_end - 1.0)
            if s_end > s_start:
                silences.append((s_start, min(total_duration, s_end)))
            pending_start = None

    if pending_start is not None and pending_start < total_duration:
        silences.append((pending_start, total_duration))

    active_raw: list[SpeechWindow] = []
    cursor = 0.0
    for s_start, s_end in silences:
        if s_start - cursor >= 0.35:
            win_start = max(0.0, cursor - keep_silence)
            win_end = min(total_duration, s_start + keep_silence)
            active_raw.append(SpeechWindow(start=round(win_start, 3), end=round(win_end, 3)))
        cursor = max(cursor, s_end)

    if total_duration - cursor >= 0.35:
        win_start = max(0.0, cursor - keep_silence)
        active_raw.append(SpeechWindow(start=round(win_start, 3), end=round(total_duration, 3)))

    if not active_raw:
        # Không phát hiện khoảng lặng rõ ràng -> giữ toàn bộ (sẽ cắt mỗi 40s bên dưới)
        active_raw = [SpeechWindow(start=0.0, end=round(total_duration, 3))]

    # Gộp các cửa sổ chồng lấn hoặc cách nhau < 0.8s để không cắt cụt giữa từ
    merged: list[SpeechWindow] = []
    for win in active_raw:
        if merged and win.start <= merged[-1].end + 0.8 and (win.end - merged[-1].start) <= max_chunk_sec:
            merged[-1].end = max(merged[-1].end, win.end)
        else:
            merged.append(SpeechWindow(start=win.start, end=win.end))

    # Chia nhỏ những đoạn quá dài (> max_chunk_sec) thành lát <= 40s giống Speech-To-Text
    bounded: list[SpeechWindow] = []
    for win in merged:
        span = win.end - win.start
        if span <= max_chunk_sec + 1.0:
            bounded.append(win)
            continue
        cur = win.start
        while cur < win.end - 0.25:
            nxt = min(win.end, cur + max_chunk_sec)
            bounded.append(SpeechWindow(start=round(cur, 3), end=round(nxt, 3)))
            cur = nxt

    return bounded


def build_fixed_time_windows(
    total_duration: float,
    chunk_sec: float = 40.0,
) -> list[SpeechWindow]:
    """Chia âm thanh liên tục thành từng đoạn cố định (mặc định 40 giây)."""
    if total_duration <= 0.1:
        return []
    windows: list[SpeechWindow] = []
    cur = 0.0
    while cur < total_duration - 0.2:
        nxt = min(total_duration, cur + chunk_sec)
        windows.append(SpeechWindow(start=round(cur, 3), end=round(nxt, 3)))
        cur = nxt
    return windows


def build_overlapping_vocal_windows(
    total_duration: float,
    chunk_sec: float = 24.0,
    overlap_sec: float = 1.2,
) -> list[SpeechWindow]:
    """Chia bài hát/rap thành các đoạn 24s có gối đầu 1.2s để từng đoạn tự nhận đúng ngôn ngữ & không rớt biên câu."""
    if total_duration <= 0.1:
        return []
    if total_duration <= chunk_sec + 2.0:
        return [SpeechWindow(start=0.0, end=round(total_duration, 3))]
    windows: list[SpeechWindow] = []
    step = max(8.0, chunk_sec - overlap_sec)
    cur = 0.0
    while cur < total_duration - 0.3:
        nxt = min(total_duration, cur + chunk_sec)
        windows.append(SpeechWindow(start=round(cur, 3), end=round(nxt, 3)))
        if nxt >= total_duration:
            break
        cur += step
    return windows


def detect_speech_windows(
    audio_path: str | Path,
    split_mode: str = "silence",
    silence_db: int = -35,
    min_silence_sec: float = 0.9,
    keep_silence: float = 0.3,
    max_chunk_sec: float = 40.0,
) -> list[SpeechWindow]:
    """Phát hiện các đoạn giọng nói theo khoảng lặng, theo khung 40s, hoặc cửa sổ 24s chuyên bài hát Vocal."""
    mode = normalize_split_mode(split_mode)
    if mode == "auto":
        return []

    ffmpeg = _find_ffmpeg_path()
    if not ffmpeg:
        return []

    total_duration = probe_audio_duration(audio_path, ffmpeg_exe=ffmpeg)
    if total_duration <= 0.2:
        return []

    if mode == "vocal":
        return build_overlapping_vocal_windows(total_duration, chunk_sec=24.0, overlap_sec=1.2)

    if mode == "fixed":
        return build_fixed_time_windows(total_duration, chunk_sec=max_chunk_sec)

    try:
        proc = subprocess.run(
            [
                ffmpeg,
                "-hide_banner",
                "-i",
                str(audio_path),
                "-af",
                f"silencedetect=noise={silence_db}dB:d={min_silence_sec}",
                "-f",
                "null",
                "-",
            ],
            capture_output=True,
            text=True,
            encoding="utf-8",
            errors="replace",
            timeout=60,
            check=False,
        )
        return parse_silencedetect_stderr(
            proc.stderr or "",
            total_duration=total_duration,
            keep_silence=keep_silence,
            max_chunk_sec=max_chunk_sec,
        )
    except Exception:
        return build_fixed_time_windows(total_duration, chunk_sec=max_chunk_sec)


def recognize_google_speech_chunk(
    wav_path: str | Path,
    source_lang: str = "vi",
    timeout: int = 8,
) -> str:
    """Dự phòng Google Web Speech (tương tự SpeechRecognition) cho tiếng Việt/Anh rõ nét."""
    lang = "en-US" if normalize_source_lang(source_lang) == "en" else "vi-VN"
    wav_file = Path(wav_path)
    if not wav_file.is_file():
        return ""

    try:
        import speech_recognition as sr  # type: ignore

        recognizer = sr.Recognizer()
        with sr.AudioFile(str(wav_file)) as source:
            audio = recognizer.record(source)
        return (recognizer.recognize_google(audio, language=lang) or "").strip()
    except Exception:
        pass

    # Fallback nhẹ không cần thư viện ngoài qua Google Web Speech endpoint nếu có FLAC/LINEAR16
    try:
        ffmpeg = _find_ffmpeg_path()
        if not ffmpeg:
            return ""
        proc = subprocess.run(
            [ffmpeg, "-y", "-i", str(wav_file), "-ar", "16000", "-ac", "1", "-f", "flac", "-"],
            capture_output=True,
            timeout=15,
            check=False,
        )
        flac_bytes = proc.stdout or b""
        if proc.returncode != 0 or len(flac_bytes) < 64:
            return ""
        # Dùng public Web Speech key chuẩn của thư viện SpeechRecognition khi chunk Whisper bị trống
        api_url = (
            "https://www.google.com/speech-api/v2/recognize?"
            + urllib.parse.urlencode({"output": "json", "lang": lang})
        )
        req = urllib.request.Request(
            api_url,
            data=flac_bytes,
            headers={"Content-Type": "audio/x-flac; rate=16000"},
            method="POST",
        )
        with urllib.request.urlopen(req, timeout=timeout) as resp:
            raw_body = resp.read().decode("utf-8", errors="replace")
        best_parts: list[str] = []
        for line in raw_body.splitlines():
            line = line.strip()
            if not line:
                continue
            try:
                data = json.loads(line)
            except ValueError:
                continue
            results = data.get("result") or []
            if results and isinstance(results, list):
                alts = results[0].get("alternative") or []
                if alts and isinstance(alts[0], dict):
                    txt = str(alts[0].get("transcript", "")).strip()
                    if txt:
                        best_parts.append(txt)
        return " ".join(best_parts).strip()
    except Exception:
        return ""


@dataclass
class WindowSegment:
    start: float
    end: float
    text: str
    words: Any = None
    no_speech_prob: float = 0.0


def transcribe_with_split_windows(
    audio_input: str,
    model: Any,
    whisper_kwargs: dict[str, Any],
    source_lang: str = "auto",
    split_mode: str = "auto",
) -> tuple[list[Any], str]:
    """Chạy Whisper trên từng đoạn cắt theo khoảng lặng hoặc khung 40s, bảo toàn mốc thời gian."""
    windows = detect_speech_windows(audio_input, split_mode=split_mode)
    if len(windows) <= 1:
        segments_iter, info = model.transcribe(audio_input, **whisper_kwargs)
        return list(segments_iter), (getattr(info, "language", None) or normalize_source_lang(source_lang))

    ffmpeg = _find_ffmpeg_path()
    if not ffmpeg:
        segments_iter, info = model.transcribe(audio_input, **whisper_kwargs)
        return list(segments_iter), (getattr(info, "language", None) or "auto")

    collected: list[WindowSegment] = []
    lang_counts: dict[str, int] = {}

    mode = normalize_split_mode(split_mode)
    is_vocal_mode = mode == "vocal"
    effective_kwargs = dict(whisper_kwargs)
    if is_vocal_mode:
        effective_kwargs.update(
            {
                "beam_size": 5,
                "best_of": 5,
                "temperature": (0.0, 0.2, 0.4),
                "vad_filter": False,
                "repetition_penalty": 1.22,
                "no_repeat_ngram_size": 3,
                "condition_on_previous_text": False,
                "no_speech_threshold": 0.92,
                "log_prob_threshold": -1.8,
            }
        )

    for idx, win in enumerate(windows):
        dur = round(win.end - win.start, 3)
        if dur < 0.25:
            continue
        with tempfile.NamedTemporaryFile(suffix=f"_win_{idx}.wav", delete=False) as tmp:
            win_wav = Path(tmp.name)
        try:
            ff_cmd = [
                ffmpeg,
                "-y",
                "-threads",
                "0",
                "-ss",
                f"{win.start:.3f}",
                "-t",
                f"{dur:.3f}",
                "-i",
                audio_input,
            ]
            if is_vocal_mode:
                ff_cmd.extend(
                    [
                        "-af",
                        "highpass=f=170,lowpass=f=6800,equalizer=f=2200:t=q:w=1.2:g=5,equalizer=f=3600:t=q:w=1.3:g=4,dynaudnorm=p=0.92",
                    ]
                )
            ff_cmd.extend(["-ar", "16000", "-ac", "1", str(win_wav)])
            proc = subprocess.run(
                ff_cmd,
                capture_output=True,
                timeout=30,
                check=False,
            )
            if proc.returncode != 0 or not win_wav.is_file():
                continue

            seg_iter, info = model.transcribe(str(win_wav), **effective_kwargs)
            seg_list = list(seg_iter)
            win_lang = getattr(info, "language", None)
            if win_lang:
                lang_counts[win_lang] = lang_counts.get(win_lang, 0) + 1

            added_in_win = False
            for seg in seg_list:
                txt = (getattr(seg, "text", "") or "").strip()
                if not txt:
                    continue
                abs_start = round(win.start + float(seg.start), 3)
                abs_end = round(min(win.end, win.start + float(seg.end)), 3)
                if abs_end <= abs_start:
                    continue
                # Chống chồng lấn timestamp tại vùng gối đầu 1.2s giữa 2 cửa sổ liền kề
                if is_vocal_mode and collected and abs_start < collected[-1].end - 0.15:
                    if abs_end <= collected[-1].end + 0.3:
                        continue
                    abs_start = round(collected[-1].end, 3)
                    if abs_end <= abs_start + 0.2:
                        continue
                shifted_words = None
                raw_words = getattr(seg, "words", None)
                if raw_words:
                    shifted_words = [
                        type(
                            "Word",
                            (),
                            {
                                "start": round(win.start + float(w.start), 3),
                                "end": round(min(win.end, win.start + float(w.end)), 3),
                                "word": w.word,
                            },
                        )()
                        for w in raw_words
                    ]
                collected.append(
                    WindowSegment(
                        start=abs_start,
                        end=abs_end,
                        text=txt,
                        words=shifted_words,
                        no_speech_prob=float(getattr(seg, "no_speech_prob", 0.0) or 0.0),
                    )
                )
                added_in_win = True

            # Nếu Whisper bỏ trống một đoạn thoại rõ và người dùng đã chọn nguồn vi/en -> thử Google Web Speech
            if not added_in_win and normalize_source_lang(source_lang) in {"vi", "en"}:
                fallback_txt = recognize_google_speech_chunk(win_wav, source_lang=source_lang)
                if fallback_txt:
                    collected.append(
                        WindowSegment(
                            start=win.start,
                            end=win.end,
                            text=fallback_txt,
                            words=None,
                            no_speech_prob=0.1,
                        )
                    )
        finally:
            win_wav.unlink(missing_ok=True)

    dominant_lang = (
        max(lang_counts.items(), key=lambda kv: kv[1])[0]
        if lang_counts
        else normalize_source_lang(source_lang)
    )
    return collected, dominant_lang


_LYRIC_SLANG_REPLACEMENTS: tuple[tuple[re.Pattern[str], str], ...] = (
    (re.compile(r"\bwanna\b", re.IGNORECASE), "want to"),
    (re.compile(r"\bgonna\b", re.IGNORECASE), "going to"),
    (re.compile(r"\bgotta\b", re.IGNORECASE), "got to"),
    (re.compile(r"\btryna\b", re.IGNORECASE), "trying to"),
    (re.compile(r"\boutta\b", re.IGNORECASE), "out of"),
    (re.compile(r"\bkinda\b", re.IGNORECASE), "kind of"),
    (re.compile(r"\bimma\b", re.IGNORECASE), "I am going to"),
    (re.compile(r"(?<!\w)(?:'cause|cuz)\b", re.IGNORECASE), "because"),
)


def prepare_text_for_en_vi_translation(text: str) -> str:
    """Làm sạch câu/lời bài hát nhanh (khử lặp từ, mở rộng tiếng lóng hát nhanh) trước khi dịch."""
    cleaned = DUPLICATE_WORD_RE.sub(r"\1", (text or "").strip())
    for pattern, repl in _LYRIC_SLANG_REPLACEMENTS:
        cleaned = pattern.sub(repl, cleaned)
    cleaned = SPACE_BEFORE_PUNCT_RE.sub(r"\1", cleaned)
    cleaned = MULTI_SPACE_RE.sub(" ", cleaned).strip()
    return cleaned


def is_clean_vietnamese_sentence(text: str) -> bool:
    """Kiểm tra câu đã là tiếng Việt có dấu rõ ràng để không dịch đè làm mất tự nhiên."""
    stripped = (text or "").strip()
    if not stripped:
        return False
    letters = [ch for ch in stripped if ch.isalpha()]
    if not letters:
        return False

    try:
        from multilingual_noise import VIETNAMESE_COMMON_WORDS, VIETNAMESE_UNIQUE_RE

        words_lower = set(re.findall(r"\w+", stripped.lower()))
        vi_hits = len(words_lower & VIETNAMESE_COMMON_WORDS)
        has_unique_vi = bool(VIETNAMESE_UNIQUE_RE.search(stripped))
    except Exception:
        vi_hits = 0
        has_unique_vi = False

    en_hits = len(EN_FUNCTION_WORDS_RE.findall(stripped))
    vi_marks = len(VI_DIACRITIC_RE.findall(stripped))

    # Nếu thực sự có >= 2 hư từ tiếng Anh (câu pha tiếng Anh thật) thì mới không coi là thuần Việt
    if en_hits >= 2:
        return False
    if has_unique_vi or vi_marks >= 2:
        return True
    if vi_marks >= 1 and vi_hits >= 1:
        return True
    return False


def polish_vietnamese_subtitle(text: str) -> str:
    """Chuẩn hóa câu tiếng Việt sau dịch: dọn khoảng trắng, sửa vài cụm dịch máy gượng."""
    out = MULTI_SPACE_RE.sub(" ", (text or "").strip())
    out = SPACE_BEFORE_PUNCT_RE.sub(r"\1", out)
    for pattern, repl in _EN_VI_POST_FIXUPS:
        out = pattern.sub(repl, out)
    return out


def needs_retry_translation(
    original: str,
    translated: str | None,
    source_lang: str | None = "auto",
) -> bool:
    """Phát hiện bản dịch còn sót nguyên câu gốc, sót chữ phi Latin (Nhật/Hàn/Trung/Thái/Nga...) hoặc bị cắt cụt."""
    orig = (original or "").strip()
    trans = (translated or "").strip()
    if not orig:
        return False
    if not trans:
        return True

    # Vẫn còn script phi Latin -> chắc chắn chưa dịch hết chữ
    if _NON_LATIN_SCRIPT_RE.search(trans):
        return True

    # Nếu kết quả giống hệt câu gốc mà câu gốc chứa chữ ngoại lai / từ tiếng Anh thông dụng (chưa dịch!)
    if trans.lower() == orig.lower():
        if len(re.findall(r"[a-zA-ZÀ-ỹ]{2,}", orig)) >= 1 and not is_clean_vietnamese_sentence(orig):
            lang_norm = (source_lang or "auto").strip().lower()
            if lang_norm != "vi":
                return True

    # Kiểm tra nghi cụt vế ở câu dài (chỉ kích hoạt khi câu gốc >= 30 ký tự & >= 5 từ nhưng dịch ra quá cụt)
    orig_words = re.findall(r"\w+", orig)
    trans_words = re.findall(r"\w+", trans)
    if len(orig) >= 30 and len(orig_words) >= 5 and len(trans_words) <= max(1, len(orig_words) // 4):
        return True

    return False


def split_sentence_clauses(text: str) -> list[str]:
    """Tách câu dài thành từng mệnh đề tự nhiên theo dấu câu để dịch lại chuẩn, không rớt vế cuối."""
    parts = [
        p.strip()
        for p in re.split(r"(?<=[,;:.!?。！？、؛])\s*|\n+", (text or "").strip())
        if p and p.strip()
    ]
    return parts if len(parts) > 1 else []


def format_txt_timestamp(seconds: float) -> str:
    """Định dạng HH:MM:SS gọn gàng cho bản xuất transcript .TXT giống Speech-To-Text."""
    total_sec = max(0, int(round(float(seconds))))
    hours, rem = divmod(total_sec, 3600)
    minutes, secs = divmod(rem, 60)
    return f"{hours:02d}:{minutes:02d}:{secs:02d}"


def build_plain_txt_transcript(cues: Sequence[Any], texts: Sequence[str]) -> str:
    """Tạo nội dung file .TXT dạng [HH:MM:SS - HH:MM:SS]\\n<nội dung>."""
    blocks: list[str] = []
    for cue, text in zip(cues, texts):
        clean_text = (text or "").strip()
        if not clean_text:
            continue
        start_str = format_txt_timestamp(getattr(cue, "start", 0.0))
        end_str = format_txt_timestamp(getattr(cue, "end", 0.0))
        blocks.append(f"[{start_str} - {end_str}]\n{clean_text}")
    return ("\n\n".join(blocks) + "\n") if blocks else ""


_GOOGLE_JSON_ENDPOINTS: tuple[tuple[str, str], ...] = (
    ("https://translate.googleapis.com/translate_a/single", "gtx"),
    ("https://clients5.google.com/translate_a/single", "dict-chrome-ex"),
    ("https://translate.google.com/translate_a/single", "webapp"),
)


def translate_via_google_json_endpoints(
    text: str,
    source_lang: str = "auto",
    timeout: int = 8,
) -> str | None:
    """Dịch qua JSON API nhẹ của Google (ít bị chặn IP cloud Vercel hơn HTML /m), thử xoay vòng 3 endpoint."""
    payload_text = (text or "").strip()
    if not payload_text:
        return None
    sl = to_google_source_code(source_lang)
    if sl == "mixed" or not sl:
        sl = "auto"

    for base_url, client_name in _GOOGLE_JSON_ENDPOINTS:
        try:
            params = urllib.parse.urlencode(
                {
                    "client": client_name,
                    "sl": sl,
                    "tl": "vi",
                    "dt": "t",
                    "q": payload_text,
                }
            )
            req = urllib.request.Request(
                f"{base_url}?{params}",
                headers={
                    "User-Agent": "Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36",
                    "Accept": "application/json,text/plain,*/*",
                },
            )
            with urllib.request.urlopen(req, timeout=timeout) as resp:
                raw_json = resp.read().decode("utf-8", errors="replace")
            parsed = json.loads(raw_json)
            if isinstance(parsed, list) and parsed and isinstance(parsed[0], list):
                joined = "".join(
                    str(seg[0]) for seg in parsed[0] if isinstance(seg, list) and seg and seg[0]
                ).strip()
                if joined:
                    return joined
        except Exception:
            continue
    return None
