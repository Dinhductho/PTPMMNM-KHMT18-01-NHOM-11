"""Mô-đun lọc nhạc nền & nhận diện Âm nhạc / Tiếng động vật bằng Faster-Whisper VAD.

Giải pháp theo hướng gọn nhẹ, không cần cài thêm công cụ tách nhạc:
- Bật bộ lọc hoạt động giọng nói: vad_filter=True
- Tham số VAD chặt chẽ: min_speech_duration_ms=500, min_silence_duration_ms=700
- Tắt condition_on_previous_text=False để chặn mô hình tự đoán mò/bịa chữ từ đoạn nhạc trước
- Tăng no_speech_threshold=0.7 để loại bỏ đoạn nhạc nền và tiếng rời rạc
- Khi gặp khoảng có năng lượng âm thanh (nhạc nền, tiếng người kèm nhạc bị VAD lọc / đánh dấu)
  hoặc thẻ âm thanh động vật/âm nhạc -> mặc định xuất nhãn "♪ [Âm nhạc] ♪" hoặc "[Tiếng động vật: ...]".

Có thể chạy trực tiếp từ CLI:
    python python-api/musicAndAnimal.py <duong_dan_audio_hoac_video>
"""

from __future__ import annotations

import os
import re
import sys
from dataclasses import dataclass
from pathlib import Path
from typing import Any, Callable

MUSIC_LABEL = "♪ [Âm nhạc] ♪"
ANIMAL_DEFAULT_LABEL = "[Tiếng động vật]"

_MUSIC_ONLY_RE = re.compile(
    r"^(\[?\s*(music|singing|instrumental|melody|song|music playing|upbeat music|soft music|"
    r"background music|nhạc|âm nhạc|nhạc nền)\s*\]?|"
    r"\(\s*(music|singing|instrumental|music playing|background music)\s*\)|"
    r"[♪♫♬\s.,!?-]+)$",
    re.IGNORECASE,
)

_ANIMAL_PATTERNS: tuple[tuple[re.Pattern[str], str], ...] = (
    (re.compile(r"\b(bark|barking|dog|woof|arf)\b", re.IGNORECASE), "[Tiếng động vật: Tiếng chó sủa]"),
    (re.compile(r"\b(meow|meowing|cat|purr)\b", re.IGNORECASE), "[Tiếng động vật: Tiếng mèo kêu]"),
    (re.compile(r"\b(chirp|chirping|bird|tweet|singing birds)\b", re.IGNORECASE), "[Tiếng động vật: Tiếng chim hót]"),
    (re.compile(r"\b(rooster|crow|crowing|chicken|cluck)\b", re.IGNORECASE), "[Tiếng động vật: Tiếng gà gáy]"),
    (re.compile(r"\b(moo|cow|animal|roar|growl)\b", re.IGNORECASE), ANIMAL_DEFAULT_LABEL),
)

_BRACKETED_RE = re.compile(r"^[\[(].+[\])]$")
_PURE_ANIMAL_SOUND_RE = re.compile(
    r"^(woof|arf|meow|chirp|tweet|moo|cock-a-doodle-doo)"
    r"(\s+(woof|arf|meow|chirp|tweet|moo))*[!.?]*$",
    re.IGNORECASE,
)
_HALLUCINATED_VOCAL_RE = re.compile(
    r"^(la|na|oh|ooh|ah|aah|eh|uh|um|hmm|mm|yeah|yea|hey|yo|ha|da)"
    r"([\s,!.-]+(la|na|oh|ooh|ah|aah|eh|uh|um|hmm|mm|yeah|yea|hey|yo|ha|da))*[\s.!?,]*$",
    re.IGNORECASE,
)


@dataclass
class AudioSegment:
    """Một dòng phụ đề sau khi lọc nhạc nền & nhận diện âm nhạc/động vật."""

    start: float
    end: float
    text: str
    is_event: bool = False
    event_type: str = "speech"  # "speech" | "music" | "animal"


def get_vad_transcribe_kwargs(extra_kwargs: dict[str, Any] | None = None) -> dict[str, Any]:
    """Trả về cấu hình Faster-Whisper chuẩn lọc nhạc nền theo yêu cầu.

    - vad_filter=True
    - vad_parameters=dict(min_speech_duration_ms=500, min_silence_duration_ms=700)
    - condition_on_previous_text=False
    - no_speech_threshold=0.7
    """
    opts: dict[str, Any] = {
        "vad_filter": True,
        "vad_parameters": {
            "min_speech_duration_ms": 500,
            "min_silence_duration_ms": 700,
        },
        "condition_on_previous_text": False,
        "no_speech_threshold": 0.7,
    }
    if extra_kwargs:
        merged_vad = dict(opts["vad_parameters"])
        if isinstance(extra_kwargs.get("vad_parameters"), dict):
            merged_vad.update(extra_kwargs["vad_parameters"])
        opts.update(extra_kwargs)
        opts["vad_filter"] = True
        opts["vad_parameters"] = merged_vad
        opts["condition_on_previous_text"] = False
        opts["no_speech_threshold"] = 0.7
    return opts


