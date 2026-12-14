import os
import shutil
import socket
import subprocess
import sys
import time
import urllib.error
import urllib.request
from pathlib import Path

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

from fastapi import FastAPI
from faster_whisper import WhisperModel
from deep_translator import GoogleTranslator, MyMemoryTranslator
from pydantic import BaseModel


API_URL = "http://127.0.0.1:8000"
WEB_URL = "http://127.0.0.1:8080"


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


try:
    from multilingual_noise import (
        denoise_mixed_audio,
        detect_segment_language,
        needs_vietnamese_translation,
    )
except ImportError:
    denoise_mixed_audio = None
    detect_segment_language = None
    needs_vietnamese_translation = None

try:
    from speech_accuracy_events import (
        RefinedCue,
        detect_acoustic_events_in_gaps,
        get_accurate_whisper_kwargs,
        refine_and_split_segments,
    )
except ImportError:
    RefinedCue = None
    detect_acoustic_events_in_gaps = None
    get_accurate_whisper_kwargs = None
    refine_and_split_segments = None

try:
    from speed_optimizer import get_optimal_cpu_workers, translate_batch_fast
except ImportError:
    get_optimal_cpu_workers = None
    translate_batch_fast = None

try:
    import db as subtitle_db
except ImportError:
    subtitle_db = None


app = FastAPI()
model: WhisperModel | None = None

if subtitle_db is not None:
    try:
        subtitle_db.init_db()
    except Exception as db_init_err:
        print(f"Database init warning: {db_init_err}")


class VideoRequest(BaseModel):
    video_path: str
    original_filename: str = ""
    file_size_bytes: int = 0
    denoise: bool = True
    detect_events: bool = True
    fast_mode: bool = True


class SyncCueItem(BaseModel):
    cue_index: int
    start_time: str
    end_time: str
    content_vi: str


class SyncProjectRequest(BaseModel):
    file_ext: str = "mp4"
    cues: list[SyncCueItem]


class ExportLogRequest(BaseModel):
    output_file: str = ""
    notes: str = "FFmpeg Hardsub MP4 exported"


@app.get("/")
def root():
    return {
        "status": "ok",
        "service": "Subtitle API",
        "endpoints": {
            "generate": "POST /generate",
            "health": "GET /health",
            "projects": "GET /projects",
        },
    }


@app.get("/health")
def health():
    return {"status": "ok"}


def get_model() -> WhisperModel:
    global model
    if model is None:
        if get_optimal_cpu_workers is not None:
            cpu_threads, num_workers = get_optimal_cpu_workers()
            model = WhisperModel(
                "small",
                device="cpu",
                compute_type="int8",
                cpu_threads=cpu_threads,
                num_workers=num_workers,
            )
        else:
            model = WhisperModel("small", device="cpu", compute_type="int8")
    return model


def format_time(seconds: float) -> str:
    total_ms = max(0, int(round(seconds * 1000)))
    h, rem_ms = divmod(total_ms, 3_600_000)
    m, rem_ms = divmod(rem_ms, 60_000)
    s, ms = divmod(rem_ms, 1_000)
    return f"{h:02d}:{m:02d}:{s:02d},{ms:03d}"


MYMEMORY_LOCALE_MAP = {
    "en": "en-US",
    "fr": "fr-FR",
    "de": "de-DE",
    "ja": "ja-JP",
    "ko": "ko-KR",
    "zh": "zh-CN",
    "es": "es-ES",
    "ru": "ru-RU",
}


def translate_to_vietnamese(
    text: str, source_lang: str, google_translator: GoogleTranslator
) -> str:
    try:
        translated = google_translator.translate(text)
        if translated:
            return translated
    except Exception as google_error:
        print(f"GoogleTranslator failed ({google_error}), trying MyMemoryTranslator...")
        source_locale = MYMEMORY_LOCALE_MAP.get(source_lang, source_lang or "en-US")
        try:
            fallback = MyMemoryTranslator(
                source=source_locale, target="vi-VN"
            ).translate(text)
            if fallback:
                return fallback
        except Exception as fallback_error:
            print(f"MyMemoryTranslator fallback failed: {fallback_error}")
    return text


