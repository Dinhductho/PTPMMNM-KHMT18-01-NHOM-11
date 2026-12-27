# Subtitle Studio AI — Ứng Dụng Tạo, Biên Tập & Xuất Video Phụ Đề Tiếng Việt Đa Ngôn Ngữ Tốc Độ Cao

Ứng dụng Web mã nguồn mở hỗ trợ **nhận diện giọng nói đa ngôn ngữ tự động, lọc tạp âm nền, gắn nhãn sự kiện âm thanh phi lời thoại, biên tập phụ đề trực quan và kết xuất video Hardsub tiếng Việt tốc độ cao**, kết hợp hệ thống **Kỹ năng AI Coding Agent (`SKILL.md`)** chuẩn hiện đại.

- **Học phần**: Phát triển Phần mềm Mã nguồn Mở (`PTPMMNM - KHMT18-01`)
- **Nhóm thực hiện**: **Nhóm 11** (*Đinh Đức Thọ, Dương Anh Tài, Văn Đình Ninh*)
- **Công nghệ cốt lõi**: `Python 3.10–3.12` (`FastAPI`, `Faster-Whisper int8`, `Deep-Translator`, `ThreadPoolExecutor`) • `PHP 8+` (`Dark Studio UI`, `Dual SRT/WebVTT Sync`) • `FFmpeg` (`libass` + `libx264 ultrafast`)

---

## 1. Tính năng Nổi bật & Các Cải tiến Kỹ thuật

1. **Nhận diện chính xác giọng đọc nhanh, níu chữ & phát âm không rõ từ (`python-api/speech_accuracy_events.py`)**:
   - Tinh chỉnh bộ lọc hoạt động giọng nói VAD (`threshold=0.35`, `min_silence_duration_ms=250`, `speech_pad_ms=250`), giải mã đa mức nhiệt độ (`temperature=(0.0, 0.2, 0.4)`), tự động khử từ đệm/lặp từ và ngắt câu dài thông minh theo `word_timestamps` (`≤ 16 từ` hoặc `≤ 6.5 giây`).
2. **Tự động nhận diện & xuất văn bản Âm nhạc / Tiếng động vật (`python-api/speech_accuracy_events.py`)**:
   - Kết hợp phân loại thẻ âm thanh của Whisper với thuật toán phân tích năng lượng `RMS`, tỷ số đỉnh xung (`peak_ratio`) và `Zero-Crossing Rate (ZCR)` trên các khoảng trống không lời thoại để chèn nhãn `♪ [Âm nhạc] ♪` hoặc `[Tiếng động vật]` đúng mốc thời gian.
3. **Lọc tạp âm FFT & Xử lý đa ngôn ngữ pha trộn Anh – Việt – Pháp (`python-api/multilingual_noise.py`)**:
   - Tiền xử lý âm thanh qua chuỗi lọc thông dải thoại & khử nhiễu phổ FFmpeg (`highpass=f=85,lowpass=f=7800,afftdn=nf=-20,dynaudnorm=p=0.9`).
   - Phân tích ngôn ngữ độc lập trên từng câu phụ đề (*Code-Switching*): giữ nguyên câu gốc tiếng Việt và chỉ gửi các câu tiếng Anh, tiếng Pháp... đi dịch sang tiếng Việt.
4. **Tối ưu tốc độ xử lý toàn tuyến cho video dài trên 1 phút (`python-api/speed_optimizer.py` & `web-php/export_video.php`)**:
   - **Tự động tối ưu số luồng nhân CPU cho Whisper**: `get_optimal_cpu_workers()` tự động cấp phát `(cpu_threads, num_workers)` tối ưu cho CTranslate2 kết hợp rút gọn chùm tia (`beam_size=2, best_of=2`) ở chế độ nhanh.
   - **Dịch gộp lô đa luồng có bộ nhớ đệm LRU (`translate_batch_fast`)**: Tra cứu bộ nhớ đệm an toàn luồng (`_TRANSLATION_CACHE`), khử trùng lặp câu ngay trong cùng lô, gộp các câu cùng ngôn ngữ (`\n ||| \n`, giới hạn an toàn `≤ 450 ký tự/lô` tương thích fallback `MyMemoryTranslator`) và dịch song song bằng `ThreadPoolExecutor`, giúp **giảm hơn 80% độ trễ dịch mạng** (đạt **`93.67%`** trên benchmark thực nghiệm).
   - **Kết xuất FFmpeg Hardsub tốc độ cao**: Cấu hình `-threads 0 -c:v libx264 -preset ultrafast -crf 23 -movflags +faststart -c:a copy` giúp **tăng tốc độ gắn cứng phụ đề tiếng Việt vào video gấp 3–4 lần** mà vẫn bảo toàn chất lượng âm thanh gốc.