def classify_music_or_animal(
    raw_text: str,
    no_speech_prob: float = 0.0,
    no_speech_threshold: float = 0.7,
) -> tuple[str, str] | None:
    """Phân loại segment thành ('music', MUSIC_LABEL) hoặc ('animal', '[Tiếng động vật...]').

    Trả về None nếu là lời thoại rõ ràng bình thường.
    """
    cleaned = (raw_text or "").strip()
    if not cleaned:
        return None

    is_bracketed = bool(_BRACKETED_RE.match(cleaned))
    if is_bracketed or _PURE_ANIMAL_SOUND_RE.match(cleaned):
        for pattern, label in _ANIMAL_PATTERNS:
            if pattern.search(cleaned):
                return ("animal", label)

    # Nếu có nốt nhạc kèm chữ (thường là lời hát/tiếng người lẫn nhạc) hoặc chỉ có nhạc -> mặc định in Âm nhạc
    if "♪" in cleaned or "♫" in cleaned or "♬" in cleaned:
        return ("music", MUSIC_LABEL)

    if _MUSIC_ONLY_RE.fullmatch(cleaned):
        return ("music", MUSIC_LABEL)

    # Khi model nghi ngờ không phải lời thoại (no_speech_prob >= 0.7) -> coi là nhạc nền thay vì bịa chữ
    if float(no_speech_prob or 0.0) >= no_speech_threshold:
        return ("music", MUSIC_LABEL)

    # Tiếng ngân nga / tiếng đệm ngắn giữa nhạc ("oh oh", "la la", "hmm")
    if _HALLUCINATED_VOCAL_RE.fullmatch(cleaned):
        return ("music", MUSIC_LABEL)

    return None


def _decode_pcm_mono_16k(media_path: str | Path) -> tuple[Any | None, float]:
    """Đọc toàn bộ luồng âm thanh về mảng numpy float32 mono 16kHz (dùng PyAV có sẵn)."""
    try:
        import av
        import numpy as np
    except Exception:
        return None, 0.0

    try:
        container = av.open(str(media_path))
        audio_streams = [s for s in container.streams if s.type == "audio"]
        if not audio_streams:
            container.close()
            return None, 0.0

        resampler = av.AudioResampler(format="s16", layout="mono", rate=16000)
        chunks: list[Any] = []
        for frame in container.decode(audio_streams[0]):
            for rframe in resampler.resample(frame):
                chunks.append(rframe.to_ndarray().reshape(-1))
        container.close()
        if not chunks:
            return None, 0.0
        pcm = np.concatenate(chunks).astype(np.float32) / 32768.0
        return pcm, round(len(pcm) / 16000.0, 3)
    except Exception:
        return None, 0.0


def _segment_has_background_music(pcm: Any, start_sec: float, end_sec: float, sr: int = 16000) -> bool:
    """Ước lượng nhanh xem đoạn speech có đang lẫn nền nhạc liên tục không.

    Nói bình thường có các khoảng lặng ngắt từ rõ rệt (năng lượng tối thiểu thấp).
    Khi có nhạc nền liên tục kèm tiếng người thoảng qua, mức năng lượng nền (percentile 20)
    và tỷ lệ khung âm thanh hoạt động sẽ cao đều suốt đoạn.
    """
    if pcm is None:
        return False
    try:
        import numpy as np
    except Exception:
        return False

    s_idx = max(0, int(start_sec * sr))
    e_idx = min(len(pcm), int(end_sec * sr))
    seg = pcm[s_idx:e_idx]
    if len(seg) < int(0.4 * sr):
        return False

    win = int(0.1 * sr)  # 100ms
    n_wins = len(seg) // win
    if n_wins < 4:
        return False

    energies = np.array(
        [float(np.sqrt(np.mean(seg[i * win : (i + 1) * win] ** 2))) for i in range(n_wins)],
        dtype=np.float32,
    )
    mean_e = float(np.mean(energies))
    if mean_e < 0.03:
        return False

    floor_e = float(np.percentile(energies, 20))
    peak_e = float(np.max(energies))
    dynamic_ratio = floor_e / (peak_e + 1e-6)
    sustained_ratio = float(np.mean(energies > 0.028))
    return floor_e >= 0.025 and dynamic_ratio >= 0.32 and sustained_ratio >= 0.82


