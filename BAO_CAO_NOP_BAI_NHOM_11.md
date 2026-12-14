# BÁO CÁO BÀI TẬP: THIẾT KẾ KỸ NĂNG AI AGENT (AGENT SKILLS) HỖ TRỢ PHÁT TRIỂN PHẦN MỀM

- **Học phần**: Phát triển Phần mềm Mã nguồn Mở (`PTPMMNM - KHMT18-01`)
- **Nhóm thực hiện**: **Nhóm 11** (*Đinh Đức Thọ, Dương Anh Tài, Văn Đình Ninh*)
- **Dự án áp dụng**: **Subtitle App** — Ứng dụng tạo, chỉnh sửa và xuất video phụ đề tiếng Việt tự động (`FastAPI` + `Faster-Whisper` + `Deep-Translator` + `PHP 8.3` + `FFmpeg`)
- **Chuẩn kỹ năng áp dụng**: Chuẩn mở **`agentskills.io` (`SKILL.md`)** tương thích Google Antigravity, Claude Code, Cursor, Codex CLI & phương pháp luận kỹ thuật phần mềm hiện đại **`Superpowers`**.

---

## 1. Tổng quan Kiến trúc Hệ thống Kỹ năng AI Agent

Thay vì nhồi nhét toàn bộ hướng dẫn vào một prompt dài gây lãng phí Context Window, Nhóm 11 thiết kế hệ thống điều phối AI Agent theo mô hình **Progressive Disclosure (Tiết lộ lũy tiến)** gồm 2 lớp:

1. **Lớp Quy tắc Kiến trúc Luôn bật (`AGENTS.md`)**:
   - Cung cấp bản đồ luồng dữ liệu xuyên suốt `web-php/` (`:8080`) ↔ `python-api/` (`:8000`) ↔ `FFmpeg CLI`.
   - Khóa chặt 5 bất biến kỹ thuật (đồng bộ kép `.srt` & `.vtt`, chiến lược `chdir($uploadDir)` + `basename()` cho bộ lọc `libass` của FFmpeg trên Windows, chống Path Traversal/Command Injection/XSS, chuẩn UTF-8 không BOM).
2. **Lớp 5 Kỹ năng Chuyên biệt Kích hoạt theo Ngữ cảnh (`.agents/skills/*/SKILL.md`)**:
   - Agent chỉ nạp phần YAML Frontmatter (`name`, `description`) lúc khởi động và tự động nạp toàn văn `SKILL.md` kèm `scripts/` thực thi hoặc `references/` tra cứu đúng vào giai đoạn SDLC tương ứng.

| STT | Tên Skill (`.agents/skills/`) | Phương pháp luận Hiện đại | Công cụ tự động & Tài liệu đi kèm |
| :-: | :--- | :--- | :--- |
| 1 | `spec-driven-planning` | **Spec-Driven Development (SDD)** — Đọc toàn bộ file liên quan & phân tích hợp đồng liên tầng trước khi code | `resources/feature-spec-template.md` |
| 2 | `tdd-red-green-refactor` | **True Red/Green TDD** — Viết test thất bại trước, mock Whisper/Translator chạy < 0.05s | `scripts/verify_stack.ps1`, `references/testing-patterns.md` |
| 3 | `systematic-debugging` | **4-Phase Root-Cause Debugging** — Chẩn đoán môi trường & cô lập 5 ranh giới lỗi thay vì sửa mò | `scripts/diagnose_env.ps1`, `scripts/diagnose_env.py`, `references/failure-modes.md` |
| 4 | `security-and-code-review` | **Two-Stage OWASP Review** — Kiểm tra tuân thủ đặc tả + Kiểm toán bảo mật OWASP (Path Traversal, XSS, Command Injection) | `references/security-checklist.md` |
| 5 | `subtitle-media-pipeline` | **AI Media Pipeline Engineering** — Toán học làm tròn IEEE-754 SRT/WebVTT & FFmpeg `libass` Hardsub | `scripts/validate_subtitles.ps1`, `scripts/validate_subtitles.py`, `references/srt-vtt-ffmpeg-guide.md` |

---

## 2. Kết quả Demo Thực tế Vòng đời Phát triển Phần mềm bằng Bộ Skill

### Bước 1: Kiểm toán Mã nguồn & Lập đặc tả (`spec-driven-planning` + `security-and-code-review`)
Sau khi Agent đọc toàn bộ 100% file dự án, bộ kỹ năng đã phát hiện và lập kế hoạch khắc phục 4 vấn đề thực tế:
1. **`[HIGH - Security]` Lỗ hổng Path Traversal tại `POST /generate` (`python-api/main.py`)**: Chưa giới hạn `video_path` nằm trong thư mục `web-php/uploads/` → đã khắc phục bằng `video_path.is_relative_to((WEB_ROOT / "uploads").resolve())`.
2. **`[MEDIUM - Precision]` Sai số dấu phẩy động IEEE-754 trong `format_time()` (`python-api/main.py`)**: `(2.505 - 2) * 1000 = 504.9999999999999` bị cắt thành `00:00:02,504` thay vì `00:00:02,505` → đã chuẩn hóa bằng `int(round(seconds * 1000))` + `divmod`.
3. **`[MEDIUM - Data Integrity]` Đánh số nhảy bậc SRT & Kiểm định Whitelist (`web-php/save.php`, `editor.php`, `export_video.php`)**: Bổ sung bộ đếm tuần tự `$seqIndex`, kiểm tra regex thời gian SRT trước khi lưu và khóa whitelist định dạng video `['mp4', 'mkv', 'avi', 'mov', 'webm']`.
4. **`[HIGH - Reliability]` Xử lý Google Translate Rate-Limit (`systematic-debugging`)**: Khi chạy thực tế E2E lần 1 (`demo-evidence/02_ui_before_fallback_fix.png`), log Uvicorn ghi nhận `GoogleTranslator` bị giới hạn tần suất (`TooManyRequests`). Áp dụng kỹ năng `systematic-debugging` + `tdd-red-green-refactor`, nhóm đã tích hợp cơ chế tự động chuyển dự phòng sang `MyMemoryTranslator` ngay trong `deep-translator`.

