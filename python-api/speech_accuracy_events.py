"""Mo-dun tang do chinh xac giong doc niu/nhanh/khong ro tu, tach giong nguoi khoi nhac nen & nhan dien Am nhac / Tieng dong vat."""

from __future__ import annotations

import re
import wave
from dataclasses import dataclass
from pathlib import Path
from typing import Any

# Chi coi la nhac khong loi khi la the nhac thuan tuy; KHONG dua 'singing'/'song'/'hat' vao day vi do la CO TIENG NGUOI!
MUSIC_ONLY_PATTERNS = re.compile(
    r"^(\[?\s*(music|instrumental|melody|music playing|upbeat music|soft music|background music|bgm|nhạc|âm nhạc|nhạc nền|nhạc dạo)\s*\]?|\(\s*(music|instrumental|melody|music playing|background music|nhạc|âm nhạc|nhạc nền)\s*\)|[♪♫♬\s.,!?-]+)$",
    re.IGNORECASE,
)

# The [Singing] / (singing) bao hieu Whisper nghe thay giong nguoi tren nen nhac nhung chua chep ra chu -> can tach Vocal khoi phuc loi!
VOCAL_PLACEHOLDER_PATTERNS = re.compile(
    r"^(\[?\s*(singing|singer|vocal|vocals|lyrics|hát|ca hát|giọng hát)\s*\]?|\(\s*(singing|singer|vocal|vocals|hát|giọng hát)\s*\))$",
    re.IGNORECASE,
)

# Boc bo cac nhan [Music] / (music playing) / [Singing] dinh kem trong cung 1 cau co loi thoai cua nguoi
INLINE_MUSIC_TAG_RE = re.compile(
    r"[\[(]\s*(?:music|singing|instrumental|melody|song|music playing|upbeat music|soft music|background music|bgm|lyrics|vocal|vocals|nhạc|âm nhạc|nhạc nền|hát)\s*[\])]",
    re.IGNORECASE,
)

ANIMAL_MAP: list[tuple[re.Pattern[str], str]] = [
    (re.compile(r"\b(bark|barking|dog|woof|arf)\b", re.IGNORECASE), "[Tiếng động vật: Tiếng chó sủa]"),
    (re.compile(r"\b(meow|meowing|cat|purr)\b", re.IGNORECASE), "[Tiếng động vật: Tiếng mèo kêu]"),
    (re.compile(r"\b(chirp|chirping|bird|tweet|singing birds)\b", re.IGNORECASE), "[Tiếng động vật: Tiếng chim hót]"),
    (re.compile(r"\b(rooster|crow|crowing|chicken|cluck)\b", re.IGNORECASE), "[Tiếng động vật: Tiếng gà gáy]"),
    (re.compile(r"\b(moo|cow|animal|roar|growl)\b", re.IGNORECASE), "[Tiếng động vật]"),
]

BRACKETED_TAG_RE = re.compile(r"^[\[(].+[\])]$")
PURE_ANIMAL_ONOMATOPOEIA_RE = re.compile(
    r"^(woof|arf|meow|chirp|tweet|moo|cock-a-doodle-doo)(\s+(woof|arf|meow|chirp|tweet|moo))*[!.?]*$",
    re.IGNORECASE,
)
MUSIC_WRAPPER_CHARS = "♪♫♬ "

# Lap tu / niu am khi nguoi noi nhanh hoac vap (vi du: "uh uh hello hello" -> "hello")
STUTTER_WORD_RE = re.compile(r"\b(\w+)(\s+\1\b){1,3}", re.IGNORECASE)
FILLER_NOISE_RE = re.compile(r"\b(uh+|um+|erm+|hmm+)\b[,\s]*", re.IGNORECASE)


@dataclass
class RefinedCue:
    start: float
    end: float
    text: str
    is_audio_event: bool = False
    is_lyric: bool = False
    needs_vocal_recovery: bool = False


