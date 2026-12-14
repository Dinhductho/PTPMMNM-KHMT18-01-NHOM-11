---
name: systematic-debugging
description: >-
  Use this skill when diagnosing runtime errors, service startup failures on ports 8000 or 8080, Whisper transcription errors, translation failures, PHP upload limits, VTT preview glitches, or FFmpeg hardsub export errors. Enforces a 4-phase root-cause investigation before applying any code fix.
---

# Systematic Debugging (`systematic-debugging`)

Ngăn chặn thói quen "sửa mò" (*shotgun debugging*). Mọi lỗi phát sinh trong hệ thống đa tiến trình (Launcher Python + Uvicorn FastAPI + PHP Built-in Server + FFmpeg CLI) phải được chẩn đoán nguyên nhân gốc rễ qua 4 giai đoạn.

## Quy trình 4 giai đoạn

### Giai đoạn 1: Thu thập bằng chứng & Chẩn đoán môi trường
1. Chạy ngay công cụ chẩn đoán tự động để kiểm tra Python `.venv`, cổng `8000`/`8080`, `php.exe`, `ffmpeg.exe`, quyền ghi `web-php/uploads/` và phát hiện stub `WindowsApps\python.exe` trên Windows:
   - PowerShell (chạy được ngay cả khi máy chưa cài Python):
     ```powershell
     powershell -ExecutionPolicy Bypass -File .agents/skills/systematic-debugging/scripts/diagnose_env.ps1
     ```
   - Hoặc kiểm tra sâu các gói Python trong `.venv` bằng [diagnose_env.py](./scripts/diagnose_env.py):
     ```powershell
     python-api\.venv\Scripts\python.exe .agents/skills/systematic-debugging/scripts/diagnose_env.py
     ```
2. Đọc nguyên văn thông báo lỗi, mã HTTP, hoặc log đầu ra của FFmpeg/Uvicorn. Đối chiếu với danh mục lỗi phổ biến tại [failure-modes.md](./references/failure-modes.md).

### Giai đoạn 2: Cô lập ranh giới lỗi (Isolate the Fault Boundary)
Xác định chính xác lỗi nằm ở tầng nào trong 5 tầng của ứng dụng:
1. **Tầng Launcher (`run_app` trong `main.py`)**: Xung đột cổng `8000`/`8080`, không tìm thấy `php.exe`, hoặc `.venv` chưa cài đặt đủ thư viện.
2. **Tầng Upload PHP (`index.php` → `process.php`)**: Vượt giới hạn `upload_max_filesize`/`post_max_size` (`200M`), sai phần mở rộng, hoặc thiếu quyền tạo `web-php/uploads/`.
3. **Tầng Giao tiếp HTTP (`process.php` → `POST /generate`)**: Timeout (>600s với video dài trên CPU), đường dẫn file không khớp, hoặc JSON response không hợp lệ.
4. **Tầng AI ASR & Dịch (`get_model`, `GoogleTranslator`)**: File video không có luồng âm thanh (audio stream), lỗi giải mã `av`, hoặc `GoogleTranslator` bị giới hạn tần suất (rate-limit / mất mạng).
5. **Tầng Trình diễn & Xuất Hardsub (`editor.php`, `save.php`, `export_video.php`)**: Lệch định dạng dấu phẩy/dấu chấm trong `.vtt`, trình duyệt cache file `.vtt`, hoặc lỗi cú pháp filter `subtitles=` của FFmpeg.

### Giai đoạn 3: Đặt giả thuyết & Kiểm chứng tối thiểu
- Nêu rõ **1 giả thuyết cụ thể** về nguyên nhân gốc rễ dựa trên bằng chứng ở Giai đoạn 1 & 2.
- Tái hiện lỗi bằng lệnh độc lập nhỏ nhất (ví dụ: gọi `GET http://127.0.0.1:8000/health`, kiểm tra file `.srt` bằng script validate, hoặc chạy thử lệnh `ffmpeg` trên 1 file mẫu).
- Nếu giả thuyết sai, hoàn tác mọi thử nghiệm tạm thời trước khi kiểm tra giả thuyết tiếp theo. **Tuyệt đối không chồng chất nhiều bản vá thử nghiệm.**

### Giai đoạn 4: Viết Test tái hiện lỗi & Sửa dứt điểm
- Kích hoạt quy trình của `tdd-red-green-refactor`: viết test tái hiện đúng lỗi vừa tìm ra, áp dụng bản sửa tối thiểu tại nguyên nhân gốc rễ, và xác nhận toàn bộ hệ thống hoạt động ổn định.

## Bước xác thực (Validation)
- `diagnose_env.py` không còn cảnh báo lỗi nghiêm trọng liên quan đến sự cố.
- Đã giải thích rõ nguyên nhân gốc rễ (Root Cause) thay vì chỉ che giấu ngoại lệ bằng `try/except` rỗng hoặc `@` (error suppression) trong PHP.
