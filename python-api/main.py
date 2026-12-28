import os
import re
import shutil
import socket
import subprocess
import sys
import threading
import time
import urllib.error
import urllib.request
import uuid
from dataclasses import dataclass
from pathlib import Path
from typing import Any, Callable

PROJECT_ROOT = Path(__file__).resolve().parent.parent
API_ROOT = Path(__file__).resolve().parent
WEB_ROOT = PROJECT_ROOT / "web-php"
VENV_PYTHON = API_ROOT / ".venv" / "Scripts" / "python.exe"

if __name__ == "__main__" and VENV_PYTHON.is_file():
    current_python = Path(sys.executable).resolve()
    if current_python != VENV_PYTHON.resolve():
        raise SystemExit(
            subprocess.call(
                [str(VENV_PYTHON), str(Path(__file__).resolve()), *sys.argv[1:]],
                cwd=API_ROOT,
            )
        )

from deep_translator import GoogleTranslator, MyMemoryTranslator
from fastapi import BackgroundTasks, FastAPI, HTTPException
from faster_whisper import BatchedInferencePipeline, WhisperModel
from pydantic import BaseModel

import db as subtitle_db
from en_vi_enhancer import (
    build_plain_txt_transcript,
    needs_retry_translation,
    polish_vietnamese_subtitle,
    prepare_text_for_en_vi_translation,
    probe_audio_duration,
    split_sentence_clauses,
    to_google_source_code,
    translate_via_google_json_endpoints,
)
from multilingual_noise import (
    detect_segment_language,
    extract_fast_audio_wav,
    needs_vietnamese_translation,
)
from speech_accuracy_events import normalize_fast_or_slurred_text
from speed_optimizer import get_optimal_cpu_workers, translate_batch_fast

API_URL = "http://127.0.0.1:8000"
WEB_URL = "http://127.0.0.1:8080"

_HALLUCINATION_RE = re.compile(
    r"^(subtitles by .*|amara\.org.*|thanks for watching\.?|please subscribe.*|"
    r"chép lời tất cả các từ được nói.*)$",
    re.IGNORECASE,
)

# Loại bỏ hoàn toàn mọi thẻ âm thanh phi lời thoại (nhạc, tiếng động vật, vỗ tay...) do Whisper tự sinh
_NON_SPEECH_TAG_RE = re.compile(
    r"(?:\[\s*(?:music|music playing|upbeat music|soft music|background music|instrumental|"
    r"singing|song|melody|applause|cheering|laughter|laughing|sigh|cough|silence|noise|sound|"
    r"dog|bark|barking|cat|meow|meowing|bird|chirp|chirping|rooster|crow|crowing|animal|"
    r"nhạc|âm nhạc|nhạc nền|tiếng động vật[^\]]*)\s*\]"
    r"|\(\s*(?:music|music playing|upbeat music|soft music|background music|instrumental|"
    r"singing|song|melody|applause|cheering|laughter|laughing|sigh|cough|silence|noise|sound|"
    r"dog|bark|barking|cat|meow|meowing|bird|chirp|chirping|rooster|crow|crowing|animal|"
    r"nhạc|âm nhạc|nhạc nền|tiếng động vật[^)]*)\s*\))",
    re.IGNORECASE,
)
_PURE_NON_SPEECH_RE = re.compile(
    r"^(?:[\[(][^\[\]()]{1,40}[\])]|[♪♫♬\s.,!?-]+|"
    r"(?:woof|arf|meow|chirp|tweet|moo|cock-a-doodle-doo)"
    r"(?:\s+(?:woof|arf|meow|chirp|tweet|moo))*[!.?]*)$",
    re.IGNORECASE,
)


@dataclass
class SpeechSegment:
    """Một câu thoại tiếng người nói đã trích xuất (không chứa nhãn âm nhạc/động vật)."""

    start: float
    end: float
    text: str
    is_event: bool = False
    event_type: str = "speech"