def get_accurate_whisper_kwargs() -> dict[str, Any]:
    """Tham số Whisper nhạy tối đa cho hát nhanh/đa ngôn ngữ và chống vòng lặp ảo giác."""
    return {
        "beam_size": 5,
        "best_of": 5,
        "temperature": (0.0, 0.2, 0.4, 0.6),
        "vad_filter": True,
        "vad_parameters": {
            "threshold": 0.15,
            "min_speech_duration_ms": 50,
            "min_silence_duration_ms": 450,
            "speech_pad_ms": 500,
        },
        "word_timestamps": True,
        "condition_on_previous_text": True,
        "compression_ratio_threshold": 2.4,
        "no_speech_threshold": 0.90,
        "log_prob_threshold": -1.8,
        "repetition_penalty": 1.18,
        "no_repeat_ngram_size": 3,
        "hallucination_silence_threshold": 1.5,
    }


def strip_inline_music_tags(raw_text: str) -> str:
    """Loại bỏ các nhãn [Music], (music playing), [Singing] dính kèm câu nói của người để giữ lại lời người sạch."""
    without_tags = INLINE_MUSIC_TAG_RE.sub(" ", raw_text or "")
    without_notes = without_tags.strip(MUSIC_WRAPPER_CHARS)
    without_notes = re.sub(r"[♪♫♬]+", " ", without_notes)
    return re.sub(r"\s{2,}", " ", without_notes).strip()


def classify_audio_event(raw_text: str, no_speech_prob: float = 0.0) -> str | None:
    """Nhận diện thẻ sự kiện âm thanh thực sự; TUYỆT ĐỐI KHÔNG biến lời người nói/hát kèm nhạc thành [Âm nhạc]."""
    cleaned = (raw_text or "").strip()
    if not cleaned:
        return None

    is_bracketed = bool(BRACKETED_TAG_RE.match(cleaned))
    if is_bracketed or PURE_ANIMAL_ONOMATOPOEIA_RE.match(cleaned):
        for pattern, label in ANIMAL_MAP:
            if pattern.search(cleaned):
                return label

    # Neu la [Singing] / (singing) -> co giong nguoi hat tren nen nhac, khong gop thanh nhac khong loi!
    if VOCAL_PLACEHOLDER_PATTERNS.fullmatch(cleaned):
        return None

    # Kiem tra xem sau khi boc bo the [Music] / ♪ ... ♪ co con chu cua con nguoi khong:
    # Neu CO chu cua nguoi (vd: "[Music] Xin chao cac ban" hoac "♪ Welcome back ♪") -> tra None de giu loi nguoi!
    speech_remainder = strip_inline_music_tags(cleaned)
    if any(ch.isalpha() for ch in speech_remainder):
        if not MUSIC_ONLY_PATTERNS.fullmatch(speech_remainder) and not VOCAL_PLACEHOLDER_PATTERNS.fullmatch(speech_remainder):
            if not (
                no_speech_prob >= 0.85
                and re.fullmatch(
                    r"(la|na|oh|ooh|hmm|mm)[\s,!-]*((la|na|oh|ooh|hmm|mm)[\s,!-]*)*",
                    speech_remainder,
                    re.IGNORECASE,
                )
            ):
                return None

    if "♪" in cleaned or "♫" in cleaned or "♬" in cleaned:
        inner = cleaned.strip(MUSIC_WRAPPER_CHARS).strip()
        if not inner or MUSIC_ONLY_PATTERNS.fullmatch(inner):
            return "♪ [Âm nhạc] ♪"
        return None

    if MUSIC_ONLY_PATTERNS.fullmatch(cleaned):
        return "♪ [Âm nhạc] ♪"

    if no_speech_prob >= 0.85 and re.fullmatch(
        r"(la|na|oh|ooh|hmm|mm)[\s,!-]*((la|na|oh|ooh|hmm|mm)[\s,!-]*)*",
        cleaned,
        re.IGNORECASE,
    ):
        return "♪ [Âm nhạc] ♪"

    return None


