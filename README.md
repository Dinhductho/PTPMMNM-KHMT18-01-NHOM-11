# Subtitle App

Ứng dụng tạo, sửa và xuất phụ đề tiếng Việt bằng Faster Whisper, FastAPI và PHP thuần.

## Cấu trúc

- `python-api/main.py`: API nhận diện giọng nói, dịch sang tiếng Việt và quản trị Database REST API.
- `python-api/db.py` & `database/schema.sql`: Tầng cơ sở dữ liệu quan hệ SQLite 3 bảng (`videos`, `subtitle_cues`, `export_history`).
- `web-php/`: giao diện tải video, chỉnh sửa, lưu đồng bộ `.srt`/`.vtt`, quản lý kho dự án (`history.php`) và xuất Hardsub.
- `web-php/uploads/`: nơi lưu video và file phụ đề.

## Yêu cầu

- Python 3.10–3.12 (khuyến nghị Python 3.12)
- PHP 8+
- FFmpeg có trong `PATH`

## Chạy ứng dụng

Đảm bảo PHP 8+ và FFmpeg đã được cài đặt. Launcher tự tìm PHP trong PATH,
WinGet, XAMPP hoặc Laragon; Python API dùng môi trường `.venv` đã cài dependencies.
Chạy một lệnh từ thư mục dự án:

```bash
python python-api\main.py
```

Launcher tự khởi động cả API Python và web PHP, rồi mở
`http://127.0.0.1:8080/index.php` trong trình duyệt. Nhấn `Ctrl+C` trong cửa sổ
terminal để dừng cả hai dịch vụ.

Nếu cần cài mới môi trường Python:

```powershell
py -3.12 -m venv python-api\.venv
python-api\.venv\Scripts\python.exe -m pip install -r python-api\requirements.txt
```

## Hệ thống Kỹ năng AI Agent (`.agents/skills/`)

Dự án tích hợp bộ **AI Coding Agent Skills** chuẩn `SKILL.md` (`agentskills.io` / Antigravity / Claude Code / Cursor) hỗ trợ toàn diện quy trình phát triển phần mềm:

- `AGENTS.md`: Bản đồ kiến trúc, bất biến kỹ thuật và bảng điều phối Skill.
- `.agents/skills/spec-driven-planning`: Phân tích tác động liên tầng PHP ↔ FastAPI & lập đặc tả trước khi code.
- `.agents/skills/tdd-red-green-refactor`: Quy trình Red-Green-Refactor TDD với mock Whisper/Translator và script xác thực stack (`verify_stack.ps1`).
- `.agents/skills/systematic-debugging`: Gỡ lỗi có hệ thống 4 giai đoạn kèm script chẩn đoán tự động (`diagnose_env.ps1` / `diagnose_env.py`).
- `.agents/skills/security-and-code-review`: Rà soát mã nguồn & kiểm toán bảo mật OWASP 2 tầng.
- `.agents/skills/subtitle-media-pipeline`: Chuẩn hóa Whisper ASR, đồng bộ SRT/WebVTT, FFmpeg Hardsub Windows và công cụ kiểm định (`validate_subtitles.ps1` / `validate_subtitles.py`).

Xem thuyết minh chi tiết và câu lệnh mẫu tại `docs/AI_AGENT_SKILLS.md`.
