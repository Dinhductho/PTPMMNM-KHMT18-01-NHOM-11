<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

function render_process_guard_page(int $httpCode, string $title, string $message, string $ctaHref, string $ctaLabel): void
{
    http_response_code($httpCode);
    $safeTitle = htmlspecialchars($title, ENT_QUOTES, 'UTF-8');
    $safeMsg = htmlspecialchars($message, ENT_QUOTES, 'UTF-8');
    $safeHref = htmlspecialchars($ctaHref, ENT_QUOTES, 'UTF-8');
    $safeCta = htmlspecialchars($ctaLabel, ENT_QUOTES, 'UTF-8');
    echo "<!DOCTYPE html><html lang='vi'><head><meta charset='UTF-8'><meta name='viewport' content='width=device-width,initial-scale=1'><title>{$safeTitle}</title><style>body{margin:0;min-height:100vh;display:grid;place-items:center;padding:24px;font-family:Inter,Segoe UI,sans-serif;background:#071429 url('assets/pepe-meditation-poster.jpg') center/cover no-repeat fixed;color:#fff}.glass{max-width:520px;width:100%;padding:28px;border-radius:24px;background:linear-gradient(135deg,rgba(255,255,255,.16),rgba(12,26,48,.58));backdrop-filter:blur(22px);border:1px solid rgba(255,255,255,.28);box-shadow:0 24px 60px rgba(0,0,0,.45)}h1{margin:0 0 10px;font-size:21px}p{margin:0 0 20px;color:#e2e8f0;line-height:1.55}.actions{display:flex;gap:10px;flex-wrap:wrap}a{display:inline-flex;align-items:center;justify-content:center;padding:10px 18px;border-radius:12px;font-weight:700;text-decoration:none}.btn-primary{background:#00C3FF;color:#002B36}.btn-ghost{background:rgba(255,255,255,.14);color:#fff;border:1px solid rgba(255,255,255,.3)}</style></head><body><div class='glass'><h1>{$safeTitle}</h1><p>{$safeMsg}</p><div class='actions'><a class='btn-primary' href='{$safeHref}'>{$safeCta}</a><a class='btn-ghost' href='index.php'>Về trang chủ</a></div></div></body></html>";
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(400);
    die("Yêu cầu không hợp lệ.");
}

$user = auth_current_user();
$allowedExtensions = ['mp4', 'mkv', 'avi', 'mov', 'webm', 'm4a', 'mp3', 'wav', 'ogg', 'aac'];
$uploadDir = __DIR__ . '/uploads/';
if (!is_dir($uploadDir) && !mkdir($uploadDir, 0777, true) && !is_dir($uploadDir)) {
    die("Không thể tạo thư mục uploads.");
}