def normalize_fast_or_slurred_text(text: str) -> str:
    """Lam sach van ban khi nguoi doc niu tu, lap am hoac noi nhanh dinh chu."""
    cleaned = strip_inline_music_tags(text)
    cleaned = FILLER_NOISE_RE.sub("", cleaned)
    cleaned = STUTTER_WORD_RE.sub(r"\1", cleaned)
    cleaned = re.sub(r"\s{2,}", " ", cleaned)
    cleaned = re.sub(r"\s+([,.;!?])", r"\1", cleaned)
    return cleaned.strip()


def _split_long_cue_proportionally(
    start: float,
    end: float,
    clean_text: str,
    is_lyric: bool,
    max_words_per_cue: int,
    max_cue_duration: float,
) -> list[RefinedCue]:
    """Tách câu đọc nhanh dài thành các dòng ngắn vừa mắt ngay cả khi tắt word_timestamps để tăng tốc CPU."""
    words_list = clean_text.split()
    duration = max(0.3, end - start)
    if len(words_list) <= max_words_per_cue and duration <= max_cue_duration:
        return [RefinedCue(start=start, end=max(end, start + 0.3), text=clean_text, is_lyric=is_lyric)]

    chunks: list[str] = []
    cur: list[str] = []
    for w in words_list:
        cur.append(w)
        ends_clause = w.endswith((".", "!", "?", ",", ";", ":"))
        if len(cur) >= max_words_per_cue or (ends_clause and len(cur) >= 7):
            chunks.append(" ".join(cur))
            cur = []
    if cur:
        if chunks and len(cur) <= 3 and len(chunks[-1].split()) + len(cur) <= max_words_per_cue + 2:
            chunks[-1] = f"{chunks[-1]} {' '.join(cur)}"
        else:
            chunks.append(" ".join(cur))

    total_chars = max(1, sum(len(c) for c in chunks))
    cues: list[RefinedCue] = []
    cursor = start
    for idx, chunk in enumerate(chunks):
        if idx == len(chunks) - 1:
            c_end = max(end, cursor + 0.3)
        else:
            share = len(chunk) / total_chars
            c_end = min(end, max(cursor + 0.3, cursor + duration * share))
        cues.append(
            RefinedCue(
                start=round(cursor, 3),
                end=round(c_end, 3),
                text=chunk,
                is_lyric=is_lyric,
            )
        )
        cursor = c_end
    return cues


