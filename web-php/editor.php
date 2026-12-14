<?php
declare(strict_types=1);

$allowedExtensions = ['mp4', 'mkv', 'avi', 'mov', 'webm'];
$id = preg_replace('/[^a-zA-Z0-9_]/', '', $_GET['id'] ?? '');
$ext = preg_replace('/[^a-zA-Z0-9]/', '', strtolower($_GET['ext'] ?? 'mp4'));
$langs = preg_replace('/[^a-zA-Z0-9_, -]/', '', $_GET['langs'] ?? '');
$elapsed = preg_replace('/[^0-9.]/', '', $_GET['elapsed'] ?? '');
$saved = isset($_GET['saved']) && $_GET['saved'] === '1';

$srtFile = __DIR__ . "/uploads/{$id}.srt";
$videoFile = __DIR__ . "/uploads/{$id}.{$ext}";

if ($id === '' || !in_array($ext, $allowedExtensions, true) || !file_exists($srtFile) || !file_exists($videoFile)) {
    http_response_code(404);
    die("Không tìm thấy dữ liệu phụ đề.");
}

$rawSrt = trim((string) file_get_contents($srtFile));
$blocks = $rawSrt !== '' ? (preg_split('/\R\R+/', $rawSrt) ?: []) : [];
$subtitles = [];