$baseName = 'vid_' . bin2hex(random_bytes(8));
$videoUrl = trim((string) ($_POST['video_url'] ?? ''));
$hasUploadedFile = isset($_FILES['video']) && ($_FILES['video']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;
$uploadedSize = $hasUploadedFile ? (int) ($_FILES['video']['size'] ?? 0) : 0;

$gate = auth_can_process_request($user, $uploadedSize, !$hasUploadedFile && $videoUrl !== '');
if (!$gate['ok']) {
    $ctaHref = ($gate['error_type'] ?? '') === 'auth_required' ? 'index.php?auth=login' : 'index.php#pricing';
    $ctaLabel = ($gate['error_type'] ?? '') === 'auth_required' ? 'Đăng nhập / Đăng ký ngay' : 'Xem bảng giá Plus & Pro (VNĐ)';
    render_process_guard_page((int) $gate['code'], 'Giới hạn quyền sử dụng gói dịch vụ', (string) $gate['message'], $ctaHref, $ctaLabel);
}
$perms = $gate['permissions'];

$ext = '';
$videoFullPath = '';

if ($hasUploadedFile) {
    if ($_FILES['video']['error'] !== UPLOAD_ERR_OK) {
        http_response_code(400);
        die("Tải video lên thất bại. Mã lỗi: " . (int) $_FILES['video']['error']);
    }

    $originalName = $_FILES['video']['name'];
    $ext = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
    if (!in_array($ext, $allowedExtensions, true)) {
        http_response_code(400);
        die("Định dạng video không được hỗ trợ.");
    }

    $videoFullPath = $uploadDir . $baseName . '.' . $ext;
    if (!move_uploaded_file($_FILES['video']['tmp_name'], $videoFullPath)) {
        http_response_code(500);
        die("Không thể lưu video.");
    }
} elseif ($videoUrl !== '') {
    $dlPayload = json_encode([
        'video_url' => $videoUrl,
        'video_id' => $baseName,
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    if ($dlPayload === false) {
        http_response_code(400);
        die("Không thể tạo dữ liệu tải video từ liên kết.");
    }

    $dlContext = stream_context_create([
        'http' => [
            'method' => 'POST',
            'header' => "Content-Type: application/json\r\n",
            'content' => $dlPayload,
            'timeout' => 300,
            'ignore_errors' => true,
        ],
    ]);
    $dlResponse = @file_get_contents('http://127.0.0.1:8000/download-url', false, $dlContext);
    $dlResult = json_decode($dlResponse ?: '', true);

    if (!is_array($dlResult) || ($dlResult['status'] ?? '') !== 'success') {
        $errMsg = (string) ($dlResult['message'] ?? 'Không thể tải video từ liên kết.');
        if (stripos($errMsg, 'Không thể tải video') === false) {
            $errMsg = "Không thể tải video từ liên kết: " . $errMsg;
        }
        render_process_guard_page(400, 'Không thể tải video từ liên kết', $errMsg, 'index.php', 'Thử lại video khác');
    }

    $ext = strtolower(preg_replace('/[^a-zA-Z0-9]/', '', (string) ($dlResult['ext'] ?? 'mp4')));
    if (!in_array($ext, $allowedExtensions, true)) {
        http_response_code(400);
        die("Định dạng video tải về không được hỗ trợ.");
    }

    $videoFullPath = $uploadDir . $baseName . '.' . $ext;
    if (!file_exists($videoFullPath)) {
        http_response_code(500);
        die("Không tìm thấy tệp video sau khi tải từ liên kết.");
    }
    $downloadedSize = (int) filesize($videoFullPath);
    if ($downloadedSize > (int) $perms['max_file_bytes']) {
        @unlink($videoFullPath);
        render_process_guard_page(
            403,
            'Vượt giới hạn dung lượng của gói ' . strtoupper((string) $perms['tier']),
            sprintf('Video tải từ liên kết có dung lượng vượt mức tối đa %d MB của hạng %s.', (int) $perms['max_file_mb'], strtoupper((string) $perms['tier'])),
            'index.php#pricing',
            'Nâng cấp lên Pro (200 MB)'
        );
    }
} else {
    http_response_code(400);
    die("Vui lòng chọn tệp video hoặc nhập liên kết YouTube/TikTok.");
}

// Hạng Free chỉ sử dụng nhận diện & dịch cơ bản; chỉ Plus & Pro mới được bật bộ tăng tốc & AI nâng cao.
$allowAdvancedAi = (bool) ($perms['allow_advanced_ai'] ?? false);
$rawSourceLang = strtolower(trim((string) ($_POST['source_lang'] ?? 'auto')));
$allowedSourceLangs = ['auto', 'mixed', 'en', 'vi', 'ja', 'ko', 'zh-cn', 'fr', 'de', 'es', 'ru', 'th', 'pt', 'it', 'id', 'ar', 'hi'];
$sourceLang = in_array($rawSourceLang, $allowedSourceLangs, true) ? $rawSourceLang : 'auto';
$rawSplitMode = strtolower(trim((string) ($_POST['split_mode'] ?? 'auto')));
$splitMode = in_array($rawSplitMode, ['auto', 'silence', 'fixed', 'vocal'], true) ? $rawSplitMode : 'auto';

$payload = json_encode([
    'video_path' => $videoFullPath,
    'denoise' => $allowAdvancedAi && isset($_POST['denoise']),
    'detect_events' => $allowAdvancedAi && isset($_POST['detect_events']),
    'fast_mode' => $allowAdvancedAi && isset($_POST['fast_mode']),
    'source_lang' => $sourceLang,
    'split_mode' => $splitMode,
], JSON_UNESCAPED_SLASHES);
if ($payload === false) {
    @unlink($videoFullPath);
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
    @unlink($videoFullPath);
    die("Lỗi xử lý AI: " . htmlspecialchars((string) ($result['message'] ?? 'Phản hồi không hợp lệ'), ENT_QUOTES, 'UTF-8'));
}

$srtPath = $uploadDir . $baseName . '.srt';
$srtContent = file_get_contents($srtPath);
if ($srtContent === false) {
    die("Không thể đọc file SRT được tạo.");
}

$cues = [];
$txtBlocks = [];
$blocks = preg_split('/\R\R+/', trim($srtContent)) ?: [];
foreach ($blocks as $block) {
    $lines = preg_split('/\R/', trim($block)) ?: [];
    if (count($lines) >= 3) {
        $timeRange = trim($lines[1]);
        $text = implode("\n", array_slice($lines, 2));
        $vttRange = preg_replace(
            '/(\d{2}:\d{2}:\d{2}),(\d{3})/',
            '$1.$2',
            $timeRange
        ) ?? $timeRange;
        $cues[] = $vttRange . "\n" . $text;
        $shortRange = preg_replace('/(\d{2}:\d{2}:\d{2}),\d{3}/', '$1', $timeRange) ?? $timeRange;
        $shortRange = str_replace('-->', '-', $shortRange);
        $txtBlocks[] = "[{$shortRange}]\n{$text}";
    }
}
$vttContent = "WEBVTT\n\n" . implode("\n\n", $cues) . "\n";
if (file_put_contents($uploadDir . $baseName . '.vtt', $vttContent) === false) {
    @unlink($videoFullPath);
    die("Không thể lưu file phụ đề VTT.");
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