@app.post("/generate")
def generate_subtitle(req: VideoRequest):
    started_at = time.monotonic()
    uploads_root = (WEB_ROOT / "uploads").resolve()
    video_path = Path(req.video_path).resolve()

    if not video_path.is_relative_to(uploads_root):
        return {"status": "error", "message": "Đường dẫn video không hợp lệ"}

    if not video_path.is_file():
        return {"status": "error", "message": "Không tìm thấy file video"}

    cleaned_wav: Path | None = None
    try:
        # [Nhiem vu 5 - Dinh Duc Tho] Loc tap am nen da ngon ngu truoc khi dua vao Whisper
        if req.denoise and denoise_mixed_audio is not None:
            cleaned_wav = denoise_mixed_audio(video_path)
        audio_input = str(cleaned_wav) if cleaned_wav is not None else str(video_path)

        # [Nhiem vu 1 - Van Dinh Ninh & Nhiem vu 6 - Duong Anh Tai] Cau hinh Whisper chinh xac + toc do cao
        if get_accurate_whisper_kwargs is not None:
            whisper_kwargs = get_accurate_whisper_kwargs()
            if req.fast_mode:
                whisper_kwargs["beam_size"] = 2
                whisper_kwargs["best_of"] = 2
        else:
            whisper_kwargs = {"beam_size": 2 if req.fast_mode else 5}

        segments_iter, info = get_model().transcribe(audio_input, **whisper_kwargs)
        raw_segments = list(segments_iter)
        detected_lang = getattr(info, "language", "auto") or "auto"

        # [Nhiem vu 1 & 2 - Van Dinh Ninh] Tach cau doc nhanh/niu tu & gan nhan [Am nhac] / [Tieng dong vat]
        if refine_and_split_segments is not None:
            cues = refine_and_split_segments(raw_segments)
            if req.detect_events and detect_acoustic_events_in_gaps is not None:
                cues = detect_acoustic_events_in_gaps(str(video_path), cues)
        else:
            cues = [
                type("Cue", (), {"start": s.start, "end": s.end, "text": s.text.strip(), "is_audio_event": False})()
                for s in raw_segments
                if s.text.strip()
            ]

        # [Nhiem vu 5 - Dinh Duc Tho] Nhan dien ngon ngu tung cau (Anh - Viet - Phap...)
        translator = GoogleTranslator(source="auto", target="vi")
        to_translate: list[tuple[int, str, str]] = []
        detected_langs_set: set[str] = set()
        final_texts: list[str] = []

        for idx, cue in enumerate(cues):
            txt = cue.text.strip()
            final_texts.append(txt)
            if getattr(cue, "is_audio_event", False):
                continue

            if detect_segment_language is not None and needs_vietnamese_translation is not None:
                seg_lang = detect_segment_language(txt, default_lang=detected_lang)
                detected_langs_set.add(seg_lang)
                if needs_vietnamese_translation(txt, seg_lang):
                    to_translate.append((idx, txt, seg_lang))
            elif detected_lang != "vi" and txt:
                detected_langs_set.add(detected_lang)
                to_translate.append((idx, txt, detected_lang))

        # [Nhiem vu 6 - Duong Anh Tai] Dich gop lo da luong toc do cao
        if to_translate:
            if translate_batch_fast is not None and req.fast_mode:
                translated_map = translate_batch_fast(
                    to_translate,
                    lambda t, lang: translate_to_vietnamese(t, lang, translator),
                )
                for idx, trans_txt in translated_map.items():
                    final_texts[idx] = trans_txt
            else:
                for idx, txt, lang in to_translate:
                    final_texts[idx] = translate_to_vietnamese(txt, lang, translator)

        srt_path = video_path.with_suffix(".srt")
        db_cues_payload: list[dict] = []
        seg_langs_by_idx: list[str] = []

        for idx, cue in enumerate(cues):
            if getattr(cue, "is_audio_event", False):
                seg_langs_by_idx.append("event")
            elif detect_segment_language is not None:
                seg_langs_by_idx.append(
                    detect_segment_language(cue.text.strip(), default_lang=detected_lang)
                )
            else:
                seg_langs_by_idx.append(detected_lang)

        with srt_path.open("w", encoding="utf-8") as srt_file:
            for index, (cue, text, s_lang) in enumerate(
                zip(cues, final_texts, seg_langs_by_idx), start=1
            ):
                t_start = format_time(cue.start)
                t_end = format_time(cue.end)
                srt_file.write(f"{index}\n{t_start} --> {t_end}\n{text}\n\n")
                ev_type = (
                    subtitle_db.classify_cue_event_type(text)
                    if subtitle_db is not None
                    else "speech"
                )
                db_cues_payload.append(
                    {
                        "cue_index": index,
                        "start_time": t_start,
                        "end_time": t_end,
                        "source_lang": s_lang,
                        "event_type": ev_type,
                        "content_vi": text,
                    }
                )
    except Exception as error:
        return {
            "status": "error",
            "message": f"Không thể xử lý video: {error}",
        }
    finally:
        if cleaned_wav is not None:
            cleaned_wav.unlink(missing_ok=True)

    elapsed_sec = round(time.monotonic() - started_at, 2)
    langs_summary = ",".join(sorted(detected_langs_set)) if detected_langs_set else detected_lang

    if subtitle_db is not None:
        try:
            file_sz = req.file_size_bytes or (
                video_path.stat().st_size if video_path.is_file() else 0
            )
            subtitle_db.save_generated_project(
                video_code=video_path.stem,
                original_filename=req.original_filename or video_path.name,
                file_ext=video_path.suffix.lstrip(".") or "mp4",
                file_size_bytes=file_sz,
                detected_languages=langs_summary,
                processing_time_sec=elapsed_sec,
                cues_data=db_cues_payload,
                srt_path=srt_path.name,
            )
        except Exception as db_err:
            print(f"Database save warning: {db_err}")

    return {
        "status": "success",
        "language": detected_lang,
        "detected_languages": langs_summary,
        "elapsed_sec": elapsed_sec,
        "srt_path": str(srt_path),
    }