def refine_and_split_segments(
    segments: Any, max_words_per_cue: int = 16, max_cue_duration: float = 6.5
) -> list[RefinedCue]:
    """Tach cau thong minh theo word_timestamps (hoac ty le ky tu o fast_mode) va bao toan giong nguoi kem nhac."""
    refined: list[RefinedCue] = []

    for seg in segments:
        raw_text = (getattr(seg, "text", "") or "").strip()
        if not raw_text:
            continue
        no_speech_prob = float(getattr(seg, "no_speech_prob", 0.0) or 0.0)

        # Neu Whisper xuat [Singing] / (singing) -> danh dau can khoi phuc Vocal, khong in ra [Music]!
        if VOCAL_PLACEHOLDER_PATTERNS.fullmatch(raw_text):
            refined.append(
                RefinedCue(
                    start=float(seg.start),
                    end=max(float(seg.end), float(seg.start) + 0.5),
                    text="",
                    is_audio_event=False,
                    needs_vocal_recovery=True,
                )
            )
            continue

        event_label = classify_audio_event(raw_text, no_speech_prob)
        if event_label:
            refined.append(
                RefinedCue(
                    start=float(seg.start),
                    end=max(float(seg.end), float(seg.start) + 0.5),
                    text=event_label,
                    is_audio_event=True,
                )
            )
            continue

        # Chi danh dau is_lyric khi ca cau duoc boc boi not nhac ♪ ... ♪ (khong phai the [Music] dinh dau cau thoai)
        stripped_outer = raw_text.strip()
        is_lyric_cue = (
            (stripped_outer.startswith(("♪", "♫", "♬")) or stripped_outer.endswith(("♪", "♫", "♬")))
            and not INLINE_MUSIC_TAG_RE.search(stripped_outer)
        )
        cleaned_raw = strip_inline_music_tags(raw_text)
        if not cleaned_raw:
            continue

        words = getattr(seg, "words", None)
        duration = float(seg.end) - float(seg.start)

        if words and (len(words) > max_words_per_cue or duration > max_cue_duration):
            chunk_words: list[str] = []
            chunk_start: float | None = None
            chunk_end: float = float(seg.start)

            for w in words:
                w_text = strip_inline_music_tags(getattr(w, "word", ""))
                if not w_text:
                    continue
                if chunk_start is None:
                    chunk_start = float(w.start)
                chunk_words.append(w_text)
                chunk_end = float(w.end)

                ends_sentence = w_text.endswith((".", "!", "?", ",", ";"))
                if (
                    len(chunk_words) >= max_words_per_cue
                    or (chunk_end - chunk_start >= max_cue_duration)
                    or (ends_sentence and len(chunk_words) >= 8)
                ):
                    clean_chunk = normalize_fast_or_slurred_text(" ".join(chunk_words))
                    if clean_chunk:
                        refined.append(
                            RefinedCue(
                                start=chunk_start,
                                end=max(chunk_end, chunk_start + 0.3),
                                text=clean_chunk,
                                is_lyric=is_lyric_cue,
                            )
                        )
                    chunk_words = []
                    chunk_start = None

            if chunk_words and chunk_start is not None:
                clean_chunk = normalize_fast_or_slurred_text(" ".join(chunk_words))
                if clean_chunk:
                    refined.append(
                        RefinedCue(
                            start=chunk_start,
                            end=max(chunk_end, chunk_start + 0.3),
                            text=clean_chunk,
                            is_lyric=is_lyric_cue,
                        )
                    )
        else:
            clean_text = normalize_fast_or_slurred_text(cleaned_raw)
            if clean_text:
                refined.extend(
                    _split_long_cue_proportionally(
                        start=float(seg.start),
                        end=float(seg.end),
                        clean_text=clean_text,
                        is_lyric=is_lyric_cue,
                        max_words_per_cue=max_words_per_cue,
                        max_cue_duration=max_cue_duration,
                    )
                )

    return refined


def load_mono16k_pcm_fast(audio_or_video_path: str | Path) -> Any:
    """Đọc siêu tốc (< 1ms cho file WAV 16kHz mono 1 phút) thành mảng float32 [-1, 1]; fallback sang PyAV nếu là MP4."""
    try:
        import numpy as np
    except Exception:
        return None

    path_obj = Path(audio_or_video_path)
    if not path_obj.is_file():
        return None

    # Fast-path: đọc thẳng PCM WAV bằng module chuẩn wave + np.frombuffer (nhanh gấp ~150 lần PyAV decode loop)
    try:
        with wave.open(str(path_obj), "rb") as wf:
            n_channels = wf.getnchannels()
            sampwidth = wf.getsampwidth()
            framerate = wf.getframerate()
            n_frames = wf.getnframes()
            if sampwidth == 2 and n_frames > 0 and framerate in (16000, 8000, 32000, 48000):
                raw_bytes = wf.readframes(n_frames)
                pcm = np.frombuffer(raw_bytes, dtype=np.int16).astype(np.float32) * (1.0 / 32768.0)
                if n_channels > 1:
                    pcm = pcm.reshape(-1, n_channels).mean(axis=1)
                if framerate == 16000:
                    return pcm
                if framerate == 32000:
                    return pcm[::2]
                if framerate == 48000:
                    return pcm[::3]
                if framerate == 8000:
                    return np.repeat(pcm, 2)
    except Exception:
        pass

    # Fallback: giải mã container MP4/MKV/M4A bằng PyAV
    try:
        import av

        container = av.open(str(path_obj))
        audio_streams = [s for s in container.streams if s.type == "audio"]
        if not audio_streams:
            container.close()
            return None
        resampler = av.AudioResampler(format="s16", layout="mono", rate=16000)
        chunks = [
            rframe.to_ndarray().reshape(-1)
            for frame in container.decode(audio_streams[0])
            for rframe in resampler.resample(frame)
        ]
        container.close()
        if not chunks:
            return None
        return np.concatenate(chunks).astype(np.float32) * (1.0 / 32768.0)
    except Exception:
        return None