foreach ($blocks as $block) {
    $lines = preg_split('/\R/', trim($block)) ?: [];
    if (count($lines) >= 3) {
        $index = trim($lines[0]);
        $timeRange = trim($lines[1]);
        $text = implode("\n", array_slice($lines, 2));

        $startSeconds = 0.0;
        $endSeconds = 0.0;
        if (preg_match('/(\d{2}):(\d{2}):(\d{2}),(\d{3})\s*-->\s*(\d{2}):(\d{2}):(\d{2}),(\d{3})/', $timeRange, $match)) {
            $startSeconds = (float) ($match[1] * 3600 + $match[2] * 60 + $match[3]) + ((int) $match[4] / 1000);
            $endSeconds = (float) ($match[5] * 3600 + $match[6] * 60 + $match[7]) + ((int) $match[8] / 1000);
        }

        $tagType = 'speech';
        if (strpos($text, '♪') !== false || stripos($text, '[Âm nhạc') !== false) {
            $tagType = 'music';
        } elseif (stripos($text, '[Tiếng động vật') !== false) {
            $tagType = 'animal';
        }

        $subtitles[] = [
            'index' => $index,
            'time' => $timeRange,
            'text' => $text,
            'start_sec' => $startSeconds,
            'end_sec' => $endSeconds,
            'tag_type' => $tagType,
        ];
    }
}
$totalCues = count($subtitles);
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Subtitle Studio Editor — Chỉnh Sửa Phụ Đề Tiếng Việt</title>
    <style>
        :root {
            --bg: #0f172a;
            --panel: #1e293b;
            --panel-border: #334155;
            --item-bg: #0f172a;
            --primary: #3b82f6;
            --success: #10b981;
            --info: #06b6d4;
            --warn: #f59e0b;
            --text: #f8fafc;
            --muted: #94a3b8;
        }
        * { box-sizing: border-box; }
        body {
            font-family: 'Segoe UI', system-ui, -apple-system, sans-serif;
            background: var(--bg);
            color: var(--text);
            margin: 0;
            padding: 18px 24px;
        }
        .topbar {
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 12px;
            background: var(--panel);
            border: 1px solid var(--panel-border);
            border-radius: 14px;
            padding: 14px 20px;
            margin-bottom: 18px;
        }
        .brand {
            display: flex;
            align-items: center;
            gap: 12px;
        }
        .brand a {
            color: #93c5fd;
            text-decoration: none;
            font-size: 13.5px;
            background: rgba(59, 130, 246, 0.15);
            padding: 6px 12px;
            border-radius: 8px;
        }
        .brand h1 {
            margin: 0;
            font-size: 19px;
        }
        .stats {
            display: flex;
            gap: 8px;
            flex-wrap: wrap;
        }
        .pill {
            background: rgba(15, 23, 42, 0.8);
            border: 1px solid var(--panel-border);
            padding: 5px 12px;
            border-radius: 999px;
            font-size: 12.5px;
            color: #cbd5e1;
        }
        .toast {
            background: rgba(16, 185, 129, 0.18);
            border: 1px solid rgba(16, 185, 129, 0.45);
            color: #6ee7b7;
            padding: 10px 16px;
            border-radius: 10px;
            margin-bottom: 16px;
            font-size: 14px;
            font-weight: 500;
        }
        .workspace {
            display: grid;
            grid-template-columns: 1fr 1.05fr;
            gap: 20px;
            align-items: start;
        }
        @media (max-width: 960px) {
            .workspace { grid-template-columns: 1fr; }
        }
        .video-panel {
            background: var(--panel);
            border: 1px solid var(--panel-border);
            border-radius: 14px;
            padding: 16px;
            position: sticky;
            top: 16px;
        }
        video {
            width: 100%;
            border-radius: 10px;
            background: #000;
            max-height: 55vh;
        }
        .actions {
            margin-top: 14px;
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
        }
        .btn {
            padding: 10px 16px;
            text-decoration: none;
            color: #fff;
            border: none;
            border-radius: 8px;
            cursor: pointer;
            font-size: 13.5px;
            font-weight: 600;
            display: inline-flex;
            align-items: center;
            gap: 6px;
        }
        .btn-save { background: var(--success); }
        .btn-add { background: var(--primary); }
        .btn-srt { background: var(--info); }
        .btn-export { background: var(--warn); color: #0f172a; }
        .editor-panel {
            background: var(--panel);
            border: 1px solid var(--panel-border);
            border-radius: 14px;
            padding: 16px;
            max-height: 82vh;
            display: flex;
            flex-direction: column;
        }
        .toolbar {
            display: flex;
            gap: 10px;
            margin-bottom: 12px;
        }
        .search-box {
            flex: 1;
            background: var(--item-bg);
            border: 1px solid var(--panel-border);
            color: var(--text);
            padding: 9px 12px;
            border-radius: 8px;
            font-size: 13.5px;
        }
        .cue-list {
            overflow-y: auto;
            padding-right: 4px;
            flex: 1;
        }
        .sub-item {
            background: var(--item-bg);
            border: 1px solid var(--panel-border);
            border-radius: 10px;
            padding: 12px;
            margin-bottom: 10px;
            transition: border-color 0.15s ease, box-shadow 0.15s ease;
        }
        .sub-item.active-cue {
            border-color: var(--primary);
            box-shadow: 0 0 0 2px rgba(59, 130, 246, 0.25);
        }
        .sub-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 8px;
            margin-bottom: 8px;
            flex-wrap: wrap;
        }
        .cue-num {
            font-weight: 700;
            color: #93c5fd;
            font-size: 13.5px;
            cursor: pointer;
        }
        .tag-badge {
            font-size: 11.5px;
            padding: 2px 9px;
            border-radius: 999px;
            font-weight: 600;
        }
        .tag-music { background: rgba(168, 85, 247, 0.2); color: #d8b4fe; border: 1px solid rgba(168, 85, 247, 0.4); }
        .tag-animal { background: rgba(245, 158, 11, 0.2); color: #fcd34d; border: 1px solid rgba(245, 158, 11, 0.4); }
        .time-input {
            width: 245px;
            font-family: Consolas, monospace;
            background: #1e293b;
            border: 1px solid #475569;
            color: #e2e8f0;
            border-radius: 6px;
            padding: 5px 8px;
            font-size: 13px;
        }
        .btn-del {
            background: transparent;
            border: 1px solid #475569;
            color: #fca5a5;
            border-radius: 6px;
            padding: 3px 8px;
            font-size: 12px;
            cursor: pointer;
        }
        .text-input {
            width: 100%;
            min-height: 52px;
            background: #1e293b;
            border: 1px solid #475569;
            color: #f8fafc;
            border-radius: 7px;
            padding: 8px 10px;
            font-size: 14px;
            resize: vertical;
            font-family: inherit;
        }
    </style>
</head>
<body>
    <div class="topbar">
        <div class="brand">
            <a href="index.php">← Tải video mới</a>
            <a href="history.php">🗄️ Lịch sử Database</a>
            <h1>Subtitle Studio Editor</h1>
        </div>
        <div class="stats">
            <span class="pill">Tổng số dòng: <strong id="cueCountBadge"><?= (int) $totalCues ?></strong></span>
            <?php if ($langs !== ''): ?>
                <span class="pill">Ngôn ngữ phát hiện: <strong><?= htmlspecialchars($langs, ENT_QUOTES, 'UTF-8') ?></strong></span>
            <?php endif; ?>
            <?php if ($elapsed !== ''): ?>
                <span class="pill">Thời gian xử lý AI: <strong><?= htmlspecialchars($elapsed, ENT_QUOTES, 'UTF-8') ?>s</strong></span>
            <?php endif; ?>
        </div>
    </div>

    <?php if ($saved): ?>
        <div class="toast">✓ Đã lưu và đồng bộ cặp tệp phụ đề .SRT &amp; .VTT thành công!</div>
    <?php endif; ?>

    <div class="workspace">
        <div class="video-panel">
            <video id="player" controls>
                <source src="uploads/<?= htmlspecialchars($id . '.' . $ext, ENT_QUOTES, 'UTF-8') ?>">
                <track label="Tiếng Việt" kind="subtitles" srclang="vi"
                       src="uploads/<?= htmlspecialchars($id . '.vtt?t=' . time(), ENT_QUOTES, 'UTF-8') ?>" default>
            </video>
            <div class="actions">
                <button type="submit" form="subForm" class="btn btn-save">💾 Lưu thay đổi</button>
                <button type="button" class="btn btn-add" onclick="addSubtitleCue()">+ Thêm dòng</button>
                <a href="uploads/<?= htmlspecialchars($id . '.srt', ENT_QUOTES, 'UTF-8') ?>" download
                   class="btn btn-srt">⬇ Tải file .SRT</a>
                <a href="export_video.php?id=<?= rawurlencode($id) ?>&amp;ext=<?= rawurlencode($ext) ?>"
                   class="btn btn-export"
                   onclick="return confirm('Bắt đầu kết xuất gắn cứng phụ đề tiếng Việt (Hardsub) tốc độ cao?')">
                    🎬 Xuất Video Hardsub
                </a>
            </div>
        </div>

        <div class="editor-panel">
            <div class="toolbar">
                <input type="search" id="searchInput" class="search-box"
                       placeholder="🔍 Tìm nhanh nội dung phụ đề, [Âm nhạc] hoặc [Tiếng động vật]..."
                       oninput="filterCues(this.value)">
            </div>
            <form id="subForm" action="save.php" method="POST" class="cue-list" id="cueList">
                <input type="hidden" name="id" value="<?= htmlspecialchars($id, ENT_QUOTES, 'UTF-8') ?>">
                <input type="hidden" name="ext" value="<?= htmlspecialchars($ext, ENT_QUOTES, 'UTF-8') ?>">
                <?php foreach ($subtitles as $sub): ?>
                    <div class="sub-item"
                         data-start="<?= (float) $sub['start_sec'] ?>"
                         data-end="<?= (float) $sub['end_sec'] ?>"
                         onclick="seekVideo(<?= (float) $sub['start_sec'] ?>)">
                        <div class="sub-header">
                            <div>
                                <span class="cue-num">#<?= htmlspecialchars((string) $sub['index'], ENT_QUOTES, 'UTF-8') ?></span>
                                <?php if ($sub['tag_type'] === 'music'): ?>
                                    <span class="tag-badge tag-music">♪ Âm nhạc</span>
                                <?php elseif ($sub['tag_type'] === 'animal'): ?>
                                    <span class="tag-badge tag-animal">🐾 Tiếng động vật</span>
                                <?php endif; ?>
                            </div>
                            <div>
                                <input type="text" class="time-input" name="times[]"
                                       onclick="event.stopPropagation()"
                                       value="<?= htmlspecialchars($sub['time'], ENT_QUOTES, 'UTF-8') ?>">
                                <button type="button" class="btn-del"
                                        onclick="event.stopPropagation(); removeCue(this)"
                                        title="Xóa dòng này">✕</button>
                            </div>
                        </div>
                        <textarea class="text-input" name="texts[]"
                                  onclick="event.stopPropagation()"><?= htmlspecialchars($sub['text'], ENT_QUOTES, 'UTF-8') ?></textarea>
                    </div>
                <?php endforeach; ?>
            </form>
        </div>
    </div>

    <script>
        const player = document.getElementById('player');

        function seekVideo(seconds) {
            player.currentTime = seconds;
            player.play();
        }

        player.addEventListener('timeupdate', () => {
            const now = player.currentTime;
            document.querySelectorAll('.sub-item').forEach(item => {
                const s = parseFloat(item.dataset.start || '0');
                const e = parseFloat(item.dataset.end || '0');
                item.classList.toggle('active-cue', now >= s && now <= e);
            });
        });

        function filterCues(query) {
            const q = query.trim().toLowerCase();
            document.querySelectorAll('.sub-item').forEach(item => {
                const txt = item.querySelector('.text-input').value.toLowerCase();
                const tm = item.querySelector('.time-input').value.toLowerCase();
                item.style.display = (!q || txt.includes(q) || tm.includes(q)) ? '' : 'none';
            });
        }

        function removeCue(btn) {
            const card = btn.closest('.sub-item');
            if (card) {
                card.remove();
                document.getElementById('cueCountBadge').textContent = document.querySelectorAll('.sub-item').length;
            }
        }

        function addSubtitleCue() {
            const form = document.getElementById('subForm');
            const idx = document.querySelectorAll('.sub-item').length + 1;
            const wrapper = document.createElement('div');
            wrapper.className = 'sub-item';
            wrapper.dataset.start = '0';
            wrapper.dataset.end = '2';
            wrapper.innerHTML = `
                <div class="sub-header">
                    <div><span class="cue-num">#${idx}</span></div>
                    <div>
                        <input type="text" class="time-input" name="times[]" value="00:00:00,000 --> 00:00:02,000">
                        <button type="button" class="btn-del" onclick="removeCue(this)">✕</button>
                    </div>
                </div>
                <textarea class="text-input" name="texts[]" placeholder="Nhập nội dung phụ đề..."></textarea>
            `;
            form.appendChild(wrapper);
            wrapper.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
            document.getElementById('cueCountBadge').textContent = idx;
        }
    </script>
</body>
</html>
