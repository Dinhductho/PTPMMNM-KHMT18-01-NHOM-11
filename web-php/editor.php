<?php
declare(strict_types=1);

$allowedExtensions = ['mp4', 'mkv', 'avi', 'mov', 'webm'];
$id = preg_replace('/[^a-zA-Z0-9_]/', '', $_GET['id'] ?? '');
$ext = preg_replace('/[^a-zA-Z0-9]/', '', strtolower($_GET['ext'] ?? 'mp4'));
$srtFile = __DIR__ . "/uploads/{$id}.srt";
$videoFile = __DIR__ . "/uploads/{$id}.{$ext}";

if ($id === '' || !in_array($ext, $allowedExtensions, true) || !file_exists($srtFile) || !file_exists($videoFile)) {
    http_response_code(404);
    die("Không tìm thấy dữ liệu phụ đề.");
}

$rawSrt = trim(file_get_contents($srtFile));
$blocks = preg_split('/\R\R+/', $rawSrt) ?: [];
$subtitles = [];

foreach ($blocks as $block) {
    $lines = preg_split('/\R/', trim($block)) ?: [];
    if (count($lines) >= 3) {
        $index = trim($lines[0]);
        $timeRange = trim($lines[1]);
        $text = implode("\n", array_slice($lines, 2));

        if (preg_match('/(\d{2}):(\d{2}):(\d{2}),(\d{3})/', $timeRange, $match)) {
            $startSeconds = (float) ($match[1] * 3600 + $match[2] * 60 + $match[3])
                + ((int) $match[4] / 1000);
        } else {
            $startSeconds = 0.0;
        }

        $subtitles[] = [
            'index' => $index,
            'time' => $timeRange,
            'text' => $text,
            'start_sec' => $startSeconds,
        ];
    }
}
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Chỉnh Sửa Phụ Đề</title>
    <style>
        body {
            font-family: Arial, sans-serif;
            margin: 20px;
            display: flex;
            gap: 20px;
        }
        .video-panel {
            width: 50%;
            position: sticky;
            top: 20px;
            height: fit-content;
        }
        video {
            width: 100%;
            border-radius: 8px;
            background: #000;
        }
        .editor-panel {
            width: 50%;
            max-height: 85vh;
            overflow-y: auto;
            border: 1px solid #ddd;
            padding: 15px;
            border-radius: 8px;
        }
        .sub-item {
            margin-bottom: 12px;
            padding-bottom: 12px;
            border-bottom: 1px solid #eee;
        }
        .time-input {
            width: 220px;
            font-family: monospace;
            margin-bottom: 5px;
            padding: 4px;
        }
        .text-input {
            width: 100%;
            height: 45px;
            padding: 6px;
            box-sizing: border-box;
            font-size: 14px;
        }
        .actions {
            margin-top: 15px;
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
        }
        .btn {
            padding: 10px 15px;
            text-decoration: none;
            color: #fff;
            border: none;
            border-radius: 5px;
            cursor: pointer;
            font-size: 14px;
        }
        .btn-save { background: #28a745; }
        .btn-srt { background: #17a2b8; }
        .btn-export { background: #fd7e14; }
    </style>
</head>
<body>
    <div class="video-panel">
        <video id="player" controls>
            <source src="uploads/<?= htmlspecialchars($id . '.' . $ext, ENT_QUOTES) ?>">
            <track label="Tiếng Việt" kind="subtitles" srclang="vi"
                   src="uploads/<?= htmlspecialchars($id . '.vtt?t=' . time(), ENT_QUOTES) ?>" default>
        </video>
        <div class="actions">
            <button type="submit" form="subForm" class="btn btn-save">Lưu thay đổi</button>
            <a href="uploads/<?= htmlspecialchars($id . '.srt', ENT_QUOTES) ?>" download
               class="btn btn-srt">Tải file .SRT</a>
            <a href="export_video.php?id=<?= rawurlencode($id) ?>&ext=<?= rawurlencode($ext) ?>"
               class="btn btn-export"
               onclick="return confirm('Quá trình gắn chữ vào video có thể mất vài phút. Tiếp tục?')">
                Xuất Video Hardsub
            </a>
        </div>
    </div>

    <div class="editor-panel">
        <form id="subForm" action="save.php" method="POST">
            <input type="hidden" name="id" value="<?= htmlspecialchars($id, ENT_QUOTES) ?>">
            <input type="hidden" name="ext" value="<?= htmlspecialchars($ext, ENT_QUOTES) ?>">
            <?php foreach ($subtitles as $sub): ?>
                <div class="sub-item" onclick="seekVideo(<?= $sub['start_sec'] ?>)">
                    <strong>#<?= htmlspecialchars($sub['index'], ENT_QUOTES) ?></strong>
                    <input type="text" class="time-input" name="times[]"
                           value="<?= htmlspecialchars($sub['time'], ENT_QUOTES) ?>">
                    <textarea class="text-input"
                              name="texts[]"><?= htmlspecialchars($sub['text'], ENT_QUOTES) ?></textarea>
                </div>
            <?php endforeach; ?>
        </form>
    </div>

    <script>
        function seekVideo(seconds) {
            const player = document.getElementById('player');
            player.currentTime = seconds;
            player.play();
        }
    </script>
</body>
</html>
