# AGENTS.md — Subtitle App AI Engineering Rules

Dự án **Subtitle App** (`PTPMMNM-KHMT18-01-NHOM-11`): Ứng dụng tạo, chỉnh sửa và xuất video phụ đề tiếng Việt tự động sử dụng **FastAPI + Faster-Whisper + Deep-Translator** và **PHP 8+ + FFmpeg**.

## 1. Kiến trúc hệ thống & Luồng dữ liệu

- `python-api/main.py`:
  - **Launcher**: Tự động nạp `.venv`, dò tìm `php.exe` (PATH, WinGet, XAMPP, Laragon), kiểm tra cổng `8000` & `8080`, khởi chạy đồng thời `uvicorn main:app` (`127.0.0.1:8000`) và PHP built-in server (`127.0.0.1:8080`).
  - **AI Service**: Nạp `WhisperModel("small", device="cpu", compute_type="int8")` theo cơ chế lazy singleton (`get_model()`), nhận diện giọng nói và dịch sang tiếng Việt qua `GoogleTranslator`, xuất file `.srt`.
- `web-php/`:
  - `index.php` → `process.php`: Nhận file upload (`mp4, mkv, avi, mov, webm`), lưu thành `uploads/vid_<16-hex>.<ext>`, gọi `POST http://127.0.0.1:8000/generate`, sinh thêm bản `.vtt` (`WEBVTT`) từ `.srt`, chuyển hướng sang `editor.php`.
  - `editor.php` → `save.php`: Giao diện xem trước HTML5 `<video>` + `<track>` đồng bộ với form sửa timestamp/văn bản; lưu đồng thời cả `.srt` và `.vtt`.
  - `export_video.php`: Tìm `ffmpeg`, chuyển thư mục làm việc (`chdir`) vào `web-php/uploads/` và gắn cứng phụ đề (Hardsub) bằng bộ lọc `subtitles=<file>.srt`.

## 2. Bất biến kỹ thuật (Invariants bắt buộc tuân thủ)

1. **Đọc trước khi sửa**: Luôn đọc toàn bộ file liên quan ở cả hai phía `web-php/` và `python-api/` trước khi thay đổi hợp đồng dữ liệu hoặc cấu trúc file phụ đề.
2. **Đồng bộ kép `.srt` và `.vtt`**: Mọi thao tác tạo mới hoặc chỉnh sửa phụ đề phải cập nhật nhất quán cả `.srt` (dấu phẩy phần nghìn giây `HH:MM:SS,mmm` dùng cho tải về & FFmpeg) và `.vtt` (header `WEBVTT`, dấu chấm `HH:MM:SS.mmm` dùng cho thẻ `<track>` trên trình duyệt).
3. **FFmpeg trên Windows (`libass`)**: Trong `export_video.php`, **bắt buộc** giữ nguyên chiến lược `chdir($uploadDir)` và chỉ truyền `basename()` vào bộ lọc `-vf subtitles=...` cùng `escapeshellarg()`. Không truyền đường dẫn tuyệt đối chứa dấu hai chấm ổ đĩa (`C:\...`) vào filter `subtitles=` vì cú pháp parser của FFmpeg sẽ bị lỗi trên Windows.
4. **An toàn bảo mật**:
   - Chỉ cho phép `id` khớp mẫu `[a-zA-Z0-9_]` và `ext` nằm trong danh sách trắng `['mp4', 'mkv', 'avi', 'mov', 'webm']`.
   - Đường dẫn `video_path` xử lý tại `POST /generate` phải thuộc phạm vi thư mục `web-php/uploads/`.
   - Mọi dữ liệu hiển thị ra HTML trong PHP phải bọc `htmlspecialchars(..., ENT_QUOTES, 'UTF-8')`.
5. **Mã hóa UTF-8**: Mọi thao tác đọc/ghi file phụ đề tiếng Việt trong Python và PHP phải sử dụng `UTF-8` (không BOM) để không vỡ dấu tiếng Việt khi render bằng FFmpeg.

## 3. Bảng điều phối Kỹ năng AI Agent (`.agents/skills/`)

Kích hoạt đúng kỹ năng chuyên biệt theo giai đoạn phát triển phần mềm:

| Tình huống / Yêu cầu | Kỹ năng cần kích hoạt (`SKILL.md`) |
| :--- | :--- |
| Phân tích yêu cầu mới, thiết kế tính năng xuyên suốt PHP ↔ Python API | `spec-driven-planning` |
| Viết tính năng mới, sửa logic code, viết Unit/Integration Test | `tdd-red-green-refactor` |
| Xử lý lỗi runtime, lỗi cổng 8000/8080, lỗi dịch, lỗi upload hoặc FFmpeg | `systematic-debugging` |
| Xử lý nhận diện Whisper, chuẩn hóa timestamp SRT/VTT, tối ưu FFmpeg | `subtitle-media-pipeline` |
| Rà soát chất lượng code, kiểm tra lỗ hổng bảo mật trước khi commit/PR | `security-and-code-review` |
