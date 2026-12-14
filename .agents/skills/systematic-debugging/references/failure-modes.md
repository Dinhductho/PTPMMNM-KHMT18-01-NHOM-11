# Danh mục Chế độ Lỗi Thực tế & Cách Xử lý (`failure-modes.md`)

| Triệu chứng / Thông báo lỗi | Nguyên nhân gốc rễ (Root Cause) | Hướng khắc phục chuẩn |
| :--- | :--- | :--- |
| `Cổng 8000/8080 đang được sử dụng` khi chạy `main.py` | Phiên chạy cũ của `uvicorn` hoặc `php -S` chưa kết thúc hoặc bị treo nền. | Kiểm tra tiến trình chiếm cổng bằng `Get-NetTCPConnection -LocalPort 8000,8080`, dừng đúng tiến trình `python`/`php` bị treo rồi khởi động lại. |
| `Tải video lên thất bại. Mã lỗi: 1` (`UPLOAD_ERR_INI_SIZE`) | Chạy PHP qua Apache/XAMPP/Laragon ngoài launcher nên giới hạn mặc định `upload_max_filesize=2M` có hiệu lực. | Khởi chạy qua `python python-api\main.py` (đã truyền `-d upload_max_filesize=200M -d post_max_size=200M`) hoặc cấu hình `php.ini`. |
| `Lỗi xử lý AI: Phản hồi không hợp lệ` tại `process.php` | Python API chưa chạy ở cổng `8000`, hoặc quá thời gian chờ HTTP `timeout => 600` với video quá dài trên CPU. | Xác minh `http://127.0.0.1:8000/health` trả về `{"status":"ok"}`; kiểm tra log terminal của Uvicorn. |
| Phụ đề giữ nguyên tiếng nước ngoài, không dịch sang tiếng Việt | `GoogleTranslator.translate()` gặp lỗi kết nối mạng hoặc bị Google giới hạn tần suất (rate-limit) nên rơi vào nhánh `except Exception`. | Kiểm tra kết nối mạng; gộp câu dịch theo đoạn (batching) để giảm số lượng HTTP request gửi tới Google Translate. |
| Video phát trên `editor.php` không hiện phụ đề sau khi sửa | File `.vtt` thiếu dòng tiêu đề `WEBVTT`, hoặc dòng timestamp vẫn còn dấu phẩy `,` thay vì dấu chấm `.`. | Chạy `validate_subtitles.py` trên cặp file `.srt` và `.vtt` trong `web-php/uploads/`. |
| `Lỗi FFmpeg khi gắn phụ đề` trong `export_video.php` | Truyền đường dẫn Windows có dấu `:` (`C:\...`) vào `-vf subtitles=...`, hoặc file `.srt` bị hỏng định dạng thời gian do người dùng nhập sai ở `editor.php`. | Đảm bảo `chdir($uploadDir)` + `basename($srtFile)` được giữ nguyên và kiểm tra hợp lệ chuỗi thời gian `HH:MM:SS,mmm --> HH:MM:SS,mmm` trong `save.php`. |
