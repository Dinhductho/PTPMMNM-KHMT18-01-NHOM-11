# Thiết kế Hệ thống Kỹ năng (Agent Skills) hỗ trợ AI Agent Coding Phát triển Phần mềm

**Học phần**: Phát triển Phần mềm Mã nguồn Mở (`PTPMMNM - KHMT18-01 - Nhóm 11`)  
**Dự án áp dụng**: **Subtitle App** (FastAPI + Faster-Whisper + Deep-Translator + PHP 8+ + FFmpeg)

---

## 1. Cơ sở lý thuyết & Chuẩn công nghệ hiện đại

Bộ kỹ năng của dự án được thiết kế theo chuẩn mở **`agentskills.io` (`SKILL.md`)** — tiêu chuẩn hiện đại đang thịnh hành trên **Google Antigravity**, **Claude Code**, **Cursor** và **Codex CLI**, kết hợp phương pháp luận kỹ thuật phần mềm cho AI Agent từ framework **`Superpowers`** (Spec-Driven → True Red/Green TDD → Systematic Debugging → Two-Stage Security & Code Review):

1. **Progressive Disclosure (Tiết lộ lũy tiến — Tối ưu Context Window)**:
   - Khi khởi động phiên làm việc, AI Agent chỉ nạp phần YAML Frontmatter (`name`, `description`) của từng `SKILL.md` (tốn < 100 tokens/skill).
   - Khi tác vụ của lập trình viên khớp với ngữ cảnh mô tả, Agent mới kích hoạt `SKILL.md` tương ứng và chỉ đọc thêm `references/` hoặc chạy `scripts/` khi cần thiết.
2. **Always-On Architectural Rules (`AGENTS.md`)**:
   - Đóng vai trò "bản đồ kiến trúc & bất biến kỹ thuật" luôn hiện diện, giúp AI nắm rõ hợp đồng giữa PHP (`:8080`) ↔ FastAPI (`:8000`) ↔ FFmpeg mà không làm hỏng các ràng buộc đặc thù trên Windows.
3. **Executable Helpers (`scripts/`)**:
   - Đóng gói các lệnh kiểm tra cú pháp, unit test, chẩn đoán môi trường và kiểm định file `.srt`/`.vtt` thành script tự động để AI Agent tự xác minh kết quả (Self-Verification Loop).

---

## 2. Cấu trúc thư mục Kỹ năng trong Dự án

```text
PTPMMNM-KHMT18-01-NHOM-11-main/
├── AGENTS.md                                          # Quy tắc kiến trúc & bảng điều phối Skill luôn bật
├── docs/
│   └── AI_AGENT_SKILLS.md                             # Tài liệu thuyết minh thiết kế & kịch bản sử dụng
└── .agents/
    └── skills/
        ├── spec-driven-planning/                      # [Skill 1] Phân tích & lập đặc tả trước khi code
        │   ├── SKILL.md
        │   └── resources/
        │       └── feature-spec-template.md
        ├── tdd-red-green-refactor/                    # [Skill 2] Phát triển hướng kiểm thử Red-Green-Refactor
        │   ├── SKILL.md
        │   ├── references/
        │   │   └── testing-patterns.md
        │   └── scripts/
        │       └── verify_stack.ps1
        ├── systematic-debugging/                      # [Skill 3] Gỡ lỗi có hệ thống 4 giai đoạn
        │   ├── SKILL.md
        │   ├── references/
        │   │   └── failure-modes.md
        │   └── scripts/
        │       ├── diagnose_env.ps1
        │       └── diagnose_env.py
        ├── security-and-code-review/                  # [Skill 4] Kiểm toán bảo mật OWASP & Review 2 tầng
        │   ├── SKILL.md
        │   └── references/
        │       └── security-checklist.md
        └── subtitle-media-pipeline/                   # [Skill 5] Kỹ thuật Whisper ASR, SRT/VTT & FFmpeg
            ├── SKILL.md
            ├── references/
            │   └── srt-vtt-ffmpeg-guide.md
            └── scripts/
                ├── validate_subtitles.ps1
                └── validate_subtitles.py
```

---

## 3. Vai trò của 5 Kỹ năng trong Vòng đời Phát triển Phần mềm (SDLC)

| Giai đoạn SDLC | Tên Skill | Vấn đề thực tế giải quyết trong Subtitle App |
| :--- | :--- | :--- |
| **1. Phân tích & Thiết kế** | `spec-driven-planning` | Bắt buộc đọc đủ luồng `index.php` → `process.php` → `main.py` → `editor.php` → `save.php` → `export_video.php` trước khi sửa; tránh lệch hợp đồng JSON hoặc mất đồng bộ `.srt`/`.vtt`. |
| **2. Hiện thực & Kiểm thử** | `tdd-red-green-refactor` | Viết test thất bại trước; hướng dẫn mock `WhisperModel` & `GoogleTranslator` để chạy test dưới 1 giây; tự động kiểm tra `php -l` và Python AST qua `verify_stack.ps1`. |
| **3. Vận hành & Gỡ lỗi** | `systematic-debugging` | Chẩn đoán tự động `.venv`, cổng `8000`/`8080`, `php.exe`, `ffmpeg.exe` qua `diagnose_env.py`; cô lập lỗi theo 5 tầng thay vì sửa mò. |
| **4. Xử lý Đa phương tiện** | `subtitle-media-pipeline` | Chuẩn hóa công thức làm tròn mili-giây SRT, đồng bộ dấu phẩy/dấu chấm sang WebVTT, bảo toàn quy tắc `chdir` + `basename` cho FFmpeg `libass` trên Windows, kiểm định bằng `validate_subtitles.py`. |
| **5. Đảm bảo Chất lượng & Bảo mật** | `security-and-code-review` | Rà soát 2 tầng: kiểm soát Path Traversal tại `POST /generate`, chống Command Injection tại `export_video.php`, chống XSS bằng `htmlspecialchars` tại `editor.php`. |

---

## 4. Kịch bản Câu lệnh Mẫu (Demo Prompts cho Sinh viên)

Sinh viên có thể thử nghiệm trực tiếp khả năng tự động kích hoạt Skill của AI Agent bằng các câu lệnh sau:

1. **Kích hoạt `spec-driven-planning`**:
   > *"Hãy lập kế hoạch bổ sung tính năng chọn xuất phụ đề song ngữ Anh - Việt cho ứng dụng Subtitle App mà không viết code ngay."*
2. **Kích hoạt `security-and-code-review` + `tdd-red-green-refactor`**:
   > *"Hãy review bảo mật endpoint `POST /generate` trong `python-api/main.py` và áp dụng quy trình TDD để vá lỗ hổng Path Traversal sao cho chỉ cho phép đọc video trong `web-php/uploads`."*
3. **Kích hoạt `subtitle-media-pipeline`**:
   > *"Kiểm tra hàm `format_time` trong `python-api/main.py` xem có lỗi làm tròn mili-giây không và chuẩn hóa lại theo đúng quy chuẩn SRT/WebVTT."*
4. **Kích hoạt `systematic-debugging`**:
   > *"Ứng dụng báo lỗi khi khởi động hoặc không gắn được Hardsub bằng FFmpeg, hãy chạy chẩn đoán môi trường và kiểm tra nguyên nhân gốc rễ."*
