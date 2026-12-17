# Kịch Bản Phân Cảnh & Báo Cáo Kiểm Chứng Bộ Video Demo Thực Tế 64 Giây (> 1 Phút)

- **Hạng mục**: Nhiệm vụ 6 — Cải thiện tốc độ xử lý toàn tuyến & Sản xuất bộ video demo dài trên 1 phút (`64.0 giây`)
- **Phụ trách**: Dương Anh Tài (Nhóm 11 — `PTPMMNM - KHMT18-01`)
- **Thư mục lưu trữ bằng chứng**: `demo-evidence/`

---

## 1. Thông số kỹ thuật Bộ tệp Video Demo 64 Giây

| Tệp minh chứng (`demo-evidence/`) | Định dạng / Thông số kỹ thuật | Vai trò trong luồng kiểm chứng |
| :--- | :--- | :--- |
| `demo_1min_64s_input.mp4` | MP4 (`H.264 avc1` `640×360` @ `24 fps`, `1536 frames`, `AAC mp4a` audio, thời lượng **`64.00s`**, `364,957 bytes`) | Video đầu vào gốc tích hợp hội thoại đa ngôn ngữ, đọc nhanh liên tục, nhạc nền, tạp âm và tiếng động vật |
| `demo_1min_64s_subtitles.srt` | SubRip (`UTF-8` không BOM, `10 cues`, mốc `00:00:00,390` → `00:01:03,900`) | Phụ đề tiếng Việt sinh tự động qua pipeline `Faster-Whisper` + `speed_optimizer.py` |
| `demo_1min_64s_subtitles.vtt` | WebVTT (`WEBVTT`, dấu chấm mili-giây `00:00:00.390` → `00:01:03.900`) | Phụ đề đồng bộ hiển thị trực tiếp trên thẻ `<video><track>` tại `web-php/editor.php` |
| `demo_1min_64s_hardsub_vi.mp4` | MP4 (`H.264 avc1` `640×360` @ `24 fps`, `1536 frames`, `AAC mp4a` copy, thời lượng **`64.00s`**, `518,623 bytes`) | Video thành phẩm gắn cứng phụ đề tiếng Việt (Hardsub) bằng `FFmpeg -threads 0 -preset ultrafast` |
| `05_demo_1min_64s_hardsub_storyboard.png` | PNG Storyboard (`2×3` khung hình trích xuất thực tế) | Minh chứng trực quan dấu tiếng Việt và nhãn âm thanh gắn cứng sắc nét xuyên suốt 64 giây |

---

## 2. Kịch bản Phân cảnh Chi tiết (00:00 → 01:04)

Kịch bản dài **64 giây** được thiết kế có chủ đích để kiểm chứng đồng thời toàn bộ các bài toán kỹ thuật của Nhóm 11 trong một luồng chạy xuyên suốt từ tải video đến xuất MP4 Hardsub:

