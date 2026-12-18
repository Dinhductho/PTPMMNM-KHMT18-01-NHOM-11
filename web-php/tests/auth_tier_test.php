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

    // 1. Khách chưa đăng nhập bị chặn khi dịch video
    $guestGate = auth_can_process_request(null, 1024, false);
    assert_true(!$guestGate['ok'] && $guestGate['code'] === 401 && $guestGate['error_type'] === 'auth_required', 'Chặn khách chưa đăng nhập (401 auth_required)');

    // 2. Đăng ký tài khoản mới mặc định thuộc hạng Free
    $reg = auth_register('Nguyễn Văn Thử', 'tester@example.com', 'matkhau123');
    assert_true($reg['ok'] === true && $reg['user']['tier'] === 'free', 'Đăng ký mới mặc định hạng Free (0 đ)');

    // 3. Chặn trùng email khi đăng ký lại
    $dup = auth_register('Người Khác', 'TESTER@example.com', 'matkhau456');
    assert_true($dup['ok'] === false && $dup['code'] === 409, 'Từ chối đăng ký trùng email (409)');

    // 4. Đăng nhập sai & đúng mật khẩu
    $badLogin = auth_login('tester@example.com', 'sai_pass');
    assert_true($badLogin['ok'] === false && $badLogin['code'] === 401, 'Từ chối sai mật khẩu (401)');

    $okLogin = auth_login('tester@example.com', 'matkhau123');
    assert_true($okLogin['ok'] === true && $okLogin['user']['email'] === 'tester@example.com', 'Đăng nhập đúng mật khẩu thành công');

    // 5. Phân quyền hạng Free: 3 video/tháng, tối đa 50 MB, khóa URL & Hardsub & AI nâng cao
    $user = $okLogin['user'];
    $freePerms = auth_user_permissions($user);
    assert_true(
        $freePerms['tier'] === 'free'
        && $freePerms['monthly_limit'] === 3
        && $freePerms['max_file_mb'] === 50
        && !$freePerms['allow_url_import']
        && !$freePerms['allow_advanced_ai']
        && !$freePerms['allow_hardsub_export'],
        'Hạng Free chỉ có 3 video/tháng, 50 MB, khóa URL/AI nâng cao/Hardsub MP4'
    );

    $freeUrlGate = auth_can_process_request($user, 0, true);
    assert_true(!$freeUrlGate['ok'] && $freeUrlGate['code'] === 403 && $freeUrlGate['error_type'] === 'upgrade_required', 'Chặn hạng Free dùng link YouTube/TikTok (403)');

    $freeSizeGate = auth_can_process_request($user, 60 * 1024 * 1024, false);
    assert_true(!$freeSizeGate['ok'] && $freeSizeGate['code'] === 403 && $freeSizeGate['error_type'] === 'size_limit_exceeded', 'Chặn hạng Free upload quá 50 MB (403)');

    $freeOkGate = auth_can_process_request($user, 10 * 1024 * 1024, false);
    assert_true($freeOkGate['ok'] === true, 'Cho phép hạng Free upload tệp 10 MB');

    // Vượt quá 3 video/tháng trên hạng Free
    auth_increment_usage($user['id']);
    auth_increment_usage($user['id']);
    auth_increment_usage($user['id']);
    $freshFree = auth_current_user();
    $quotaGate = auth_can_process_request($freshFree, 5 * 1024 * 1024, false);
    assert_true(!$quotaGate['ok'] && $quotaGate['code'] === 403 && $quotaGate['error_type'] === 'quota_exceeded', 'Chặn hạng Free sau khi dùng hết 3/3 video trong tháng');

    // 6. Mua nâng cấp hạng Plus theo tháng (79.000 đ)
    $plusBuy = auth_purchase_plan($user['id'], 'plus', 'monthly', 'momo');
    assert_true(
        $plusBuy['ok'] === true
        && $plusBuy['order']['amount_vnd'] === 79000
        && $plusBuy['user']['tier'] === 'plus'
        && $plusBuy['user']['billing_cycle'] === 'monthly',
        'Mua gói Plus theo tháng đúng giá 79.000 đ và nâng hạng thành công'
    );
    $plusPerms = auth_user_permissions($plusBuy['user']);
    assert_true(
        $plusPerms['monthly_limit'] === 30
        && $plusPerms['max_file_mb'] === 120
        && $plusPerms['allow_url_import']
        && $plusPerms['allow_advanced_ai']
        && $plusPerms['allow_hardsub_export'],
        'Hạng Plus mở khóa 30 video/tháng, 120 MB, YouTube/TikTok, AI nâng cao & Hardsub MP4'
    );

    // 7. Mua nâng cấp hạng Pro theo năm (1.990.000 đ)
    $proBuy = auth_purchase_plan($user['id'], 'pro', 'yearly', 'vietqr');
    assert_true(
        $proBuy['ok'] === true
        && $proBuy['order']['amount_vnd'] === 1990000
        && $proBuy['user']['tier'] === 'pro'
        && $proBuy['user']['billing_cycle'] === 'yearly',
        'Mua gói Pro theo năm đúng giá 1.990.000 đ và mở hạng Pro'
    );
    $proGate = auth_can_process_request($proBuy['user'], 190 * 1024 * 1024, true);
    assert_true($proGate['ok'] === true, 'Hạng Pro cho phép tệp 190 MB và tải từ URL');

    // 8. Tự động hạ về Free khi gói hết hạn
    auth_with_store(function (array &$data, bool &$changed) use ($user): void {
        $data['users'][0]['plan_expires_at'] = gmdate('c', time() - 3600);
        $changed = true;
    }, true);
    $expiredUser = auth_current_user();
    assert_true($expiredUser !== null && $expiredUser['tier'] === 'free', 'Tự động hạ về hạng Free khi gói đã hết hạn');

    echo "\nALL AUTH & TIER TESTS PASSED (8/8)\n";
} finally {
    if (is_file($tempStore)) {
        @unlink($tempStore);
    }
}
