# Đặc tả Tính năng: [Tên tính năng / Bản sửa đổi]

## 1. Mục tiêu & Phạm vi
- **Bài toán người dùng**: [Mô tả ngắn gọn giá trị mang lại cho người dùng]
- **Ngoài phạm vi (Non-goals)**: [Những gì chưa làm trong bước này để tránh over-engineering]

## 2. Phân tích tác động liên tầng (Cross-Stack Impact)
- **Python FastAPI (`python-api/main.py`)**:
  - Endpoint / Model thay đổi:
- **PHP Web Frontend (`web-php/*.php`)**:
  - File bị ảnh hưởng (`index.php` / `process.php` / `editor.php` / `save.php` / `export_video.php`):
- **Hợp đồng File (`web-php/uploads/`)**:
  - Tác động tới `.srt`, `.vtt`, hoặc video xuất `_subbed.mp4`:

## 3. Các trường hợp biên & Rủi ro bảo mật (Edge Cases & Security)
- [ ] Dữ liệu đầu vào rỗng / tiếng Việt có dấu / ký tự đặc biệt HTML (`<`, `>`, `&`, `"`)
- [ ] Kiểm soát đường dẫn file nằm trong `web-php/uploads/`
- [ ] Tương thích Windows (FFmpeg `chdir` + `basename`, UTF-8 không BOM)

## 4. Kế hoạch Triển khai theo TDD (Atomic Steps)
1. **Bước 1 (RED — Viết Test)**:
   - File test: `python-api/tests/test_...py`
   - Kỳ vọng thất bại ban đầu:
2. **Bước 2 (GREEN — Hiện thực Backend/Frontend)**:
   - File sửa đổi:
3. **Bước 3 (REFACTOR & VERIFY)**:
   - Chạy `verify_stack.ps1` và `validate_subtitles.py`
