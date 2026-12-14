# MÔ TẢ ĐÓNG GÓP VÀ ĐỊNH NGHĨA NHÁNH ĐÓNG GÓP CÁ NHÂN — ĐINH ĐỨC THỌ

- **Nhóm**: Nhóm 11 (`PTPMMNM - KHMT18-01`)
- **Họ và tên**: **Đinh Đức Thọ**
- **Đề tài**: **Subtitle App** — Ứng dụng Web tạo, chỉnh sửa và xuất video phụ đề tiếng Việt đa ngôn ngữ tự động tích hợp hệ thống kỹ năng AI Coding Agent
- **Nhiệm vụ được phân công**: **Nhiệm vụ 3 (Cải thiện giao diện)** và **Nhiệm vụ 5 (Xử lý âm thanh tạp từ nhiều ngôn ngữ pha trộn trong một video: Anh, Việt, Pháp...)**

## 1. Quy tắc nhánh đóng góp cá nhân
- `ducthopv/*`
- `ducthopv/fix/*`
- `ducthopv/feat/*`

**Nhánh thực tế trên GitHub**:
- `ducthopv/fix/multilingual-noise-filter` *(Nhiệm vụ 5)*: Xây dựng mô-đun lọc tạp âm nền bằng bộ lọc tần số thoại kết hợp khử nhiễu FFT và thuật toán nhận diện ngôn ngữ riêng trên từng câu phụ đề (Anh, Việt, Pháp...) để dịch chọn lọc về tiếng Việt, chuẩn hóa lưu đồng bộ `.srt`/`.vtt`.
- `ducthopv/feat/modern-studio-ui` *(Nhiệm vụ 3)*: Nâng cấp toàn diện giao diện Studio hiện đại cho trang kéo-thả tải video, tuỳ chọn chế độ xử lý AI, trình biên tập phụ đề tự động tô sáng câu theo tiến trình phát video, thanh tìm kiếm, thêm/xóa dòng phụ đề trực tiếp và kỹ năng AI Agent `spec-driven-planning`.

## 2. Mô tả đóng góp chi tiết
- **Nhiệm vụ 5 — Xử lý tạp âm & đa ngôn ngữ pha trộn (`python-api/multilingual_noise.py`, `web-php/save.php`)**:
  - Tiền xử lý âm thanh video bằng chuỗi bộ lọc thông cao/thông thấp (`85Hz–7800Hz`), khử nhiễu phổ `afftdn` và cân bằng âm lượng động giúp tách giọng nói khỏi tạp âm nền.
  - Khắc phục hạn chế khóa cứng 1 ngôn ngữ cho cả video: phân tích dấu câu và từ vựng đặc trưng trên từng đoạn thoại để nhận diện chính xác câu tiếng Việt, tiếng Anh, tiếng Pháp... pha trộn trong cùng một video; giữ nguyên câu gốc tiếng Việt và chỉ đưa các câu ngoại ngữ đi dịch sang tiếng Việt.
- **Nhiệm vụ 3 — Cải thiện giao diện người dùng (`web-php/index.php`, `web-php/editor.php`)**:
  - Thiết kế lại giao diện tối (Dark Studio Theme) hiện đại: vùng kéo-thả video có hiển thị dung lượng tệp, bảng bật/tắt 3 chế độ thông minh và thanh tiến trình động.
  - Nâng cấp trình biên tập 2 cột: tự động tô sáng dòng phụ đề đang phát trên video, gắn huy hiệu màu trực quan cho dòng `♪ Âm nhạc` và `🐾 Tiếng động vật`, hỗ trợ tìm kiếm nhanh, thêm/xóa câu phụ đề, xây dựng trang **Quản trị Cơ sở dữ liệu & Lịch sử dự án (`web-php/history.php`)** và đồng bộ cập nhật Database tức thời từ `web-php/save.php`.
- **Hệ thống Kỹ năng AI Agent (`AGENTS.md`, `.agents/skills/spec-driven-planning/`)**: Thiết kế quy tắc kiến trúc chung và kỹ năng lập đặc tả trước khi lập trình.

## 3. Vai trò trong kiến trúc hệ thống
- **Phụ trách Tầng Giao diện Trải nghiệm Người dùng (UI/UX Studio), Tiền xử lý Đa ngôn ngữ/Tạp âm & Điều phối Đặc tả AI Agent**: Đảm bảo âm thanh đa ngôn ngữ nhiễu tạp được làm sạch và phân loại đúng ngôn ngữ từng câu, đồng thời mang lại giao diện biên tập phụ đề trực quan, hiện đại cho người dùng cuối.
