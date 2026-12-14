# MÔ TẢ ĐÓNG GÓP VÀ ĐỊNH NGHĨA NHÁNH ĐÓNG GÓP CÁ NHÂN

- **Nhóm**: Nhóm 11 (`PTPMMNM - KHMT18-01`)
- **Thành viên Nhóm 11**:
  1. **Đinh Đức Thọ** (Cá nhân nộp báo cáo này)
  2. **Dương Anh Tài**
  3. **Văn Đình Ninh**
- **Họ và tên sinh viên**: **Đinh Đức Thọ**
- **Đề tài**: **Subtitle App** — Ứng dụng Web tạo, chỉnh sửa và xuất video phụ đề tiếng Việt tự động tích hợp hệ thống kỹ năng AI Coding Agent (`FastAPI` + `Faster-Whisper` + `PHP 8` + `FFmpeg` + `Agent Skills`)
- **Repository GitHub**: https://github.com/Dinhductho/PTPMMNM-KHMT18-01-NHOM-11

---

## 1. Quy tắc nhánh đóng góp cá nhân (Branch Naming Convention)

Toàn bộ nhánh đóng góp của **Đinh Đức Thọ** tuân thủ tiền tố `ducthopv` (không chỉnh sửa trực tiếp trên `main` và không chạm vào `README.md` thuộc phạm vi của Dương Anh Tài để tránh xung đột):

- `ducthopv/*` — Nhánh tích hợp công việc cá nhân (`ducthopv/submission`).
- `ducthopv/feat/*` — Nhánh phát triển tính năng & thiết kế AI Agent Skills:
  - `ducthopv/feat/dual-save-srt-vtt` (Xử lý lưu và đồng bộ kép `.srt` & `.vtt` tại `web-php/save.php`)
  - `ducthopv/feat/subtitle-editor-vtt` (Trình xem trước `<video>` + `<track>` và chỉnh sửa phụ đề `web-php/editor.php`)
  - `ducthopv/feat/agent-spec-skill` (Thiết kế quy tắc `AGENTS.md` và bộ kỹ năng `.agents/skills/` hỗ trợ AI Agent Coding)
- `ducthopv/fix/*` — Nhánh sửa lỗi & chuẩn hóa dữ liệu giao diện:
  - `ducthopv/fix/srt-sequential-index` (Đánh lại số thứ tự SRT liên tiếp `1, 2, 3...` và kiểm tra regex mốc thời gian khi lưu phụ đề trong `web-php/save.php`)
  - `ducthopv/fix/xss-whitelist-ext` (Kiểm tra danh sách trắng định dạng video và bọc `htmlspecialchars` chống XSS trên `web-php/editor.php`, `web-php/save.php`)

---

## 2. Mô tả đóng góp cá nhân của Đinh Đức Thọ (33.3% — Chia đều 3 thành viên)

1. **Xây dựng giao diện chọn & tải video đầu vào (`web-php/index.php`)**:
   - Thiết kế form tải tệp video trực quan, lọc định dạng hợp lệ ngay trên trình duyệt (`mp4, mkv, avi, mov, webm`) và hiển thị thông báo trạng thái chờ xử lý (`#loading`).
2. **Phát triển trình xem trước Video WebVTT & Giao diện sửa phụ đề (`web-php/editor.php`)**:
   - Xây dựng giao diện 2 cột song song: cột trái phát HTML5 `<video>` kèm thẻ `<track kind="subtitles" srclang="vi">` có tham số `?t=time()` chống cache cũ; cột phải hiển thị danh sách ô nhập thời gian và nội dung từng câu phụ đề.
   - Cài đặt hàm JavaScript `seekVideo(seconds)` cho phép bấm vào câu phụ đề bất kỳ để tua nhanh video đến đúng thời điểm tương ứng.
3. **Xử lý lưu trữ & đồng bộ kép định dạng `.srt` và `.vtt` (`web-php/save.php`)**:
   - Kiểm tra hợp lệ tham số `id`, danh sách trắng `ext` và định dạng chuỗi thời gian `HH:MM:SS,mmm --> HH:MM:SS,mmm`.
   - Đánh số thứ tự liên tục và ghi đồng bộ cả file `.srt` (dùng dấu phẩy `,` cho tải về & FFmpeg) lẫn file `.vtt` (tiêu đề `WEBVTT`, chuyển dấu phẩy thành dấu chấm `.` cho trình duyệt).
4. **Thiết kế Hệ thống Kỹ năng AI Agent hỗ trợ phát triển phần mềm (`AGENTS.md`, `.agents/skills/`)**:
   - Thiết kế `AGENTS.md` và bộ 5 kỹ năng chuẩn `SKILL.md` (`spec-driven-planning`, `tdd-red-green-refactor`, `systematic-debugging`, `security-and-code-review`, `subtitle-media-pipeline`) phục vụ quy trình Agent Coding cho dự án.

---

## 3. Vai trò trong kiến trúc hệ thống

- **Phụ trách Tầng Giao diện Người dùng, Trình biên tập Phụ đề Web & Điều phối AI Agent Skills (Presentation, Subtitle Editor & Agent Skills Layer)**:
  - Quản lý điểm tương tác trực tiếp với người dùng cuối từ khâu chọn video tải lên (`index.php`), xem trước phụ đề tiếng Việt trên trình duyệt (`editor.php`) đến khâu chỉnh sửa, kiểm tra hợp lệ và đảm bảo tính nhất quán dữ liệu giữa cặp tệp `.srt` và `.vtt` (`save.php`), đồng thời chuẩn hóa bộ kỹ năng AI Agent hỗ trợ quy trình phát triển của nhóm.

---

## 4. Bảng phân chia công việc đồng đều 3 thành viên Nhóm 11 (33.3% × 3)

| Thành viên | Tỷ trọng | Vai trò trong kiến trúc hệ thống | Phạm vi File & Hạng mục phụ trách (Tách biệt, không chồng chéo) |
| :--- | :-: | :--- | :--- |
| **1. Đinh Đức Thọ** (`ducthopv/*`) | **33.3%** | **Tầng Giao diện Web, Trình sửa Phụ đề & Thiết kế AI Agent Skills** | `web-php/index.php`, `web-php/editor.php`, `web-php/save.php`, `AGENTS.md`, `.agents/skills/*`, `docs/*` |
| **2. Dương Anh Tài** | **33.3%** | **Tài liệu Hệ thống (`README.md`), Chuẩn hóa Triển khai & Kết xuất Video Hardsub** | `README.md`, `.gitignore`, hướng dẫn cài đặt môi trường & quy trình kết xuất video FFmpeg (`web-php/export_video.php`, kiểm thử vận hành) |
| **3. Văn Đình Ninh** (`ninh206`) | **33.3%** | **Tầng Lõi AI Backend, Dịch vụ FastAPI/Launcher & Cầu nối Xử lý AI** | `python-api/main.py` (Whisper ASR, Dịch tiếng Việt, FastAPI `/generate`, `/health`, Launcher đa tiến trình `:8000`/`:8080`), `python-api/requirements.txt`, `web-php/process.php` |