def _valid_video_code(code: str) -> bool:
    import re

    return bool(re.fullmatch(r"[a-zA-Z0-9_]{1,64}", code))


@app.get("/projects")
def api_list_projects(limit: int = 50):
    if subtitle_db is None:
        return {"status": "error", "message": "Database module chưa kích hoạt"}
    return {
        "status": "ok",
        "stats": subtitle_db.get_db_stats(),
        "projects": subtitle_db.list_projects(limit=max(1, min(200, limit))),
    }


@app.get("/projects/{video_code}")
def api_get_project(video_code: str):
    if subtitle_db is None or not _valid_video_code(video_code):
        return {"status": "error", "message": "Mã dự án không hợp lệ"}
    detail = subtitle_db.get_project_detail(video_code)
    if detail is None:
        return {"status": "error", "message": "Không tìm thấy dự án trong Database"}
    return {"status": "ok", "project": detail}


@app.post("/projects/{video_code}/sync")
def api_sync_project_cues(video_code: str, req: SyncProjectRequest):
    if subtitle_db is None or not _valid_video_code(video_code):
        return {"status": "error", "message": "Mã dự án không hợp lệ"}
    cues_payload = [
        {
            "cue_index": item.cue_index,
            "start_time": item.start_time,
            "end_time": item.end_time,
            "event_type": subtitle_db.classify_cue_event_type(item.content_vi),
            "content_vi": item.content_vi,
        }
        for item in req.cues
    ]
    subtitle_db.sync_edited_cues(video_code, cues_payload, file_ext=req.file_ext)
    return {"status": "ok", "synced_cues": len(cues_payload)}


@app.post("/projects/{video_code}/export-log")
def api_log_export(video_code: str, req: ExportLogRequest):
    if subtitle_db is None or not _valid_video_code(video_code):
        return {"status": "error", "message": "Mã dự án không hợp lệ"}
    logged = subtitle_db.log_export_action(
        video_code,
        output_file=req.output_file or f"{video_code}_subbed.mp4",
        notes=req.notes,
    )
    return {"status": "ok", "logged": logged}


@app.delete("/projects/{video_code}")
def api_delete_project(video_code: str):
    if subtitle_db is None or not _valid_video_code(video_code):
        return {"status": "error", "message": "Mã dự án không hợp lệ"}
    deleted = subtitle_db.delete_project(video_code)
    uploads_dir = (WEB_ROOT / "uploads").resolve()
    if uploads_dir.is_dir():
        for artifact in uploads_dir.glob(f"{video_code}*"):
            if artifact.is_file() and artifact.resolve().is_relative_to(uploads_dir):
                artifact.unlink(missing_ok=True)
    return {"status": "ok", "deleted": deleted}


if __name__ == "__main__":
    for stream in (sys.stdout, sys.stderr):
        if hasattr(stream, "reconfigure"):
            stream.reconfigure(errors="replace")
    try:
        run_app()
    except (FileNotFoundError, RuntimeError, TimeoutError) as error:
        print(f"Không thể khởi động ứng dụng: {error}", file=sys.stderr)
        raise SystemExit(1) from error