def get_sensitive_speech_whisper_kwargs(
    beam_size: int = 1,
    *,
    use_vad: bool = True,
) -> dict[str, Any]:
    """Cấu hình Faster-Whisper độ nhạy cao, chuyên bắt tiếng người nói và tối ưu tốc độ trên CPU."""
    kwargs: dict[str, Any] = {
        "beam_size": max(1, beam_size),
        "best_of": 1,
        "temperature": 0.0,
        "vad_filter": use_vad,
        "condition_on_previous_text": False,
        "no_speech_threshold": 0.92 if use_vad else 0.96,
        "log_prob_threshold": -1.5 if use_vad else -1.8,
        "compression_ratio_threshold": 2.4,
    }
    if use_vad:
        kwargs["vad_parameters"] = {
            "threshold": 0.18,
            "neg_threshold": 0.10,
            "min_speech_duration_ms": 80,
            "min_silence_duration_ms": 350,
            "speech_pad_ms": 350,
        }
    return kwargs


def _get_non_speech_suppress_tokens(whisper_model: Any) -> list[int] | None:
    """Thu thập token ID của [Music]/(music)/♪ để Whisper ưu tiên giải mã lời nói thay vì in thẻ nhạc."""
    tokenizer = getattr(whisper_model, "hf_tokenizer", None)
    if tokenizer is None or not hasattr(tokenizer, "encode"):
        return None
    suppress: set[int] = {-1}
    for snippet in ("[", " [", "(", " (", "♪", " ♪", "♫", " ♫", "[Music]", "(music)", "[Singing]"):
        try:
            encoded = tokenizer.encode(snippet)
            ids = getattr(encoded, "ids", encoded)
            if isinstance(ids, (list, tuple)):
                for tid in ids:
                    if isinstance(tid, int) and tid >= 0:
                        suppress.add(tid)
        except Exception:
            continue
    return sorted(suppress) if len(suppress) > 1 else None


def clean_human_speech_text(raw_text: str) -> str:
    """Chỉ giữ lại lời nói của người; gỡ bỏ hoàn toàn thẻ [Music]/[Tiếng động vật]/ký hiệu nốt nhạc."""
    text = (raw_text or "").strip()
    if not text:
        return ""
    if _PURE_NON_SPEECH_RE.fullmatch(text):
        return ""
    text = _NON_SPEECH_TAG_RE.sub(" ", text)
    text = text.replace("♪", " ").replace("♫", " ").replace("♬", " ")
    text = re.sub(r"\s{2,}", " ", text).strip()
    if not text or _PURE_NON_SPEECH_RE.fullmatch(text):
        return ""
    return text


def transcribe_human_speech(
    whisper_model: Any,
    audio_path: str | Path,
    *,
    source_lang: str | None = None,
    beam_size: int = 1,
    on_transcribe_progress: Callable[[float], None] | None = None,
) -> tuple[list[SpeechSegment], str, float]:
    """Nhận diện chuyên biệt tiếng người nói với độ nhạy cao + BatchedInferencePipeline tăng tốc CPU."""
    suppress_tokens = _get_non_speech_suppress_tokens(whisper_model)
    use_batched = isinstance(whisper_model, WhisperModel)
    batch_size = max(1, int(os.environ.get("WHISPER_BATCH_SIZE", "8")))

    def _run_pass(use_vad: bool) -> tuple[list[SpeechSegment], str, float]:
        whisper_kwargs = get_sensitive_speech_whisper_kwargs(beam_size=beam_size, use_vad=use_vad)
        if suppress_tokens:
            whisper_kwargs["suppress_tokens"] = suppress_tokens
        if source_lang and source_lang not in ("auto", "mixed"):
            whisper_kwargs["language"] = source_lang

        if use_batched and use_vad:
            pipeline = get_batched_pipeline(whisper_model)
            batched_kwargs = dict(whisper_kwargs)
            batched_kwargs["batch_size"] = batch_size
            raw_segments_iter, info = pipeline.transcribe(str(audio_path), **batched_kwargs)
        else:
            raw_segments_iter, info = whisper_model.transcribe(str(audio_path), **whisper_kwargs)
        lang = str(getattr(info, "language", None) or "auto")
        duration = float(getattr(info, "duration", 0.0) or 0.0)
        collected: list[SpeechSegment] = []

        for raw_segment in raw_segments_iter:
            start = round(float(getattr(raw_segment, "start", 0.0) or 0.0), 3)
            end = round(max(start + 0.3, float(getattr(raw_segment, "end", start + 0.3) or start + 0.3)), 3)
            cleaned = clean_human_speech_text(str(getattr(raw_segment, "text", "") or ""))
            if cleaned and not _HALLUCINATION_RE.fullmatch(cleaned):
                collected.append(SpeechSegment(start=start, end=end, text=cleaned))
            if on_transcribe_progress and duration > 0:
                on_transcribe_progress(min(0.99, max(0.0, end / duration)))

        return collected, lang, round(duration, 3)

    segments, detected_lang, total_duration = _run_pass(use_vad=True)

    # Nếu nhạc nền mạnh (MV ca nhạc, EDM...) làm bộ lọc VAD bỏ sót toàn bộ lời nói
    # HOẶC cắt sớm giữa chừng (chỉ phủ < 45% thời lượng video dài >= 45s) -> chạy lại chế độ không lọc VAD
    last_end = segments[-1].end if segments else 0.0
    vad_dropped_too_much = (
        not segments
        or (total_duration >= 45.0 and last_end < total_duration * 0.45)
    )
    if vad_dropped_too_much:
        fallback_segments, fallback_lang, fallback_duration = _run_pass(use_vad=False)
        if len(fallback_segments) > len(segments):
            segments = fallback_segments
            if fallback_lang and fallback_lang != "auto":
                detected_lang = fallback_lang
            if fallback_duration > total_duration:
                total_duration = fallback_duration

    if on_transcribe_progress:
        on_transcribe_progress(1.0)

    return segments, detected_lang, total_duration