### Bước 2: Kiểm chứng Chu trình TDD (`tdd-red-green-refactor`)
- **Pha RED**: Chạy `python-api/tests/test_main.py` trên mã gốc → **FAIL** chính xác các lỗi `00:00:02,504 != 00:00:02,505` và lỗi không chặn đường dẫn ngoài `uploads/`.
- **Pha GREEN & VERIFY**: Sau khi cập nhật mã nguồn, chạy `verify_stack.ps1` và `diagnose_env.py` (xem toàn văn log tại `demo-evidence/01_tdd_verify_stack_log.txt`):
  - **4/4 Python Unit Tests PASS** trong **`0.049s`**.
  - **5/5 tệp PHP** (`index.php`, `process.php`, `editor.php`, `save.php`, `export_video.php`) đạt `No syntax errors` với `php -l` (`PHP 8.3.37`).

### Bước 3: Chạy Toàn bộ Ứng dụng End-to-End (Whisper ASR + Dịch Tiếng Việt + WebVTT + FFmpeg Hardsub)
1. Khởi chạy đồng thời `FastAPI` (`http://127.0.0.1:8000`) và `PHP Built-in Server` (`http://127.0.0.1:8080`) qua `python-api/main.py`.
2. Tải video giọng nói tiếng Anh `demo-evidence/demo_input_english.mp4` (*"Hello everyone. Welcome to our open source subtitle project by Group eleven."*) lên giao diện Web.
3. Hệ thống tự động nhận diện bằng `Faster-Whisper (small, int8)` và dịch sang tiếng Việt chuẩn xác:
   > `00:00:00,000 --> 00:00:06,000`  
   > `Xin chào tất cả mọi người. Chào mừng các bạn đến với dự án phụ đề mã nguồn mở của nhóm 11.`
4. Kiểm định file phụ đề sinh ra bằng `validate_subtitles.py`:
   - `demo_output_subtitles.srt`: **[PASS] Hợp lệ (UTF-8 không BOM)**.
   - `demo_output_subtitles.vtt`: **[PASS] Hợp lệ (`WEBVTT`, hiển thị trực tiếp trên `<video>` trong `03_ui_vietnamese_editor_vtt.png`)**.
5. Xuất video gắn cứng phụ đề tiếng Việt bằng `FFmpeg 9.0.2` (`export_video.php`):
   - Sinh thành công `demo-evidence/demo_output_hardsub_vi.mp4` (`81,177` bytes), trích xuất khung hình thực tế tại giây thứ 2 ở `demo-evidence/04_ffmpeg_hardsub_frame.png` hiển thị rõ nét dấu tiếng Việt không lỗi font.

---

## 3. Sơ đồ Tổ chức Thư mục Nộp bài

```text
NOP_BAI_NHOM_11_AI_AGENT_SKILLS/
├── BAO_CAO_NOP_BAI_NHOM_11.md          # Báo cáo tổng hợp chính (file này)
├── AGENTS.md                           # Quy tắc kiến trúc & Bảng điều phối Skill cho AI Agent
├── README.md                           # Hướng dẫn cài đặt & khởi chạy ứng dụng
├── .agents/skills/                     # Trọn bộ 5 kỹ năng chuẩn SKILL.md + scripts + references
│   ├── spec-driven-planning/
│   ├── tdd-red-green-refactor/
│   ├── systematic-debugging/
│   ├── security-and-code-review/
│   └── subtitle-media-pipeline/
├── python-api/                         # Backend FastAPI + Whisper + Fallback Translator + Unit Tests
│   ├── main.py
│   ├── requirements.txt
│   └── tests/test_main.py
├── web-php/                            # Frontend PHP 8+ (Upload, Editor, Dual SRT/VTT Sync, FFmpeg Hardsub)
├── docs/                               # Tài liệu thuyết minh chuyên sâu & kịch bản prompt demo
│   ├── AI_AGENT_SKILLS.md
│   └── DEMO_SPEC_AND_REVIEW.md
└── demo-evidence/                      # Bằng chứng chạy thực tế (Log TDD, Ảnh UI, SRT/VTT, Video Hardsub)
    ├── 01_tdd_verify_stack_log.txt
    ├── 02_ui_before_fallback_fix.png
    ├── 03_ui_vietnamese_editor_vtt.png
    ├── 04_ffmpeg_hardsub_frame.png
    ├── demo_input_english.mp4
    ├── demo_output_subtitles.srt
    ├── demo_output_subtitles.vtt
    └── demo_output_hardsub_vi.mp4
```
