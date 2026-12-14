<?php
declare(strict_types=1);

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    die("Phương thức không hợp lệ.");
}

$id = preg_replace('/[^a-zA-Z0-9_]/', '', $_POST['id'] ?? '');
$ext = preg_replace('/[^a-zA-Z0-9]/', '', strtolower($_POST['ext'] ?? 'mp4'));
$times = $_POST['times'] ?? [];
$texts = $_POST['texts'] ?? [];

if ($id === '' || !is_array($times) || !is_array($texts)) {
    http_response_code(400);
    die("Dữ liệu không hợp lệ.");
}

$uploadDir = __DIR__ . '/uploads/';
$srtPath = $uploadDir . "{$id}.srt";
if (!file_exists($srtPath) || !file_exists($uploadDir . "{$id}.vtt")) {
    http_response_code(404);
    die("Không tìm thấy dữ liệu phụ đề.");
}
$srtLines = [];
$count = min(count($times), count($texts));

for ($i = 0; $i < $count; $i++) {
    $time = trim((string) $times[$i]);
    $text = trim((string) $texts[$i]);
    if ($time !== '' && $text !== '') {
        $srtLines[] = ($i + 1) . "\n" . $time . "\n" . str_replace("\r\n", "\n", $text);
    }
}

$newSrtContent = implode("\n\n", $srtLines);
if ($newSrtContent !== '') {
    $newSrtContent .= "\n";
}

$cues = [];
$blocks = preg_split('/\R\R+/', trim($newSrtContent)) ?: [];
foreach ($blocks as $block) {
    $lines = preg_split('/\R/', trim($block)) ?: [];
    if (count($lines) >= 3) {
        $timeRange = preg_replace(
            '/(\d{2}:\d{2}:\d{2}),(\d{3})/',
            '$1.$2',
            trim($lines[1])
        ) ?? trim($lines[1]);
        $cues[] = $timeRange . "\n" . implode("\n", array_slice($lines, 2));
    }
}

if (file_put_contents($srtPath, $newSrtContent) === false) {
    http_response_code(500);
    die("Không thể lưu file SRT.");
}

$newVttContent = "WEBVTT\n\n" . implode("\n\n", $cues) . "\n";
if (file_put_contents($uploadDir . "{$id}.vtt", $newVttContent) === false) {
    http_response_code(500);
    die("Không thể cập nhật file VTT.");
}

header('Location: editor.php?id=' . rawurlencode($id) . '&ext=' . rawurlencode($ext));
exit;