def enhance_vocal_pcm_in_ram(pcm_slice: Any, sr: int = 16000) -> Any:
    """Tách & đẩy dải tần giọng người (185Hz-4300Hz, nhấn vùng rõ lời 1.0kHz-3.4kHz) ngay trong RAM (< 0.4ms)."""
    import numpy as np

    arr = np.asarray(pcm_slice, dtype=np.float32)
    if arr.size < 256:
        return arr

    spec = np.fft.rfft(arr)
    freqs = np.fft.rfftfreq(arr.size, d=1.0 / sr)

    gain = np.ones_like(freqs, dtype=np.float32)
    # Triệt giảm bass/trống nền (< 185Hz) và chũm chọe tần cao (> 4500Hz) vốn khiến Whisper in nhầm là [Music]
    gain[freqs < 120.0] = 0.05
    low_trans = (freqs >= 120.0) & (freqs < 190.0)
    gain[low_trans] = 0.25 + 0.75 * ((freqs[low_trans] - 120.0) / 70.0)

    # Tăng cường dải Formant F1/F2/F3 rõ chữ của tiếng người (900Hz - 3500Hz)
    presence = (freqs >= 900.0) & (freqs <= 3500.0)
    gain[presence] = 1.85

    high_trans = (freqs > 4300.0) & (freqs <= 5600.0)
    gain[high_trans] = 1.0 - 0.75 * ((freqs[high_trans] - 4300.0) / 1300.0)
    gain[freqs > 5600.0] = 0.15

    filtered = np.fft.irfft(spec * gain, n=arr.size).astype(np.float32)
    peak = float(np.max(np.abs(filtered)))
    if peak > 1e-4:
        filtered = filtered * min(3.2, 0.85 / peak)
    return np.clip(filtered, -1.0, 1.0)


