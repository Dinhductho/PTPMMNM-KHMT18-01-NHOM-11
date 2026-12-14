# MÔ TẢ ĐÓNG GÓP VÀ ĐỊNH NGHĨA NHÁNH ĐÓNG GÓP CÁ NHÂN — ĐINH ĐỨC THỌ

- **Nhóm**: Nhóm 11 (`PTPMMNM - KHMT18-01`)
- **Họ và tên**: **Đinh Đức Thọ**
- **Đề tài**: **Subtitle App** — Ứng dụng Web tạo, chỉnh sửa và xuất video phụ đề tiếng Việt tự động tích hợp hệ thống kỹ năng AI Coding Agent (`FastAPI` + `Faster-Whisper` + `PHP 8` + `FFmpeg` + `Agent Skills`)
- **Repository GitHub**: https://github.com/Dinhductho/PTPMMNM-KHMT18-01-NHOM-11

## 1. Quy tắc nhánh đóng góp cá nhân
- `ducthopv/*`
- `ducthopv/fix/*`
- `ducthopv/feat/*`

**Nhánh thực tế trên GitHub**:
- `ducthopv/fix/srt-sequential-index`: Chuẩn hóa đánh số thứ tự SRT liên tiếp `1, 2, 3...` và kiểm tra regex mốc thời gian trong `web-php/save.php`.
- `ducthopv/feat/subtitle-editor-and-skills`: Hoàn thiện kiểm tra danh sách trắng định dạng trên `web-php/editor.php`, xây dựng quy tắc kiến trúc `AGENTS.md` và kỹ năng lập đặc tả `.agents/skills/spec-driven-planning/`.

## 2. Mô tả đóng góp (33.3% khối lượng dự án — Chia đều 3 thành viên)
- Phát triển giao diện chọn & tải video đầu vào (`web-php/index.php`) hỗ trợ lọc định dạng `mp4, mkv, avi, mov, webm` và hiển thị trạng thái chờ xử lý.
- Xây dựng giao diện trình phát HTML5 `<video>` tích hợp thẻ `<track>` WebVTT tiếng Việt chống cache (`?t=time()`) song song với bảng chỉnh sửa mốc thời gian/văn bản và tính năng bấm vào câu phụ đề để tua nhanh video `seekVideo()` (`web-php/editor.php`).
- Xây dựng chức năng kiểm tra hợp lệ thời gian, đánh số thứ tự liên tục và lưu đồng bộ kép cả hai định dạng `.srt` (dấu phẩy `,`) và `.vtt` (tiêu đề `WEBVTT`, dấu chấm `.`) tại `web-php/save.php`, bọc `htmlspecialchars` chống XSS.
- Thiết kế `AGENTS.md` (quy tắc điều phối chung) và kỹ năng `spec-driven-planning` (`SKILL.md` + mẫu đặc tả `feature-spec-template.md`) cho AI Agent của nhóm.

## 3. Vai trò trong kiến trúc hệ thống
- **Phụ trách Tầng Giao diện Người dùng, Trình biên tập Phụ đề Web & Kỹ năng Đặc tả AI Agent (Presentation, Subtitle Editor & Spec Planning Layer)**: Quản lý luồng tương tác trực tiếp với người dùng từ bước tải video lên, xem trước phụ đề tiếng Việt trực tiếp trên trình duyệt đến bước chỉnh sửa và đảm bảo tính toàn vẹn đồng bộ của cặp tệp `.srt`/`.vtt`.