def find_php() -> str:
    php = shutil.which("php")
    if php:
        return php

    candidates = []
    local_app_data = os.environ.get("LOCALAPPDATA")
    if local_app_data:
        packages = Path(local_app_data) / "Microsoft" / "WinGet" / "Packages"
        candidates.extend(packages.glob("PHP.PHP*/*/php.exe"))
        candidates.extend(packages.glob("PHP.PHP*/php.exe"))

    candidates.extend(
        [
            Path("C:/xampp/php/php.exe"),
            *Path("C:/laragon/bin/php").glob("php-*/php.exe"),
        ]
    )
    for candidate in candidates:
        if candidate.is_file():
            return str(candidate)
    raise FileNotFoundError(
        "Không tìm thấy PHP. Hãy cài PHP 8+ hoặc thêm php.exe vào PATH."
    )


def port_is_in_use(port: int) -> bool:
    with socket.socket(socket.AF_INET, socket.SOCK_STREAM) as connection:
        return connection.connect_ex(("127.0.0.1", port)) == 0


def wait_for_service(
    process: subprocess.Popen[bytes], url: str, name: str, timeout: int = 30
) -> None:
    deadline = time.monotonic() + timeout
    while time.monotonic() < deadline:
        exit_code = process.poll()
        if exit_code is not None:
            raise RuntimeError(f"{name} dừng sớm với mã lỗi {exit_code}.")
        try:
            with urllib.request.urlopen(url, timeout=1):
                return
        except (urllib.error.URLError, TimeoutError):
            time.sleep(0.25)
    raise TimeoutError(f"{name} không phản hồi sau {timeout} giây.")


def stop_processes(processes: list[subprocess.Popen[bytes]]) -> None:
    for process in reversed(processes):
        if process.poll() is None:
            process.terminate()
    for process in reversed(processes):
        if process.poll() is None:
            try:
                process.wait(timeout=5)
            except subprocess.TimeoutExpired:
                process.kill()
                process.wait()


