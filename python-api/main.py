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


app = FastAPI()
model: WhisperModel | None = None


class VideoRequest(BaseModel):
    video_path: str


@app.get("/")
def root():
    return {
        "status": "ok",
        "service": "Subtitle API",
        "endpoints": {
            "generate": "POST /generate",
            "health": "GET /health",
        },
    }


@app.get("/health")
def health():
    return {"status": "ok"}


def get_model() -> WhisperModel:
    global model
    if model is None:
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
    uploads_root = (WEB_ROOT / "uploads").resolve()
    video_path = Path(req.video_path).resolve()

    if not video_path.is_relative_to(uploads_root):
        return {"status": "error", "message": "Đường dẫn video không hợp lệ"}

    if not video_path.is_file():
        return {"status": "error", "message": "Không tìm thấy file video"}

    try:
        segments, info = get_model().transcribe(str(video_path), beam_size=5)
        detected_lang = info.language
        srt_path = video_path.with_suffix(".srt")
        translator = GoogleTranslator(source="auto", target="vi")

        with srt_path.open("w", encoding="utf-8") as srt_file:
            for index, segment in enumerate(segments, start=1):
                text = segment.text.strip()

                if detected_lang != "vi" and text:
                    text = translate_to_vietnamese(text, detected_lang, translator)

                srt_file.write(
                    f"{index}\n"
                    f"{format_time(segment.start)} --> {format_time(segment.end)}\n"
                    f"{text}\n\n"
                )
    except Exception as error:
        return {
            "status": "error",
            "message": f"Không thể xử lý video: {error}",
        }

    return {
        "status": "success",
        "language": detected_lang,
        "srt_path": str(srt_path),
    }


if __name__ == "__main__":
    for stream in (sys.stdout, sys.stderr):
        if hasattr(stream, "reconfigure"):
            stream.reconfigure(errors="replace")
    try:
        run_app()
    except (FileNotFoundError, RuntimeError, TimeoutError) as error:
        print(f"Không thể khởi động ứng dụng: {error}", file=sys.stderr)
        raise SystemExit(1) from error