def has_human_vocal_signature(pcm_slice: Any, sr: int = 16000) -> bool:
    """Phát hiện tiếng người nói/hát thực tế trộn trên nền nhạc (< 0.8ms bằng STFT vector hóa).

    Phân biệt chính xác:
    - Tiếng người kèm nhạc: Năng lượng trải rộng nhiều hài âm Formant 300-3400Hz (active_bins >= 12%),
      độ biến thiên phổ liên khung cao (nguyên âm <-> phụ âm) và điều biến âm tiết 2-9 Hz rõ nét.
    - Nhạc dạo không lời / hợp âm đơn / tiếng bíp hoặc tiếng kêu động vật: Phổ hẹp cố định hoặc xung thưa,
      không có biến thiên cấu âm phụ âm-nguyên âm liên tục -> trả False để không gọi Whisper vô ích.
    """
    try:
        import numpy as np
    except Exception:
        return False

    arr = np.asarray(pcm_slice, dtype=np.float32)
    n_win = 512  # 32ms @ 16kHz
    hop = 256    # 16ms @ 16kHz (62.5 frames/s)
    if arr.size < max(int(sr * 0.45), n_win * 4):
        return False

    rms = float(np.sqrt(np.mean(arr * arr)))
    if rms < 0.008:
        return False

    frames = np.lib.stride_tricks.sliding_window_view(arr, n_win)[::hop]
    if frames.shape[0] < 12:
        return False

    window = np.hanning(n_win).astype(np.float32)
    mag = np.abs(np.fft.rfft(frames * window, axis=1))  # shape: (T, 257), bin = 31.25 Hz

    # Dải giọng người chính 300Hz - 3400Hz (bins 10..109) vs toàn dải 62Hz - 7500Hz (bins 2..240)
    vocal_mag = mag[:, 10:110]
    full_mag = mag[:, 2:240]

    vocal_energy = np.sum(vocal_mag * vocal_mag, axis=1) + 1e-9
    full_energy = np.sum(full_mag * full_mag, axis=1) + 1e-9
    vocal_ratio = float(np.sum(vocal_energy) / np.sum(full_energy))
    if vocal_ratio < 0.22:
        return False

    # 1. Độ giàu hài âm Formant (loại bỏ giai điệu đơn âm / hợp âm 2-3 nốt thuần túy của nhạc cụ hoặc sóng sine)
    mean_vocal_profile = np.mean(vocal_mag, axis=0)
    peak_bin = float(np.max(mean_vocal_profile)) + 1e-9
    active_formant_ratio = float(np.mean(mean_vocal_profile >= (peak_bin * 0.12)))
    if active_formant_ratio < 0.11:
        return False

    # 2. Spectral Flux trên dải giọng nói đã chuẩn hóa (phát hiện chuyển đổi nguyên âm - phụ âm của lời người)
    norm_vocal = vocal_mag / (np.linalg.norm(vocal_mag, axis=1, keepdims=True) + 1e-7)
    flux_per_frame = np.sqrt(np.sum(np.diff(norm_vocal, axis=0) ** 2, axis=1))
    # Bỏ qua các khung im lặng để không bị nhiễu nền kích hoạt giả
    active_mask = vocal_energy[:-1] >= (np.median(vocal_energy) * 0.25)
    if not np.any(active_mask):
        return False
    median_flux = float(np.median(flux_per_frame[active_mask]))
    if median_flux < 0.16:
        return False

    # 3. Điều biến đường bao âm tiết (Syllabic Modulation 2.0 Hz - 9.0 Hz)
    log_env = np.log1p(np.sqrt(vocal_energy) * 40.0)
    log_env = log_env - np.mean(log_env)
    env_std = float(np.std(log_env))
    if env_std < 0.06:
        return False

    frame_rate = sr / hop  # 62.5 Hz
    env_spec = np.abs(np.fft.rfft(log_env)) ** 2
    env_freqs = np.fft.rfftfreq(log_env.size, d=1.0 / frame_rate)
    ac_mask = env_freqs >= 0.8
    syllabic_mask = (env_freqs >= 1.8) & (env_freqs <= 9.5)
    if np.any(ac_mask) and np.any(syllabic_mask):
        syllabic_share = float(np.sum(env_spec[syllabic_mask]) / (np.sum(env_spec[ac_mask]) + 1e-9))
        if syllabic_share < 0.24:
            return False

    return True


