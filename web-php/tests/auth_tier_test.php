<?php
declare(strict_types=1);

$tempStore = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'subtitle_auth_test_' . bin2hex(random_bytes(4)) . '.json';
define('SUBTITLE_AUTH_STORE_PATH', $tempStore);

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

    // 1. Khách chưa đăng nhập được yêu cầu đăng nhập khi tải video riêng
    $guestGate = auth_can_process_request(null, 1024, false);
    assert_true(!$guestGate['ok'] && $guestGate['code'] === 401 && $guestGate['error_type'] === 'auth_required', 'Yêu cầu đăng nhập cho khách (401 auth_required)');

    // 2. Đăng ký tài khoản cơ bản thành công (không có gói nâng cấp trả phí)
    $reg = auth_register('Nguyễn Văn Thử', 'tester@example.com', 'matkhau123');
    assert_true($reg['ok'] === true && !isset($reg['user']['tier']), 'Đăng ký tài khoản cơ bản thành công, không gắn gói trả phí');

    // 3. Chặn trùng email khi đăng ký lại
    $dup = auth_register('Người Khác', 'TESTER@example.com', 'matkhau456');
    assert_true($dup['ok'] === false && $dup['code'] === 409, 'Từ chối đăng ký trùng email (409)');

    // 4. Đăng nhập sai & đúng mật khẩu
    $badLogin = auth_login('tester@example.com', 'sai_pass');
    assert_true($badLogin['ok'] === false && $badLogin['code'] === 401, 'Từ chối sai mật khẩu (401)');

    $okLogin = auth_login('tester@example.com', 'matkhau123');
    assert_true($okLogin['ok'] === true && $okLogin['user']['email'] === 'tester@example.com', 'Đăng nhập đúng mật khẩu thành công');

    // 5. Mọi tài khoản đăng nhập đều mở khóa 100% tính năng (200 MB, URL Import, AI nâng cao, Hardsub MP4, không giới hạn lượt)
    $user = $okLogin['user'];
    $perms = auth_user_permissions($user);
    assert_true(
        $perms['authenticated'] === true
        && $perms['max_file_mb'] === 200
        && $perms['allow_url_import'] === true
        && $perms['allow_advanced_ai'] === true
        && $perms['allow_hardsub_export'] === true,
        'Tài khoản cơ bản mở khóa toàn bộ 200 MB, URL YouTube/TikTok, AI nâng cao & Hardsub MP4'
    );

    $urlGate = auth_can_process_request($user, 190 * 1024 * 1024, true);
    assert_true($urlGate['ok'] === true, 'Cho phép tải tệp tới 190 MB và nhập link YouTube/TikTok không khóa gói');

    $oversizeGate = auth_can_process_request($user, 210 * 1024 * 1024, false);
    assert_true(!$oversizeGate['ok'] && $oversizeGate['code'] === 413, 'Chặn tệp vượt ngưỡng vật lý 200 MB (413)');

    echo "\nALL BASIC AUTH TESTS PASSED (7/7)\n";
} finally {
    if (is_file($tempStore)) {
        @unlink($tempStore);
    }
}
