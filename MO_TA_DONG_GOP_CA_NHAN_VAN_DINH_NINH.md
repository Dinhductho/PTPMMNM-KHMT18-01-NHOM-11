# MÔ TẢ ĐÓNG GÓP VÀ ĐỊNH NGHĨA NHÁNH ĐÓNG GÓP CÁ NHÂN — VĂN ĐÌNH NINH

- **Nhóm**: Nhóm 11 (`PTPMMNM - KHMT18-01`)
- **Họ và tên**: **Văn Đình Ninh**
- **Đề tài**: **Subtitle App** — Ứng dụng Web tạo, chỉnh sửa và xuất video phụ đề tiếng Việt đa ngôn ngữ tự động tích hợp hệ thống kỹ năng AI Coding Agent
- **Nhiệm vụ được phân công**: **Nhiệm vụ 1 (Chỉnh sửa độ chính xác khi người đọc níu, nhanh, không rõ từ)** và **Nhiệm vụ 2 (Video có âm nhạc hoặc tiếng động vật thì xuất ra văn bản âm nhạc / tiếng động vật)**

## 1. Quy tắc nhánh đóng góp cá nhân
- `vandinhninh/*`
- `vandinhninh/fix/*`
- `vandinhninh/feat/*`

**Nhánh thực tế trên GitHub**:
- `vandinhninh/fix/fast-slurred-speech-accuracy` *(Nhiệm vụ 1)*: Tinh chỉnh bộ phát hiện giọng nói VAD, chuẩn hóa khử từ đệm/lặp từ khi người đọc níu chữ và tách câu thông minh theo mốc thời gian từng từ (`word_timestamps`) khi người đọc nói nhanh liên tục, kèm vá bảo mật đường dẫn & làm tròn mili-giây.
- `vandinhninh/feat/music-and-animal-sound-tags` *(Nhiệm vụ 2)*: Xây dựng bộ phân loại nhãn sự kiện âm thanh kết hợp phân tích phổ năng lượng đoạn phi lời thoại để tự động xuất văn bản `♪ [Âm nhạc] ♪` và `[Tiếng động vật]`, kèm bộ kiểm thử TDD và 2 kỹ năng `tdd-red-green-refactor`, `security-and-code-review`.

## 2. Mô tả đóng góp chi tiết
- **Nhiệm vụ 1 — Nâng cao độ chính xác cho giọng đọc níu, nhanh, không rõ từ (`python-api/speech_accuracy_events.py`, `main.py`)**:
  - Tinh chỉnh ngưỡng nhạy VAD (`threshold=0.35`, `speech_pad_ms=250`, `min_silence_duration_ms=250`) và giải mã đa mức nhiệt độ (`temperature=(0.0, 0.2, 0.4)`) kết hợp ngữ cảnh câu trước để không bỏ sót các âm tiết bị nuốt hoặc đọc không rõ từ.
  - Sử dụng `word_timestamps=True` để tự động ngắt các đoạn người nói đọc quá nhanh kéo dài không nghỉ thành các câu phụ đề ngắn dễ đọc (tối đa 16 từ hoặc 6.5 giây), đồng thời lọc bỏ hiện tượng lặp từ/từ đệm khi nói níu.
- **Nhiệm vụ 2 — Nhận diện & xuất văn bản Âm nhạc / Tiếng động vật (`python-api/speech_accuracy_events.py`)**:
  - Nhận diện cả từ thẻ âm thanh của Whisper lẫn thuật toán phân tích năng lượng RMS, tỷ số đỉnh xung (`peak_ratio`) và tốc độ qua điểm không (`Zero-Crossing Rate`) trên các khoảng không có lời thoại để tự động chèn dòng phụ đề `♪ [Âm nhạc] ♪` hoặc `[Tiếng động vật]` (chó sủa, mèo kêu, chim hót...) đúng mốc thời gian.
- **Tầng Truy xuất Database SQLite, REST API Lõi FastAPI & Kiểm thử TDD**: Xây dựng `python-api/db.py` (SQLite 3 WAL, Prepared Statements chống SQL Injection, `ON DELETE CASCADE`), các endpoint `/projects`, `/projects/{code}/sync`, `/projects/{code}/export-log` trong `main.py`, viết 8 bài Unit Tests TDD (`test_main.py`) và thiết kế 2 kỹ năng `tdd-red-green-refactor`, `security-and-code-review`.

## 3. Vai trò trong kiến trúc hệ thống
- **Phụ trách Tầng Lõi Trí tuệ Nhân tạo Nhận diện Giọng nói, Phân tích Sự kiện Âm thanh Phi lời thoại & Kiểm thử/Bảo mật API**: Đảm nhiệm chất lượng nhận diện ngôn ngữ nói trong điều kiện phát âm khó (nhanh, níu chữ) và nhận biết bối cảnh âm thanh (âm nhạc, tiếng động vật) của video.
