<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

auth_send_nocache_headers();
header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['status' => 'error', 'message' => 'Phương thức không hợp lệ.'], JSON_UNESCAPED_UNICODE);
    exit;
}

$rawBody = file_get_contents('php://input');
$jsonBody = is_string($rawBody) && $rawBody !== '' ? json_decode($rawBody, true) : null;
$input = is_array($jsonBody) ? $jsonBody : $_POST;

$csrf = (string) ($input['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
if (!auth_verify_csrf($csrf)) {
    http_response_code(403);
    echo json_encode(['status' => 'error', 'message' => 'Phiên làm việc hết hạn (CSRF). Vui lòng tải lại trang.'], JSON_UNESCAPED_UNICODE);
    exit;
}

$user = auth_current_user();
if ($user === null) {
    http_response_code(401);
    echo json_encode([
        'status' => 'error',
        'error_type' => 'auth_required',
        'message' => 'Vui lòng đăng nhập hoặc đăng ký tài khoản trước khi mua gói nâng cấp.',
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

$tier = strtolower(trim((string) ($input['tier'] ?? '')));
$cycle = strtolower(trim((string) ($input['cycle'] ?? 'monthly')));
$paymentMethod = strtolower(trim((string) ($input['payment_method'] ?? 'vietqr')));

$res = auth_purchase_plan((string) $user['id'], $tier, $cycle, $paymentMethod);
if (!$res['ok']) {
    http_response_code((int) $res['code']);
    echo json_encode(['status' => 'error', 'message' => $res['message']], JSON_UNESCAPED_UNICODE);
    exit;
}

$updatedUser = $res['user'];
echo json_encode([
    'status' => 'success',
    'message' => $res['message'],
    'order' => $res['order'],
    'user' => $updatedUser,
    'permissions' => auth_user_permissions($updatedUser),
    'csrf_token' => auth_csrf_token(),
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
exit;
