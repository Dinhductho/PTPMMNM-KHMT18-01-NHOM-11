# Cẩm nang Chuẩn hóa SRT, WebVTT và FFmpeg Hardsub (`srt-vtt-ffmpeg-guide.md`)

## 1. Công thức làm tròn thời gian chuẩn xác trong Python

Trong `python-api/main.py`, việc cắt phần thập phân `(seconds - int(seconds)) * 1000` có thể bị sai số dấu phẩy động (ví dụ `1.9999` thành `00:00:01,999` thay vì `00:00:02,000`). Công thức chuẩn dựa trên tổng mili-giây nguyên:

```python
def format_time(seconds: float) -> str:
    total_ms = max(0, int(round(seconds * 1000)))
    hours, rem_ms = divmod(total_ms, 3_600_000)
    minutes, rem_ms = divmod(rem_ms, 60_000)
    secs, millis = divmod(rem_ms, 1_000)
    return f"{hours:02d}:{minutes:02d}:{secs:02d},{millis:03d}"
```

## 2. So sánh Cấu trúc SubRip (`.srt`) và WebVTT (`.vtt`)

| Đặc điểm | SubRip (`.srt`) | WebVTT (`.vtt`) |
| :--- | :--- | :--- |
| Dòng tiêu đề đầu file | Không có | Bắt buộc có `WEBVTT` + dòng trống |
| Chỉ số thứ tự Cue | Bắt buộc (`1`, `2`, `3`...) | Tùy chọn |
| Dấu ngăn cách mili-giây | Dấu phẩy `,` (`00:01:05,250`) | Dấu chấm `.` (`00:01:05.250`) |
| Mục đích trong dự án | Tải về & đầu vào FFmpeg Hardsub | Hiển thị trên `<track>` của `editor.php` |

## 3. FFmpeg Hardsub trên Windows (`libass`)

Bộ lọc `-vf subtitles=...` của FFmpeg sử dụng ký tự `:` làm dấu phân cách tùy chọn của filter graph. Nếu truyền đường dẫn tuyệt đối Windows như `C:\Users\...\vid.srt`, dấu `:` sau ổ đĩa `C` sẽ làm hỏng bộ phân tích cú pháp của FFmpeg.

**Mẫu chuẩn an toàn đang dùng trong `export_video.php`**:
```php
chdir($uploadDir);
$command = escapeshellarg($ffmpegPath) . ' -y -i '
    . escapeshellarg(basename($inputVideo))
    . ' -vf ' . escapeshellarg('subtitles=' . basename($srtFile))
    . ' -c:a copy '
    . escapeshellarg(basename($outputVideo))
    . ' 2>&1';
```

**Mở rộng tùy chỉnh kiểu chữ tiếng Việt (`force_style`)**:
Khi cần đổi cỡ chữ, font chữ (ví dụ `Arial`) hoặc nền mờ cho phụ đề tiếng Việt dễ đọc hơn:
```php
$vfFilter = "subtitles=" . basename($srtFile)
    . ":charenc=UTF-8:force_style='FontName=Arial,FontSize=20,OutlineColour=&H80000000,BorderStyle=3,Outline=1,Shadow=0'";
```
