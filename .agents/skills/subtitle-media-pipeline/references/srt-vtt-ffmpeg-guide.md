# Cẩm nang Chuẩn hóa SRT, WebVTT, Dịch Gộp Lô & FFmpeg Hardsub (`srt-vtt-ffmpeg-guide.md`)

## 1. Công thức làm tròn thời gian chống sai số IEEE-754

Trong Python, số thực dấu phẩy động nhị phân khiến `(2.505 - 2) * 1000 = 504.9999999999999` (bị `int()` cắt cụt thành `504ms`) hoặc `1.9999s` bị lệch thành `00:00:01,999` thay vì `00:00:02,000`. Công thức chuẩn trong `python-api/main.py`:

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
| Mã hóa ký tự | `UTF-8` **không BOM** | `UTF-8` **không BOM** |
| Dòng tiêu đề đầu file | Không có | Bắt buộc có `WEBVTT` + dòng trống |
| Chỉ số thứ tự Cue | Bắt buộc tuần tự liên tiếp (`1`, `2`, `3`...) | Tùy chọn |
| Dấu ngăn cách mili-giây | Dấu phẩy `,` (`00:01:03,900`) | Dấu chấm `.` (`00:01:03.900`) |
| Mục đích trong dự án | Tải về & đầu vào bộ lọc `libass` của FFmpeg | Hiển thị trực tiếp trên `<video><track>` tại `editor.php` |

## 3. Kiến trúc Dịch Gộp Lô Đa Luồng Có Bộ Nhớ Đệm (`speed_optimizer.py`)

Khi xử lý video dài trên 1 phút (15–40 câu phụ đề), gọi HTTP tuần tự cho từng câu gây độ trễ tổng `N × RTT` (2–6 giây chỉ riêng thời gian chờ mạng) và dễ chạm ngưỡng giới hạn tần suất (`429 TooManyRequests`) của Google Translate.

Giải pháp chuẩn trong `python-api/speed_optimizer.py`:
- **Thread-Safe LRU Cache (`OrderedDict` + `Lock`)**: Lưu tối đa `2048` cặp `(lang, clean_text) -> vi_text`, trả kết quả tức thì (`< 0.05ms`) cho câu lặp lại.
- **In-Flight Deduplication**: Các câu giống nhau xuất hiện nhiều lần trong cùng một video chỉ được gửi dịch **1 lần**.
- **Character-Safe Batching (`batch_size=8`, `max_batch_chars=450`)**: Nối các câu cùng ngôn ngữ bằng `"\n ||| \n"`, giữ tổng độ dài mỗi lô ≤ 450 ký tự để hoàn toàn tương thích với giới hạn 500 ký tự của `MyMemoryTranslator` khi cần chuyển dự phòng.
- **Parallel Execution & Safe Fallback**: Thực thi song song qua `ThreadPoolExecutor(max_workers=4)`, tách kết quả bằng `re.split(r"\s*\|\|\|\s*", ...)`. Nếu số phần tử tách ra khác số câu trong lô, tự động fallback dịch lẻ từng câu để bảo toàn 100% dữ liệu.

## 4. Tối ưu FFmpeg Hardsub trên Windows (`libass` + `ultrafast`)

### Quy tắc đường dẫn Windows
Bộ phân tích cú pháp filter graph của FFmpeg dùng ký tự `:` để tách tham số. Nếu truyền đường dẫn tuyệt đối Windows `C:\...\vid.srt` vào `-vf subtitles=...`, dấu `:` sau ổ đĩa `C` sẽ gây lỗi parser.

**Mẫu chuẩn an toàn & tốc độ cao trong `web-php/export_video.php`**:
```php
chdir($uploadDir);
$command = escapeshellarg($ffmpegPath) . ' -y -threads 0 -i '
    . escapeshellarg(basename($inputVideo))
    . ' -vf ' . escapeshellarg('subtitles=' . basename($srtFile))
    . ' -c:v libx264 -preset ultrafast -crf 23 -movflags +faststart -c:a copy '
    . escapeshellarg(basename($outputVideo))
    . ' 2>&1';
```

### Ý nghĩa các cờ tối ưu tốc độ (Tăng tốc 3–4 lần)
- `-threads 0`: Tự động phân bổ tối đa số luồng phần cứng cho bộ giải mã và bộ mã hóa `libx264`.
- `-preset ultrafast -crf 23`: Rút ngắn thời gian tìm kiếm vector chuyển động H.264 gấp 3–4 lần so với preset mặc định `medium`, giữ chất lượng hình ảnh rõ nét ở mức `CRF 23`.
- `-movflags +faststart`: Đưa header `moov` lên đầu tệp MP4 giúp trình duyệt phát video ngay không cần tải hết tệp.
- `-c:a copy`: Sao chép nguyên gốc luồng âm thanh AAC (tiết kiệm 100% chi phí mã hóa lại âm thanh).

### Mở rộng tùy chỉnh kiểu chữ tiếng Việt (`force_style`)
```php
$vfFilter = "subtitles=" . basename($srtFile)
    . ":charenc=UTF-8:force_style='FontName=Arial,FontSize=20,OutlineColour=&H80000000,BorderStyle=3,Outline=1,Shadow=0'";
```
