"""Mo-dun tang do chinh xac giong doc niu/nhanh/khong ro tu & nhan dien Am nhac / Tieng dong vat - Van Dinh Ninh (Nhiem vu 1 & 2)."""

from __future__ import annotations

import re
from dataclasses import dataclass
from typing import Any

MUSIC_PATTERNS = re.compile(
    r"(\[?\s*(music|singing|instrumental|melody|song|nhạc|âm nhạc|hát)\s*\]?|\(\s*(music|singing|instrumental)\s*\)|^[♪♫♬\s]+$)",
    re.IGNORECASE,
)

ANIMAL_MAP: list[tuple[re.Pattern[str], str]] = [
    (re.compile(r"\[?\(?\b(bark|barking|dog|woof|arf|gâu)\b\)?\]?", re.IGNORECASE), "[Tiếng động vật: Tiếng chó sủa]"),
    (re.compile(r"\[?\(?\b(meow|meowing|cat|purr|meo)\b\)?\]?", re.IGNORECASE), "[Tiếng động vật: Tiếng mèo kêu]"),
    (re.compile(r"\[?\(?\b(chirp|chirping|bird|tweet|singing birds)\b\)?\]?", re.IGNORECASE), "[Tiếng động vật: Tiếng chim hót]"),
    (re.compile(r"\[?\(?\b(rooster|crow|crowing|chicken|cluck)\b\)?\]?", re.IGNORECASE), "[Tiếng động vật: Tiếng gà gáy]"),
    (re.compile(r"\[?\(?\b(moo|cow|animal|roar|growl)\b\)?\]?", re.IGNORECASE), "[Tiếng động vật]"),
]

# Lap tu / niu am khi nguoi noi nhanh hoac vap (vi du: "uh uh hello hello" -> "hello")
STUTTER_WORD_RE = re.compile(r"\b(\w+)(\s+\1\b){1,3}", re.IGNORECASE)
FILLER_NOISE_RE = re.compile(r"\b(uh+|um+|erm+|hmm+)\b[,\s]*", re.IGNORECASE)


@dataclass
class RefinedCue:
    start: float
    end: float
    text: str
    is_audio_event: bool = False


def get_accurate_whisper_kwargs() -> dict[str, Any]:
    """Tham so Whisper toi uu cho nguoi doc niu chu, noi nhanh hoac phat am khong ro tu."""
    return {
        "beam_size": 3,
        "best_of": 3,
        "temperature": (0.0, 0.2, 0.4),
        "vad_filter": True,
        "vad_parameters": {
            "threshold": 0.35,
            "min_speech_duration_ms": 150,
            "min_silence_duration_ms": 250,
            "speech_pad_ms": 250,
        },
        "word_timestamps": True,
        "condition_on_previous_text": True,
        "compression_ratio_threshold": 2.2,
        "no_speech_threshold": 0.7,
    }


def classify_audio_event(raw_text: str, no_speech_prob: float = 0.0) -> str | None:
    """Nhan dien doan am thanh chua Am nhac hoac Tieng dong vat de xuat nhan van ban tuong ung."""
    cleaned = raw_text.strip()
    if not cleaned:
        return None

    for pattern, label in ANIMAL_MAP:
        # Chi gan nhan dong vat khi nam trong ngoac [barking]/(meow) hoac cau ngan mo ta am thanh
        if ("[" in cleaned or "(" in cleaned or len(cleaned.split()) <= 3) and pattern.search(cleaned):
            return label

    if "♪" in cleaned or "♫" in cleaned:
        inner = cleaned.strip("♪♫♬ ").strip()
        if not inner or MUSIC_PATTERNS.search(inner):
            return "♪ [Âm nhạc] ♪"
        return f"♪ {inner} ♪"

    if ("[" in cleaned or "(" in cleaned or len(cleaned.split()) <= 3) and MUSIC_PATTERNS.fullmatch(cleaned):
        return "♪ [Âm nhạc] ♪"

    # Truong hop Whisper ghi nhan am thanh nen co xac suat khong phai loi thoai cao kem tu khoa nhac
    if no_speech_prob >= 0.55 and re.search(r"\b(la la|na na|oh oh|music)\b", cleaned, re.IGNORECASE):
        return "♪ [Âm nhạc] ♪"

    return None


