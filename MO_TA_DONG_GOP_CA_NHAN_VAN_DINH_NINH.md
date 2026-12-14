# MÔ TẢ ĐÓNG GÓP VÀ ĐỊNH NGHĨA NHÁNH ĐÓNG GÓP CÁ NHÂN — VĂN ĐÌNH NINH

- **Nhóm**: Nhóm 11 (`PTPMMNM - KHMT18-01`)
- **Họ và tên**: **Văn Đình Ninh**
- **Đề tài**: **Subtitle App** — Ứng dụng Web tạo, chỉnh sửa và xuất video phụ đề tiếng Việt tự động tích hợp hệ thống kỹ năng AI Coding Agent (`FastAPI` + `Faster-Whisper` + `PHP 8` + `FFmpeg` + `Agent Skills`)
- **Repository GitHub**: https://github.com/Dinhductho/PTPMMNM-KHMT18-01-NHOM-11

## 1. Quy tắc nhánh đóng góp cá nhân
- `vandinhninh/*`
- `vandinhninh/fix/*`
- `vandinhninh/feat/*`

**Nhánh thực tế trên GitHub**:
- `vandinhninh/fix/api-path-and-timestamp`: Khắc phục lỗ hổng Path Traversal tại endpoint `POST /generate` (giới hạn phạm vi `web-php/uploads/`) và sửa lỗi sai số dấu phẩy động IEEE-754 trong hàm `format_time()` (`python-api/main.py`).
- `vandinhninh/feat/ai-backend-and-tdd-skills`: Bổ sung cơ chế dịch dự phòng `MyMemoryTranslator` khi `GoogleTranslator` bị giới hạn tần suất, xây dựng bộ Unit Tests TDD (`python-api/tests/test_main.py`) và 2 kỹ năng AI Agent về kiểm thử TDD & bảo mật (`tdd-red-green-refactor`, `security-and-code-review`).

## 2. Mô tả đóng góp (33.3% khối lượng dự án — Chia đều 3 thành viên)
- Phát triển dịch vụ Backend AI bằng `FastAPI` (`python-api/main.py`, `python-api/requirements.txt`): tích hợp mô hình nhận diện giọng nói `Faster-Whisper` (`small, int8`) và dịch tự động sang tiếng Việt (`GoogleTranslator` kết hợp fallback `MyMemoryTranslator`) qua endpoint `POST /generate` và `GET /health`.
- Xây dựng bộ khởi chạy đa tiến trình (`run_app()` trong `python-api/main.py`) tự động kích hoạt `.venv`, dò tìm `php.exe`, kiểm tra cổng và vận hành đồng thời Uvicorn (`:8000`) cùng PHP Built-in Server (`:8080`).
- Phát triển mô-đun tiếp nhận video upload ở phía server và giao tiếp HTTP JSON với FastAPI (`web-php/process.php`), sinh tệp `.srt` và chuyển đổi bước đầu sang `.vtt`.
- Xây dựng bộ Unit Tests TDD với mock mô hình AI (`python-api/tests/test_main.py`) cùng 2 kỹ năng AI Agent `tdd-red-green-refactor` (`verify_stack.ps1`) và `security-and-code-review` (`security-checklist.md`).

## 3. Vai trò trong kiến trúc hệ thống
- **Phụ trách Tầng Lõi Dịch vụ AI Backend, Bộ Khởi chạy Đa tiến trình & Kiểm thử/Bảo mật API (AI Core Service, Process Launcher & TDD/Security Layer)**: Đảm nhiệm động cơ xử lý trung tâm của ứng dụng (nhận diện âm thanh thành văn bản, dịch máy sang tiếng Việt, điều phối giao tiếp liên tiến trình giữa PHP Web và Python API, kiểm soát an toàn bảo mật endpoint).
