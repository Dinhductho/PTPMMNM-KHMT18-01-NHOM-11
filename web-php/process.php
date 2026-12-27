<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

function respond_json(int $statusCode, array $data): void
{
    http_response_code($statusCode);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

function call_python_api(string $url, string $method, ?string $payload = null, int $timeout = 10): array
{
    $options = [
        'method' => $method,
        'timeout' => $timeout,
        'ignore_errors' => true,
    ];
    if ($payload !== null) {
        $options['header'] = "Content-Type: application/json\r\n";
        $options['content'] = $payload;
    }
    $context = stream_context_create(['http' => $options]);
    $response = @file_get_contents($url, false, $context);
    $statusLine = $http_response_header[0] ?? '';
    $httpCode = 0;
    if (preg_match('/\s(\d{3})\s/', $statusLine, $statusMatch)) {
        $httpCode = (int) $statusMatch[1];
    }
    return [$httpCode, $response];
}

function create_subtitle_sidecars(string $uploadDir, string $baseName): ?string
{
    if (!is_file($uploadDir . $baseName . '.srt')) {
        return 'Không tìm thấy file SRT được tạo.';
    }
    $srtContent = file_get_contents($uploadDir . $baseName . '.srt');
    if ($srtContent === false) {
        return 'Không thể đọc file SRT được tạo.';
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
        return 'Không thể lưu file phụ đề VTT.';
    }
    $txtContent = $txtBlocks ? (implode("\n\n", $txtBlocks) . "\n") : '';
    if (file_put_contents($uploadDir . $baseName . '.txt', $txtContent) === false) {
        return 'Không thể lưu file văn bản TXT.';
    }
    return null;
}

$uploadDir = __DIR__ . '/uploads/';

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $jobId = (string) ($_GET['job_id'] ?? '');
    if (!preg_match('/^[a-f0-9]{32}$/', $jobId)) {
        respond_json(400, ['status' => 'error', 'message' => 'Mã tiến trình không hợp lệ.']);
    }
    $sessionJobs = $_SESSION['subtitle_generation_jobs'] ?? [];
    $job = is_array($sessionJobs) ? ($sessionJobs[$jobId] ?? null) : null;
    if (!is_array($job)) {
        respond_json(404, ['status' => 'error', 'message' => 'Không tìm thấy tiến trình của phiên này.']);
    }

    [$httpCode, $response] = call_python_api(
        'http://127.0.0.1:8000/generate/jobs/' . rawurlencode($jobId),
        'GET',
        null,
        5
    );
    $state = json_decode($response ?: '', true);
    if ($httpCode !== 200 || !is_array($state)) {
        $message = is_array($state)
            ? (string) ($state['detail'] ?? 'Không thể đọc tiến trình xử lý.')
            : 'Không thể kết nối Python API (:8000).';
        respond_json($httpCode >= 400 ? $httpCode : 503, ['status' => 'error', 'message' => $message]);
    }

    if (($state['status'] ?? '') === 'error') {
        $baseName = (string) ($job['base_name'] ?? '');
        $ext = (string) ($job['ext'] ?? '');
        if (preg_match('/^vid_[a-f0-9]{16}$/', $baseName) && in_array($ext, ['mp4', 'mkv', 'avi', 'mov', 'webm', 'm4a', 'mp3', 'wav', 'ogg', 'aac'], true)) {
            @unlink($uploadDir . $baseName . '.' . $ext);
        }
        unset($_SESSION['subtitle_generation_jobs'][$jobId]);
        respond_json(200, [
            'status' => 'error',
            'progress' => (int) ($state['progress'] ?? 0),
            'stage' => (string) ($state['stage'] ?? 'Xử lý thất bại'),
            'message' => (string) ($state['message'] ?? 'Không thể xử lý video.'),
        ]);
    }

    if (($state['status'] ?? '') === 'success' && empty($job['finalized'])) {
        $baseName = (string) ($job['base_name'] ?? '');
        $sidecarError = create_subtitle_sidecars($uploadDir, $baseName);
        if ($sidecarError !== null) {
            respond_json(500, ['status' => 'error', 'message' => $sidecarError]);
        }

        $userId = (string) ($job['user_id'] ?? '');
        if ($userId !== '') {
            auth_increment_usage($userId);
        }
        $_SESSION['subtitle_generation_jobs'][$jobId]['finalized'] = true;
    }

    if (($state['status'] ?? '') === 'success') {
        respond_json(200, [
            'status' => 'success',
            'progress' => 100,
            'stage' => 'Hoàn tất',
            'id' => (string) $job['base_name'],
            'ext' => (string) $job['ext'],
            'detected_languages' => (string) ($state['result']['detected_languages'] ?? $state['result']['language'] ?? 'auto'),
            'elapsed_sec' => (string) ($state['result']['elapsed_sec'] ?? ''),
        ]);
    }

    respond_json(200, [
        'status' => (string) ($state['status'] ?? 'processing'),
        'progress' => (int) ($state['progress'] ?? 0),
        'stage' => (string) ($state['stage'] ?? 'Đang xử lý'),
    ]);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    respond_json(405, ['status' => 'error', 'message' => 'Phương thức không hợp lệ.']);
}

