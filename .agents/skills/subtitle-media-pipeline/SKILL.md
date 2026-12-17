---
name: subtitle-media-pipeline
description: >-
  Use this skill when working on Faster-Whisper speech-to-text transcription and CPU thread tuning, parallel batch Vietnamese subtitle translation with LRU caching, SRT and WebVTT timestamp rounding and dual-file synchronization, HTML5 video track preview, or high-speed FFmpeg hardsub video rendering on Windows.
---

# Subtitle & Media Pipeline Engineering (`subtitle-media-pipeline`)

Kỹ năng chuyên biệt cho toàn bộ đường ống xử lý đa phương tiện và phụ đề tiếng Việt tốc độ cao của dự án **Subtitle App**:
`FFmpeg Denoise` → `Faster-Whisper Multi-Thread ASR` → `Parallel Batch Translation + LRU Cache` → `Dual SRT/WebVTT Sync` → `HTML5 <track> Preview` → `FFmpeg Ultrafast Hardsub`.

## Hướng dẫn kỹ thuật theo từng khâu

### 1. Nhận diện giọng nói (`Faster-Whisper`) & Tối ưu luồng CPU
- **Khởi tạo Lazy Singleton**: Mô hình `WhisperModel("small", device="cpu", compute_type="int8")` luôn nạp qua `get_model()` trong `python-api/main.py` để endpoint `GET /health` phản hồi tức thì khi khởi động.
- **Tối ưu đa luồng CPU (`python-api/speed_optimizer.py`)**:
  - Sử dụng `get_optimal_cpu_workers()` để tự động cấp `cpu_threads = max(2, min(8, cores))` và `num_workers = 2` (với máy ≥ 4 nhân), hỗ trợ biến môi trường `WHISPER_CPU_THREADS` / `WHISPER_NUM_WORKERS`.
  - Khi bật `fast_mode=True`, giảm `beam_size=2, best_of=2` để tăng tốc giải mã video dài trên 1 phút mà vẫn giữ độ chính xác VAD.
- **Toán học Timestamp chống sai số IEEE-754**: Luôn quy đổi giây sang tổng mili-giây nguyên bằng `max(0, int(round(seconds * 1000)))` rồi dùng `divmod` tách `HH:MM:SS,mmm`. Tuyệt đối không dùng phép cắt cụt `int((seconds - int(seconds)) * 1000)`. Xem chi tiết tại [srt-vtt-ffmpeg-guide.md](./references/srt-vtt-ffmpeg-guide.md).

### 2. Dịch gộp lô đa luồng có Bộ nhớ đệm (`speed_optimizer.py`)
- Chỉ đưa đi dịch những câu không phải tiếng Việt (`needs_vietnamese_translation(txt, seg_lang) == True`) và không phải thẻ sự kiện âm thanh (`♪ [Âm nhạc] ♪`, `[Tiếng động vật]`).
- Sử dụng `translate_batch_fast()` thay vì gọi HTTP tuần tự từng câu:
  1. Tra cứu **Thread-Safe LRU Cache** (`_TRANSLATION_CACHE`) và khử trùng lặp ngay trong cùng lô (`in-flight deduplication`).
  2. Gộp các câu cùng ngôn ngữ bằng dấu phân tách `\n ||| \n` theo cả ngưỡng số câu (`batch_size=8`) và ngưỡng độ dài (`max_batch_chars=450` — đảm bảo an toàn dưới mức giới hạn 500 ký tự của `MyMemoryTranslator` khi `GoogleTranslator` bị rate-limit).
  3. Thực thi song song qua `ThreadPoolExecutor(max_workers=4)` giúp giảm **> 80% độ trễ dịch mạng**; tự động fallback dịch từng câu nếu bản dịch gộp bị mất dấu phân tách `|||`.

### 3. Bất biến đồng bộ kép `.srt` và `.vtt` (`UTF-8` không BOM)
Xem bảng đối chiếu quy cách tại [srt-vtt-ffmpeg-guide.md](./references/srt-vtt-ffmpeg-guide.md):
- **SubRip (`.srt`)**: Đánh số thứ tự tuần tự liên tục từ `1` (`1, 2, 3...`), mốc thời gian dùng dấu phẩy `00:00:01,250 --> 00:00:04,500`, lưu `UTF-8` không BOM.
- **WebVTT (`.vtt`)**: Bắt buộc mở đầu bằng `WEBVTT\n\n`, mốc thời gian dùng dấu chấm `00:00:01.250 --> 00:00:04.500`.
- Trên `web-php/editor.php`, thẻ `<track src="uploads/<id>.vtt?t=<?= time() ?>">` luôn gắn tham số chống cache trình duyệt sau mỗi lần `save.php` cập nhật.

### 4. Kết xuất Video Hardsub Tốc độ cao với FFmpeg trên Windows (`export_video.php`)
- **Bất biến `libass` trên Windows**: Không bao giờ truyền đường dẫn tuyệt đối chứa dấu hai chấm ổ đĩa (`C:\...`) vào filter `-vf subtitles=...`. Bắt buộc `chdir($uploadDir)` trước và chỉ truyền `basename()` bọc trong `escapeshellarg()`.
- **Cấu hình tăng tốc gấp 3–4 lần**:
  ```text
  ffmpeg -y -threads 0 -i "vid_xxx.mp4" -vf "subtitles=vid_xxx.srt" -c:v libx264 -preset ultrafast -crf 23 -movflags +faststart -c:a copy "vid_xxx_subbed.mp4"
  ```
  Trong đó `-threads 0` tận dụng tối đa mọi nhân CPU, `-preset ultrafast` tăng tốc mã hóa H.264 gấp 3–4 lần so với mặc định `medium`, `-movflags +faststart` tối ưu phát trực tuyến, và `-c:a copy` giữ nguyên luồng âm thanh gốc không cần mã hóa lại.

## Bước xác thực tự động (Validation)
Sau bất kỳ thay đổi nào liên quan đến sinh, chỉnh sửa hoặc lưu phụ đề, bắt buộc chạy công cụ kiểm định `.srt` / `.vtt`:
- PowerShell 5.1 ([validate_subtitles.ps1](./scripts/validate_subtitles.ps1) — chạy trên mọi máy Windows không cần Python):
  ```powershell
  powershell -ExecutionPolicy Bypass -File .agents/skills/subtitle-media-pipeline/scripts/validate_subtitles.ps1 demo-evidence
  ```
- Python ([validate_subtitles.py](./scripts/validate_subtitles.py)):
  ```powershell
  python .agents/skills/subtitle-media-pipeline/scripts/validate_subtitles.py demo-evidence
  ```
Công cụ phải trả về mã thoát `0` (`[PASS]`): mã hóa `UTF-8` không BOM, chỉ số thứ tự liên tiếp `1..N`, `start_time < end_time`, mốc thời gian tăng dần và nội dung phụ đề không rỗng.
