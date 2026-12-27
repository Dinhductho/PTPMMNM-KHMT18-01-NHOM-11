<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/subtitle_style.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    die('Phương thức không hợp lệ.');
}

$allowedExtensions = ['mp4', 'mkv', 'avi', 'mov', 'webm', 'm4a', 'mp3', 'wav', 'ogg', 'aac'];
$id = preg_replace('/[^a-zA-Z0-9_]/', '', $_POST['id'] ?? '');
$ext = preg_replace('/[^a-zA-Z0-9]/', '', strtolower($_POST['ext'] ?? 'mp4'));
$times = $_POST['times'] ?? [];
$texts = $_POST['texts'] ?? [];

if ($id === '' || !in_array($ext, $allowedExtensions, true) || !is_array($times) || !is_array($texts)) {
    http_response_code(400);
    die('Dữ liệu không hợp lệ.');
}

$uploadDir = __DIR__ . '/uploads/';
$srtPath = $uploadDir . "{$id}.srt";
if (!file_exists($srtPath) || !file_exists($uploadDir . "{$id}.vtt")) {
    http_response_code(404);
    die('Không tìm thấy dữ liệu phụ đề.');
}

$srtLines = [];
$dbCues = [];
$count = min(count($times), count($texts));
$seqIndex = 1;
$srtTimePattern = '/^(\d{2}:\d{2}:\d{2},\d{3})\s*-->\s*(\d{2}:\d{2}:\d{2},\d{3})$/';

for ($i = 0; $i < $count; $i++) {
    $time = trim((string) $times[$i]);
    $text = trim((string) $texts[$i]);
    if ($time !== '' && $text !== '') {
        if (!preg_match($srtTimePattern, $time, $m)) {
            http_response_code(400);
            die('Định dạng thời gian SRT không hợp lệ ở dòng #' . ($i + 1));
        }
        $cleanText = str_replace("\r\n", "\n", $text);
        $srtLines[] = $seqIndex . "\n" . $time . "\n" . $cleanText;
        $dbCues[] = [
            'cue_index' => $seqIndex,
            'start_time' => $m[1],
            'end_time' => $m[2],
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
$txtBlocks = [];
$blocks = preg_split('/\R\R+/', trim($newSrtContent)) ?: [];
foreach ($blocks as $block) {
    $lines = preg_split('/\R/', trim($block)) ?: [];
    if (count($lines) >= 3) {
        $rawRange = trim($lines[1]);
        $timeRange = preg_replace('/(\d{2}:\d{2}:\d{2}),(\d{3})/', '$1.$2', $rawRange) ?? $rawRange;
        $bodyText = implode("\n", array_slice($lines, 2));
        $cues[] = $timeRange . "\n" . $bodyText;
        $shortRange = preg_replace('/(\d{2}:\d{2}:\d{2}),\d{3}/', '$1', $rawRange) ?? $rawRange;
        $shortRange = str_replace('-->', '-', $shortRange);
        $txtBlocks[] = "[{$shortRange}]\n{$bodyText}";
    }
}

if (file_put_contents($srtPath, $newSrtContent) === false) {
    http_response_code(500);
    die('Không thể lưu file SRT.');
}

$newVttContent = "WEBVTT\n\n" . implode("\n\n", $cues) . "\n";
if (file_put_contents($uploadDir . "{$id}.vtt", $newVttContent) === false) {
    http_response_code(500);
    die('Không thể cập nhật file VTT.');
}
$newTxtContent = $txtBlocks ? (implode("\n\n", $txtBlocks) . "\n") : '';
@file_put_contents($uploadDir . "{$id}.txt", $newTxtContent);

// Lưu tùy chỉnh giao diện phụ đề (cỡ chữ, màu chữ, màu nền, độ trong nền) nếu được gửi kèm
$hasStyleInput = isset($_POST['style_font_size'])
    || isset($_POST['style_text_color'])
    || isset($_POST['style_bg_color'])
    || isset($_POST['style_bg_opacity']);
if ($hasStyleInput) {
    $currentStyle = subtitle_style_load($uploadDir, $id);
    $updatedStyle = subtitle_style_normalize([
        'font_size' => $_POST['style_font_size'] ?? $currentStyle['font_size'],
        'text_color' => $_POST['style_text_color'] ?? $currentStyle['text_color'],
        'bg_color' => $_POST['style_bg_color'] ?? $currentStyle['bg_color'],
        'bg_opacity' => $_POST['style_bg_opacity'] ?? $currentStyle['bg_opacity'],
    ], $currentStyle);
    subtitle_style_save($uploadDir, $id, $updatedStyle);
}

// Đồng bộ nhẹ thay đổi về SQLite (không làm chậm thao tác lưu)
$syncPayload = json_encode(['cues' => $dbCues, 'file_ext' => $ext], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
if ($syncPayload !== false) {
    $ctx = stream_context_create([
        'http' => [
            'method' => 'POST',
            'header' => "Content-Type: application/json\r\n",
            'content' => $syncPayload,
            'timeout' => 2,
            'ignore_errors' => true,
        ],
    ]);
    @file_get_contents('http://127.0.0.1:8000/projects/' . rawurlencode($id) . '/sync', false, $ctx);
}

header('Location: editor.php?id=' . rawurlencode($id) . '&ext=' . rawurlencode($ext) . '&saved=1');
exit;