$user = auth_current_user();
$allowedExtensions = ['mp4', 'mkv', 'avi', 'mov', 'webm', 'm4a', 'mp3', 'wav', 'ogg', 'aac'];
if (!is_dir($uploadDir) && !mkdir($uploadDir, 0777, true) && !is_dir($uploadDir)) {
    respond_json(500, ['status' => 'error', 'message' => 'Không thể tạo thư mục uploads.']);
}

if (!isset($_FILES['video']) || ($_FILES['video']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
    respond_json(400, ['status' => 'error', 'message' => 'Vui lòng chọn tệp video hoặc âm thanh để xử lý.']);
}
if ($_FILES['video']['error'] !== UPLOAD_ERR_OK) {
    respond_json(400, [
        'status' => 'error',
        'message' => 'Tải tệp lên thất bại. Mã lỗi: ' . (int) $_FILES['video']['error'],
    ]);
}

$uploadedSize = (int) ($_FILES['video']['size'] ?? 0);
if ($uploadedSize > SUBTITLE_MAX_UPLOAD_BYTES) {
    respond_json(400, ['status' => 'error', 'message' => 'Dung lượng tệp vượt quá giới hạn 200 MB.']);
}

$originalName = (string) ($_FILES['video']['name'] ?? 'video.mp4');
$ext = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
if (!in_array($ext, $allowedExtensions, true)) {
    respond_json(400, [
        'status' => 'error',
        'message' => 'Định dạng tệp không được hỗ trợ. Hỗ trợ: MP4, MKV, AVI, MOV, WebM, M4A, MP3, WAV, OGG, AAC.',
    ]);
}

$baseName = 'vid_' . bin2hex(random_bytes(8));
$videoFullPath = $uploadDir . $baseName . '.' . $ext;
if (!move_uploaded_file($_FILES['video']['tmp_name'], $videoFullPath)) {
    respond_json(500, ['status' => 'error', 'message' => 'Không thể lưu tệp đã tải lên.']);
}

$payload = json_encode([
    'video_path' => $videoFullPath,
    'user_id' => is_array($user) ? (string) ($user['id'] ?? '') : null,
    'original_filename' => basename($originalName),
    'denoise' => isset($_POST['denoise']) && (string) $_POST['denoise'] === '1',
    'detect_events' => isset($_POST['detect_events']) && (string) $_POST['detect_events'] === '1',
    'translate' => isset($_POST['translate']) && (string) $_POST['translate'] === '1',
    'normalize' => isset($_POST['normalize']) && (string) $_POST['normalize'] === '1',
], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
if ($payload === false) {
    @unlink($videoFullPath);
    respond_json(500, ['status' => 'error', 'message' => 'Không thể tạo dữ liệu gửi tới Python API.']);
}

[$httpCode, $response] = call_python_api('http://127.0.0.1:8000/generate/jobs', 'POST', $payload);
$result = json_decode($response ?: '', true);
if (!in_array($httpCode, [200, 202], true) || !is_array($result) || ($result['status'] ?? '') !== 'queued') {
    @unlink($videoFullPath);
    $message = is_array($result)
        ? (string) ($result['message'] ?? 'Không thể khởi tạo tác vụ xử lý.')
        : 'Không thể kết nối Python API (:8000).';
    respond_json(502, ['status' => 'error', 'message' => $message]);
}

$jobId = (string) $result['job_id'];
if (!preg_match('/^[a-f0-9]{32}$/', $jobId)) {
    @unlink($videoFullPath);
    respond_json(502, ['status' => 'error', 'message' => 'Python API trả về mã tiến trình không hợp lệ.']);
}
if (!isset($_SESSION['subtitle_generation_jobs']) || !is_array($_SESSION['subtitle_generation_jobs'])) {
    $_SESSION['subtitle_generation_jobs'] = [];
}
foreach ($_SESSION['subtitle_generation_jobs'] as $oldJobId => $oldJob) {
    if (
        is_array($oldJob)
        && !empty($oldJob['finalized'])
        && time() - (int) ($oldJob['created_at'] ?? time()) > 3600
    ) {
        unset($_SESSION['subtitle_generation_jobs'][$oldJobId]);
    }
}
$_SESSION['subtitle_generation_jobs'][$jobId] = [
    'base_name' => $baseName,
    'ext' => $ext,
    'user_id' => is_array($user) ? (string) ($user['id'] ?? '') : '',
    'finalized' => false,
    'created_at' => time(),
];

respond_json(202, ['status' => 'queued', 'job_id' => $jobId]);
