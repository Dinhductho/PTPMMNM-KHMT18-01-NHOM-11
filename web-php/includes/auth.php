<?php
declare(strict_types=1);

/**
 * Subtitle Studio AI — Authentication, Subscription Tiers (Free / Plus / Pro),
 * VNĐ Billing & Permission Enforcement Helper.
 */

if (PHP_SAPI !== 'cli' && session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params([
        'lifetime' => 86400 * 7,
        'path' => '/',
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

function auth_store_path(): string
{
    if (defined('SUBTITLE_AUTH_STORE_PATH')) {
        return (string) constant('SUBTITLE_AUTH_STORE_PATH');
    }
    $envPath = getenv('SUBTITLE_AUTH_STORE_PATH');
    if (is_string($envPath) && $envPath !== '') {
        return $envPath;
    }
    return dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'data' . DIRECTORY_SEPARATOR . 'users.json';
}

function auth_format_vnd(int $amount): string
{
    return number_format($amount, 0, ',', '.') . ' đ';
}

function auth_plan_catalog(): array
{
    return [
        'free' => [
            'id' => 'free',
            'name' => 'Free',
            'badge' => 'Miễn phí',
            'monthly_vnd' => 0,
            'yearly_vnd' => 0,
            'monthly_videos' => 3,
            'max_file_mb' => 50,
            'allow_url_import' => false,
            'allow_advanced_ai' => false,
            'allow_hardsub_export' => false,
            'tagline' => 'Dành cho người dùng mới làm quen và thử nghiệm phụ đề cơ bản.',
            'features' => [
                '3 video / tháng',
                'Dung lượng tối đa 50 MB / tệp',
                'Tải lên tệp video trực tiếp (.mp4, .mkv, .avi, .mov, .webm)',
                'Chỉnh sửa phụ đề & tải về tệp .SRT / .VTT',
                'Khóa tìm kiếm YouTube / TikTok',
                'Khóa AI lọc tạp âm FFT & Xuất Hardsub MP4',
            ],
        ],
        'plus' => [
            'id' => 'plus',
            'name' => 'Plus',
            'badge' => 'Phổ biến',
            'monthly_vnd' => 79000,
            'yearly_vnd' => 790000,
            'monthly_videos' => 30,
            'max_file_mb' => 120,
            'allow_url_import' => true,
            'allow_advanced_ai' => true,
            'allow_hardsub_export' => true,
            'tagline' => 'Dành cho creator, sinh viên & giảng viên cần dịch video và xuất Hardsub.',
            'features' => [
                '30 video / tháng',
                'Dung lượng tối đa 120 MB / tệp',
                'Tìm kiếm & tải thẳng video từ YouTube / TikTok',
                'Mở khóa lọc tạp âm FFT, đa ngôn ngữ & [Âm nhạc] / [Động vật]',
                'Tăng tốc CPU & dịch gộp lô giảm >80% độ trễ',
                'Xuất Video Hardsub MP4 gắn cứng phụ đề không vỡ dấu',
            ],
        ],
        'pro' => [
            'id' => 'pro',
            'name' => 'Pro',
            'badge' => 'Studio Không Giới Hạn',
            'monthly_vnd' => 199000,
            'yearly_vnd' => 1990000,
            'monthly_videos' => 999999,
            'max_file_mb' => 200,
            'allow_url_import' => true,
            'allow_advanced_ai' => true,
            'allow_hardsub_export' => true,
            'tagline' => 'Sức mạnh tối đa cho studio, đội ngũ biên tập và xử lý video dung lượng lớn.',
            'features' => [
                'Không giới hạn lượt dịch video hàng tháng',
                'Dung lượng tối đa 200 MB / tệp',
                'Không giới hạn YouTube / TikTok URL Import',
                'Ưu tiên luồng Whisper int8 & dịch song song tối đa',
                'Mở khóa toàn bộ AI Pipeline + Xuất Hardsub MP4 siêu tốc',
                'Hỗ trợ định dạng & lưu trữ dự án ưu tiên',
            ],
        ],
    ];
}

function auth_csrf_token(): string
{
    if (PHP_SAPI !== 'cli' && session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    if (!isset($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token']) || $_SESSION['csrf_token'] === '') {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(24));
    }
    return $_SESSION['csrf_token'];
}

function auth_verify_csrf(?string $token): bool
{
    $expected = $_SESSION['csrf_token'] ?? '';
    return is_string($expected) && $expected !== '' && is_string($token) && hash_equals($expected, $token);
}

function auth_with_store(callable $callback, bool $write = false)
{
    $path = auth_store_path();
    $dir = dirname($path);
    if (!is_dir($dir) && !mkdir($dir, 0777, true) && !is_dir($dir)) {
        throw new RuntimeException('Không thể tạo thư mục lưu trữ tài khoản.');
    }

    $fp = fopen($path, 'c+b');
    if ($fp === false) {
        throw new RuntimeException('Không thể mở tệp dữ liệu tài khoản.');
    }

    try {
        if (!flock($fp, LOCK_EX)) {
            throw new RuntimeException('Không thể khóa tệp dữ liệu tài khoản.');
        }

        $raw = stream_get_contents($fp);
        $data = is_string($raw) && trim($raw) !== '' ? json_decode($raw, true) : null;
        if (!is_array($data) || !isset($data['users']) || !is_array($data['users'])) {
            $data = ['users' => []];
        }

        $changed = false;
        $result = $callback($data, $changed);

        if ($write || $changed) {
            rewind($fp);
            ftruncate($fp, 0);
            fwrite($fp, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            fflush($fp);
        }

        return $result;
    } finally {
        flock($fp, LOCK_UN);
        fclose($fp);
    }
}

function auth_normalize_user_record(array &$user, bool &$changed): void
{
    $currentMonth = gmdate('Y-m');
    if (!isset($user['monthly_usage']) || !is_array($user['monthly_usage']) || ($user['monthly_usage']['month'] ?? '') !== $currentMonth) {
        $user['monthly_usage'] = [
            'month' => $currentMonth,
            'videos_processed' => 0,
        ];
        $changed = true;
    }

    $tier = (string) ($user['tier'] ?? 'free');
    if (!in_array($tier, ['free', 'plus', 'pro'], true)) {
        $user['tier'] = 'free';
        $user['billing_cycle'] = null;
        $user['plan_expires_at'] = null;
        $changed = true;
        return;
    }

    if ($tier !== 'free') {
        $expiresAt = (string) ($user['plan_expires_at'] ?? '');
        $ts = $expiresAt !== '' ? strtotime($expiresAt) : false;
        if ($ts === false || $ts <= time()) {
            $user['tier'] = 'free';
            $user['billing_cycle'] = null;
            $user['plan_expires_at'] = null;
            $changed = true;
        }
    }
}

function auth_sanitize_public_user(array $user): array
{
    return [
        'id' => (string) ($user['id'] ?? ''),
        'name' => (string) ($user['name'] ?? ''),
        'email' => (string) ($user['email'] ?? ''),
        'tier' => (string) ($user['tier'] ?? 'free'),
        'billing_cycle' => $user['billing_cycle'] ?? null,
        'plan_expires_at' => $user['plan_expires_at'] ?? null,
        'monthly_usage' => $user['monthly_usage'] ?? ['month' => gmdate('Y-m'), 'videos_processed' => 0],
        'orders' => array_slice(array_reverse($user['orders'] ?? []), 0, 5),
        'created_at' => (string) ($user['created_at'] ?? ''),
    ];
}

function auth_current_user(): ?array
{
    $userId = (string) ($_SESSION['auth_user_id'] ?? '');
    if ($userId === '') {
        return null;
    }

    $found = auth_with_store(function (array &$data, bool &$changed) use ($userId): ?array {
        foreach ($data['users'] as &$user) {
            if (($user['id'] ?? '') === $userId) {
                auth_normalize_user_record($user, $changed);
                return auth_sanitize_public_user($user);
            }
        }
        return null;
    }, false);

    if ($found === null) {
        unset($_SESSION['auth_user_id']);
    }
    return $found;
}

function auth_register(string $name, string $email, string $password): array
{
    $cleanName = trim(preg_replace('/\s+/u', ' ', $name) ?? '');
    $cleanEmail = strtolower(trim($email));

    $nameLen = iconv_strlen($cleanName, 'UTF-8');
    if ($nameLen === false || $nameLen < 2 || $nameLen > 60) {
        return ['ok' => false, 'code' => 400, 'message' => 'Họ tên phải từ 2 đến 60 ký tự.'];
    }
    if (!filter_var($cleanEmail, FILTER_VALIDATE_EMAIL)) {
        return ['ok' => false, 'code' => 400, 'message' => 'Địa chỉ email không hợp lệ.'];
    }
    if (strlen($password) < 6) {
        return ['ok' => false, 'code' => 400, 'message' => 'Mật khẩu phải có ít nhất 6 ký tự.'];
    }

    $result = auth_with_store(function (array &$data, bool &$changed) use ($cleanName, $cleanEmail, $password): array {
        foreach ($data['users'] as $existing) {
            if (strtolower((string) ($existing['email'] ?? '')) === $cleanEmail) {
                return ['ok' => false, 'code' => 409, 'message' => 'Email này đã được đăng ký. Vui lòng đăng nhập hoặc dùng email khác.'];
            }
        }

        $now = gmdate('c');
        $newUser = [
            'id' => 'usr_' . bin2hex(random_bytes(8)),
            'name' => $cleanName,
            'email' => $cleanEmail,
            'password_hash' => password_hash($password, PASSWORD_DEFAULT),
            // Tài khoản mới mặc định thuộc hạng Free
            'tier' => 'free',
            'billing_cycle' => null,
            'plan_expires_at' => null,
            'monthly_usage' => [
                'month' => gmdate('Y-m'),
                'videos_processed' => 0,
            ],
            'orders' => [],
            'created_at' => $now,
        ];
        $data['users'][] = $newUser;
        $changed = true;

        return ['ok' => true, 'code' => 201, 'user' => auth_sanitize_public_user($newUser)];
    }, true);

    if ($result['ok'] && isset($result['user']['id'])) {
        if (PHP_SAPI !== 'cli' && session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }
        $_SESSION['auth_user_id'] = $result['user']['id'];
    }

    return $result;
}

function auth_login(string $email, string $password): array
{
    $cleanEmail = strtolower(trim($email));
    if (!filter_var($cleanEmail, FILTER_VALIDATE_EMAIL) || $password === '') {
        return ['ok' => false, 'code' => 400, 'message' => 'Vui lòng nhập đầy đủ email và mật khẩu hợp lệ.'];
    }

    $result = auth_with_store(function (array &$data, bool &$changed) use ($cleanEmail, $password): array {
        foreach ($data['users'] as &$user) {
            if (strtolower((string) ($user['email'] ?? '')) === $cleanEmail) {
                $hash = (string) ($user['password_hash'] ?? '');
                if ($hash === '' || !password_verify($password, $hash)) {
                    return ['ok' => false, 'code' => 401, 'message' => 'Email hoặc mật khẩu không chính xác.'];
                }
                auth_normalize_user_record($user, $changed);
                return ['ok' => true, 'code' => 200, 'user' => auth_sanitize_public_user($user)];
            }
        }
        return ['ok' => false, 'code' => 401, 'message' => 'Email hoặc mật khẩu không chính xác.'];
    }, false);

    if ($result['ok'] && isset($result['user']['id'])) {
        if (PHP_SAPI !== 'cli' && session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }
        $_SESSION['auth_user_id'] = $result['user']['id'];
    }

    return $result;
}

function auth_logout(): void
{
    unset($_SESSION['auth_user_id']);
}

function auth_purchase_plan(string $userId, string $tier, string $cycle, string $paymentMethod = 'vietqr'): array
{
    $catalog = auth_plan_catalog();
    if (!in_array($tier, ['plus', 'pro'], true)) {
        return ['ok' => false, 'code' => 400, 'message' => 'Gói nâng cấp chỉ hỗ trợ hạng Plus hoặc Pro.'];
    }
    if (!in_array($cycle, ['monthly', 'yearly'], true)) {
        return ['ok' => false, 'code' => 400, 'message' => 'Chu kỳ thanh toán phải là theo tháng (monthly) hoặc theo năm (yearly).'];
    }

    $allowedMethods = ['vietqr', 'momo', 'zalopay', 'card'];
    if (!in_array($paymentMethod, $allowedMethods, true)) {
        $paymentMethod = 'vietqr';
    }

    $plan = $catalog[$tier];
    $amountVnd = $cycle === 'yearly' ? (int) $plan['yearly_vnd'] : (int) $plan['monthly_vnd'];
    $durationSpec = $cycle === 'yearly' ? '+365 days' : '+30 days';

    return auth_with_store(function (array &$data, bool &$changed) use ($userId, $tier, $cycle, $paymentMethod, $amountVnd, $durationSpec): array {
        foreach ($data['users'] as &$user) {
            if (($user['id'] ?? '') === $userId) {
                auth_normalize_user_record($user, $changed);

                $nowTs = time();
                $baseTs = $nowTs;
                if (($user['tier'] ?? 'free') === $tier && !empty($user['plan_expires_at'])) {
                    $prevTs = strtotime((string) $user['plan_expires_at']);
                    if ($prevTs !== false && $prevTs > $nowTs) {
                        $baseTs = $prevTs;
                    }
                }
                $expiresTs = strtotime($durationSpec, $baseTs);
                $expiresAt = gmdate('c', $expiresTs === false ? $nowTs : $expiresTs);

                $order = [
                    'order_id' => 'ORD-' . strtoupper(bin2hex(random_bytes(4))),
                    'tier' => $tier,
                    'cycle' => $cycle,
                    'amount_vnd' => $amountVnd,
                    'payment_method' => $paymentMethod,
                    'created_at' => gmdate('c', $nowTs),
                    'expires_at' => $expiresAt,
                ];

                $user['tier'] = $tier;
                $user['billing_cycle'] = $cycle;
                $user['plan_expires_at'] = $expiresAt;
                if (!isset($user['orders']) || !is_array($user['orders'])) {
                    $user['orders'] = [];
                }
                $user['orders'][] = $order;
                $changed = true;

                return [
                    'ok' => true,
                    'code' => 200,
                    'message' => 'Thanh toán ' . auth_format_vnd($amountVnd) . ' thành công! Tài khoản đã nâng cấp lên hạng ' . strtoupper($tier) . '.',
                    'order' => $order,
                    'user' => auth_sanitize_public_user($user),
                ];
            }
        }
        return ['ok' => false, 'code' => 404, 'message' => 'Không tìm thấy tài khoản người dùng.'];
    }, true);
}

function auth_increment_usage(string $userId): void
{
    auth_with_store(function (array &$data, bool &$changed) use ($userId): void {
        foreach ($data['users'] as &$user) {
            if (($user['id'] ?? '') === $userId) {
                auth_normalize_user_record($user, $changed);
                $user['monthly_usage']['videos_processed'] = (int) ($user['monthly_usage']['videos_processed'] ?? 0) + 1;
                $changed = true;
                return;
            }
        }
    }, true);
}

function auth_user_permissions(?array $user): array
{
    $catalog = auth_plan_catalog();
    if ($user === null) {
        $free = $catalog['free'];
        return [
            'authenticated' => false,
            'tier' => 'guest',
            'tier_label' => 'Khách (Chưa đăng nhập)',
            'monthly_limit' => 0,
            'used_this_month' => 0,
            'remaining_this_month' => 0,
            'max_file_mb' => $free['max_file_mb'],
            'max_file_bytes' => $free['max_file_mb'] * 1024 * 1024,
            'allow_url_import' => false,
            'allow_advanced_ai' => false,
            'allow_hardsub_export' => false,
            'plan_expires_at' => null,
            'billing_cycle' => null,
        ];
    }

    $tier = (string) ($user['tier'] ?? 'free');
    if (!isset($catalog[$tier])) {
        $tier = 'free';
    }
    $plan = $catalog[$tier];
    $used = (int) ($user['monthly_usage']['videos_processed'] ?? 0);
    $limit = (int) $plan['monthly_videos'];
    $remaining = $tier === 'pro' ? 999999 : max(0, $limit - $used);

    return [
        'authenticated' => true,
        'tier' => $tier,
        'tier_label' => $plan['name'],
        'monthly_limit' => $limit,
        'used_this_month' => $used,
        'remaining_this_month' => $remaining,
        'max_file_mb' => (int) $plan['max_file_mb'],
        'max_file_bytes' => (int) $plan['max_file_mb'] * 1024 * 1024,
        'allow_url_import' => (bool) $plan['allow_url_import'],
        'allow_advanced_ai' => (bool) $plan['allow_advanced_ai'],
        'allow_hardsub_export' => (bool) $plan['allow_hardsub_export'],
        'plan_expires_at' => $user['plan_expires_at'] ?? null,
        'billing_cycle' => $user['billing_cycle'] ?? null,
    ];
}

function auth_can_process_request(?array $user, int $fileSizeBytes, bool $isUrlImport): array
{
    $perms = auth_user_permissions($user);
    if (!$perms['authenticated']) {
        return [
            'ok' => false,
            'code' => 401,
            'error_type' => 'auth_required',
            'message' => 'Vui lòng đăng nhập hoặc đăng ký tài khoản (mặc định hạng Free 0 đ) để dịch video của bạn.',
        ];
    }

    if ($perms['tier'] !== 'pro' && $perms['used_this_month'] >= $perms['monthly_limit']) {
        return [
            'ok' => false,
            'code' => 403,
            'error_type' => 'quota_exceeded',
            'message' => sprintf(
                'Tài khoản hạng %s đã dùng hết hạn mức %d/%d video trong tháng này. Hãy nâng cấp Plus (79.000 đ/tháng) hoặc Pro (199.000 đ/tháng) để tiếp tục.',
                strtoupper($perms['tier']),
                $perms['used_this_month'],
                $perms['monthly_limit']
            ),
        ];
    }

    if ($isUrlImport && !$perms['allow_url_import']) {
        return [
            'ok' => false,
            'code' => 403,
            'error_type' => 'upgrade_required',
            'message' => 'Tính năng tìm kiếm & dịch trực tiếp từ link YouTube / TikTok chỉ dành cho hạng Plus (79.000 đ/tháng) hoặc Pro (199.000 đ/tháng).',
        ];
    }

    if ($fileSizeBytes > $perms['max_file_bytes']) {
        return [
            'ok' => false,
            'code' => 403,
            'error_type' => 'size_limit_exceeded',
            'message' => sprintf(
                'Dung lượng video vượt giới hạn %d MB của hạng %s. Hãy nâng cấp lên Plus (120 MB) hoặc Pro (200 MB).',
                $perms['max_file_mb'],
                strtoupper($perms['tier'])
            ),
        ];
    }

    return [
        'ok' => true,
        'code' => 200,
        'error_type' => '',
        'message' => '',
        'permissions' => $perms,
    ];
}