def run_app() -> None:
    php = find_php()
    for port in (8000, 8080):
        if port_is_in_use(port):
            raise RuntimeError(
                f"Cổng {port} đang được sử dụng. Hãy dừng ứng dụng đang chiếm cổng "
                "rồi chạy lại main.py."
            )

    processes: list[subprocess.Popen[bytes]] = []
    try:
        processes.append(
            subprocess.Popen(
                [
                    sys.executable,
                    "-m",
                    "uvicorn",
                    "main:app",
                    "--host",
                    "127.0.0.1",
                    "--port",
                    "8000",
                ],
                cwd=API_ROOT,
            )
        )
        processes.append(
            subprocess.Popen(
                [
                    php,
                    "-d",
                    "upload_max_filesize=200M",
                    "-d",
                    "post_max_size=200M",
                    "-d",
                    "max_execution_time=0",
                    "-S",
                    "127.0.0.1:8080",
                    "-t",
                    str(WEB_ROOT),
                ],
                cwd=WEB_ROOT,
            )
        )

        wait_for_service(processes[0], f"{API_URL}/health", "Python API")
        wait_for_service(processes[1], f"{WEB_URL}/index.php", "Web PHP")
        print(f"Ứng dụng đã chạy: {WEB_URL}/index.php")
        print("Trang quản trị Admin: " + f"{WEB_URL}/admin.php")
        print("Nhấn Ctrl+C để dừng toàn bộ dịch vụ.")
        if os.environ.get("SUBTITLE_APP_NO_BROWSER") != "1":
            import webbrowser

            webbrowser.open(f"{WEB_URL}/index.php")

        while True:
            for process, name in zip(processes, ("Python API", "Web PHP")):
                exit_code = process.poll()
                if exit_code is not None:
                    raise RuntimeError(f"{name} đã dừng với mã lỗi {exit_code}.")
            time.sleep(0.5)
    except KeyboardInterrupt:
        print("\nĐang dừng ứng dụng...")
    finally:
        stop_processes(processes)


app = FastAPI()
model: WhisperModel | None = None


class VideoRequest(BaseModel):
    video_path: str
    user_id: str | None = None
    original_filename: str | None = None
    denoise: bool = True
    detect_events: bool = False
    translate: bool = True
    normalize: bool = False


_generation_jobs: dict[str, dict[str, Any]] = {}
_generation_jobs_lock = threading.Lock()
_generation_execution_lock = threading.Lock()
_GENERATION_JOB_TTL_SEC = 3600


class AuthRegisterRequest(BaseModel):
    user_id: str
    name: str
    email: str
    password_hash: str
    role: str = "user"


class AuthEmailRequest(BaseModel):
    email: str
    include_hash: bool = False


class AuthIdRequest(BaseModel):
    user_id: str


class VisitRequest(BaseModel):
    visitor_id: str
    ip_hash: str = ""
    user_agent: str = ""
    page: str = "index.php"
    user_id: str | None = None


class ExportLogRequest(BaseModel):
    output_file: str = ""
    render_elapsed_sec: float = 0.0


class SyncCuesRequest(BaseModel):
    cues: list[dict[str, Any]]
    file_ext: str = "mp4"


@app.on_event("startup")
def _startup_init_db() -> None:
    try:
        subtitle_db.init_db()
    except Exception as err:
        print(f"Khởi tạo SQLite thất bại: {err}", file=sys.stderr)
    if os.environ.get("SUBTITLE_PRELOAD_WHISPER", "1") == "1":
        threading.Thread(target=_preload_whisper_background, daemon=True).start()


def _preload_whisper_background() -> None:
    try:
        m = get_model()
        get_batched_pipeline(m)
    except Exception as err:
        print(f"Preload Whisper warning: {err}", file=sys.stderr)


@app.get("/")
def root():
    return {
        "status": "ok",
        "service": "Subtitle Studio AI API",
        "endpoints": {
            "health": "GET /health",
            "generate": "POST /generate",
            "generate_jobs": "POST /generate/jobs, GET /generate/jobs/{job_id}",
            "admin_stats": "GET /db/admin/stats",
            "record_visit": "POST /db/analytics/visit",
        },
    }


@app.get("/health")
def health():
    return {"status": "ok"}


def _validate_video_path(video_path: str) -> tuple[Path | None, str | None]:
    uploads_dir = (WEB_ROOT / "uploads").resolve()
    resolved_path = Path(video_path).resolve()
    if not resolved_path.is_relative_to(uploads_dir):
        return None, "Đường dẫn video không hợp lệ (chỉ cho phép tệp trong web-php/uploads)."
    if not resolved_path.is_file():
        return None, "Không tìm thấy file video"
    return resolved_path, None