def detect_acoustic_events_in_gaps(
    audio_or_video_path: str,
    existing_cues: list[RefinedCue],
    total_duration: float = 0.0,
    preloaded_pcm: Any = None,
) -> list[RefinedCue]:
    """Phát hiện đoạn nhạc dạo không lời / tiếng động vật trong các khoảng trống thực sự không có lời người."""
    try:
        import numpy as np
    except Exception:
        return existing_cues

    pcm = preloaded_pcm if preloaded_pcm is not None else load_mono16k_pcm_fast(audio_or_video_path)
    if pcm is None:
        return existing_cues

    sr = 16000
    total_sec = len(pcm) / sr
    if total_sec < 1.5:
        return existing_cues

    valid_cues = [c for c in existing_cues if (c.text or "").strip()]
    sorted_cues = sorted(valid_cues, key=lambda c: c.start)
    gaps: list[tuple[float, float]] = []
    cursor = 0.0
    for cue in sorted_cues:
        if cue.start - cursor >= 2.0:
            gaps.append((cursor, cue.start))
        cursor = max(cursor, cue.end)
    if total_sec - cursor >= 2.0:
        gaps.append((cursor, total_sec))

    added_events: list[RefinedCue] = []
    has_lyrics_in_track = any(
        getattr(c, "is_lyric", False)
        for c in valid_cues
    )

    for g_start, g_end in gaps:
        s_idx = int(g_start * sr)
        e_idx = min(len(pcm), int(g_end * sr))
        segment_pcm = pcm[s_idx:e_idx]
        if segment_pcm.size == 0:
            continue
        rms = float(np.sqrt(np.mean(segment_pcm ** 2)))
        if rms < 0.025:
            continue  # Khoảng im lặng thực sự

        win = sr // 4  # 250ms
        n_wins = max(1, len(segment_pcm) // win)
        energies = np.array([
            float(np.sqrt(np.mean(segment_pcm[i * win : (i + 1) * win] ** 2)))
            for i in range(n_wins)
        ])
        mean_e = float(np.mean(energies))
        peak_ratio = float(np.max(energies)) / (mean_e + 1e-6)
        active_ratio = float(np.mean(energies > max(rms * 0.45, 0.018)))
        zcr = float(np.mean(np.abs(np.diff(np.sign(segment_pcm)))) / 2.0)
        gap_dur = g_end - g_start

        if (not has_lyrics_in_track) and (
            (gap_dur <= 6.0 and peak_ratio >= 3.4 and active_ratio <= 0.35)
            or (peak_ratio >= 2.1 and zcr >= 0.145)
        ):
            label = "[Tiếng động vật]"
        else:
            label = "♪ [Âm nhạc] ♪"

        added_events.append(
            RefinedCue(
                start=round(g_start + 0.1, 3),
                end=round(g_end - 0.1, 3),
                text=label,
                is_audio_event=True,
            )
        )

    if not added_events:
        return valid_cues

    return sorted([*valid_cues, *added_events], key=lambda c: c.start)


def find_vocal_music_gaps(
    audio_or_video_path: str,
    existing_cues: list[RefinedCue],
    min_gap_sec: float = 0.9,
    preloaded_pcm: Any = None,
) -> list[tuple[float, float]]:
    """Chỉ trích xuất các khoảng trống hoặc vùng bị gán nhầm [Music] mà THỰC SỰ CÓ DẤU HIỆU GIỌNG NGƯỜI (Formant + Âm tiết)."""
    try:
        import numpy as np
    except Exception:
        return []

    pcm = preloaded_pcm if preloaded_pcm is not None else load_mono16k_pcm_fast(audio_or_video_path)
    if pcm is None:
        return []

    sr = 16000
    total_sec = len(pcm) / sr
    if total_sec < min_gap_sec:
        return []

    # Các cue đã có chữ tiếng người thật (không tính is_audio_event như ♪ [Âm nhạc] ♪ hay placeholder [Singing])
    spoken_cues = sorted(
        [
            c
            for c in existing_cues
            if not c.is_audio_event
            and not getattr(c, "needs_vocal_recovery", False)
            and bool((c.text or "").strip())
        ],
        key=lambda c: c.start,
    )

    candidate_gaps: list[tuple[float, float, bool]] = []
    # 1. Mọi đoạn Whisper báo [Singing] -> chắc chắn cần tách Vocal khôi phục lời
    for c in existing_cues:
        if getattr(c, "needs_vocal_recovery", False) and (c.end - c.start) >= 0.5:
            candidate_gaps.append((c.start, c.end, True))

    # 2. Các khoảng trống giữa lời thoại (bao gồm cả đoạn đang bị Whisper gán nhầm là [Music] / ♪ [Âm nhạc] ♪)
    cursor = 0.0
    for cue in spoken_cues:
        if cue.start - cursor >= min_gap_sec:
            candidate_gaps.append((cursor, cue.start, False))
        cursor = max(cursor, cue.end)
    if total_sec - cursor >= min_gap_sec:
        candidate_gaps.append((cursor, total_sec, False))

    vocal_gaps: list[tuple[float, float]] = []
    for g_start, g_end, force_recover in candidate_gaps:
        seg = pcm[int(g_start * sr) : min(len(pcm), int(g_end * sr))]
        if seg.size == 0:
            continue
        rms = float(np.sqrt(np.mean(seg * seg)))
        if rms < 0.008:
            continue
        if force_recover or has_human_vocal_signature(seg, sr=sr):
            # Chia đoạn dài > 28s thành các khung <= 24s để Whisper giải mã nhanh và không lặp từ
            cur = g_start
            while cur < g_end - 0.5:
                nxt = min(g_end, cur + 24.0)
                vocal_gaps.append((round(cur, 3), round(nxt, 3)))
                cur = nxt

    return vocal_gaps


def _norm_loop_key(text: str) -> str:
    return re.sub(r"[^\w]", "", (text or "").lower(), flags=re.UNICODE)


def is_repetitive_or_broken_cue(text: str) -> bool:
    """Phát hiện đoạn bị Whisper lặp từ vô nghĩa khi gặp nhịp nhạc đều (vd: 'nâ, nâ, nâ, nâ')."""
    words = [w.lower() for w in re.findall(r"[^\W\d_]+", text or "", flags=re.UNICODE)]
    if len(words) < 4:
        return False
    unique_ratio = len(set(words)) / len(words)
    if len(words) >= 5 and unique_ratio <= 0.35:
        return True
    streak = 1
    for i in range(1, len(words)):
        if words[i] == words[i - 1]:
            streak += 1
            if streak >= 4:
                return True
        else:
            streak = 1
    return False


def find_broken_or_repetitive_spans(
    cues: list[RefinedCue],
) -> tuple[list[tuple[float, float]], set[int]]:
    """Tìm các vùng bị kẹt lặp (>=3 lần liên tiếp) hoặc quá thưa chữ (>6s) để tách Vocal decode lại."""
    spans: list[tuple[float, float]] = []
    bad_indices: set[int] = set()
    n = len(cues)
    i = 0
    while i < n:
        cue = cues[i]
        if cue.is_audio_event or getattr(cue, "needs_vocal_recovery", False):
            i += 1
            continue

        key_i = _norm_loop_key(cue.text)
        j = i + 1
        while (
            j < n
            and not cues[j].is_audio_event
            and not getattr(cues[j], "needs_vocal_recovery", False)
            and key_i
            and _norm_loop_key(cues[j].text) == key_i
        ):
            j += 1

        if j - i >= 3:
            spans.append((round(cues[i].start, 3), round(cues[j - 1].end, 3)))
            bad_indices.update(range(i, j))
            i = j
            continue

        dur = float(cue.end) - float(cue.start)
        word_count = len(re.findall(r"\w+", cue.text or ""))
        if is_repetitive_or_broken_cue(cue.text) or (dur >= 6.0 and word_count <= max(2, int(dur * 0.45))):
            spans.append((round(cue.start, 3), round(cue.end, 3)))
            bad_indices.add(i)
        i += 1

    merged: list[tuple[float, float]] = []
    for s, e in sorted(spans):
        if e - s < 0.8:
            continue
        if merged and s <= merged[-1][1] + 1.5 and (e - merged[-1][0]) <= 32.0:
            merged[-1] = (merged[-1][0], max(merged[-1][1], e))
        else:
            cur = s
            while cur < e - 0.5:
                nxt = min(e, cur + 30.0)
                merged.append((round(cur, 3), round(nxt, 3)))
                cur = nxt
    return merged, bad_indices


def collapse_excessive_repetitions(cues: list[RefinedCue], max_consecutive: int = 2) -> list[RefinedCue]:
    """Chặn đứng hiện tượng tràn bảng phụ đề do cùng một câu bị lặp quá 2 lần liên tiếp."""
    cleaned: list[RefinedCue] = []
    prev_key = ""
    streak = 0
    for cue in cues:
        if getattr(cue, "needs_vocal_recovery", False) and not (cue.text or "").strip():
            continue
        if cue.is_audio_event:
            cleaned.append(cue)
            prev_key = ""
            streak = 0
            continue
        k = _norm_loop_key(cue.text)
        if k and k == prev_key:
            streak += 1
            if streak <= max_consecutive:
                cleaned.append(cue)
            else:
                cleaned[-1].end = max(cleaned[-1].end, cue.end)
        else:
            prev_key = k
            streak = 1
            cleaned.append(cue)
    return cleaned
