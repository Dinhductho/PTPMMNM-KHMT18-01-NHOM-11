<?php
declare(strict_types=1);

/**
 * Subtitle Studio AI — Authentication, Subscription Tiers (Free / Plus / Pro),
 * VNĐ Billing & Permission Enforcement Helper.
 */

if (PHP_SAPI !== 'cli' && session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params([
        'lifetime' => 86400 * 30,
        'path' => '/',
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

const SUBTITLE_AUTH_COOKIE_NAME = 'subtitle_auth_token';

function auth_send_nocache_headers(): void
{
    if (PHP_SAPI === 'cli' || headers_sent()) {
        return;
    }
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');
    header('Expires: Thu, 01 Jan 1970 00:00:00 GMT');
}

function auth_cookie_secret(): string
{
    $env = getenv('SUBTITLE_AUTH_SECRET');
    if (is_string($env) && $env !== '') {
        return $env;
    }
    return 'subtitle-studio-ai-nhom11-hmac-v1-2026';
}

function auth_b64url_encode(string $raw): string
{
    return rtrim(strtr(base64_encode($raw), '+/', '-_'), '=');
}

function auth_b64url_decode(string $encoded): string|false
{
    $padded = strtr($encoded, '-_', '+/');
    $rem = strlen($padded) % 4;
    if ($rem !== 0) {
        $padded .= str_repeat('=', 4 - $rem);
    }
    return base64_decode($padded, true);
}

function auth_set_persistent_cookie(array $publicUser): void
{
    if (PHP_SAPI === 'cli' || headers_sent()) {
        return;
    }
    $payload = [
        'id' => (string) ($publicUser['id'] ?? ''),
        'name' => (string) ($publicUser['name'] ?? ''),
        'email' => (string) ($publicUser['email'] ?? ''),
        'tier' => (string) ($publicUser['tier'] ?? 'free'),
        'billing_cycle' => $publicUser['billing_cycle'] ?? null,
        'plan_expires_at' => $publicUser['plan_expires_at'] ?? null,
        'monthly_usage' => $publicUser['monthly_usage'] ?? ['month' => gmdate('Y-m'), 'videos_processed' => 0],
        'created_at' => (string) ($publicUser['created_at'] ?? ''),
        'exp' => time() + (86400 * 30),
    ];
    $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($json === false) {
        return;
    }
    $b64 = auth_b64url_encode($json);
    $sig = hash_hmac('sha256', $b64, auth_cookie_secret());
    $token = $b64 . '.' . $sig;

    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    setcookie(SUBTITLE_AUTH_COOKIE_NAME, $token, [
        'expires' => time() + (86400 * 30),
        'path' => '/',
        'secure' => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    $_COOKIE[SUBTITLE_AUTH_COOKIE_NAME] = $token;
}

function auth_clear_persistent_cookie(): void
{
    unset($_COOKIE[SUBTITLE_AUTH_COOKIE_NAME]);
    if (PHP_SAPI === 'cli' || headers_sent()) {
        return;
    }
    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    setcookie(SUBTITLE_AUTH_COOKIE_NAME, '', [
        'expires' => time() - 3600,
        'path' => '/',
        'secure' => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
}

function auth_read_persistent_cookie(): ?array
{
    $raw = (string) ($_COOKIE[SUBTITLE_AUTH_COOKIE_NAME] ?? '');
    if ($raw === '' || strpos($raw, '.') === false) {
        return null;
    }
    [$b64, $sig] = explode('.', $raw, 2);
    $expected = hash_hmac('sha256', $b64, auth_cookie_secret());
    if (!hash_equals($expected, $sig)) {
        return null;
    }
    $decoded = auth_b64url_decode($b64);
    if ($decoded === false) {
        return null;
    }
    $payload = json_decode($decoded, true);
    if (!is_array($payload) || empty($payload['id']) || empty($payload['email'])) {
        return null;
    }
    if ((int) ($payload['exp'] ?? 0) <= time()) {
        return null;
    }
    return auth_sanitize_public_user($payload);
}

function auth_use_db_api(): bool
{
    if (defined('SUBTITLE_AUTH_STORE_PATH')) {
        return false;
    }
    if (getenv('SUBTITLE_DISABLE_DB_API') === '1') {
        return false;
    }
    return true;
}

function auth_db_post(string $endpoint, array $body): ?array
{
    if (!auth_use_db_api()) {
        return null;
    }
    $json = json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($json === false) {
        return null;
    }
    $ctx = stream_context_create([
        'http' => [
            'method' => 'POST',
            'header' => "Content-Type: application/json\r\n",
            'content' => $json,
            'timeout' => 3.0,
            'ignore_errors' => true,
        ],
    ]);
    $raw = @file_get_contents('http://127.0.0.1:8000' . $endpoint, false, $ctx);
    if (!is_string($raw) || $raw === '') {
        return null;
    }
    $data = json_decode($raw, true);
    return is_array($data) ? $data : null;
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
    $cookieUser = auth_read_persistent_cookie();

    if ($userId === '' && $cookieUser !== null) {
        $userId = (string) $cookieUser['id'];
        $_SESSION['auth_user_id'] = $userId;
    }
    if ($userId === '') {
        return null;
    }

    // 1. Uu tien truy van tu co so du lieu SQLite (database/subtitle_app.db qua Python API)
    $dbRes = auth_db_post('/db/auth/by-id', ['user_id' => $userId]);
    if (is_array($dbRes) && ($dbRes['status'] ?? '') === 'success') {
        $dbUser = $dbRes['user'] ?? null;
        if (is_array($dbUser)) {
            $_SESSION['auth_user_id'] = (string) $dbUser['id'];
            auth_set_persistent_cookie($dbUser);
            return $dbUser;
        }
        // Container moi khoi dong (cold start) -> tu dong dong bo lai tu cookie da ky HMAC
        if ($cookieUser !== null && ($cookieUser['id'] ?? '') === $userId) {
            $upsertRes = auth_db_post('/db/auth/upsert', [
                'user_id' => (string) $cookieUser['id'],
                'name' => (string) $cookieUser['name'],
                'email' => (string) $cookieUser['email'],
                'tier' => (string) ($cookieUser['tier'] ?? 'free'),
                'billing_cycle' => $cookieUser['billing_cycle'] ?? null,
                'plan_expires_at' => $cookieUser['plan_expires_at'] ?? null,
                'usage_month' => (string) ($cookieUser['monthly_usage']['month'] ?? gmdate('Y-m')),
                'videos_processed' => (int) ($cookieUser['monthly_usage']['videos_processed'] ?? 0),
                'created_at' => (string) ($cookieUser['created_at'] ?? ''),
            ]);
            if (is_array($upsertRes) && ($upsertRes['status'] ?? '') === 'success' && is_array($upsertRes['user'] ?? null)) {
                $restored = $upsertRes['user'];
                $_SESSION['auth_user_id'] = (string) $restored['id'];
                auth_set_persistent_cookie($restored);
                return $restored;
            }
        }
        unset($_SESSION['auth_user_id']);
        return null;
    }

    // 2. Fallback JSON store (khi chay CLI unit test hoac backend :8000 tam nghi)
    $found = auth_with_store(function (array &$data, bool &$changed) use ($userId): ?array {
        foreach ($data['users'] as &$user) {
            if (($user['id'] ?? '') === $userId) {
                auth_normalize_user_record($user, $changed);
                return auth_sanitize_public_user($user);
            }
        }
        return null;
    }, false);

    if ($found === null && $cookieUser !== null) {
        $restored = auth_with_store(function (array &$data, bool &$changed) use ($cookieUser): array {
            $record = [
                'id' => (string) $cookieUser['id'],
                'name' => (string) $cookieUser['name'],
                'email' => (string) $cookieUser['email'],
                'password_hash' => '',
                'tier' => (string) ($cookieUser['tier'] ?? 'free'),
                'billing_cycle' => $cookieUser['billing_cycle'] ?? null,
                'plan_expires_at' => $cookieUser['plan_expires_at'] ?? null,
                'monthly_usage' => $cookieUser['monthly_usage'] ?? ['month' => gmdate('Y-m'), 'videos_processed' => 0],
                'orders' => $cookieUser['orders'] ?? [],
                'created_at' => (string) ($cookieUser['created_at'] ?? gmdate('c')),
            ];
            auth_normalize_user_record($record, $changed);
            $data['users'][] = $record;
            $changed = true;
            return auth_sanitize_public_user($record);
        }, true);
        $_SESSION['auth_user_id'] = (string) $restored['id'];
        auth_set_persistent_cookie($restored);
        return $restored;
    }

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

    $userId = 'usr_' . bin2hex(random_bytes(8));
    $passwordHash = password_hash($password, PASSWORD_DEFAULT);

    // Uu tien luu tai khoan vao SQLite Database (database/subtitle_app.db)
    $dbRes = auth_db_post('/db/auth/register', [
        'user_id' => $userId,
        'name' => $cleanName,
        'email' => $cleanEmail,
        'password_hash' => $passwordHash,
    ]);
    if (is_array($dbRes)) {
        if (($dbRes['status'] ?? '') === 'success' && is_array($dbRes['user'] ?? null)) {
            $pubUser = $dbRes['user'];
            if (PHP_SAPI !== 'cli' && session_status() === PHP_SESSION_ACTIVE) {
                session_regenerate_id(true);
            }
            $_SESSION['auth_user_id'] = (string) $pubUser['id'];
            auth_set_persistent_cookie($pubUser);
            return ['ok' => true, 'code' => 201, 'user' => $pubUser];
        }
        return [
            'ok' => false,
            'code' => (int) ($dbRes['code'] ?? 409),
            'message' => (string) ($dbRes['message'] ?? 'Không thể đăng ký tài khoản.'),
        ];
    }

    $result = auth_with_store(function (array &$data, bool &$changed) use ($userId, $cleanName, $cleanEmail, $passwordHash): array {
        foreach ($data['users'] as $existing) {
            if (strtolower((string) ($existing['email'] ?? '')) === $cleanEmail) {
                return ['ok' => false, 'code' => 409, 'message' => 'Email này đã được đăng ký. Vui lòng đăng nhập hoặc dùng email khác.'];
            }
        }

        $now = gmdate('c');
        $newUser = [
            'id' => $userId,
            'name' => $cleanName,
            'email' => $cleanEmail,
            'password_hash' => $passwordHash,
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
        auth_set_persistent_cookie($result['user']);
    }

    return $result;
}

function auth_login(string $email, string $password): array
{
    $cleanEmail = strtolower(trim($email));
    if (!filter_var($cleanEmail, FILTER_VALIDATE_EMAIL) || $password === '') {
        return ['ok' => false, 'code' => 400, 'message' => 'Vui lòng nhập đầy đủ email và mật khẩu hợp lệ.'];
    }

    $dbRes = auth_db_post('/db/auth/by-email', ['email' => $cleanEmail, 'include_hash' => true]);
    if (is_array($dbRes) && ($dbRes['status'] ?? '') === 'success') {
        $userRow = $dbRes['user'] ?? null;
        if (!is_array($userRow)) {
            return ['ok' => false, 'code' => 401, 'message' => 'Email hoặc mật khẩu không chính xác.'];
        }
        $hash = (string) ($userRow['password_hash'] ?? '');
        if ($hash === '' || !password_verify($password, $hash)) {
            return ['ok' => false, 'code' => 401, 'message' => 'Email hoặc mật khẩu không chính xác.'];
        }
        $pubUser = auth_sanitize_public_user($userRow);
        if (PHP_SAPI !== 'cli' && session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }
        $_SESSION['auth_user_id'] = (string) $pubUser['id'];
        auth_set_persistent_cookie($pubUser);
        return ['ok' => true, 'code' => 200, 'user' => $pubUser];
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
        auth_set_persistent_cookie($result['user']);
    }

    return $result;
}

function auth_logout(): void
{
    unset($_SESSION['auth_user_id']);
    auth_clear_persistent_cookie();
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
    $nowTs = time();
    $orderId = 'ORD-' . strtoupper(bin2hex(random_bytes(4)));
    $createdAt = gmdate('c', $nowTs);

    if (auth_use_db_api()) {
        $existingUser = auth_current_user();
        $baseTs = $nowTs;
        if (is_array($existingUser) && ($existingUser['tier'] ?? 'free') === $tier && !empty($existingUser['plan_expires_at'])) {
            $prevTs = strtotime((string) $existingUser['plan_expires_at']);
            if ($prevTs !== false && $prevTs > $nowTs) {
                $baseTs = $prevTs;
            }
        }
        $expiresTs = strtotime($durationSpec, $baseTs);
        $expiresAt = gmdate('c', $expiresTs === false ? $nowTs : $expiresTs);

        $dbRes = auth_db_post('/db/auth/purchase', [
            'user_id' => $userId,
            'order_id' => $orderId,
            'tier' => $tier,
            'cycle' => $cycle,
            'amount_vnd' => $amountVnd,
            'payment_method' => $paymentMethod,
            'created_at' => $createdAt,
            'expires_at' => $expiresAt,
        ]);
        if (is_array($dbRes)) {
            if (($dbRes['status'] ?? '') === 'success' && is_array($dbRes['user'] ?? null)) {
                $updatedUser = $dbRes['user'];
                auth_set_persistent_cookie($updatedUser);
                $order = [
                    'order_id' => $orderId,
                    'tier' => $tier,
                    'cycle' => $cycle,
                    'amount_vnd' => $amountVnd,
                    'payment_method' => $paymentMethod,
                    'created_at' => $createdAt,
                    'expires_at' => $expiresAt,
                ];
                return [
                    'ok' => true,
                    'code' => 200,
                    'message' => 'Thanh toán ' . auth_format_vnd($amountVnd) . ' thành công! Tài khoản đã nâng cấp lên hạng ' . strtoupper($tier) . '.',
                    'order' => $order,
                    'user' => $updatedUser,
                ];
            }
            return [
                'ok' => false,
                'code' => (int) ($dbRes['code'] ?? 404),
                'message' => (string) ($dbRes['message'] ?? 'Không tìm thấy tài khoản người dùng.'),
            ];
        }
    }

    $res = auth_with_store(function (array &$data, bool &$changed) use ($userId, $tier, $cycle, $paymentMethod, $amountVnd, $durationSpec, $orderId, $createdAt, $nowTs): array {
        foreach ($data['users'] as &$user) {
            if (($user['id'] ?? '') === $userId) {
                auth_normalize_user_record($user, $changed);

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
                    'order_id' => $orderId,
                    'tier' => $tier,
                    'cycle' => $cycle,
                    'amount_vnd' => $amountVnd,
                    'payment_method' => $paymentMethod,
                    'created_at' => $createdAt,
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

    if ($res['ok'] && isset($res['user'])) {
        auth_set_persistent_cookie($res['user']);
    }
    return $res;
}

function auth_increment_usage(string $userId): void
{
    $dbRes = auth_db_post('/db/auth/increment-usage', ['user_id' => $userId]);
    if (is_array($dbRes) && ($dbRes['status'] ?? '') === 'success' && is_array($dbRes['user'] ?? null)) {
        auth_set_persistent_cookie($dbRes['user']);
        return;
    }

    auth_with_store(function (array &$data, bool &$changed) use ($userId): void {
        foreach ($data['users'] as &$user) {
            if (($user['id'] ?? '') === $userId) {
                auth_normalize_user_record($user, $changed);
                $user['monthly_usage']['videos_processed'] = (int) ($user['monthly_usage']['videos_processed'] ?? 0) + 1;
                $changed = true;
                auth_set_persistent_cookie(auth_sanitize_public_user($user));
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
