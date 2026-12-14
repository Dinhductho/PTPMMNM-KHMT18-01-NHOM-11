# Báo cáo Demo Thực thi Bộ 5 Kỹ năng AI Agent trên Subtitle App

Tài liệu này ghi lại quá trình áp dụng tuần tự 5 kỹ năng trong `.agents/skills/` trên dự án **Subtitle App**.

---

## 1. Kết quả Rà soát Bảo mật & Kỹ thuật (`security-and-code-review` + `subtitle-media-pipeline`)

1. **`[HIGH]` Lỗ hổng Path Confinement tại `POST /generate` (`python-api/main.py`)**:
   - *Hiện trạng*: `video_path = Path(req.video_path).resolve()` chỉ kiểm tra `is_file()` mà không giới hạn trong `web-php/uploads/`. Tiến trình cục bộ gửi đường dẫn ngoài `uploads/` có thể đọc/phiên âm file bất kỳ và ghi đè `<file>.srt`.
   - *Giải pháp*: Kiểm tra `video_path.is_relative_to((WEB_ROOT / "uploads").resolve())` trước khi xử lý.
2. **`[MEDIUM]` Sai số IEEE-754 Floating-Point trong `format_time()` (`python-api/main.py`)**:
   - *Hiện trạng*: `(2.505 - int(2.505)) * 1000 = 504.9999999999999` → bị `int()` cắt cụt thành `00:00:02,504` thay vì `00:00:02,505`; `1.9999` thành `00:00:01,999` thay vì `00:00:02,000`.
   - *Giải pháp*: Tính `total_ms = max(0, int(round(seconds * 1000)))` rồi tách giờ, phút, giây, mili-giây bằng `divmod`.
3. **`[MEDIUM]` Đánh số thứ tự SRT bị nhảy bậc khi xóa dòng trống & Whitelist `$ext` (`web-php/save.php`, `editor.php`, `export_video.php`)**:
   - *Hiện trạng*: Trong `save.php`, khi người dùng xóa nội dung 1 dòng phụ đề thừa, chỉ số ghi ra là `($i + 1)` khiến file `.srt` bắt đầu từ `2` hoặc nhảy số (`1, 3, 4`), vi phạm chuẩn SubRip. Ngoài ra `$ext` chưa kiểm tra whitelist `['mp4', 'mkv', 'avi', 'mov', 'webm']`.
   - *Giải pháp*: Dùng bộ đếm tuần tự `$seqIndex` tăng dần cho các cue hợp lệ, kiểm tra định dạng dòng thời gian SRT, và kiểm tra whitelist `$allowedExtensions`.

---

## 2. Đặc tả Triển khai theo TDD (`spec-driven-planning` → `tdd-red-green-refactor`)

- **Bước 1 (RED)**: Tạo `python-api/tests/test_main.py` kiểm thử `format_time(2.505)`, `format_time(1.9999)`, kiểm thử từ chối `video_path` ngoài `web-php/uploads/`, và kiểm thử luồng `POST /generate` với mock `WhisperModel` + `GoogleTranslator`. Chạy test để chứng minh trạng thái **FAIL (RED)** trên mã nguồn cũ.
- **Bước 2 (GREEN)**: Cập nhật `python-api/main.py` và `web-php/save.php`, `editor.php`, `export_video.php`. Chạy lại test đạt **PASS (GREEN)**.
- **Bước 3 (VERIFY)**: Chạy `diagnose_env.ps1`, `diagnose_env.py`, `verify_stack.ps1` và `validate_subtitles.py`.
- **Bước 4 (E2E LIVE RUN)**: Khởi chạy cả Python FastAPI (`127.0.0.1:8000`) và PHP Web (`127.0.0.1:8080`), tạo video mẫu có giọng nói thật, chạy toàn bộ luồng Upload → Whisper ASR + Dịch tiếng Việt → Sửa phụ đề `.srt`/`.vtt` → Xuất video Hardsub bằng FFmpeg (`_subbed.mp4`) và mở giao diện trên trình duyệt.
