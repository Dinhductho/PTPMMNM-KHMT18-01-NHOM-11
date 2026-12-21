<?php
declare(strict_types=1);

$tempDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'subtitle_auth_test_' . bin2hex(random_bytes(4));
mkdir($tempDir, 0777, true);
$tempStore = $tempDir . DIRECTORY_SEPARATOR . 'users.json';
$tempAnalytics = $tempDir . DIRECTORY_SEPARATOR . 'analytics.json';
define('SUBTITLE_AUTH_STORE_PATH', $tempStore);
define('SUBTITLE_ANALYTICS_STORE_PATH', $tempAnalytics);

require_once dirname(__DIR__) . '/includes/auth.php';

function assert_true(bool $cond, string $msg): void
{
    if (!$cond) {
        fwrite(STDERR, "[FAIL] {$msg}\n");
        exit(1);
    }
    echo "[PASS] {$msg}\n";
}

try {
    $_SESSION = [];

    // 1. Seed admin mặc định và đăng nhập Admin
    auth_ensure_default_admin();
    $adminLogin = auth_login(auth_default_admin_email(), auth_default_admin_password());
    assert_true(
        $adminLogin['ok'] === true && auth_is_admin($adminLogin['user']) && (int) $adminLogin['user']['login_count'] === 1,
        'Đăng nhập Admin mặc định thành công và tính login_count = 1'
    );

    // 2. Đăng ký tài khoản thường
    $reg = auth_register('Nguyễn Văn Thử', 'tester@example.com', 'matkhau123');
    assert_true(
        $reg['ok'] === true && !auth_is_admin($reg['user']) && (int) $reg['user']['login_count'] === 1,
        'Đăng ký tài khoản thường thành công với role=user, login_count = 1'
    );

    // 3. Chặn trùng email
    $dup = auth_register('Người Khác', 'TESTER@example.com', 'matkhau456');
    assert_true($dup['ok'] === false && $dup['code'] === 409, 'Từ chối đăng ký trùng email (409)');

    // 4. Đăng nhập sai & đăng nhập lại nhiều lần tăng login_count
    $badLogin = auth_login('tester@example.com', 'sai_pass');
    assert_true($badLogin['ok'] === false && $badLogin['code'] === 401, 'Từ chối sai mật khẩu (401)');

    $okLogin2 = auth_login('tester@example.com', 'matkhau123');
    assert_true(
        $okLogin2['ok'] === true && (int) $okLogin2['user']['login_count'] === 2,
        'Đăng nhập lại tăng login_count lên 2'
    );

    $okLogin3 = auth_login('tester@example.com', 'matkhau123');
    assert_true(
        $okLogin3['ok'] === true && (int) $okLogin3['user']['login_count'] === 3,
        'Đăng nhập lần 3 tăng login_count lên 3'
    );

    // 5. Thống kê Admin fallback nhận diện đúng người quay lại
    $stats = analytics_get_admin_stats();
    assert_true(
        (int) $stats['users']['total_users'] === 2 && (int) $stats['users']['returning_users'] === 1,
        'Admin stats đếm đúng tổng 2 user và 1 user quay lại (>= 2 lượt đăng nhập)'
    );

    echo "\nALL AUTH & ADMIN ANALYTICS TESTS PASSED (7/7)\n";
} finally {
    if (is_file($tempStore)) @unlink($tempStore);
    if (is_file($tempAnalytics)) @unlink($tempAnalytics);
    if (is_dir($tempDir)) @rmdir($tempDir);
}
