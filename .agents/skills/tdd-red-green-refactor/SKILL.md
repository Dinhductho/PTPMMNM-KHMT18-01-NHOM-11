---
name: tdd-red-green-refactor
description: >-
  Use this skill whenever writing new features, fixing bugs, or refactoring logic in python-api or web-php. Enforces a strict Red-Green-Refactor Test-Driven Development workflow with mocked Whisper/Translator unit tests, PHP lint checks, and automated stack verification.
---

# Red-Green-Refactor TDD (`tdd-red-green-refactor`)

Áp dụng kỷ luật **True Red/Green TDD** hiện đại cho AI Coding Agent: luôn định nghĩa bài kiểm thử thất bại (*Red*) làm tiêu chuẩn hoàn thành khách quan trước khi viết mã sản phẩm (*Green*), sau đó mới tối ưu cấu trúc (*Refactor*).

## Nguyên tắc cốt lõi
- **Không tải mô hình nặng khi chạy Unit Test**: Khi kiểm thử `python-api/main.py`, luôn mock `get_model()` (`WhisperModel`) và `GoogleTranslator` theo mẫu trong [testing-patterns.md](./references/testing-patterns.md) để bộ test chạy dưới 1 giây và không phụ thuộc mạng Internet.
- **Không bỏ qua kiểm tra cú pháp PHP**: Mọi thay đổi trong `web-php/*.php` đều phải qua bước kiểm tra `php -l` và kiểm thử logic chuyển đổi `.srt` ↔ `.vtt`.

## Chu trình 4 bước bắt buộc

### 1. RED — Viết bài kiểm thử thất bại trước
- Tạo hoặc cập nhật file test trong `python-api/tests/` (dùng `unittest` hoặc `pytest` với `fastapi.testclient.TestClient`) hoặc script kiểm thử PHP CLI.
- Chạy test để xác nhận test **thất bại đúng vì tính năng chưa tồn tại hoặc lỗi chưa được vá** (không phải thất bại do lỗi cú pháp hay thiếu import).

### 2. GREEN — Viết lượng mã tối thiểu để vượt qua bài test
- Triển khai đúng logic cần thiết trong `python-api/main.py` hoặc `web-php/*.php`.
- Không thêm các tính năng suy đoán ngoài phạm vi bài test hiện tại (YAGNI).
- Chạy lại bài test vừa viết cho đến khi đạt trạng thái **PASS**.

### 3. REFACTOR — Làm sạch mã nguồn & loại bỏ trùng lặp
- Tinh chỉnh tên biến, tách hàm dùng chung (ví dụ gom logic chuyển đổi SRT sang VTT giữa `process.php` và `save.php`), bổ sung type hints cho Python và `declare(strict_types=1);` cho PHP.
- Giữ toàn bộ bộ test luôn xanh sau mỗi lần chỉnh sửa.

### 4. VERIFY — Chạy kịch bản xác thực toàn stack
Chạy script kiểm tra tự động toàn dự án:
- PowerShell: `powershell -ExecutionPolicy Bypass -File .agents/skills/tdd-red-green-refactor/scripts/verify_stack.ps1`
- Xem chi tiết mẫu test tại: [testing-patterns.md](./references/testing-patterns.md)

## Bước xác thực (Validation)
Chỉ kết luận hoàn thành nhiệm vụ khi `verify_stack.ps1` trả về mã thoát `0` (cú pháp Python hợp lệ, toàn bộ unit test PASS, toàn bộ file `web-php/*.php` đạt `No syntax errors detected`).
