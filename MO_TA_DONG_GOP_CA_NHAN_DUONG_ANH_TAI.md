# MÔ TẢ ĐÓNG GÓP VÀ ĐỊNH NGHĨA NHÁNH ĐÓNG GÓP CÁ NHÂN — DƯƠNG ANH TÀI

- **Nhóm**: Nhóm 11 (`PTPMMNM - KHMT18-01`)
- **Họ và tên**: **Dương Anh Tài**
- **Đề tài**: **Subtitle App** — Ứng dụng Web tạo, chỉnh sửa và xuất video phụ đề tiếng Việt đa ngôn ngữ tự động tích hợp hệ thống kỹ năng AI Coding Agent
- **Nhiệm vụ được phân công**: **Nhiệm vụ 6 (Cải thiện tốc độ xử lý & Xây dựng video demo dài trên 1 phút)** cùng Tài liệu triển khai hệ thống (`README.md`)

## 1. Quy tắc nhánh đóng góp cá nhân
- `duonganhtai/*`
- `duonganhtai/fix/*`
- `duonganhtai/feat/*`

**Nhánh thực tế trên GitHub**:
- `duonganhtai/fix/ffmpeg-ultrafast-hardsub` *(Nhiệm vụ 6)*: Tối ưu tốc độ kết xuất gắn cứng phụ đề vào video bằng cấu hình đa nhân CPU (`-threads 0 -preset ultrafast`) và tự động dò tìm gói `Gyan.FFmpeg*` trên Windows.
- `duonganhtai/feat/batch-speed-and-1min-demo` *(Nhiệm vụ 6)*: Xây dựng mô-đun tăng tốc xử lý đa luồng & dịch gộp lô có bộ nhớ đệm (`speed_optimizer.py`), biên soạn `README.md`, sản xuất bộ video demo thực tế dài trên 1 phút (`64 giây`) và thiết kế 2 kỹ năng `subtitle-media-pipeline`, `systematic-debugging`.

## 2. Mô tả đóng góp chi tiết
- **Nhiệm vụ 6 — Cải thiện tốc độ xử lý toàn tuyến (`python-api/speed_optimizer.py`, `web-php/export_video.php`)**:
  - Tự động tính toán số luồng nhân CPU tối ưu (`cpu_threads`, `num_workers`) khi khởi tạo mô hình Faster-Whisper và rút gọn bước dò tia ở chế độ nhanh.
  - Thay thế cơ chế gọi mạng dịch từng câu tuần tự bằng thuật toán **dịch gộp lô song song đa luồng (`ThreadPoolExecutor`) kết hợp bộ nhớ đệm (`Translation Cache`)**, giảm hơn 80% thời gian chờ dịch mạng cho video dài.
  - Tăng tốc kết xuất video Hardsub trong `export_video.php` gấp 3–4 lần nhờ cờ `-threads 0 -c:v libx264 -preset ultrafast -c:a copy`.
- **Xây dựng Video Demo dài trên 1 phút & Tài liệu Hệ thống (`README.md`, `demo-evidence/`)**:
  - Biên soạn `README.md`, thiết kế **Lược đồ Cơ sở dữ liệu quan hệ 3 bảng (`database/schema.sql`: `videos`, `subtitle_cues`, `export_history`)**, tài liệu sơ đồ ERD (`docs/DATABASE_DESIGN.md`), tích hợp ghi nhận lịch sử xuất Hardsub vào Database và xây dựng bộ video kiểm chứng thực tế dài **64 giây (> 1 phút)**.
- **Hệ thống Kỹ năng AI Agent**: Thiết kế `subtitle-media-pipeline` (kèm công cụ kiểm định `.srt`/`.vtt`) và `systematic-debugging` (kèm công cụ chẩn đoán môi trường).

## 3. Vai trò trong kiến trúc hệ thống
- **Phụ trách Tầng Tối ưu Hiệu năng Đa luồng, Kết xuất Video Tốc độ cao, Kiểm chứng Demo 1 Phút & Tài liệu Hệ thống**: Đảm bảo toàn bộ đường ống AI và FFmpeg xử lý mượt mà các video dài từ 1 phút trở lên với thời gian phản hồi ngắn nhất.