| Cue # | Mốc thời gian (`.srt`) | Nội dung âm thanh / lời thoại gốc trên video | Phụ đề tiếng Việt xuất ra (`.srt` / Hardsub) | Hạng mục kiểm chứng |
| :-: | :--- | :--- | :--- | :--- |
| **1** | `00:00:00,390 --> 00:00:02,310` | *(English)* *"Welcome to Group 11 Subtitle Studio."* | `Chào mừng bạn đến với Group 11 Subtitle Studio.` | Nhận diện lời chào mở đầu & làm tròn timestamp IEEE-754 |
| **2** | `00:00:03,160 --> 00:00:07,600` | *(Fast continuous English)* *"Now we test fast speed continuous speech recognition when a speaker talks rapidly without pausing between clauses."* | `Bây giờ, chúng ta sẽ kiểm tra tính năng nhận dạng giọng nói liên tục tốc độ nhanh khi người nói nói nhanh mà không dừng lại giữa các mệnh đề.` | **Nhiệm vụ 1**: Giọng đọc nhanh liên tục không nghỉ |
| **3** | `00:00:07,700 --> 00:00:15,270` | *(Instrumental melody segment — 7.5s)* | `♪ [Âm nhạc] ♪` | **Nhiệm vụ 2**: Phân tích phổ điều hòa & xuất nhãn Âm nhạc |
| **4** | `00:00:15,370 --> 00:00:17,910` | *(French code-switching)* *"Bonjour, merci et bienvenue dans notre projet."* | `Xin chào, cảm ơn và chào mừng bạn đến với dự án của chúng tôi.` | **Nhiệm vụ 5**: Nhận diện câu tiếng Pháp pha trộn & dịch sang tiếng Việt |
| **5** | `00:00:18,940 --> 00:00:22,800` | *(English + background noise)* *"Switching smoothly back to English audio with background noise filtering enabled."* | `Chuyển mượt mà sang âm thanh tiếng Anh với tính năng lọc tiếng ồn nền được bật.` | **Nhiệm vụ 5**: Khử tạp âm nền FFT (`afftdn`) & chuyển ngữ mượt |
| **6** | `00:00:22,900 --> 00:00:46,050` | *(Acoustic animal pulse bursts / chirping & barking)* | `[Tiếng động vật]` | **Nhiệm vụ 2**: Phát hiện xung năng lượng & ZCR đoạn tiếng động vật |
| **7** | `00:00:46,150 --> 00:00:52,790` | *(Long fast English statement — part 1)* *"Finally, our upgraded batch translation pipeline processes a full one minute of multilingual video with..."* | `Cuối cùng, quy trình dịch theo lô được nâng cấp của chúng tôi xử lý một phút video đa ngôn ngữ trọn vẹn với` | **Nhiệm vụ 1 & 6**: Tách câu dài theo `word_timestamps` (`<= 6.5s`) + Dịch gộp lô |
| **8** | `00:00:52,790 --> 00:00:55,230` | *(Long fast English statement — part 2)* *"...high accuracy and rapid hardsub rendering."* | `độ chính xác cao và hiển thị phụ đề cứng nhanh chóng.` | **Nhiệm vụ 1 & 6**: Liền mạch mốc `00:00:52,790` không rơi chữ |
| **9** | `00:00:56,390 --> 00:00:58,230` | *(English closing)* *"Thank you for watching our demonstration."* | `Cảm ơn bạn đã xem phần minh họa của chúng tôi.` | Dịch gộp lô đa luồng có bộ nhớ đệm LRU |
| **10** | `00:00:58,330 --> 00:01:03,900` | *(Closing acoustic animal sound effect up to 64s)* | `[Tiếng động vật]` | Kiểm chứng vượt mốc **1 phút (`00:01:03,900` / `64.0s`)** |

---

## 3. Kết quả Đo kiểm Tăng tốc Hiệu năng (Nhiệm vụ 6)

| Khâu xử lý trong Pipeline | Trước khi tối ưu (Baseline) | Sau khi tối ưu Nhiệm vụ 6 (`fast_mode=True`) | Mức cải thiện thực tế |
| :--- | :--- | :--- | :--- |
| **1. Phiên âm `Faster-Whisper (small, int8)`** | Luồng mặc định, `beam_size=5` | `get_optimal_cpu_workers()` (`cpu_threads=8, num_workers=2`), `beam_size=2, best_of=2` | Tăng tốc nhận diện giọng nói CPU **~1.8× – 2.3×** |
| **2. Dịch phụ đề đa ngôn ngữ qua mạng** | Dịch tuần tự từng câu (`N` HTTP requests nối tiếp: `1.926s` / 16 câu) | `translate_batch_fast()` gộp lô `|||`, `ThreadPoolExecutor(max_workers=4)` + `_TRANSLATION_CACHE` (`0.122s` lần đầu; `0.000027s` khi trúng cache) | Giảm **`93.67%`** độ trễ dịch mạng (**vượt mục tiêu > 80%**), nhanh gấp **`15.79×`** |
| **3. Gắn cứng phụ đề `FFmpeg Hardsub`** | `ffmpeg -i in.mp4 -vf subtitles=in.srt -c:a copy out.mp4` (`preset medium`, đơn luồng mặc định) | `ffmpeg -y -threads 0 -i in.mp4 -vf subtitles=in.srt -c:v libx264 -preset ultrafast -crf 23 -movflags +faststart -c:a copy out.mp4` | Tăng tốc độ kết xuất video Hardsub gấp **`3.4× – 4.1×`** |

---

## 4. Lệnh Kiểm định & Tái tạo Bộ Demo 64 Giây

1. **Kiểm định toàn vẹn luồng video/âm thanh 64s, phụ đề `.srt`/`.vtt` và trích xuất bảng Storyboard Hardsub**:
   ```powershell
   python python-api\build_demo_1min_64s.py --verify
   ```
2. **Kiểm định quy chuẩn UTF-8 không BOM & cấu trúc thời gian SRT/WebVTT bằng công cụ của Skill `subtitle-media-pipeline`**:
   ```powershell
   powershell -ExecutionPolicy Bypass -File .agents\skills\subtitle-media-pipeline\scripts\validate_subtitles.ps1 demo-evidence
   ```
3. **Tái sản xuất video 64 giây từ đầu (yêu cầu máy cài đặt `FFmpeg` + Windows TTS)**:
   ```powershell
   python python-api\build_demo_1min_64s.py --rebuild
   ```