5. **Giao diện Trình biên tập Dark Studio hiện đại (`web-php/index.php`, `editor.php`, `save.php`)**:
   - Vùng kéo-thả video tới `200MB`, chọn riêng khử nhiễu, nhận diện nhạc/động vật, dịch tiếng Việt và làm sạch lời thoại; thanh tiến độ cập nhật theo phần trăm.
   - Trình biên tập 2 cột xem trước trực tiếp qua HTML5 `<video>` + `<track>` WebVTT, tự động tô sáng dòng phụ đề đang phát, gắn huy hiệu màu cho `♪ Âm nhạc` / `🐾 Tiếng động vật`, tìm kiếm nhanh, thêm/xóa dòng và lưu đồng bộ kép `.srt` & `.vtt` chuẩn `UTF-8` không BOM.

---

## 2. Kiến trúc Hệ thống & Luồng Xử lý

```text
[Trình duyệt Người dùng]
   │  1. Kéo thả Video (MP4/MKV/AVI/MOV/WebM <= 200MB) + Chọn chế độ AI
   ▼
[PHP Frontend :8080]  index.php ──► process.php (Lưu web-php/uploads/vid_<hex>.<ext>)
   │  2. HTTP POST /generate/jobs (video_path + các tùy chọn riêng)
   ▼
[FastAPI Backend :8000]  python-api/main.py
   ├── Tùy chọn denoise: multilingual_noise.py ─► Lọc âm thanh bằng FFmpeg
   ├── Whisper/VAD: musicAndAnimal.py ─► Nhận diện lời nói (luôn chạy)
   ├── Tùy chọn detect_events: musicAndAnimal.py ─► Phân tích nhạc/động vật và khoảng trống âm thanh
   ├── Tùy chọn translate: multilingual_noise.py ─► Nhận diện ngôn ngữ từng câu
   └── Tùy chọn translate: speed_optimizer.py ─► Dịch theo lô/đa luồng + LRU Cache ──► Xuất .SRT
   │
   ├── GET /generate/jobs/{job_id}: trạng thái và phần trăm tiến độ
   ▼  3. Sinh đồng bộ bản .VTT (WEBVTT) & Chuyển hướng sang Trình biên tập
[PHP Studio Editor :8080]  editor.php ◄──► save.php (Đồng bộ kép .SRT & .VTT chuẩn UTF-8 không BOM)
   │  4. Bấm "Xuất Video Hardsub"
   ▼
[FFmpeg Engine]  export_video.php ──► chdir(uploads/) + ffmpeg -threads 0 -preset ultrafast -c:a copy ──► Tải về MP4 Hardsub
```

---

## 3. Cấu trúc Thư mục Dự án

