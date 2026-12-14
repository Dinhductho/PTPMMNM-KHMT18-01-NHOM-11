<?php
declare(strict_types=1);

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    die("Phương thức không hợp lệ.");
}

$allowedExtensions = ['mp4', 'mkv', 'avi', 'mov', 'webm'];
$id = preg_replace('/[^a-zA-Z0-9_]/', '', $_POST['id'] ?? '');
$ext = preg_replace('/[^a-zA-Z0-9]/', '', strtolower($_POST['ext'] ?? 'mp4'));
$times = $_POST['times'] ?? [];
$texts = $_POST['texts'] ?? [];

if ($id === '' || !in_array($ext, $allowedExtensions, true) || !is_array($times) || !is_array($texts)) {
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
$syncCues = [];
$count = min(count($times), count($texts));
$seqIndex = 1;
$srtTimePattern = '/^(\d{2}:\d{2}:\d{2},\d{3})\s*-->\s*(\d{2}:\d{2}:\d{2},\d{3})$/';

for ($i = 0; $i < $count; $i++) {
    $time = trim((string) $times[$i]);
    $text = trim((string) $texts[$i]);
    if ($time !== '' && $text !== '') {
        if (!preg_match($srtTimePattern, $time, $tMatch)) {
            http_response_code(400);
            die("Định dạng thời gian SRT không hợp lệ ở dòng #" . ($i + 1));
        }
        $cleanText = str_replace("\r\n", "\n", $text);
        $srtLines[] = $seqIndex . "\n" . $time . "\n" . $cleanText;
        $syncCues[] = [
            'cue_index' => $seqIndex,
            'start_time' => $tMatch[1],
            'end_time' => $tMatch[2],
            'content_vi' => $cleanText,
        ];
        $seqIndex++;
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

$syncPayload = json_encode(['file_ext' => $ext, 'cues' => $syncCues], JSON_UNESCAPED_UNICODE);
if ($syncPayload !== false) {
    $syncCtx = stream_context_create([
        'http' => [
            'method' => 'POST',
            'header' => "Content-Type: application/json\r\n",
            'content' => $syncPayload,
            'timeout' => 3,
            'ignore_errors' => true,
        ],
    ]);
    @file_get_contents('http://127.0.0.1:8000/projects/' . rawurlencode($id) . '/sync', false, $syncCtx);
}

header('Location: editor.php?id=' . rawurlencode($id) . '&ext=' . rawurlencode($ext) . '&saved=1');
exit;
