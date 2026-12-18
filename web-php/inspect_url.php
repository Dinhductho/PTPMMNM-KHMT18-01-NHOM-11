<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['status' => 'error', 'message' => 'Phương thức không hợp lệ.']);
    exit;
}

$user = auth_current_user();
$perms = auth_user_permissions($user);
if (!$perms['authenticated']) {
    http_response_code(401);
    echo json_encode([
        'status' => 'error',
        'error_type' => 'auth_required',
        'message' => 'Vui lòng đăng nhập hoặc đăng ký tài khoản để dùng tìm kiếm link YouTube / TikTok.',
    ], JSON_UNESCAPED_UNICODE);
    exit;
}
if (!$perms['allow_url_import']) {
    http_response_code(403);
    echo json_encode([
        'status' => 'error',
        'error_type' => 'upgrade_required',
        'message' => 'Tìm kiếm & tải video từ YouTube / TikTok chỉ dành cho hạng Plus (79.000 đ/tháng) hoặc Pro (199.000 đ/tháng).',
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

$rawBody = file_get_contents('php://input');
$jsonBody = is_string($rawBody) ? json_decode($rawBody, true) : null;
$videoUrl = trim((string) (is_array($jsonBody) ? ($jsonBody['video_url'] ?? '') : ($_POST['video_url'] ?? '')));

if ($videoUrl === '') {
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => 'Vui lòng nhập liên kết YouTube hoặc TikTok.']);
    exit;
}

$payload = json_encode(['video_url' => $videoUrl], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
if ($payload === false) {
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => 'Dữ liệu liên kết không hợp lệ.']);
    exit;
}

$context = stream_context_create([
    'http' => [
        'method' => 'POST',
        'header' => "Content-Type: application/json\r\n",
        'content' => $payload,
        'timeout' => 30,
        'ignore_errors' => true,
    ],
]);

$response = @file_get_contents('http://127.0.0.1:8000/inspect-url', false, $context);
$data = json_decode($response ?: '', true);

if (!is_array($data)) {
    http_response_code(502);
    echo json_encode(['status' => 'error', 'message' => 'Không thể kết nối tới Python AI API (:8000).']);
    exit;
}

if (($data['status'] ?? '') !== 'success') {
    http_response_code(400);
}
echo json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
exit;
