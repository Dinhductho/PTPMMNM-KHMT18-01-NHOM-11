<?php
declare(strict_types=1);

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !isset($_FILES['video'])) {
    http_response_code(400);
    die("Yêu cầu không hợp lệ.");
}

if ($_FILES['video']['error'] !== UPLOAD_ERR_OK) {
    http_response_code(400);
    die("Tải video lên thất bại. Mã lỗi: " . $_FILES['video']['error']);
}

$allowedExtensions = ['mp4', 'mkv', 'avi', 'mov', 'webm'];
$originalName = $_FILES['video']['name'];
$ext = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));

if (!in_array($ext, $allowedExtensions, true)) {
    http_response_code(400);
    die("Định dạng video không được hỗ trợ.");
}

$uploadDir = __DIR__ . '/uploads/';
if (!is_dir($uploadDir) && !mkdir($uploadDir, 0777, true) && !is_dir($uploadDir)) {
    die("Không thể tạo thư mục uploads.");
}

$baseName = 'vid_' . bin2hex(random_bytes(8));
$videoFileName = $baseName . '.' . $ext;
$videoFullPath = $uploadDir . $videoFileName;

if (!move_uploaded_file($_FILES['video']['tmp_name'], $videoFullPath)) {
    http_response_code(500);
    die("Không thể lưu video.");
}

$payload = json_encode([
    'video_path' => $videoFullPath,
    'original_filename' => $originalName,
    'file_size_bytes' => (int) (filesize($videoFullPath) ?: 0),
    'denoise' => isset($_POST['denoise']),
    'detect_events' => isset($_POST['detect_events']),
    'fast_mode' => isset($_POST['fast_mode']),
], JSON_UNESCAPED_SLASHES);
if ($payload === false) {
    unlink($videoFullPath);
    die("Không thể tạo dữ liệu gửi tới Python API.");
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
    unlink($videoFullPath);
    die("Lỗi xử lý AI: " . htmlspecialchars($result['message'] ?? 'Phản hồi không hợp lệ'));
}

$srtPath = $uploadDir . $baseName . '.srt';
$srtContent = file_get_contents($srtPath);
if ($srtContent === false) {
    die("Không thể đọc file SRT được tạo.");
}

$cues = [];
$blocks = preg_split('/\R\R+/', trim($srtContent)) ?: [];
foreach ($blocks as $block) {
    $lines = preg_split('/\R/', trim($block)) ?: [];
    if (count($lines) >= 3) {
        $timeRange = trim($lines[1]);
        $text = implode("\n", array_slice($lines, 2));
        $timeRange = preg_replace(
            '/(\d{2}:\d{2}:\d{2}),(\d{3})/',
            '$1.$2',
            $timeRange
        ) ?? $timeRange;
        $cues[] = $timeRange . "\n" . $text;
    }
}
$vttContent = "WEBVTT\n\n" . implode("\n\n", $cues) . "\n";
if (file_put_contents($uploadDir . $baseName . '.vtt', $vttContent) === false) {
    unlink($videoFullPath);
    die("Không thể lưu file phụ đề VTT.");
}

$langsParam = rawurlencode((string) ($result['detected_languages'] ?? $result['language'] ?? 'auto'));
$elapsedParam = rawurlencode((string) ($result['elapsed_sec'] ?? ''));
header('Location: editor.php?id=' . rawurlencode($baseName) . '&ext=' . rawurlencode($ext) . '&langs=' . $langsParam . '&elapsed=' . $elapsedParam);
exit;