def normalize_fast_or_slurred_text(text: str) -> str:
    """Lam sach van ban khi nguoi doc niu tu, lap am hoac noi nhanh dinh chu."""
    cleaned = FILLER_NOISE_RE.sub("", text)
    cleaned = STUTTER_WORD_RE.sub(r"\1", cleaned)
    cleaned = re.sub(r"\s{2,}", " ", cleaned)
    cleaned = re.sub(r"\s+([,.;!?])", r"\1", cleaned)
    return cleaned.strip()


def refine_and_split_segments(
    segments: Any, max_words_per_cue: int = 16, max_cue_duration: float = 6.5
) -> list[RefinedCue]:
    """Tach cau thong minh theo word_timestamps khi nguoi noi doc qua nhanh lien tuc khong nghi."""
    refined: list[RefinedCue] = []

    for seg in segments:
        raw_text = getattr(seg, "text", "").strip()
        no_speech_prob = float(getattr(seg, "no_speech_prob", 0.0) or 0.0)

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

        words = getattr(seg, "words", None)
        duration = float(seg.end) - float(seg.start)

        if words and (len(words) > max_words_per_cue or duration > max_cue_duration):
            chunk_words: list[str] = []
            chunk_start: float | None = None
            chunk_end: float = float(seg.start)

            for w in words:
                w_text = getattr(w, "word", "").strip()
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
                        )
                    )
        else:
            clean_text = normalize_fast_or_slurred_text(raw_text)
            if clean_text:
                refined.append(
                    RefinedCue(
                        start=float(seg.start),
                        end=max(float(seg.end), float(seg.start) + 0.3),
                        text=clean_text,
                    )
                )

    return refined


def detect_acoustic_events_in_gaps(
    audio_or_video_path: str, existing_cues: list[RefinedCue], total_duration: float = 0.0
) -> list[RefinedCue]:
    """Phat hien doan nhac nen / tieng dong vat trong khoang khong co loi thoai bang phan tich pho nang luong."""
    try:
        import av
        import numpy as np
    except Exception:
        return existing_cues

    try:
        container = av.open(audio_or_video_path)
        audio_streams = [s for s in container.streams if s.type == "audio"]
        if not audio_streams:
            container.close()
            return existing_cues

        resampler = av.AudioResampler(format="s16", layout="mono", rate=16000)
        samples_list = []
        for frame in container.decode(audio_streams[0]):
            for rframe in resampler.resample(frame):
                arr = rframe.to_ndarray().reshape(-1)
                samples_list.append(arr)
        container.close()
        if not samples_list:
            return existing_cues

        pcm = np.concatenate(samples_list).astype(np.float32) / 32768.0
    except Exception:
        return existing_cues

    sr = 16000
    total_sec = len(pcm) / sr
    if total_sec < 1.5:
        return existing_cues

    # Tim cac khoang trong >= 2.0 giay giua cac cau thoai ma co nang luong am thanh cao
    sorted_cues = sorted(existing_cues, key=lambda c: c.start)
    gaps: list[tuple[float, float]] = []
    cursor = 0.0
    for cue in sorted_cues:
        if cue.start - cursor >= 2.0:
            gaps.append((cursor, cue.start))
        cursor = max(cursor, cue.end)
    if total_sec - cursor >= 2.0:
        gaps.append((cursor, total_sec))

    added_events: list[RefinedCue] = []
    for g_start, g_end in gaps:
        s_idx = int(g_start * sr)
        e_idx = min(len(pcm), int(g_end * sr))
        segment_pcm = pcm[s_idx:e_idx]
        rms = float(np.sqrt(np.mean(segment_pcm ** 2)))
        if rms < 0.025:
            continue  # Khoang im lang thuc su

        # Phan biet am nhac (pho dieu hoa on dinh, ZCR vua phai) vs tieng dong vat (xung nang luong dot ngot / tan so cao)
        win = sr // 4  # 250ms
        n_wins = max(1, len(segment_pcm) // win)
        energies = [
            float(np.sqrt(np.mean(segment_pcm[i * win : (i + 1) * win] ** 2)))
            for i in range(n_wins)
        ]
        peak_ratio = max(energies) / (np.mean(energies) + 1e-6)
        zcr = float(np.mean(np.abs(np.diff(np.sign(segment_pcm)))) / 2.0)

        if peak_ratio > 1.85 or zcr > 0.14:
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
        return existing_cues

    merged = sorted([*existing_cues, *added_events], key=lambda c: c.start)
    return merged