def _update_generation_job(
    job_id: str,
    *,
    progress: int | None = None,
    stage: str | None = None,
    status: str | None = None,
    result: dict[str, Any] | None = None,
    error: str | None = None,
) -> None:
    with _generation_jobs_lock:
        job = _generation_jobs.get(job_id)
        if job is None:
            return
        if progress is not None:
            job["progress"] = max(job["progress"], min(100, max(0, progress)))
        if stage is not None:
            job["stage"] = stage
        if status is not None:
            job["status"] = status
        if result is not None:
            job["result"] = result
        if error is not None:
            job["message"] = error


def _run_generation_job(job_id: str, req: VideoRequest) -> None:
    with _generation_execution_lock:
        _update_generation_job(job_id, status="processing", stage="Đang khởi tạo")
        try:
            result = _generate_subtitle(
                req,
                progress_callback=lambda progress, stage: _update_generation_job(
                    job_id, progress=progress, stage=stage
                ),
            )
        except Exception as error:
            _update_generation_job(
                job_id, status="error", stage="Xử lý thất bại", error=str(error)
            )
            return

    if result.get("status") != "success":
        _update_generation_job(
            job_id,
            status="error",
            stage="Xử lý thất bại",
            error=str(result.get("message", "Không thể xử lý video.")),
        )
        return
    _update_generation_job(
        job_id,
        status="success",
        progress=100,
        stage="Hoàn tất",
        result=result,
    )


@app.post("/generate/jobs")
def create_generation_job(req: VideoRequest, background_tasks: BackgroundTasks):
    _, validation_error = _validate_video_path(req.video_path)
    if validation_error:
        return {"status": "error", "message": validation_error}

    now = time.monotonic()
    with _generation_jobs_lock:
        expired_jobs = [
            job_id
            for job_id, job in _generation_jobs.items()
            if job["status"] in {"success", "error"}
            and now - job["created_at"] > _GENERATION_JOB_TTL_SEC
        ]
        for job_id in expired_jobs:
            del _generation_jobs[job_id]

        job_id = uuid.uuid4().hex
        _generation_jobs[job_id] = {
            "status": "queued",
            "progress": 0,
            "stage": "Đang chờ xử lý",
            "created_at": now,
        }

    background_tasks.add_task(_run_generation_job, job_id, req)
    return {"status": "queued", "job_id": job_id}


@app.get("/generate/jobs/{job_id}")
def get_generation_job(job_id: str):
    if not re.fullmatch(r"[a-f0-9]{32}", job_id):
        raise HTTPException(status_code=404, detail="Không tìm thấy tiến trình.")
    with _generation_jobs_lock:
        job = _generation_jobs.get(job_id)
        if job is None:
            raise HTTPException(status_code=404, detail="Tiến trình không tồn tại hoặc đã hết hạn.")
        return {key: value for key, value in job.items() if key != "created_at"}


_batched_pipeline: BatchedInferencePipeline | None = None
_model_load_lock = threading.Lock()
_google_rate_limit_until: float = 0.0


def get_model() -> WhisperModel:
    global model
    if model is None:
        with _model_load_lock:
            if model is None:
                cpu_threads, _ = get_optimal_cpu_workers()
                model_size = os.environ.get("WHISPER_MODEL_SIZE", "base")
                device = os.environ.get("WHISPER_DEVICE", "cpu")
                compute_type = os.environ.get("WHISPER_COMPUTE_TYPE", "int8")
                kwargs: dict[str, Any] = {"device": device, "compute_type": compute_type}
                if device == "cpu":
                    kwargs["cpu_threads"] = cpu_threads
                    kwargs["num_workers"] = 1
                model = WhisperModel(model_size, **kwargs)
    return model


def get_batched_pipeline(whisper_model: WhisperModel) -> BatchedInferencePipeline:
    global _batched_pipeline
    if _batched_pipeline is None or _batched_pipeline.model is not whisper_model:
        _batched_pipeline = BatchedInferencePipeline(model=whisper_model)
    return _batched_pipeline


def format_time(seconds: float) -> str:
    """Chuyển đổi giây sang HH:MM:SS,mmm chuẩn SubRip, chống sai số IEEE-754."""
    total_ms = max(0, int(round(float(seconds) * 1000)))
    hours, rem = divmod(total_ms, 3_600_000)
    minutes, rem = divmod(rem, 60_000)
    secs, ms = divmod(rem, 1000)
    return f"{hours:02d}:{minutes:02d}:{secs:02d},{ms:03d}"


