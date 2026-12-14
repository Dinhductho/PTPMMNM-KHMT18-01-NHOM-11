# Danh mục Kiểm toán Bảo mật Subtitle App (`security-checklist.md`)

## 1. Kiểm soát Truy cập Đường dẫn Tệp (Path Confinement — OWASP A01)
- [ ] **`python-api/main.py` (`POST /generate`)**:
  - Rủi ro: Nếu chỉ dùng `Path(req.video_path).resolve()` mà không kiểm tra thư mục cha, bất kỳ tiến trình cục bộ nào gọi `POST http://127.0.0.1:8000/generate` đều có thể trỏ tới file bất kỳ trên ổ đĩa và ghi đè file `<tên_file>.srt` cùng thư mục.
  - Chuẩn an toàn:
    ```python
    uploads_root = (WEB_ROOT / "uploads").resolve()
    video_path = Path(req.video_path).resolve()
    if not video_path.is_relative_to(uploads_root):
        return {"status": "error", "message": "Đường dẫn video không hợp lệ"}
    ```
- [ ] **`web-php/editor.php`, `save.php`, `export_video.php`**:
  - Luôn làm sạch `$id` bằng `preg_replace('/[^a-zA-Z0-9_]/', '', ...)` và kiểm tra `$ext` thuộc danh sách trắng `['mp4', 'mkv', 'avi', 'mov', 'webm']`.

## 2. Phòng chống Command Injection (OWASP A03)
- [ ] **`web-php/export_video.php`**:
  - Không bao giờ nối trực tiếp biến từ `$_GET` / `$_POST` vào `exec()`, `shell_exec()`, `system()`.
  - Bắt buộc dùng `basename()` kết hợp `escapeshellarg()` cho cả đường dẫn `ffmpeg`, file video nguồn, bộ lọc `subtitles=` và file đầu ra.

## 3. Phòng chống Cross-Site Scripting — XSS (OWASP A03)
- [ ] **`web-php/editor.php`**:
  - Mọi giá trị `index`, `time`, `text`, `id`, `ext` khi nhúng vào HTML/thuộc tính đều phải dùng `htmlspecialchars((string) $val, ENT_QUOTES, 'UTF-8')`.
  - Giá trị truyền vào sự kiện JS inline như `onclick="seekVideo(...)"` phải được ép kiểu số thực `(float)` rõ ràng.

## 4. Kiểm định Dữ liệu Đầu vào & Tải Tệp (OWASP A04)
- [ ] **`web-php/process.php`**:
  - Kiểm tra `is_uploaded_file()` / `move_uploaded_file()`.
  - Có thể tăng cường kiểm tra MIME thực tế bằng `finfo_file(finfo_open(FILEINFO_MIME_TYPE), ...)` để ngăn tệp giả mạo phần mở rộng `.mp4`.
- [ ] **`web-php/save.php`**:
  - Kiểm tra định dạng dòng thời gian khớp mẫu `^\d{2}:\d{2}:\d{2},\d{3}\s*-->\s*\d{2}:\d{2}:\d{2},\d{3}$` trước khi ghi xuống `.srt` để tránh làm lỗi bộ lọc `libass` của FFmpeg.
