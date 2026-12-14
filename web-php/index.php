<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Subtitle Studio AI — Tạo &amp; Biên Tập Phụ Đề Tiếng Việt Đa Ngôn Ngữ</title>
    <style>
        :root {
            --bg: #0f172a;
            --card: #1e293b;
            --card-border: #334155;
            --primary: #3b82f6;
            --primary-hover: #2563eb;
            --accent: #10b981;
            --text: #f8fafc;
            --muted: #94a3b8;
        }
        * { box-sizing: border-box; }
        body {
            font-family: 'Segoe UI', system-ui, -apple-system, sans-serif;
            background: radial-gradient(circle at top, #1e293b 0%, #0f172a 70%);
            color: var(--text);
            min-height: 100vh;
            margin: 0;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 24px;
        }
        .studio-card {
            width: 100%;
            max-width: 680px;
            background: rgba(30, 41, 59, 0.92);
            border: 1px solid var(--card-border);
            border-radius: 18px;
            padding: 36px;
            box-shadow: 0 20px 50px rgba(0, 0, 0, 0.45);
        }
        .badge-top {
            display: inline-block;
            background: rgba(59, 130, 246, 0.16);
            color: #93c5fd;
            border: 1px solid rgba(59, 130, 246, 0.35);
            padding: 5px 14px;
            border-radius: 999px;
            font-size: 13px;
            font-weight: 600;
            margin-bottom: 14px;
        }
        h1 {
            margin: 0 0 8px;
            font-size: 26px;
            letter-spacing: -0.3px;
        }
        .subtitle {
            color: var(--muted);
            font-size: 14.5px;
            margin: 0 0 26px;
            line-height: 1.5;
        }
        .dropzone {
            border: 2px dashed #475569;
            background: rgba(15, 23, 42, 0.55);
            border-radius: 14px;
            padding: 32px 20px;
            text-align: center;
            transition: all 0.2s ease;
            cursor: pointer;
            position: relative;
        }
        .dropzone:hover, .dropzone.dragover {
            border-color: var(--primary);
            background: rgba(59, 130, 246, 0.08);
        }
        .dropzone input[type="file"] {
            position: absolute;
            inset: 0;
            opacity: 0;
            cursor: pointer;
            width: 100%;
            height: 100%;
        }
        .drop-icon {
            font-size: 36px;
            margin-bottom: 8px;
        }
        .drop-title {
            font-weight: 600;
            font-size: 16px;
            margin-bottom: 4px;
        }
        .drop-hint {
            color: var(--muted);
            font-size: 13px;
        }
        .file-chip {
            display: none;
            margin-top: 14px;
            background: rgba(16, 185, 129, 0.15);
            border: 1px solid rgba(16, 185, 129, 0.4);
            color: #6ee7b7;
            padding: 7px 14px;
            border-radius: 8px;
            font-size: 13.5px;
            font-weight: 500;
        }
        .options-grid {
            display: grid;
            grid-template-columns: 1fr;
            gap: 10px;
            margin-top: 20px;
            text-align: left;
        }
        .opt-item {
            display: flex;
            align-items: flex-start;
            gap: 10px;
            background: rgba(15, 23, 42, 0.5);
            border: 1px solid var(--card-border);
            padding: 11px 14px;
            border-radius: 10px;
            font-size: 13.5px;
            cursor: pointer;
        }
        .opt-item input {
            margin-top: 3px;
            accent-color: var(--primary);
            transform: scale(1.15);
        }
        .opt-desc {
            color: var(--muted);
            font-size: 12.5px;
            display: block;
            margin-top: 2px;
        }
        .submit-btn {
            width: 100%;
            background: linear-gradient(135deg, var(--primary), #2563eb);
            color: #fff;
            border: none;
            padding: 14px 20px;
            font-size: 16px;
            font-weight: 600;
            cursor: pointer;
            border-radius: 10px;
            margin-top: 22px;
            transition: transform 0.15s ease, background 0.2s ease;
        }
        .submit-btn:hover { background: var(--primary-hover); transform: translateY(-1px); }
        .submit-btn:disabled { opacity: 0.65; cursor: wait; transform: none; }
        #loading {
            display: none;
            margin-top: 20px;
            background: rgba(59, 130, 246, 0.12);
            border: 1px solid rgba(59, 130, 246, 0.35);
            padding: 14px 16px;
            border-radius: 10px;
            text-align: left;
        }
        .spinner-row {
            display: flex;
            align-items: center;
            gap: 10px;
            font-weight: 600;
            color: #93c5fd;
            font-size: 14px;
        }
        .progress-bar {
            height: 6px;
            background: #0f172a;
            border-radius: 999px;
            overflow: hidden;
            margin-top: 10px;
        }
        .progress-fill {
            height: 100%;
            width: 45%;
            background: linear-gradient(90deg, #3b82f6, #10b981);
            animation: pulseSlide 1.6s infinite ease-in-out;
        }
        @keyframes pulseSlide {
            0% { transform: translateX(-80%); width: 45%; }
            50% { width: 70%; }
            100% { transform: translateX(220%); width: 45%; }
        }
    </style>
</head>
<body>
    <div class="studio-card">
        <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;margin-bottom:14px;">
            <span class="badge-top" style="margin-bottom:0;">Subtitle Studio AI • Nhóm 11</span>
            <a href="history.php" style="color:#93c5fd;text-decoration:none;font-size:13.5px;font-weight:600;background:rgba(59,130,246,0.15);border:1px solid rgba(59,130,246,0.35);padding:6px 14px;border-radius:999px;">🗄️ Kho Dự Án &amp; Cơ Sở Dữ Liệu</a>
        </div>
        <h1>Tạo Phụ Đề Tiếng Việt Đa Ngôn Ngữ Tự Động</h1>
        <p class="subtitle">
            Hỗ trợ lọc tạp âm đa ngôn ngữ pha trộn (Anh • Việt • Pháp...), nhận diện giọng đọc nhanh/níu từ
            và gắn nhãn <strong>♪ [Âm nhạc] ♪</strong> / <strong>[Tiếng động vật]</strong> tự động.
        </p>

        <form id="uploadForm" action="process.php" method="POST" enctype="multipart/form-data">
            <div class="dropzone" id="dropzone">
                <input type="file" id="videoInput" name="video"
                       accept="video/mp4,video/x-matroska,video/x-msvideo,video/quicktime,video/webm" required>
                <div class="drop-icon">🎬</div>
                <div class="drop-title">Kéo thả video vào đây hoặc nhấn để chọn tệp</div>
                <div class="drop-hint">Hỗ trợ MP4, MKV, AVI, MOV, WebM (Tối đa 200MB)</div>
                <div class="file-chip" id="fileChip"></div>
            </div>

            <div class="options-grid">
                <label class="opt-item">
                    <input type="checkbox" name="denoise" value="1" checked>
                    <span>
                        <strong>Xử lý tạp âm &amp; Đa ngôn ngữ pha trộn (Code-Switching)</strong>
                        <span class="opt-desc">Lọc nhiễu nền FFmpeg FFT và nhận diện riêng từng câu Anh / Việt / Pháp trong cùng 1 video.</span>
                    </span>
                </label>
                <label class="opt-item">
                    <input type="checkbox" name="detect_events" value="1" checked>
                    <span>
                        <strong>Nhận diện Âm nhạc &amp; Tiếng động vật</strong>
                        <span class="opt-desc">Tự động xuất nhãn văn bản ♪ [Âm nhạc] ♪ và [Tiếng động vật] cho đoạn phi lời thoại.</span>
                    </span>
                </label>
                <label class="opt-item">
                    <input type="checkbox" name="fast_mode" value="1" checked>
                    <span>
                        <strong>Tăng tốc xử lý đa luồng (Fast Batch Pipeline)</strong>
                        <span class="opt-desc">Tối ưu luồng CPU Whisper và dịch gộp lô tốc độ cao cho video dài trên 1 phút.</span>
                    </span>
                </label>
            </div>

            <button type="submit" class="submit-btn" id="submitBtn">Tải lên &amp; Tạo phụ đề thông minh</button>
        </form>

        <div id="loading">
            <div class="spinner-row">
                <span>⚡ Đang lọc tạp âm, phân tích giọng nói đa ngôn ngữ và dịch phụ đề...</span>
            </div>
            <div class="progress-bar"><div class="progress-fill"></div></div>
        </div>
    </div>

    <script>
        const videoInput = document.getElementById('videoInput');
        const fileChip = document.getElementById('fileChip');
        const dropzone = document.getElementById('dropzone');
        const uploadForm = document.getElementById('uploadForm');
        const submitBtn = document.getElementById('submitBtn');

        videoInput.addEventListener('change', () => {
            if (videoInput.files && videoInput.files[0]) {
                const f = videoInput.files[0];
                const mb = (f.size / (1024 * 1024)).toFixed(2);
                fileChip.textContent = `Đã chọn: ${f.name} (${mb} MB)`;
                fileChip.style.display = 'inline-block';
            }
        });

        ['dragenter', 'dragover'].forEach(evt => {
            dropzone.addEventListener(evt, e => { e.preventDefault(); dropzone.classList.add('dragover'); });
        });
        ['dragleave', 'drop'].forEach(evt => {
            dropzone.addEventListener(evt, () => dropzone.classList.remove('dragover'));
        });

        uploadForm.addEventListener('submit', () => {
            document.getElementById('loading').style.display = 'block';
            submitBtn.disabled = true;
            submitBtn.textContent = 'Đang xử lý AI...';
        });
    </script>
</body>
</html>
