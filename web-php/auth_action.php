<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

auth_send_nocache_headers();
header('Content-Type: application/json; charset=utf-8');

$rawBody = file_get_contents('php://input');
$jsonBody = is_string($rawBody) && $rawBody !== '' ? json_decode($rawBody, true) : null;
$input = is_array($jsonBody) ? $jsonBody : $_POST;

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $user = auth_current_user();
    echo json_encode([
        'status' => 'success',
        'user' => $user,
        'permissions' => auth_user_permissions($user),
        'csrf_token' => auth_csrf_token(),
        'plans' => auth_plan_catalog(),
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['status' => 'error', 'message' => 'Phương thức không hợp lệ.'], JSON_UNESCAPED_UNICODE);
    exit;
}

$csrf = (string) ($input['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
if (!auth_verify_csrf($csrf)) {
    http_response_code(403);
    echo json_encode(['status' => 'error', 'message' => 'Phiên làm việc hết hạn (CSRF). Vui lòng tải lại trang và thử lại.'], JSON_UNESCAPED_UNICODE);
    exit;
}

$action = trim((string) ($input['action'] ?? ''));

if ($action === 'register') {
    $name = (string) ($input['name'] ?? '');
    $email = (string) ($input['email'] ?? '');
    $password = (string) ($input['password'] ?? '');
    $res = auth_register($name, $email, $password);
    if (!$res['ok']) {
        http_response_code((int) $res['code']);
        echo json_encode(['status' => 'error', 'message' => $res['message']], JSON_UNESCAPED_UNICODE);
        exit;
    }
    $user = $res['user'];
    echo json_encode([
        'status' => 'success',
        'message' => 'Đăng ký thành công! Tài khoản mới đã được khởi tạo ở hạng Free (0 đ).',
        'user' => $user,
        'permissions' => auth_user_permissions($user),
        'csrf_token' => auth_csrf_token(),
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

if ($action === 'login') {
    $email = (string) ($input['email'] ?? '');
    $password = (string) ($input['password'] ?? '');
    $res = auth_login($email, $password);
    if (!$res['ok']) {
        http_response_code((int) $res['code']);
        echo json_encode(['status' => 'error', 'message' => $res['message']], JSON_UNESCAPED_UNICODE);
        exit;
    }
    $user = $res['user'];
    echo json_encode([
        'status' => 'success',
        'message' => 'Đăng nhập thành công! Xin chào ' . $user['name'] . '.',
        'user' => $user,
        'permissions' => auth_user_permissions($user),
        'csrf_token' => auth_csrf_token(),
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

if ($action === 'logout') {
    auth_logout();
    $user = null;
    echo json_encode([
        'status' => 'success',
        'message' => 'Đã đăng xuất khỏi tài khoản.',
        'user' => null,
        'permissions' => auth_user_permissions($user),
        'csrf_token' => auth_csrf_token(),
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

http_response_code(400);
echo json_encode(['status' => 'error', 'message' => 'Hành động xác thực không hợp lệ.'], JSON_UNESCAPED_UNICODE);
exit;
