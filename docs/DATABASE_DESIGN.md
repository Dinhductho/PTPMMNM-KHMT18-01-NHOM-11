# Thiết kế Cơ sở Dữ liệu Quan hệ — Subtitle Studio AI (Nhóm 11)

Hệ thống sử dụng cơ sở dữ liệu quan hệ **SQLite 3** ở chế độ `WAL (Write-Ahead Logging)` lưu trữ tại `database/subtitle_app.db`, khởi tạo tự động từ `database/schema.sql`, đảm bảo toàn vẹn khóa ngoại (`PRAGMA foreign_keys = ON`) và truy vấn tham số hóa (`Prepared Statements`) chống SQL Injection.

## 1. Sơ đồ Thực thể Liên kết (ERD)

```mermaid
erDiagram
    VIDEOS ||--o{ SUBTITLE_CUES : "chứa các câu phụ đề"
    VIDEOS ||--o{ EXPORT_HISTORY : "ghi nhật ký xử lý"

    VIDEOS {
        int id PK
        varchar video_code UK "Mã định danh vid_xxx"
        varchar original_filename "Tên tệp video gốc"
        varchar file_ext "mp4, mkv, avi, mov, webm"
        int file_size_bytes "Dung lượng tệp"
        varchar detected_languages "en, vi, fr..."
        real processing_time_sec "Thời gian xử lý AI"
        int cue_count "Tổng số câu phụ đề"
        int music_event_count "Số nhãn Âm nhạc"
        int animal_event_count "Số nhãn Tiếng động vật"
        varchar status "completed / failed"
        datetime created_at
        datetime updated_at
    }

    SUBTITLE_CUES {
        int id PK
        varchar video_code FK
        int cue_index "Thứ tự câu 1, 2, 3..."
        varchar start_time "HH:MM:SS,mmm"
        varchar end_time "HH:MM:SS,mmm"
        varchar source_lang "Ngôn ngữ gốc từng câu"
        varchar event_type "speech / music / animal"
        text content_vi "Nội dung tiếng Việt / nhãn âm thanh"
    }

    EXPORT_HISTORY {
        int id PK
        varchar video_code FK
        varchar action_type "generate / edit_save / export_hardsub"
        varchar output_file "Đường dẫn tệp xuất"
        varchar notes "Ghi chú"
        datetime created_at
    }

    USERS {
        varchar user_id PK "Mã tài khoản usr_xxx"
        varchar name "Tên hiển thị"
        varchar email UK "Email đăng nhập"
        varchar password_hash "Băm mật khẩu Bcrypt"
        varchar created_at
        varchar updated_at
    }
```

## 2. Luồng Đồng bộ Dữ liệu Giữa Tệp Phụ đề và Database

1. **Khi tải video lên (`process.php` → `POST /generate`)**: Ghi bản ghi mới vào `videos`, lưu toàn bộ danh sách câu thoại kèm phân loại `speech`/`music`/`animal` vào `subtitle_cues`, và ghi sự kiện `generate` vào `export_history`.
2. **Khi chỉnh sửa trên giao diện (`editor.php` → `save.php` → `POST /projects/{code}/sync`)**: Đồng bộ tức thời nội dung mới từ tệp `.srt`/`.vtt` vào bảng `subtitle_cues`, cập nhật bộ đếm và ghi nhật ký `edit_save`.
3. **Khi xuất video gắn cứng phụ đề (`export_video.php` → `POST /projects/{code}/export-log`)**: Ghi nhận sự kiện `export_hardsub` vào `export_history`.
4. **Khi quản trị kho dự án (`history.php` → `GET /projects` & `DELETE /projects/{code}`)**: Truy vấn thống kê tổng hợp và xóa dây chuyền (`ON DELETE CASCADE`) cả bản ghi Database lẫn tệp vật lý trong `web-php/uploads/`.
