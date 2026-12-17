---
name: systematic-debugging
description: >-
  Use this skill when diagnosing runtime errors, service startup failures on ports 8000 or 8080, Faster-Whisper CPU transcription bottlenecks, batch translation or rate-limit errors, PHP 200MB upload limits, WebVTT preview mismatches, or Windows FFmpeg libass hardsub export failures. Enforces a strict 4-phase root-cause investigation before applying any code fix.
---

# Systematic Debugging (`systematic-debugging`)

Ngăn chặn triệt để thói quen "sửa mò" (*shotgun debugging*). Mọi sự cố phát sinh trong hệ thống đa tiến trình (`Launcher Python` + `Uvicorn FastAPI :8000` + `PHP Built-in Server :8080` + `FFmpeg CLI`) phải được chẩn đoán nguyên nhân gốc rễ qua 4 giai đoạn chặt chẽ.

## Quy trình Gỡ lỗi 4 Giai đoạn Bắt buộc

### Giai đoạn 1: Thu thập bằng chứng & Chẩn đoán môi trường tự động
1. Chạy ngay bộ công cụ chẩn đoán môi trường để kiểm tra Python `.venv`/System Python, alias `WindowsApps\python.exe`, cấu hình luồng CPU tối ưu cho Whisper, `php.exe`, `ffmpeg.exe`, trạng thái cổng `8000`/`8080`, quyền ghi `web-php/uploads/` và tính toàn vẹn của `demo-evidence/`:
   - PowerShell 5.1 ([diagnose_env.ps1](./scripts/diagnose_env.ps1) — chạy độc lập ngay cả khi chưa cài Python):
     ```powershell
     powershell -ExecutionPolicy Bypass -File .agents/skills/systematic-debugging/scripts/diagnose_env.ps1
     ```
   - Python chuyên sâu ([diagnose_env.py](./scripts/diagnose_env.py) — kiểm tra thư viện & mô-đun tối ưu):
     ```powershell
     python .agents/skills/systematic-debugging/scripts/diagnose_env.py
     ```
2. Đọc nguyên văn thông báo lỗi, mã HTTP, hoặc log `stderr` của FFmpeg/Uvicorn. Tra cứu bảng đối chiếu nguyên nhân gốc rễ tại [failure-modes.md](./references/failure-modes.md).

### Giai đoạn 2: Cô lập ranh giới lỗi theo 5 tầng (Isolate the Fault Boundary)
Khoanh vùng chính xác sự cố thuộc tầng nào trong 5 tầng kiến trúc:
1. **Tầng Launcher (`run_app` trong `python-api/main.py`)**: Tiến trình cũ chiếm cổng `8000`/`8080`, không tìm thấy `php.exe` trong PATH/WinGet/XAMPP/Laragon, hoặc thiếu thư viện trong `.venv`.
2. **Tầng Upload PHP (`web-php/index.php` → `process.php`)**: Vượt giới hạn `upload_max_filesize`/`post_max_size` (`200M`), phần mở rộng ngoài whitelist `['mp4', 'mkv', 'avi', 'mov', 'webm']`, hoặc thiếu quyền tạo `web-php/uploads/`.
3. **Tầng Cầu nối HTTP (`process.php` → `POST /generate`)**: Timeout (> 600s nếu xử lý video quá dài mà tắt `fast_mode`), `video_path` nằm ngoài `web-php/uploads/` bị chặn bởi Path Confinement, hoặc JSON response không hợp lệ.
4. **Tầng AI ASR & Dịch Gộp Lô (`main.py`, `speed_optimizer.py`)**: Video không có luồng âm thanh (`audio stream`), `GoogleTranslator` gặp lỗi `429 TooManyRequests` chuyển dự phòng sang `MyMemoryTranslator`, hoặc bản dịch gộp làm biến dạng dấu phân tách `|||` (phải kiểm tra nhánh fallback từng câu).
5. **Tầng Trình diễn WebVTT & Xuất Hardsub (`editor.php`, `save.php`, `export_video.php`)**: File `.srt`/`.vtt` dính UTF-8 BOM, lệch dấu phẩy `,` / dấu chấm `.` trong WebVTT, trình duyệt cache `.vtt`, hoặc lỗi cú pháp dấu hai chấm ổ đĩa Windows (`C:\`) trong filter `-vf subtitles=` của FFmpeg.

### Giai đoạn 3: Đặt giả thuyết đơn nhất & Tái hiện tối thiểu
- Phát biểu **1 giả thuyết cụ thể** dựa trên bằng chứng thu được ở Giai đoạn 1 & 2.
- Tái hiện lỗi bằng lệnh độc lập nhỏ nhất (`GET http://127.0.0.1:8000/health`, chạy `validate_subtitles.ps1`, chạy `python python-api/speed_optimizer.py`, hoặc chạy lệnh `ffmpeg` độc lập trong `uploads/`).
- Nếu giả thuyết sai, **hoàn tác ngay thử nghiệm tạm thời** trước khi kiểm chứng giả thuyết tiếp theo. Tuyệt đối không chồng chất nhiều bản vá phỏng đoán.

### Giai đoạn 4: Viết Unit Test tái hiện lỗi & Khắc phục tận gốc
- Chuyển giao sang quy trình của kỹ năng `tdd-red-green-refactor`: viết bài kiểm thử trong `python-api/tests/test_main.py` tái hiện đúng lỗi vừa cô lập, sửa tối thiểu tại nguyên nhân gốc rễ và chạy kiểm định toàn stack.

## Bước xác thực (Validation)
- Công cụ `diagnose_env.ps1` / `diagnose_env.py` xác nhận môi trường và cấu hình hợp lệ.
- Lỗi gốc rễ đã có bài kiểm thử hồi quy bảo vệ và không bị che giấu bằng `try/except: pass` rỗng hoặc toán tử `@` nuốt lỗi mù quáng.
