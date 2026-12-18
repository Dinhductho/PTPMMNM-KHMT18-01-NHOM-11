"""Mo-dun tang do chinh xac giong doc niu/nhanh/khong ro tu & nhan dien Am nhac / Tieng dong vat - Van Dinh Ninh (Nhiem vu 1 & 2)."""

from __future__ import annotations

import re
from dataclasses import dataclass
from typing import Any

MUSIC_ONLY_PATTERNS = re.compile(
    r"^(\[?\s*(music|singing|instrumental|melody|song|music playing|upbeat music|soft music|nhạc|âm nhạc|nhạc nền)\s*\]?|\(\s*(music|singing|instrumental|music playing)\s*\)|[♪♫♬\s.,!?-]+)$",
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


def classify_audio_event(raw_text: str, no_speech_prob: float = 0.0) -> str | None:
    """Nhan dien the su kien am thanh thuc su; KHONG nuot loi bai hat tieng Anh thanh [Am nhac] hay [Tieng dong vat]."""
    cleaned = raw_text.strip()
    if not cleaned:
        return None

    is_bracketed = bool(BRACKETED_TAG_RE.match(cleaned))
    if is_bracketed or PURE_ANIMAL_ONOMATOPOEIA_RE.match(cleaned):
        for pattern, label in ANIMAL_MAP:
            if pattern.search(cleaned):
                return label

    if "♪" in cleaned or "♫" in cleaned or "♬" in cleaned:
        inner = cleaned.strip(MUSIC_WRAPPER_CHARS).strip()
        if not inner or MUSIC_ONLY_PATTERNS.fullmatch(inner):
            return "♪ [Âm nhạc] ♪"
        # Ben trong la loi bai hat co chu that -> tra None de giu lai va dich sang tieng Viet!
        return None

    if MUSIC_ONLY_PATTERNS.fullmatch(cleaned):
        return "♪ [Âm nhạc] ♪"

    if no_speech_prob >= 0.78 and re.fullmatch(r"(la|na|oh|ooh|hmm|mm)[\s,!-]*((la|na|oh|ooh|hmm|mm)[\s,!-]*)*", cleaned, re.IGNORECASE):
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

        is_lyric_cue = ("♪" in raw_text or "♫" in raw_text or "♬" in raw_text)
        raw_text = raw_text.strip(MUSIC_WRAPPER_CHARS).strip()
        if not raw_text:
            continue

        words = getattr(seg, "words", None)
        duration = float(seg.end) - float(seg.start)

        if words and (len(words) > max_words_per_cue or duration > max_cue_duration):
            chunk_words: list[str] = []
            chunk_start: float | None = None
            chunk_end: float = float(seg.start)

            for w in words:
                w_text = getattr(w, "word", "").strip(MUSIC_WRAPPER_CHARS).strip()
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
            clean_text = normalize_fast_or_slurred_text(raw_text)
            if clean_text:
                refined.append(
                    RefinedCue(
                        start=float(seg.start),
                        end=max(float(seg.end), float(seg.start) + 0.3),
                        text=clean_text,
                        is_lyric=is_lyric_cue,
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
    has_lyrics_in_track = any(
        (not c.is_audio_event) or getattr(c, "is_lyric", False) or ("Âm nhạc" in c.text)
        for c in existing_cues
    )

    for g_start, g_end in gaps:
        s_idx = int(g_start * sr)
        e_idx = min(len(pcm), int(g_end * sr))
        segment_pcm = pcm[s_idx:e_idx]
        rms = float(np.sqrt(np.mean(segment_pcm ** 2)))
        if rms < 0.025:
            continue  # Khoang im lang thuc su

        # Phan biet nhac / hat lien tuc vs tieng sua/keu roi rac:
        # Chi gan [Tieng dong vat] khi la xung dot ngot cuc nhon va thua thot (active_ratio <= 0.35, peak_ratio >= 3.2),
        # tuyet doi KHONG gan nham [Tieng dong vat] cho nen nhac/trong/giong hat!
        win = sr // 4  # 250ms
        n_wins = max(1, len(segment_pcm) // win)
        energies = np.array([
            float(np.sqrt(np.mean(segment_pcm[i * win : (i + 1) * win] ** 2)))
            for i in range(n_wins)
        ])
        mean_e = float(np.mean(energies))
        peak_ratio = float(np.max(energies)) / (mean_e + 1e-6)
        active_ratio = float(np.mean(energies > max(rms * 0.45, 0.018)))
        gap_dur = g_end - g_start

        if (not has_lyrics_in_track) and gap_dur <= 6.0 and peak_ratio >= 3.4 and active_ratio <= 0.35:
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


def find_vocal_music_gaps(
    audio_or_video_path: str, existing_cues: list[RefinedCue], min_gap_sec: float = 0.9
) -> list[tuple[float, float]]:
    """Tìm mọi khoảng trống >= 0.9s có tín hiệu giọng nói/hát thực tế bị Whisper VAD bỏ sót."""
    try:
        import av
        import numpy as np
    except Exception:
        return []

    try:
        container = av.open(audio_or_video_path)
        audio_streams = [s for s in container.streams if s.type == "audio"]
        if not audio_streams:
            container.close()
            return []
        resampler = av.AudioResampler(format="s16", layout="mono", rate=16000)
        chunks = [
            rframe.to_ndarray().reshape(-1)
            for frame in container.decode(audio_streams[0])
            for rframe in resampler.resample(frame)
        ]
        container.close()
        if not chunks:
            return []
        pcm = np.concatenate(chunks).astype(np.float32) / 32768.0
    except Exception:
        return []

    sr = 16000
    total_sec = len(pcm) / sr
    if total_sec < min_gap_sec:
        return []

    spoken_cues = sorted(
        [c for c in existing_cues if not c.is_audio_event], key=lambda c: c.start
    )
    raw_gaps: list[tuple[float, float]] = []
    cursor = 0.0
    for cue in spoken_cues:
        if cue.start - cursor >= min_gap_sec:
            raw_gaps.append((cursor, cue.start))
        cursor = max(cursor, cue.end)
    if total_sec - cursor >= min_gap_sec:
        raw_gaps.append((cursor, total_sec))

    active_gaps: list[tuple[float, float]] = []
    for g_start, g_end in raw_gaps:
        seg = pcm[int(g_start * sr) : min(len(pcm), int(g_end * sr))]
        if len(seg) == 0:
            continue
        rms = float(np.sqrt(np.mean(seg ** 2)))
        if rms >= 0.008:
            active_gaps.append((round(g_start, 3), round(g_end, 3)))
    return active_gaps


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
    # Lặp liên tiếp cùng 1 từ ngắn >= 4 lần ("na na na na")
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
        if cue.is_audio_event:
            i += 1
            continue

        key_i = _norm_loop_key(cue.text)
        j = i + 1
        while j < n and not cues[j].is_audio_event and key_i and _norm_loop_key(cues[j].text) == key_i:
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

    # Gộp các span liền kề cách nhau < 1.5s và cắt tối đa <= 35s mỗi mảnh để Whisper decode tối ưu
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
                # Kéo nhẹ mốc end của cue giữ lại cuối cùng nếu liên tiếp
                cleaned[-1].end = max(cleaned[-1].end, cue.end)
        else:
            prev_key = k
            streak = 1
            cleaned.append(cue)
    return cleaned
