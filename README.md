# Subtitle App

Ứng dụng tạo, sửa và xuất phụ đề tiếng Việt bằng Faster Whisper, FastAPI và PHP thuần.

## Cấu trúc

- `python-api/main.py`: API nhận diện giọng nói và dịch sang tiếng Việt.
- `web-php/`: giao diện tải video, chỉnh sửa, lưu và xuất Hardsub.
- `web-php/uploads/`: nơi lưu video và file phụ đề.

## Yêu cầu

- Python 3.10–3.12 (khuyến nghị Python 3.12)
- PHP 8+
- FFmpeg có trong `PATH`

## Chạy ứng dụng

Đảm bảo PHP 8+ và FFmpeg đã được cài đặt. Launcher tự tìm PHP trong PATH,
WinGet, XAMPP hoặc Laragon; Python API dùng môi trường `.venv` đã cài dependencies.
Chạy một lệnh từ thư mục dự án:

```bash
python python-api\main.py
```

Launcher tự khởi động cả API Python và web PHP, rồi mở
`http://127.0.0.1:8080/index.php` trong trình duyệt. Nhấn `Ctrl+C` trong cửa sổ
terminal để dừng cả hai dịch vụ.

Nếu cần cài mới môi trường Python:

```powershell
py -3.12 -m venv python-api\.venv
python-api\.venv\Scripts\python.exe -m pip install -r python-api\requirements.txt
```
