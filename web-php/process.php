<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(400);
    die('Yêu cầu không hợp lệ.');
}

$user = auth_current_user();
$allowedExtensions = ['mp4', 'mkv', 'avi', 'mov', 'webm', 'm4a', 'mp3', 'wav', 'ogg', 'aac'];
$uploadDir = __DIR__ . '/uploads/';
if (!is_dir($uploadDir) && !mkdir($uploadDir, 0777, true) && !is_dir($uploadDir)) {
    die('Không thể tạo thư mục uploads.');
}

if (!isset($_FILES['video']) || ($_FILES['video']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
    http_response_code(400);
    die('Vui lòng chọn tệp video hoặc âm thanh để xử lý.');
}

if ($_FILES['video']['error'] !== UPLOAD_ERR_OK) {
    http_response_code(400);
    die('Tải tệp lên thất bại. Mã lỗi: ' . (int) $_FILES['video']['error']);
}

$uploadedSize = (int) ($_FILES['video']['size'] ?? 0);
if ($uploadedSize > SUBTITLE_MAX_UPLOAD_BYTES) {
    http_response_code(400);
    die('Dung lượng tệp vượt quá giới hạn 200 MB.');
}

$originalName = (string) ($_FILES['video']['name'] ?? 'video.mp4');
$ext = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
if (!in_array($ext, $allowedExtensions, true)) {
    http_response_code(400);
    die('Định dạng tệp không được hỗ trợ. Hỗ trợ: MP4, MKV, AVI, MOV, WebM, M4A, MP3, WAV, OGG, AAC.');
}

$baseName = 'vid_' . bin2hex(random_bytes(8));
$videoFullPath = $uploadDir . $baseName . '.' . $ext;
if (!move_uploaded_file($_FILES['video']['tmp_name'], $videoFullPath)) {
    http_response_code(500);
    die('Không thể lưu tệp đã tải lên.');
}

// Toàn bộ tính năng AI (VAD lọc nhạc nền, gắn nhãn Âm nhạc/Động vật, đa ngôn ngữ, dịch gộp lô + tăng tốc)
// được áp dụng tự động mặc định ở backend python-api/main.py.
$payload = json_encode([
    'video_path' => $videoFullPath,
    'user_id' => is_array($user) ? (string) ($user['id'] ?? '') : null,
    'original_filename' => basename($originalName),
], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
if ($payload === false) {
    @unlink($videoFullPath);
    die('Không thể tạo dữ liệu gửi tới Python API.');
}

$context = stream_context_create([
    'http' => [
        'method' => 'POST',
        'header' => "Content-Type: application/json\r\n",
        'content' => $payload,
        'timeout' => 600,
        'ignore_errors' => true,
    ],
]);
$response = @file_get_contents('http://127.0.0.1:8000/generate', false, $context);
$statusLine = $http_response_header[0] ?? '';
$httpCode = 0;
if (preg_match('/\s(\d{3})\s/', $statusLine, $statusMatch)) {
    $httpCode = (int) $statusMatch[1];
}

$result = json_decode($response ?: '', true);
if ($httpCode !== 200 || !is_array($result) || ($result['status'] ?? '') !== 'success') {
    @unlink($videoFullPath);
    die('Lỗi xử lý AI: ' . htmlspecialchars((string) ($result['message'] ?? 'Không thể kết nối Python API (:8000).'), ENT_QUOTES, 'UTF-8'));
}

$srtPath = $uploadDir . $baseName . '.srt';
$srtContent = file_get_contents($srtPath);
if ($srtContent === false) {
    die('Không thể đọc file SRT được tạo.');
}

$cues = [];
$txtBlocks = [];
$blocks = preg_split('/\R\R+/', trim($srtContent)) ?: [];
foreach ($blocks as $block) {
    $lines = preg_split('/\R/', trim($block)) ?: [];
    if (count($lines) >= 3) {
        $timeRange = trim($lines[1]);
        $text = implode("\n", array_slice($lines, 2));
        $vttRange = preg_replace('/(\d{2}:\d{2}:\d{2}),(\d{3})/', '$1.$2', $timeRange) ?? $timeRange;
        $cues[] = $vttRange . "\n" . $text;
        $shortRange = preg_replace('/(\d{2}:\d{2}:\d{2}),\d{3}/', '$1', $timeRange) ?? $timeRange;
        $shortRange = str_replace('-->', '-', $shortRange);
        $txtBlocks[] = "[{$shortRange}]\n{$text}";
    }
}
$vttContent = "WEBVTT\n\n" . implode("\n\n", $cues) . "\n";
if (file_put_contents($uploadDir . $baseName . '.vtt', $vttContent) === false) {
    @unlink($videoFullPath);
    die('Không thể lưu file phụ đề VTT.');
}
$txtContent = $txtBlocks ? (implode("\n\n", $txtBlocks) . "\n") : '';
@file_put_contents($uploadDir . $baseName . '.txt', $txtContent);

if (is_array($user) && isset($user['id'])) {
    auth_increment_usage((string) $user['id']);
}

$langsParam = rawurlencode((string) ($result['detected_languages'] ?? $result['language'] ?? 'auto'));
$elapsedParam = rawurlencode((string) ($result['elapsed_sec'] ?? ''));
header('Location: editor.php?id=' . rawurlencode($baseName) . '&ext=' . rawurlencode($ext) . '&langs=' . $langsParam . '&elapsed=' . $elapsedParam);
exit;