def _translate_single_raw(text: str, source_lang: str, google_translator: Any | None = None) -> str:
    global _google_rate_limit_until
    sl = to_google_source_code(source_lang)
    if sl == "mixed" or not sl:
        sl = "auto"

    # 1. GoogleTranslator chính (bỏ qua ngay nếu vừa bị 429 trong 5 phút để không tốn thời gian chờ)
    if google_translator is not None or time.monotonic() >= _google_rate_limit_until:
        try:
            translator = google_translator if (google_translator is not None and sl == "auto") else GoogleTranslator(source=sl, target="vi")
            out = translator.translate(text)
            if out and out.strip():
                return out.strip()
        except Exception as error:
            if "429" in str(error) or "too many" in str(error).lower():
                _google_rate_limit_until = time.monotonic() + 300.0
            print(f"GoogleTranslator failed ({error}), trying fallbacks...")

    # 2. Xoay vòng Google JSON endpoints (gtx -> dict-chrome-ex -> webapp)
    json_out = translate_via_google_json_endpoints(text, source_lang=sl)
    if json_out and json_out.strip():
        return json_out.strip()

    # 3. Fallback MyMemoryTranslator (khi bị rate-limit 429)
    try:
        mm_source = "en-US" if sl in ("auto", "en") else sl
        mm_out = MyMemoryTranslator(source=mm_source, target="vi-VN").translate(text)
        if mm_out and mm_out.strip():
            return mm_out.strip()
    except Exception as mm_error:
        print(f"MyMemoryTranslator fallback failed: {mm_error}")

    return text


def translate_to_vietnamese(
    text: str,
    source_lang: str = "auto",
    google_translator: Any | None = None,
) -> str:
    """Dịch 1 câu sang tiếng Việt có fallback và tách mệnh đề nếu sót chữ."""
    cleaned = prepare_text_for_en_vi_translation(text)
    if not cleaned:
        return ""

    translated = _translate_single_raw(cleaned, source_lang, google_translator=google_translator)
    if needs_retry_translation(cleaned, translated, source_lang=source_lang):
        clauses = split_sentence_clauses(cleaned)
        if clauses:
            repaired_parts = [
                _translate_single_raw(part, source_lang, google_translator=google_translator)
                for part in clauses
            ]
            candidate = " ".join(p for p in repaired_parts if p).strip()
            if candidate:
                translated = candidate
    return polish_vietnamese_subtitle(translated)


@app.post("/generate")
def generate_subtitle(req: VideoRequest):
    return _generate_subtitle(req)