```text
PTPMMNM-KHMT18-01-NHOM-11-main/
├── README.md                              # Tài liệu hướng dẫn trung tâm của dự án
├── AGENTS.md                              # Bản đồ kiến trúc & 5 bất biến kỹ thuật luôn bật cho AI Agent
├── .gitignore                             # Cấu hình loại trừ môi trường ảo, cache, DB tạm và uploads
├── python-api/                            # Tầng Backend AI & Trình khởi chạy hợp nhất (Launcher)
│   ├── main.py                            # FastAPI (:8000) + Launcher khởi chạy đồng thời Uvicorn & PHP (:8080)
│   ├── speed_optimizer.py                 # [Nhiệm vụ 6] Tối ưu luồng CPU Whisper & Dịch gộp lô đa luồng có Cache
│   ├── speech_accuracy_events.py          # [Nhiệm vụ 1 & 2] Xử lý giọng đọc nhanh/níu từ & Nhãn Âm nhạc/Động vật
│   ├── multilingual_noise.py              # [Nhiệm vụ 5] Khử tạp âm FFT & Nhận diện đa ngôn ngữ từng câu
│   ├── db.py                              # Tầng lưu trữ lịch sử dự án & phụ đề SQLite 3
│   ├── build_demo_1min_64s.py             # Công cụ sản xuất, kiểm chứng & trích xuất Storyboard video demo 64 giây
│   ├── requirements.txt                   # Danh sách thư viện Python cần thiết
│   └── tests/
│       └── test_main.py                   # Bộ 10 bài kiểm thử đơn vị TDD (chạy < 0.3s với Mock Whisper/Translator)
├── web-php/                               # Tầng Giao diện Web Studio & Kết xuất FFmpeg
│   ├── index.php                          # Trang tải video kéo-thả & cấu hình tuỳ chọn xử lý AI
│   ├── process.php                        # Kiểm định tệp tải lên, gọi API /generate và khởi tạo cặp .srt/.vtt
│   ├── editor.php                         # Giao diện biên tập phụ đề 2 cột đồng bộ HTML5 Video Track
│   ├── save.php                           # Lưu chỉnh sửa & đánh số tuần tự chuẩn hóa đồng thời .srt và .vtt
│   └── export_video.php                   # [Nhiệm vụ 6] Gắn cứng phụ đề tiếng Việt tốc độ cao bằng FFmpeg ultrafast
├── .agents/skills/                        # Bộ 5 Kỹ năng AI Coding Agent chuẩn agentskills.io (SKILL.md)
│   ├── spec-driven-planning/              # Phân tích tác động liên tầng & lập đặc tả trước khi code
│   ├── tdd-red-green-refactor/            # Quy trình Red-Green-Refactor TDD & script verify_stack.ps1
│   ├── systematic-debugging/              # Gỡ lỗi 4 giai đoạn & script chẩn đoán diagnose_env.ps1 / .py
│   ├── security-and-code-review/          # Kiểm toán bảo mật OWASP 2 tầng (Path Confinement, XSS, Injection)
│   └── subtitle-media-pipeline/           # Kỹ thuật Whisper, dịch lô, SRT/VTT, FFmpeg & validate_subtitles.ps1 / .py
├── docs/                                  # Tài liệu kỹ thuật & kịch bản kiểm chứng
│   ├── AI_AGENT_SKILLS.md                 # Thuyết minh kiến trúc hệ thống kỹ năng AI Agent
│   ├── DEMO_SPEC_AND_REVIEW.md            # Báo cáo kiểm toán mã nguồn & chu trình TDD
│   └── DEMO_1MIN_64S_SCENARIO.md          # Kịch bản phân cảnh chi tiết & báo cáo hiệu năng video demo 64 giây
└── demo-evidence/                         # Bộ bằng chứng thực nghiệm (Log TDD, Ảnh UI, Video & Hardsub 64 giây)
    ├── demo_1min_64s_input.mp4            # Video đầu vào thực tế dài 64.0 giây (> 1 phút)
    ├── demo_1min_64s_subtitles.srt        # Phụ đề tiếng Việt chuẩn SubRip (00:00:00,390 -> 00:01:03,900)
    ├── demo_1min_64s_subtitles.vtt        # Phụ đề tiếng Việt chuẩn WebVTT đồng bộ trình duyệt
    ├── demo_1min_64s_hardsub_vi.mp4       # Video thành phẩm gắn cứng phụ đề tiếng Việt tốc độ cao (64.0 giây)
    └── 05_demo_1min_64s_hardsub_storyboard.png # Bảng Storyboard 6 khung hình trích xuất từ video Hardsub 64 giây
```

---

## 4. Yêu cầu Hệ thống & Cài đặt

### Yêu cầu phần mềm
- **Hệ điều hành**: Windows 10/11 (64-bit)
- **Python**: Phiên bản `3.10 – 3.12` (khuyến nghị Python `3.11` hoặc `3.12`)
- **PHP**: Phiên bản `8.0+` (Launcher tự động tìm trong `PATH`, `WinGet`, `XAMPP` hoặc `Laragon`)
- **FFmpeg**: Bản build có hỗ trợ `libass` & `libx264` (ví dụ `Gyan.FFmpeg` — tự động tìm trong `PATH` hoặc `WinGet`)

### Cài đặt nhanh công cụ nền trên Windows (bằng WinGet)
Nếu máy chưa có Python, PHP hoặc FFmpeg, mở PowerShell chạy:

```powershell
winget install Python.Python.3.12
winget install PHP.PHP.8.3
winget install Gyan.FFmpeg
```

### Khởi tạo môi trường ảo Python (`.venv`)
Từ thư mục gốc của dự án, chạy các lệnh sau để tạo môi trường ảo và cài đặt thư viện:

