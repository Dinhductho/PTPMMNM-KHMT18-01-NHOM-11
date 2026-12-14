---
name: spec-driven-planning
description: >-
  Use this skill before implementing any new feature, refactoring architecture, or modifying cross-service behavior between the PHP web frontend and the Python FastAPI subtitle backend. Guides the agent to inspect all affected files first, clarify ambiguities, analyze impact across SRT/VTT/FFmpeg contracts, and produce an actionable step-by-step specification.
---

# Spec-Driven Planning (`spec-driven-planning`)

Áp dụng phương pháp **Spec-Driven Development (SDD)** (lấy cảm hứng từ quy trình *Superpowers Brainstorming & Planning*): ngăn chặn việc sinh mã vội vàng khi chưa nắm rõ kiến trúc và hợp đồng dữ liệu giữa `web-php/` và `python-api/`.

## Quy trình thực thi bắt buộc

### Bước 1: Khảo sát toàn diện ngữ cảnh (Read-All-First)
Trước khi đề xuất giải pháp hoặc viết bất kỳ dòng code nào, hãy đọc toàn bộ các file nằm trong luồng dữ liệu bị ảnh hưởng:
- **Luồng tải lên & sinh phụ đề**: `web-php/index.php` → `web-php/process.php` → `python-api/main.py` (`POST /generate`).
- **Luồng chỉnh sửa & đồng bộ**: `web-php/editor.php` → `web-php/save.php` (đồng bộ `.srt` và `.vtt` trong `web-php/uploads/`).
- **Luồng kết xuất video**: `web-php/export_video.php` (gọi CLI `ffmpeg` với bộ lọc `subtitles=`).

### Bước 2: Phỏng vấn làm rõ yêu cầu (Clarify Edge Cases)
Nếu yêu cầu của người dùng còn mơ hồ, hãy đặt câu hỏi ngắn gọn để chốt các quyết định thiết kế trước khi lập kế hoạch:
- Ngôn ngữ nguồn/đích (chỉ dịch sang tiếng Việt hay cho phép chọn ngôn ngữ đích)?
- Định dạng đầu ra (chỉ `.srt`/`.vtt` hay thêm `.ass`, song ngữ, hoặc tuỳ chỉnh font chữ Hardsub)?
- Yêu cầu hiệu năng (xử lý đồng bộ qua HTTP timeout 600s hiện tại hay chuyển sang hàng đợi bất đồng bộ / tiến trình nền)?

### Bước 3: Phân tích tác động liên tầng (Cross-Stack Impact Analysis)
Kiểm tra 4 ranh giới hợp đồng dữ liệu:
1. **API Payload & Response**: Cấu trúc JSON giữa `process.php` và `VideoRequest` / response của `POST /generate` trong `python-api/main.py`.
2. **File System Artifacts**: Quy ước đặt tên `vid_<16-hex>.<ext>`, `.srt`, `.vtt`, và `<id>_subbed.mp4` trong `web-php/uploads/`.
3. **Timestamp & Encoding**: Tương thích giữa `format_time()` ở Python (`HH:MM:SS,mmm`) và bộ chuyển đổi regex sang WebVTT (`HH:MM:SS.mmm`) ở PHP.
4. **Windows Runtime**: Tương thích đường dẫn trên Windows cho `.venv`, `php.exe` và `ffmpeg.exe`.

### Bước 4: Lập bản đặc tả triển khai (Implementation Plan)
Sử dụng mẫu tại [feature-spec-template.md](./resources/feature-spec-template.md) để chia nhỏ công việc thành từng tác vụ nguyên tử (mỗi bước kéo dài 2–5 phút, chỉ rõ file sửa đổi và lệnh kiểm chứng).

## Bước xác thực (Validation)
- Bản kế hoạch phải liệt kê đầy đủ đường dẫn file cần tạo/sửa.
- Mỗi bước thay đổi code đều phải gắn kèm một tiêu chí kiểm thử cụ thể (chuyển tiếp sang kỹ năng `tdd-red-green-refactor`).