def _generate_subtitle(
    req: VideoRequest,
    progress_callback: Callable[[int, str], None] | None = None,
):
    video_path, validation_error = _validate_video_path(req.video_path)
    if validation_error or video_path is None:
        return {"status": "error", "message": validation_error or "Đường dẫn video không hợp lệ."}

    started_at = time.perf_counter()
    clean_wav: Path | None = None
    last_progress = 0

    def report_progress(progress: int, stage: str) -> None:
        nonlocal last_progress
        last_progress = max(last_progress, min(100, max(0, progress)))
        if progress_callback:
            progress_callback(last_progress, stage)

    try:
        report_progress(3, "Chuẩn bị tệp âm thanh")
        if req.denoise:
            report_progress(8, "Đang khử nhiễu âm thanh")
            clean_wav = extract_fast_audio_wav(video_path, denoise=True, fast_mode=True)
        audio_input: Path = clean_wav if clean_wav is not None else video_path

        report_progress(18, "Đang nạp mô hình nhận diện AI")
        whisper_model = get_model()
        report_progress(24, "Đang nhận diện giọng nói")

        def _report_transcription_progress(fraction: float) -> None:
            bounded_fraction = min(1.0, max(0.0, fraction))
            report_progress(24 + int(bounded_fraction * 40), "Đang nhận diện giọng nói")

        audio_segments, detected_lang, duration_sec = transcribe_human_speech(
            whisper_model,
            audio_input,
            beam_size=int(os.environ.get("WHISPER_BEAM_SIZE", "1")),
            on_transcribe_progress=_report_transcription_progress,
        )

        if duration_sec <= 0.0:
            duration_sec = probe_audio_duration(video_path)

        report_progress(66, "Đang phân tích lời thoại")
        cleaned_cues: list[SpeechSegment] = []
        detected_langs_set: set[str] = set()
        if detected_lang and detected_lang != "auto":
            detected_langs_set.add(detected_lang)

        translate_jobs: list[tuple[int, str, str]] = []
        final_texts: list[str] = []

        for seg in audio_segments:
            txt = clean_human_speech_text(seg.text)
            if not txt or _HALLUCINATION_RE.fullmatch(txt):
                continue

            norm_txt = normalize_fast_or_slurred_text(txt) if req.normalize else txt
            if not norm_txt:
                continue

            seg_lang = (
                detect_segment_language(norm_txt, default_lang=detected_lang)
                if req.translate
                else detected_lang
            )
            if seg_lang and seg_lang != "auto":
                detected_langs_set.add(seg_lang)

            idx = len(cleaned_cues)
            cleaned_cues.append(seg)
            final_texts.append(norm_txt)
            if req.translate and needs_vietnamese_translation(norm_txt, seg_lang):
                translation_text = (
                    prepare_text_for_en_vi_translation(norm_txt) if req.normalize else norm_txt
                )
                translate_jobs.append((idx, translation_text, seg_lang))

        report_progress(68, "Đang chuẩn bị phụ đề")
        if translate_jobs:
            report_progress(70, "Đang dịch phụ đề sang tiếng Việt")
            base_google = GoogleTranslator(source="auto", target="vi")

            def _batch_translate_fn(batch_text: str, lang: str) -> str:
                return _translate_single_raw(batch_text, lang, google_translator=base_google)

            translated_map = translate_batch_fast(
                translate_jobs,
                _batch_translate_fn,
                batch_size=12,
                max_workers=6,
                max_batch_chars=450,
                progress_callback=lambda fraction: report_progress(
                    70 + int(fraction * 18), "Đang dịch phụ đề sang tiếng Việt"
                ),
            )
            for idx, orig_txt, seg_lang in translate_jobs:
                candidate = translated_map.get(idx, orig_txt)
                if needs_retry_translation(orig_txt, candidate, source_lang=seg_lang):
                    candidate = (
                        translate_to_vietnamese(orig_txt, seg_lang, google_translator=base_google)
                        if req.normalize
                        else _translate_single_raw(orig_txt, seg_lang, google_translator=base_google)
                    )
                final_texts[idx] = polish_vietnamese_subtitle(candidate)

        report_progress(90, "Đang lưu tệp phụ đề")
        srt_path = video_path.with_suffix(".srt")
        txt_path = video_path.with_suffix(".txt")
        srt_blocks: list[str] = []
        db_cues: list[dict[str, Any]] = []
        for seq_idx, (cue, text_out) in enumerate(zip(cleaned_cues, final_texts), start=1):
            start_str = format_time(cue.start)
            end_str = format_time(max(cue.end, cue.start + 0.3))
            srt_blocks.append(f"{seq_idx}\n{start_str} --> {end_str}\n{text_out}")
            db_cues.append(
                {
                    "cue_index": seq_idx,
                    "start_time": start_str,
                    "end_time": end_str,
                    "source_lang": detected_lang,
                    "event_type": "speech",
                    "content_vi": text_out,
                }
            )

        srt_content = ("\n\n".join(srt_blocks) + "\n") if srt_blocks else ""
        srt_path.write_text(srt_content, encoding="utf-8")
        txt_content = build_plain_txt_transcript(cleaned_cues, final_texts)
        txt_path.write_text(txt_content, encoding="utf-8")

        elapsed_sec = round(time.perf_counter() - started_at, 2)
        langs_summary = ",".join(sorted(detected_langs_set)) or detected_lang or "auto"

        report_progress(96, "Đang hoàn tất dữ liệu")
        try:
            subtitle_db.save_generated_project(
                video_code=video_path.stem,
                original_filename=req.original_filename or video_path.name,
                file_ext=video_path.suffix.lstrip(".").lower() or "mp4",
                file_size_bytes=video_path.stat().st_size,
                detected_languages=langs_summary,
                processing_time_sec=elapsed_sec,
                cues_data=db_cues,
                srt_path=str(srt_path),
                duration_sec=duration_sec,
                user_id=req.user_id,
            )
        except Exception as db_err:
            print(f"DB save warning: {db_err}")
    except Exception as error:
        return {
            "status": "error",
            "message": f"Không thể xử lý video: {error}",
        }
    finally:
        if clean_wav is not None:
            clean_wav.unlink(missing_ok=True)

    report_progress(100, "Hoàn tất")
    return {
        "status": "success",
        "language": detected_lang,
        "detected_languages": langs_summary,
        "elapsed_sec": elapsed_sec,
        "duration_sec": duration_sec,
        "cue_count": len(cleaned_cues),
        "srt_path": str(srt_path),
    }


