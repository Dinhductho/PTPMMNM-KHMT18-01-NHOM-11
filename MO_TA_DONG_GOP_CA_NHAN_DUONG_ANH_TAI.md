# MÔ TẢ ĐÓNG GÓP VÀ ĐỊNH NGHĨA NHÁNH ĐÓNG GÓP CÁ NHÂN — DƯƠNG ANH TÀI

- **Nhóm**: Nhóm 11 (`PTPMMNM - KHMT18-01`)
- **Họ và tên**: **Dương Anh Tài**
- **Đề tài**: **Subtitle App** — Ứng dụng Web tạo, chỉnh sửa và xuất video phụ đề tiếng Việt tự động tích hợp hệ thống kỹ năng AI Coding Agent (`FastAPI` + `Faster-Whisper` + `PHP 8` + `FFmpeg` + `Agent Skills`)
- **Repository GitHub**: https://github.com/Dinhductho/PTPMMNM-KHMT18-01-NHOM-11

## 1. Quy tắc nhánh đóng góp cá nhân
- `duonganhtai/*`
- `duonganhtai/fix/*`
- `duonganhtai/feat/*`

**Nhánh thực tế trên GitHub**:
- `duonganhtai/fix/ffmpeg-winget-discovery`: Sửa cơ chế tự động dò tìm `ffmpeg.exe` cài qua `WinGet` (`Gyan.FFmpeg*`) và kiểm tra danh sách trắng định dạng video trong `web-php/export_video.php`.
- `duonganhtai/feat/readme-and-media-skills`: Biên soạn tài liệu hướng dẫn triển khai dự án `README.md`, cấu hình `.gitignore`, và thiết kế 2 kỹ năng AI Agent chuyên sâu về xử lý đa phương tiện & chẩn đoán môi trường (`subtitle-media-pipeline`, `systematic-debugging`).

## 2. Mô tả đóng góp (33.3% khối lượng dự án — Chia đều 3 thành viên)
- Biên soạn và duy trì tài liệu trung tâm của dự án (`README.md`, `.gitignore`): hướng dẫn cấu trúc hệ thống, yêu cầu môi trường Python 3.12 / PHP 8+ / FFmpeg, cách khởi tạo `.venv` và cách vận hành toàn bộ ứng dụng.
- Phát triển và tối ưu mô-đun kết xuất gắn cứng phụ đề tiếng Việt vào video (`web-php/export_video.php`) bằng `FFmpeg` với bộ lọc `-vf subtitles=...` an toàn trên Windows (`chdir` + `basename` + `escapeshellarg`) và truyền tải tệp MP4 trực tiếp về trình duyệt.
- Thiết kế kỹ năng `subtitle-media-pipeline` (kèm công cụ tự động kiểm định file phụ đề `validate_subtitles.ps1` / `validate_subtitles.py` và cẩm nang `srt-vtt-ffmpeg-guide.md`) cho AI Agent.
- Thiết kế kỹ năng gỡ lỗi hệ thống 4 giai đoạn `systematic-debugging` (kèm công cụ chẩn đoán môi trường tự động `diagnose_env.ps1` / `diagnose_env.py` và danh mục lỗi `failure-modes.md`).

## 3. Vai trò trong kiến trúc hệ thống
- **Phụ trách Tầng Kết xuất Đa phương tiện FFmpeg, Tài liệu Triển khai & Kỹ năng Chẩn đoán/Media cho AI Agent (Media Rendering, Documentation & Diagnostics Layer)**: Đảm bảo quá trình gắn cứng phụ đề tiếng Việt ra video MP4 hoàn chỉnh hoạt động ổn định trên môi trường Windows, chuẩn hóa tài liệu hướng dẫn cài đặt (`README.md`) và cung cấp bộ công cụ chẩn đoán môi trường tự động cho nhóm.
