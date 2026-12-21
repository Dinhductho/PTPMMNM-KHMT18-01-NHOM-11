import os
import re
import shutil
import socket
import subprocess
import sys
import time
import urllib.error
import urllib.request
from pathlib import Path
from typing import Any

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
from fastapi import FastAPI
from faster_whisper import WhisperModel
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
from musicAndAnimal import MUSIC_LABEL, detect_music_and_animal
from speech_accuracy_events import normalize_fast_or_slurred_text
from speed_optimizer import get_optimal_cpu_workers, translate_batch_fast

API_URL = "http://127.0.0.1:8000"
WEB_URL = "http://127.0.0.1:8080"

_HALLUCINATION_RE = re.compile(
    r"^(subtitles by .*|amara\.org.*|thanks for watching\.?|please subscribe.*|"
    r"chép lời tất cả các từ được nói.*)$",
    re.IGNORECASE,
)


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


@app.get("/")
def root():
    return {
        "status": "ok",
        "service": "Subtitle Studio AI API",
        "endpoints": {
            "health": "GET /health",
            "generate": "POST /generate",
            "admin_stats": "GET /db/admin/stats",
            "record_visit": "POST /db/analytics/visit",
        },
    }


@app.get("/health")
def health():
    return {"status": "ok"}


def get_model() -> WhisperModel:
    global model
    if model is None:
        cpu_threads, num_workers = get_optimal_cpu_workers()
        model_size = os.environ.get("WHISPER_MODEL_SIZE", "small")
        device = os.environ.get("WHISPER_DEVICE", "cpu")
        compute_type = os.environ.get("WHISPER_COMPUTE_TYPE", "int8")
        kwargs: dict[str, Any] = {"device": device, "compute_type": compute_type}
        if device == "cpu":
            kwargs["cpu_threads"] = cpu_threads
            kwargs["num_workers"] = num_workers
        model = WhisperModel(model_size, **kwargs)
    return model


def format_time(seconds: float) -> str:
    """Chuyển đổi giây sang HH:MM:SS,mmm chuẩn SubRip, chống sai số IEEE-754."""
    total_ms = max(0, int(round(float(seconds) * 1000)))
    hours, rem = divmod(total_ms, 3_600_000)
    minutes, rem = divmod(rem, 60_000)
    secs, ms = divmod(rem, 1000)
    return f"{hours:02d}:{minutes:02d}:{secs:02d},{ms:03d}"


def _translate_single_raw(text: str, source_lang: str, google_translator: Any | None = None) -> str:
    sl = to_google_source_code(source_lang)
    if sl == "mixed" or not sl:
        sl = "auto"

    # 1. GoogleTranslator chính (hoặc mock trong unit test)
    try:
        translator = google_translator if (google_translator is not None and sl == "auto") else GoogleTranslator(source=sl, target="vi")
        out = translator.translate(text)
        if out and out.strip():
            return out.strip()
    except Exception as error:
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
    uploads_dir = (WEB_ROOT / "uploads").resolve()
    video_path = Path(req.video_path).resolve()

    if not video_path.is_relative_to(uploads_dir):
        return {
            "status": "error",
            "message": "Đường dẫn video không hợp lệ (chỉ cho phép tệp trong web-php/uploads).",
        }

    if not video_path.is_file():
        return {"status": "error", "message": "Không tìm thấy file video"}

    started_at = time.perf_counter()
    clean_wav: Path | None = None
    try:
        # Áp dụng mặc định toàn bộ tính năng tối ưu:
        # 1. Lọc tạp âm nền nhẹ 16kHz mono bằng FFmpeg (nếu khả dụng)
        clean_wav = extract_fast_audio_wav(video_path, denoise=True, fast_mode=True)
        audio_input: Path = clean_wav if clean_wav is not None else video_path

        # 2. Gọi mô-đun musicAndAnimal.py (Faster-Whisper + VAD chặt + condition_on_previous_text=False + no_speech_threshold=0.7)
        audio_segments, detected_lang, duration_sec = detect_music_and_animal(
            get_model(),
            audio_input,
            beam_size=2,
            detect_gaps=True,
            replace_speech_with_music_when_noisy=True,
        )

        if duration_sec <= 0.0:
            duration_sec = probe_audio_duration(video_path)

        # 3. Chuẩn hóa văn bản lời thoại, lọc câu ảo giác, giữ nguyên nhãn ♪ [Âm nhạc] ♪ / [Tiếng động vật]
        cleaned_cues = []
        detected_langs_set: set[str] = set()
        if detected_lang and detected_lang != "auto":
            detected_langs_set.add(detected_lang)

        translate_jobs: list[tuple[int, str, str]] = []
        final_texts: list[str] = []

        for seg in audio_segments:
            txt = seg.text.strip()
            if not txt:
                continue
            if not seg.is_event and _HALLUCINATION_RE.fullmatch(txt):
                continue

            if seg.is_event:
                cleaned_cues.append(seg)
                final_texts.append(txt)
                continue

            norm_txt = normalize_fast_or_slurred_text(txt)
            if not norm_txt:
                continue

            seg_lang = detect_segment_language(norm_txt, default_lang=detected_lang)
            if seg_lang and seg_lang != "auto":
                detected_langs_set.add(seg_lang)

            idx = len(cleaned_cues)
            cleaned_cues.append(seg)
            final_texts.append(norm_txt)
            if needs_vietnamese_translation(norm_txt, seg_lang):
                translate_jobs.append((idx, prepare_text_for_en_vi_translation(norm_txt), seg_lang))

        # 4. Dịch gộp lô đa luồng có bộ nhớ đệm LRU + fallback an toàn
        if translate_jobs:
            base_google = GoogleTranslator(source="auto", target="vi")

            def _batch_translate_fn(batch_text: str, lang: str) -> str:
                return _translate_single_raw(batch_text, lang, google_translator=base_google)

            translated_map = translate_batch_fast(
                translate_jobs,
                _batch_translate_fn,
                batch_size=8,
                max_workers=4,
                max_batch_chars=450,
            )
            for idx, orig_txt, seg_lang in translate_jobs:
                candidate = translated_map.get(idx, orig_txt)
                if needs_retry_translation(orig_txt, candidate, source_lang=seg_lang):
                    candidate = translate_to_vietnamese(orig_txt, seg_lang, google_translator=base_google)
                final_texts[idx] = polish_vietnamese_subtitle(candidate)

        # 5. Xuất đồng bộ .SRT và .TXT chuẩn UTF-8 không BOM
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
                    "source_lang": "event" if cue.is_event else detected_lang,
                    "event_type": cue.event_type if cue.is_event else "speech",
                    "content_vi": text_out,
                }
            )

        srt_content = ("\n\n".join(srt_blocks) + "\n") if srt_blocks else f"1\n00:00:00,000 --> 00:00:03,000\n{MUSIC_LABEL}\n"
        srt_path.write_text(srt_content, encoding="utf-8")
        txt_content = build_plain_txt_transcript(cleaned_cues, final_texts)
        txt_path.write_text(txt_content, encoding="utf-8")

        elapsed_sec = round(time.perf_counter() - started_at, 2)
        langs_summary = ",".join(sorted(detected_langs_set)) or detected_lang or "auto"

        # 6. Lưu thông tin video + thời lượng phục vụ thống kê Admin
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