@app.post("/projects/{video_code}/export-log")
def project_export_log(video_code: str, req: ExportLogRequest):
    safe_code = re.sub(r"[^a-zA-Z0-9_]", "", video_code)
    if not safe_code:
        return {"status": "error", "message": "Mã video không hợp lệ."}
    notes = f"FFmpeg Hardsub MP4 exported in {req.render_elapsed_sec:.2f}s"
    ok = subtitle_db.log_export_action(safe_code, req.output_file, notes=notes)
    return {"status": "success" if ok else "ignored"}


@app.post("/projects/{video_code}/sync")
def project_sync_cues(video_code: str, req: SyncCuesRequest):
    safe_code = re.sub(r"[^a-zA-Z0-9_]", "", video_code)
    if not safe_code:
        return {"status": "error", "message": "Mã video không hợp lệ."}
    subtitle_db.sync_edited_cues(safe_code, req.cues, file_ext=req.file_ext)
    return {"status": "success"}


# ================= SQLITE AUTH & ADMIN ANALYTICS ENDPOINTS =================


@app.post("/db/auth/register")
def api_db_register(req: AuthRegisterRequest):
    try:
        user = subtitle_db.db_register_user(
            user_id=req.user_id,
            name=req.name,
            email=req.email,
            password_hash=req.password_hash,
            role=req.role,
        )
        return {"status": "success", "user": user}
    except ValueError as err:
        if "DUPLICATE_EMAIL" in str(err):
            return {
                "status": "error",
                "code": 409,
                "message": "Email này đã được đăng ký. Vui lòng đăng nhập hoặc dùng email khác.",
            }
        return {"status": "error", "code": 400, "message": str(err)}


@app.post("/db/auth/by-email")
def api_db_by_email(req: AuthEmailRequest):
    user = subtitle_db.db_get_user_by_email(req.email, include_hash=req.include_hash)
    return {"status": "success", "user": user}


@app.post("/db/auth/by-id")
def api_db_by_id(req: AuthIdRequest):
    user = subtitle_db.db_get_user_by_id(req.user_id)
    return {"status": "success", "user": user}


@app.post("/db/auth/record-login")
def api_db_record_login(req: AuthIdRequest):
    user = subtitle_db.db_record_login(req.user_id)
    return {"status": "success", "user": user}


@app.post("/db/auth/increment-usage")
def api_db_increment_usage(req: AuthIdRequest):
    user = subtitle_db.db_increment_usage(req.user_id)
    return {"status": "success", "user": user}


@app.post("/db/analytics/visit")
def api_db_record_visit(req: VisitRequest):
    subtitle_db.db_record_visit(
        visitor_id=req.visitor_id,
        ip_hash=req.ip_hash,
        user_agent=req.user_agent,
        page=req.page,
        user_id=req.user_id,
    )
    return {"status": "success"}


@app.get("/db/admin/stats")
def api_db_admin_stats():
    return {"status": "success", "data": subtitle_db.db_get_admin_analytics()}


if __name__ == "__main__":
    for stream in (sys.stdout, sys.stderr):
        if hasattr(stream, "reconfigure"):
            stream.reconfigure(errors="replace")
    try:
        run_app()
    except (FileNotFoundError, RuntimeError, TimeoutError) as error:
        print(f"Không thể khởi động ứng dụng: {error}", file=sys.stderr)
        raise SystemExit(1) from error