```powershell
py -3.12 -m venv python-api\.venv
python-api\.venv\Scripts\python.exe -m pip install --upgrade pip
python-api\.venv\Scripts\python.exe -m pip install -r python-api\requirements.txt
```

*(Nếu máy dùng Python 3.11, thay `py -3.12` bằng `python`).*

---

## 5. Hướng dẫn Khởi chạy & Sử dụng

### Khởi chạy toàn bộ ứng dụng bằng 1 lệnh duy nhất
Từ thư mục gốc dự án, chạy:

```powershell
python python-api\main.py
```

Trình khởi chạy (`Launcher`) sẽ tự động:
1. Chuyển sang interpreter của `python-api\.venv` (nếu đã tạo), dò tìm `php.exe` và kiểm tra tính sẵn sàng của cổng `8000` & `8080`.
2. Khởi động **FastAPI AI Backend** tại `http://127.0.0.1:8000` và **PHP Web Studio** tại `http://127.0.0.1:8080` (cấu hình sẵn giới hạn upload `200MB`).
3. Tự động mở giao diện `http://127.0.0.1:8080/index.php` trên trình duyệt. Nhấn `Ctrl+C` tại cửa sổ terminal để dừng đồng thời cả hai dịch vụ.

> **Biến môi trường tuỳ chọn**:
> - `WHISPER_CPU_THREADS` / `WHISPER_NUM_WORKERS`: Ghi đè thủ công số luồng CPU cấp cho Faster-Whisper.
> - `SUBTITLE_APP_NO_BROWSER=1`: Chạy dịch vụ nền mà không tự mở tab trình duyệt mới.

### Quy trình sử dụng trên giao diện Web
1. **Tải video lên (`index.php`)**: Chọn từng lớp xử lý độc lập. Khử nhiễu, nhận diện nhạc/động vật và dịch sang tiếng Việt mặc định bật; chuẩn hóa câu nói mặc định tắt. Bỏ chọn các bước không cần để giảm thời gian xử lý. Tối ưu Whisper luôn bật; nếu chọn dịch, hệ thống dùng dịch gộp lô.
2. **Theo dõi tiến độ**: Thanh phần trăm và tên giai đoạn cập nhật trực tiếp trong lúc backend xử lý.
3. **Xem trước & Biên tập (`editor.php`)**: Phát video có hiển thị sẵn phụ đề, chỉnh sửa nội dung/thời gian hoặc thêm/xóa câu rồi nhấn **Lưu thay đổi** để đồng bộ `.srt` & `.vtt`.
4. **Tải phụ đề hoặc Kết xuất Hardsub**: Nhấn **Tải file .SRT** để lấy tệp phụ đề rời, hoặc nhấn **Xuất Video Hardsub** để FFmpeg gắn cứng phụ đề vào video MP4 tốc độ cao.

---

## 6. Đặc tả API Backend (`FastAPI :8000`)

| Phương thức & Đường dẫn | Mô tả | Dữ liệu đầu vào / Phản hồi tiêu biểu |
| :--- | :--- | :--- |
| `GET /health` | Kiểm tra trạng thái sẵn sàng của dịch vụ AI | `{"status": "ok"}` |
| `POST /generate/jobs` | Tạo tiến trình nền và trả `job_id` ngay; mọi tùy chọn đều độc lập | **Request**: `{"video_path": ".../web-php/uploads/vid_xxx.mp4", "denoise": true, "detect_events": true, "translate": true, "normalize": false}`<br>**Response**: `{"status": "queued", "job_id": "..."}` |
| `GET /generate/jobs/{job_id}` | Đọc trạng thái, giai đoạn, phần trăm và kết quả tiến trình | **Response**: `{"status": "processing", "progress": 46, "stage": "Đang nhận diện giọng nói"}` |
| `POST /generate` | Xử lý đồng bộ tương thích ngược và xuất `.srt`; chỉ chấp nhận video trong `web-php/uploads/` | Dùng cùng payload tùy chọn với `/generate/jobs`; phản hồi metadata phụ đề khi hoàn tất. |

---

## 7. Bộ Video Demo Thực tế > 1 Phút (`64 Giây`) & Hiệu năng Nhiệm vụ 6

