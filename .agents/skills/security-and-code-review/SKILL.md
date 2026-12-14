---
name: security-and-code-review
description: >-
  Use this skill when reviewing code changes, auditing security vulnerabilities, hardening endpoints, or preparing a pull request/commit for the Subtitle App. Performs a two-stage review covering functional spec compliance and OWASP security checks across PHP and FastAPI.
---

# Two-Stage Security & Code Review (`security-and-code-review`)

Thực hiện quy trình rà soát mã nguồn 2 tầng hiện đại (Spec Compliance + OWASP Security & Quality Audit) trước khi bàn giao tính năng hoặc đóng nhánh phát triển.

## Tầng 1: Kiểm tra tuân thủ đặc tả & Hợp đồng hệ thống (Spec & Contract Review)
Đối chiếu toàn bộ `git diff` hoặc các file vừa chỉnh sửa với yêu cầu của người dùng và các bất biến trong `AGENTS.md`:
1. **Tính đầy đủ**: Mọi yêu cầu chức năng đã được hiện thực hóa trọn vẹn, không có hàm giữ chỗ (`TODO`, `pass`) chưa hoàn thiện.
2. **Tính tương thích ngược**:
   - `python python-api\main.py` vẫn tự khởi chạy được cả FastAPI (`:8000`) và PHP Web (`:8080`).
   - Hợp đồng JSON của `POST /generate` (`status`, `language`, `srt_path`, `message`) không bị phá vỡ đối với `process.php`.
   - File `.srt` và `.vtt` luôn được sinh/lưu đồng bộ.

## Tầng 2: Kiểm toán Bảo mật & Chất lượng mã nguồn (Security & Quality Audit)
Đối chiếu chi tiết với danh mục tại [security-checklist.md](./references/security-checklist.md), tập trung vào 5 bề mặt tấn công trọng yếu của dự án:

1. **Chống Path Traversal & Ghi đè file tùy ý (`python-api/main.py` & `web-php/*.php`)**:
   - Kiểm tra `POST /generate`: `Path(req.video_path).resolve()` có được giới hạn chặt trong thư mục `WEB_ROOT / "uploads"` bằng `.is_relative_to(...)` hay không?
   - Kiểm tra `id` và `ext` ở `editor.php`, `save.php`, `export_video.php`: bắt buộc lọc qua regex whitelist `[^a-zA-Z0-9_]`.
2. **Chống Command Injection khi gọi FFmpeg (`export_video.php`)**:
   - Mọi tham số truyền vào `exec()` hoặc `subprocess` phải dùng mảng tham số (trong Python) hoặc bọc `escapeshellarg()` kết hợp `basename()` (trong PHP).
3. **Chống Cross-Site Scripting — XSS (`editor.php`, `process.php`, `export_video.php`)**:
   - Mọi nội dung phụ đề, thông báo lỗi từ API/FFmpeg và tham số URL khi render ra HTML phải dùng `htmlspecialchars($value, ENT_QUOTES, 'UTF-8')`.
4. **An toàn Tải tệp & Quản lý Tài nguyên (`process.php`)**:
   - Kiểm tra cả phần mở rộng lẫn kích thước/lỗi upload (`UPLOAD_ERR_OK`), sinh tên file ngẫu nhiên bằng `random_bytes()`, và xóa file video rác (`unlink`) nếu khâu sinh phụ đề thất bại.
5. **Xử lý Ngoại lệ & Độ tin cậy**:
   - Không để lộ stack trace nội bộ nhạy cảm ra giao diện người dùng; xử lý lỗi dịch `GoogleTranslator` một cách an toàn (fallback giữ nguyên văn bản gốc thay vì làm sập toàn bộ tiến trình tạo phụ đề).

## Định dạng Báo cáo Review
Trình bày kết quả rà soát theo cấu trúc phân loại mức độ nghiêm trọng:
- **[CRITICAL / HIGH]**: Lỗ hổng bảo mật hoặc lỗi làm hỏng luồng chính (bắt buộc sửa ngay).
- **[MEDIUM]**: Lỗi xử lý biên (edge cases), rò rỉ file tạm, hoặc suy giảm hiệu năng.
- **[LOW / NIT]**: Cải thiện khả năng đọc, tách hàm dùng chung, chuẩn hóa kiểu dữ liệu.

## Bước xác thực (Validation)
Không phê duyệt (Approve) bản thay đổi nếu còn bất kỳ phát hiện nào ở mức **CRITICAL** hoặc **HIGH** chưa được khắc phục và kiểm thử lại.
