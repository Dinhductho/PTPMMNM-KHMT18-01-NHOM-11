---
name: subtitle-media-pipeline
description: >-
  Use this skill when working on speech-to-text transcription with Faster-Whisper, Vietnamese subtitle translation, SRT and WebVTT parsing/formatting/timestamp synchronization, HTML5 video track preview, or FFmpeg hardsub video rendering.
---

# Subtitle & Media Pipeline Engineering (`subtitle-media-pipeline`)

Kỹ năng chuyên sâu cho bài toán xử lý đa phương tiện và phụ đề tiếng Việt của dự án **Subtitle App** (Whisper ASR → Dịch máy → Chuẩn hóa SRT/WebVTT → HTML5 Video Track → FFmpeg Hardsub).

## Hướng dẫn kỹ thuật theo từng khâu

### 1. Nhận diện giọng nói (`Faster-Whisper`) & Định dạng thời gian
- Mô hình mặc định: `WhisperModel("small", device="cpu", compute_type="int8")` khởi tạo lười qua `get_model()` để không làm chậm quá trình health-check `/health` khi khởi động.
- **Toán học Timestamp chuẩn xác**: Khi chuyển số giây `float` sang định dạng SRT `HH:MM:SS,mmm`, luôn quy đổi tổng thời gian sang mili-giây bằng `round(max(0.0, seconds) * 1000)` trước khi chia giờ/phút/giây để tránh lỗi làm tròn số thực dấu phẩy động (ví dụ `1.9999s` bị cắt cụt hoặc sinh `1000ms`). Xem công thức chuẩn trong [srt-vtt-ffmpeg-guide.md](./references/srt-vtt-ffmpeg-guide.md).

### 2. Dịch phụ đề sang tiếng Việt (`deep-translator`)
- Chỉ gọi dịch khi `detected_lang != "vi"` và chuỗi văn bản sau `.strip()` khác rỗng.
- Khi tối ưu tốc độ dịch cho video dài: có thể gộp nhiều câu ngắn theo lô (batching bằng ký tự phân tách dòng) hoặc dùng cơ chế fallback từng câu nếu Google Translate gặp lỗi mạng, tuyệt đối không để lỗi dịch một câu làm mất toàn bộ file `.srt`.

### 3. Quy tắc đồng bộ định dạng `.srt` và `.vtt`
Xem chi tiết đặc tả cú pháp tại [srt-vtt-ffmpeg-guide.md](./references/srt-vtt-ffmpeg-guide.md):
- **SubRip (`.srt`)**: Đánh số thứ tự liên tục bắt đầu từ `1` (`1, 2, 3...`), dòng thời gian dùng dấu phẩy `00:00:01,250 --> 00:00:04,500`, phân tách các block bằng một dòng trống `\n\n`.
- **WebVTT (`.vtt`)**: Bắt buộc mở đầu bằng dòng `WEBVTT\n\n`, dòng thời gian dùng dấu chấm `00:00:01.250 --> 00:00:04.500`.
- Trong `editor.php`, thẻ `<track src="uploads/<id>.vtt?t=<?= time() ?>">` sử dụng query `t=` để chống cache trình duyệt sau mỗi lần bấm **Lưu thay đổi** (`save.php`).

### 4. Kết xuất Video Hardsub với FFmpeg trên Windows
- Luôn thực thi `ffmpeg` sau khi `chdir($uploadDir)` với tên file tương đối (`basename()`), ví dụ:
  ```text
  ffmpeg -y -i "vid_xxx.mp4" -vf "subtitles=vid_xxx.srt" -c:a copy "vid_xxx_subbed.mp4"
  ```
- Giữ `-c:a copy` để bảo toàn chất lượng âm thanh gốc và tăng tốc độ xuất video. Nếu mở rộng tính năng tùy chỉnh kiểu chữ tiếng Việt (font, cỡ chữ, viền chữ), sử dụng tham số `force_style` bên trong filter `subtitles=` theo hướng dẫn tại [srt-vtt-ffmpeg-guide.md](./references/srt-vtt-ffmpeg-guide.md).

## Bước xác thực (Validation)
Sau bất kỳ thay đổi nào liên quan đến logic sinh hoặc lưu phụ đề, hãy chạy công cụ kiểm định cấu trúc file `.srt` / `.vtt`:
- PowerShell (không phụ thuộc Python):
  ```powershell
  powershell -ExecutionPolicy Bypass -File .agents/skills/subtitle-media-pipeline/scripts/validate_subtitles.ps1 web-php/uploads
  ```
- Hoặc bằng Python ([validate_subtitles.py](./scripts/validate_subtitles.py)):
  ```powershell
  python-api\.venv\Scripts\python.exe .agents/skills/subtitle-media-pipeline/scripts/validate_subtitles.py web-php/uploads
  ```
Công cụ phải xác nhận: mã hóa UTF-8 hợp lệ, số thứ tự liên tiếp, `start_time < end_time`, và không có timestamp sai quy cách.