def fill_music_and_animal_gaps(
    media_path: str | Path,
    segments: list[AudioSegment],
    min_gap_sec: float = 1.5,
    rms_threshold: float = 0.025,
    pcm_data: Any | None = None,
    total_duration: float = 0.0,
) -> list[AudioSegment]:
    """Chèn nhãn ♪ [Âm nhạc] ♪ hoặc [Tiếng động vật] vào các khoảng có âm thanh mà VAD đã lọc bỏ."""
    if pcm_data is None:
        pcm_data, total_duration = _decode_pcm_mono_16k(media_path)
    if pcm_data is None or total_duration < min_gap_sec:
        return segments

    try:
        import numpy as np
    except Exception:
        return segments

    sr = 16000
    sorted_segs = sorted(segments, key=lambda s: s.start)
    gaps: list[tuple[float, float]] = []
    cursor = 0.0
    for seg in sorted_segs:
        if seg.start - cursor >= min_gap_sec:
            gaps.append((cursor, seg.start))
        cursor = max(cursor, seg.end)
    if total_duration - cursor >= min_gap_sec:
        gaps.append((cursor, total_duration))

    added: list[AudioSegment] = []
    for g_start, g_end in gaps:
        s_idx = max(0, int(g_start * sr))
        e_idx = min(len(pcm_data), int(g_end * sr))
        chunk = pcm_data[s_idx:e_idx]
        if len(chunk) == 0:
            continue
        rms = float(np.sqrt(np.mean(chunk ** 2)))
        if rms < rms_threshold:
            continue

        win = sr // 4  # 250ms
        n_wins = max(1, len(chunk) // win)
        energies = np.array(
            [float(np.sqrt(np.mean(chunk[i * win : (i + 1) * win] ** 2))) for i in range(n_wins)],
            dtype=np.float32,
        )
        mean_e = float(np.mean(energies))
        peak_ratio = float(np.max(energies)) / (mean_e + 1e-6)
        active_ratio = float(np.mean(energies > max(rms * 0.45, 0.018)))
        gap_dur = g_end - g_start

        if gap_dur <= 6.0 and peak_ratio >= 3.4 and active_ratio <= 0.35:
            event_type = "animal"
            label = ANIMAL_DEFAULT_LABEL
        else:
            event_type = "music"
            label = MUSIC_LABEL

        added.append(
            AudioSegment(
                start=round(g_start + 0.05, 3),
                end=round(max(g_start + 0.5, g_end - 0.05), 3),
                text=label,
                is_event=True,
                event_type=event_type,
            )
        )

    if not added:
        return sorted_segs
    return merge_adjacent_music_events(sorted([*sorted_segs, *added], key=lambda s: s.start))


def merge_adjacent_music_events(segments: list[AudioSegment], max_gap_sec: float = 0.6) -> list[AudioSegment]:
    """Gộp các nhãn ♪ [Âm nhạc] ♪ liền kề nhau cho phụ đề gọn gàng."""
    if not segments:
        return []
    merged: list[AudioSegment] = [segments[0]]
    for seg in segments[1:]:
        prev = merged[-1]
        if (
            prev.is_event
            and seg.is_event
            and prev.event_type == seg.event_type
            and prev.text == seg.text
            and (seg.start - prev.end) <= max_gap_sec
        ):
            prev.end = max(prev.end, seg.end)
        else:
            merged.append(seg)
    return merged


def detect_music_and_animal(
    model: Any,
    audio_path: str | Path,
    *,
    source_lang: str | None = None,
    beam_size: int = 2,
    detect_gaps: bool = True,
    replace_speech_with_music_when_noisy: bool = True,
    detect_events: bool = True,
    on_transcribe_progress: Callable[[float], None] | None = None,
    extra_whisper_kwargs: dict[str, Any] | None = None,
) -> tuple[list[AudioSegment], str, float]:
    """Hàm chính gọi từ main.py để xử lý âm thanh có nhạc nền / tiếng động vật.

    1. Gọi Faster-Whisper với:
       - vad_filter=True
       - vad_parameters=dict(min_speech_duration_ms=500, min_silence_duration_ms=700)
       - condition_on_previous_text=False
       - no_speech_threshold=0.7
    2. Segment là nhạc / động vật / tiếng người lẫn nhạc nền / no_speech_prob >= 0.7 ->
       mặc định chuyển thành "♪ [Âm nhạc] ♪" hoặc "[Tiếng động vật: ...]".
    3. Quét các khoảng trống bị VAD lọc mà vẫn có âm thanh (nhạc nền / tiếng động vật)
       để xuất nhãn đầy đủ đúng mốc thời gian.

    Trả về: (danh_sach_AudioSegment, ngon_ngu_chinh, tong_thoi_luong_giay)
    """
    whisper_kwargs = get_vad_transcribe_kwargs(
        {
            "beam_size": beam_size,
            **(extra_whisper_kwargs or {}),
        }
    )
    if source_lang and source_lang not in ("auto", "mixed"):
        whisper_kwargs["language"] = source_lang

    raw_segments_iter, info = model.transcribe(str(audio_path), **whisper_kwargs)
    detected_lang = str(getattr(info, "language", None) or "auto")
    total_duration = float(getattr(info, "duration", 0.0) or 0.0)
    raw_segments = []
    for raw_segment in raw_segments_iter:
        raw_segments.append(raw_segment)
        if on_transcribe_progress and total_duration > 0:
            segment_end = float(getattr(raw_segment, "end", 0.0) or 0.0)
            on_transcribe_progress(min(0.99, max(0.0, segment_end / total_duration)))
    if on_transcribe_progress:
        on_transcribe_progress(1.0)

    pcm_data: Any | None = None
    if detect_events and (detect_gaps or replace_speech_with_music_when_noisy):
        pcm_data, decoded_dur = _decode_pcm_mono_16k(audio_path)
        if decoded_dur > total_duration:
            total_duration = decoded_dur

    processed: list[AudioSegment] = []
    for seg in raw_segments:
        start = round(float(getattr(seg, "start", 0.0) or 0.0), 3)
        end = round(max(start + 0.3, float(getattr(seg, "end", start + 0.3) or start + 0.3)), 3)
        raw_text = str(getattr(seg, "text", "") or "").strip()
        no_speech_prob = float(getattr(seg, "no_speech_prob", 0.0) or 0.0)

        if not raw_text:
            continue

        if not detect_events:
            processed.append(
                AudioSegment(start=start, end=end, text=raw_text, is_event=False, event_type="speech")
            )
            continue

        classified = classify_music_or_animal(raw_text, no_speech_prob=no_speech_prob)
        if classified is not None:
            ev_type, ev_label = classified
            processed.append(
                AudioSegment(start=start, end=end, text=ev_label, is_event=True, event_type=ev_type)
            )
            continue

        # Nếu đoạn lời ngắn thoảng qua nằm giữa nhạc nền liên tục -> mặc định in ♪ [Âm nhạc] ♪
        word_count = len(re.findall(r"\w+", raw_text, flags=re.UNICODE))
        if (
            replace_speech_with_music_when_noisy
            and pcm_data is not None
            and _segment_has_background_music(pcm_data, start, end)
            and (no_speech_prob >= 0.4 or word_count <= 6)
        ):
            processed.append(
                AudioSegment(start=start, end=end, text=MUSIC_LABEL, is_event=True, event_type="music")
            )
            continue

        processed.append(
            AudioSegment(start=start, end=end, text=raw_text, is_event=False, event_type="speech")
        )

    if detect_events and detect_gaps:
        processed = fill_music_and_animal_gaps(
            audio_path,
            processed,
            pcm_data=pcm_data,
            total_duration=total_duration,
        )
    else:
        processed = merge_adjacent_music_events(sorted(processed, key=lambda s: s.start))

    return processed, detected_lang, round(total_duration, 3)


def _cli_main() -> int:
    if hasattr(sys.stdout, "reconfigure"):
        sys.stdout.reconfigure(encoding="utf-8", errors="replace")

    if len(sys.argv) < 2:
        print("Cach dung: python python-api/musicAndAnimal.py <audio_or_video_path>")
        return 1

    target = Path(sys.argv[1]).resolve()
    if not target.is_file():
        print(f"Khong tim thay tep: {target}", file=sys.stderr)
        return 1

    from faster_whisper import WhisperModel

    model_size = os.environ.get("WHISPER_MODEL_SIZE", "small")
    device = os.environ.get("WHISPER_DEVICE", "cpu")
    compute_type = os.environ.get("WHISPER_COMPUTE_TYPE", "int8")
    model = WhisperModel(model_size, device=device, compute_type=compute_type)

    segs, lang, duration = detect_music_and_animal(model, target)
    print(f"Ngôn ngữ: {lang} | Thời lượng: {duration:.2f}s | Số dòng: {len(segs)}")
    for seg in segs:
        print(f"[{seg.start:.2f}s -> {seg.end:.2f}s] {seg.text}")
    return 0


if __name__ == "__main__":
    raise SystemExit(_cli_main())