Dự án đi kèm bộ video kiểm chứng thực tế dài **64.0 giây (`1536 khung hình @ 24fps`, có đầy đủ luồng hình `H.264` và âm thanh `AAC`)** tại thư mục `demo-evidence/`:
- **Video đầu vào**: `demo-evidence/demo_1min_64s_input.mp4` (kết hợp giọng đọc tiếng Anh tốc độ nhanh liên tục, đoạn nhạc nền, câu giao tiếp tiếng Pháp pha trộn, tiếng ồn nền và tiếng động vật).
- **Phụ đề đồng bộ**: `demo_1min_64s_subtitles.srt` & `demo_1min_64s_subtitles.vtt` (`10 phân cảnh` kéo dài tới mốc `00:01:03,900`).
- **Video thành phẩm Hardsub tiếng Việt**: `demo-evidence/demo_1min_64s_hardsub_vi.mp4` & bảng trích xuất 6 khung hình `05_demo_1min_64s_hardsub_storyboard.png`.

Xem toàn văn kịch bản phân cảnh và bảng số liệu đo kiểm tại [`docs/DEMO_1MIN_64S_SCENARIO.md`](./docs/DEMO_1MIN_64S_SCENARIO.md).

### Các lệnh kiểm chứng hiệu năng & bộ demo 64 giây
```powershell
# 1. Đo kiểm thực nghiệm tốc độ dịch gộp lô đa luồng + LRU Cache (> 80% giảm độ trễ mạng)
python python-api\speed_optimizer.py

# 2. Kiểm định toàn vẹn cặp video MP4 64 giây, phụ đề .srt/.vtt và trích xuất Storyboard
python python-api\build_demo_1min_64s.py --verify
```

---

## 8. Hệ thống Kỹ năng AI Coding Agent & Công cụ Tự kiểm định

Dự án tuân thủ kiến trúc **Progressive Disclosure** với tệp quy tắc kiến trúc [`AGENTS.md`](./AGENTS.md) và 5 kỹ năng chuyên biệt trong `.agents/skills/*/SKILL.md` (tương thích Google Antigravity, Claude Code, Cursor, Codex CLI):

| Kỹ năng (`.agents/skills/`) | Chức năng trọng tâm | Công cụ tự động đi kèm |
| :--- | :--- | :--- |
| **`subtitle-media-pipeline`** | Tối ưu luồng CPU Whisper, dịch gộp lô đa luồng có Cache, làm tròn timestamp IEEE-754, đồng bộ `.srt`/`.vtt` và tối ưu FFmpeg `-threads 0 -preset ultrafast` trên Windows | `scripts/validate_subtitles.ps1`<br>`scripts/validate_subtitles.py` |
| **`systematic-debugging`** | Quy trình gỡ lỗi gốc rễ 4 giai đoạn và cô lập lỗi theo 5 tầng kiến trúc (Launcher, Upload, HTTP Bridge, Whisper/Translator, WebVTT/FFmpeg) | `scripts/diagnose_env.ps1`<br>`scripts/diagnose_env.py` |
| **`tdd-red-green-refactor`** | Phát triển hướng kiểm thử Red-Green-Refactor với Mock Whisper/Translator và kiểm tra cú pháp toàn stack | `scripts/verify_stack.ps1` |
| **`spec-driven-planning`** | Khảo sát toàn diện hợp đồng liên tầng PHP ↔ FastAPI và lập đặc tả trước khi sửa mã nguồn | `resources/feature-spec-template.md` |
| **`security-and-code-review`** | Rà soát tuân thủ đặc tả & kiểm toán bảo mật OWASP (Path Confinement, Command Injection, XSS) | `references/security-checklist.md` |

### Các lệnh kiểm tra sức khỏe dự án nhanh (PowerShell)
```powershell
# Chẩn đoán môi trường Python, luồng CPU tối ưu, PHP, FFmpeg và cổng 8000/8080
powershell -ExecutionPolicy Bypass -File .agents\skills\systematic-debugging\scripts\diagnose_env.ps1

# Kiểm định định dạng UTF-8 không BOM & mốc thời gian toàn bộ file .srt / .vtt
powershell -ExecutionPolicy Bypass -File .agents\skills\subtitle-media-pipeline\scripts\validate_subtitles.ps1 demo-evidence

# Chạy kiểm tra cú pháp AST Python, toàn bộ Unit Tests TDD và cú pháp PHP
powershell -ExecutionPolicy Bypass -File .agents\skills\tdd-red-green-refactor\scripts\verify_stack.ps1
```

Xem thuyết minh chi tiết về thiết kế hệ thống kỹ năng tại [`docs/AI_AGENT_SKILLS.md`](./docs/AI_AGENT_SKILLS.md).
