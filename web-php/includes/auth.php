<?php
declare(strict_types=1);

/**
 * Subtitle Studio AI — Xác thực người dùng, quyền Admin,
 * đếm lượt đăng nhập (đánh giá mức độ quay lại) & thống kê lượt truy cập.
 * Đã loại bỏ hoàn toàn gói mua/thanh toán: toàn bộ tính năng mở sẵn cho người dùng.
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
const SUBTITLE_VISITOR_COOKIE_NAME = 'subtitle_visitor_id';
const SUBTITLE_MAX_UPLOAD_MB = 200;
const SUBTITLE_MAX_UPLOAD_BYTES = 200 * 1024 * 1024;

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
    return 'subtitle-studio-ai-nhom11-hmac-v2-2026';
}

function auth_default_admin_email(): string
{
    $env = getenv('SUBTITLE_ADMIN_EMAIL');
    return is_string($env) && trim($env) !== '' ? strtolower(trim($env)) : 'admin@subtitlestudio.local';
}

function auth_default_admin_password(): string
{
    $env = getenv('SUBTITLE_ADMIN_PASSWORD');
    return is_string($env) && $env !== '' ? $env : 'Admin@123456';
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
        'role' => (string) ($publicUser['role'] ?? 'user'),
        'login_count' => (int) ($publicUser['login_count'] ?? 0),
        'last_login_at' => $publicUser['last_login_at'] ?? null,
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

function auth_db_request(string $method, string $endpoint, ?array $body = null): ?array
{
    if (!auth_use_db_api()) {
        return null;
    }
    $headers = "Accept: application/json\r\n";
    $content = '';
    if ($body !== null) {
        $encoded = json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($encoded === false) {
            return null;
        }
        $content = $encoded;
        $headers .= "Content-Type: application/json\r\n";
    }
    $opts = [
        'http' => [
            'method' => $method,
            'header' => $headers,
            'timeout' => 2.5,
            'ignore_errors' => true,
        ],
    ];
    if ($content !== '') {
        $opts['http']['content'] = $content;
    }
    $ctx = stream_context_create($opts);
    $raw = @file_get_contents('http://127.0.0.1:8000' . $endpoint, false, $ctx);
    if (!is_string($raw) || $raw === '') {
        return null;
    }
    $data = json_decode($raw, true);
    return is_array($data) ? $data : null;
}

function auth_db_post(string $endpoint, array $body): ?array
{
    return auth_db_request('POST', $endpoint, $body);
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

function analytics_fallback_path(): string
{
    if (defined('SUBTITLE_ANALYTICS_STORE_PATH')) {
        return (string) constant('SUBTITLE_ANALYTICS_STORE_PATH');
    }
    return dirname(auth_store_path()) . DIRECTORY_SEPARATOR . 'analytics.json';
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

function auth_sanitize_public_user(array $user): array
{
    $role = ($user['role'] ?? 'user') === 'admin' ? 'admin' : 'user';
    return [
        'id' => (string) ($user['id'] ?? ''),
        'name' => (string) ($user['name'] ?? ''),
        'email' => (string) ($user['email'] ?? ''),
        'role' => $role,
        'login_count' => (int) ($user['login_count'] ?? 0),
        'last_login_at' => $user['last_login_at'] ?? null,
        'monthly_usage' => $user['monthly_usage'] ?? ['month' => gmdate('Y-m'), 'videos_processed' => 0],
        'created_at' => (string) ($user['created_at'] ?? ''),
    ];
}

function auth_is_admin(?array $user): bool
{
    return is_array($user) && (($user['role'] ?? 'user') === 'admin');
}

function auth_ensure_default_admin(): void
{
    $adminEmail = auth_default_admin_email();
    $adminPassword = auth_default_admin_password();
    $adminId = 'usr_admin_root';
    $adminHash = password_hash($adminPassword, PASSWORD_DEFAULT);

    // 1. Seed vào SQLite qua FastAPI nếu chưa có
    $existingDb = auth_db_post('/db/auth/by-email', ['email' => $adminEmail, 'include_hash' => false]);
    if (is_array($existingDb) && ($existingDb['status'] ?? '') === 'success') {
        if (!is_array($existingDb['user'] ?? null)) {
            auth_db_post('/db/auth/register', [
                'user_id' => $adminId,
                'name' => 'Quản trị viên',
                'email' => $adminEmail,
                'password_hash' => $adminHash,
                'role' => 'admin',
            ]);
        }
        return;
    }

    // 2. Fallback JSON store
    auth_with_store(function (array &$data, bool &$changed) use ($adminEmail, $adminId, $adminHash): void {
        foreach ($data['users'] as $u) {
            if (strtolower((string) ($u['email'] ?? '')) === $adminEmail) {
                return;
            }
        }
        $data['users'][] = [
            'id' => $adminId,
            'name' => 'Quản trị viên',
            'email' => $adminEmail,
            'password_hash' => $adminHash,
            'role' => 'admin',
            'login_count' => 0,
            'last_login_at' => null,
            'monthly_usage' => ['month' => gmdate('Y-m'), 'videos_processed' => 0],
            'created_at' => gmdate('c'),
        ];
        $changed = true;
    }, false);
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

    $dbRes = auth_db_post('/db/auth/by-id', ['user_id' => $userId]);
    if (is_array($dbRes) && ($dbRes['status'] ?? '') === 'success') {
        $dbUser = $dbRes['user'] ?? null;
        if (is_array($dbUser)) {
            $pub = auth_sanitize_public_user($dbUser);
            $_SESSION['auth_user_id'] = $pub['id'];
            return $pub;
        }
        unset($_SESSION['auth_user_id']);
        return null;
    }

    $found = auth_with_store(function (array &$data, bool &$changed) use ($userId): ?array {
        foreach ($data['users'] as $user) {
            if (($user['id'] ?? '') === $userId) {
                return auth_sanitize_public_user($user);
            }
        }
        return null;
    }, false);

    if ($found === null && $cookieUser !== null) {
        return $cookieUser;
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

    $dbRes = auth_db_post('/db/auth/register', [
        'user_id' => $userId,
        'name' => $cleanName,
        'email' => $cleanEmail,
        'password_hash' => $passwordHash,
        'role' => 'user',
    ]);
    if (is_array($dbRes)) {
        if (($dbRes['status'] ?? '') === 'success' && is_array($dbRes['user'] ?? null)) {
            $loginRes = auth_db_post('/db/auth/record-login', ['user_id' => $userId]);
            $pubUser = auth_sanitize_public_user(
                (is_array($loginRes) && is_array($loginRes['user'] ?? null)) ? $loginRes['user'] : $dbRes['user']
            );
            if (PHP_SAPI !== 'cli' && session_status() === PHP_SESSION_ACTIVE) {
                session_regenerate_id(true);
            }
            $_SESSION['auth_user_id'] = $pubUser['id'];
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
            'role' => 'user',
            'login_count' => 1,
            'last_login_at' => $now,
            'monthly_usage' => [
                'month' => gmdate('Y-m'),
                'videos_processed' => 0,
            ],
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

    // Đảm bảo tài khoản admin mặc định tồn tại khi admin thử đăng nhập
    if ($cleanEmail === auth_default_admin_email()) {
        auth_ensure_default_admin();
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
        $loginRes = auth_db_post('/db/auth/record-login', ['user_id' => (string) $userRow['id']]);
        $pubUser = auth_sanitize_public_user(
            (is_array($loginRes) && is_array($loginRes['user'] ?? null)) ? $loginRes['user'] : $userRow
        );
        if (PHP_SAPI !== 'cli' && session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }
        $_SESSION['auth_user_id'] = $pubUser['id'];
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
                $user['login_count'] = (int) ($user['login_count'] ?? 0) + 1;
                $user['last_login_at'] = gmdate('c');
                $changed = true;
                return ['ok' => true, 'code' => 200, 'user' => auth_sanitize_public_user($user)];
            }
        }
        return ['ok' => false, 'code' => 401, 'message' => 'Email hoặc mật khẩu không chính xác.'];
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

function auth_logout(): void
{
    unset($_SESSION['auth_user_id']);
    auth_clear_persistent_cookie();
}

function auth_increment_usage(string $userId): void
{
    $dbRes = auth_db_post('/db/auth/increment-usage', ['user_id' => $userId]);
    if (is_array($dbRes) && ($dbRes['status'] ?? '') === 'success') {
        return;
    }

    auth_with_store(function (array &$data, bool &$changed) use ($userId): void {
        foreach ($data['users'] as &$user) {
            if (($user['id'] ?? '') === $userId) {
                if (!isset($user['monthly_usage']) || !is_array($user['monthly_usage'])) {
                    $user['monthly_usage'] = ['month' => gmdate('Y-m'), 'videos_processed' => 0];
                }
                $user['monthly_usage']['videos_processed'] = (int) ($user['monthly_usage']['videos_processed'] ?? 0) + 1;
                $changed = true;
                return;
            }
        }
    }, true);
}

function analytics_get_or_create_visitor_id(): string
{
    $existing = (string) ($_COOKIE[SUBTITLE_VISITOR_COOKIE_NAME] ?? '');
    if (preg_match('/^[a-f0-9]{16,32}$/', $existing)) {
        return $existing;
    }
    $visitorId = bin2hex(random_bytes(12));
    if (PHP_SAPI !== 'cli' && !headers_sent()) {
        $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
        setcookie(SUBTITLE_VISITOR_COOKIE_NAME, $visitorId, [
            'expires' => time() + (86400 * 180),
            'path' => '/',
            'secure' => $isHttps,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    }
    $_COOKIE[SUBTITLE_VISITOR_COOKIE_NAME] = $visitorId;
    return $visitorId;
}

function analytics_track_visit(string $page = 'index.php', ?array $user = null): void
{
    if (PHP_SAPI === 'cli') {
        return;
    }
    $visitorId = analytics_get_or_create_visitor_id();
    $remoteIp = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
    $ipHash = $remoteIp !== '' ? substr(hash('sha256', $remoteIp . '|subtitle-ai'), 0, 24) : '';
    $userAgent = substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255);
    $userId = is_array($user) ? ((string) ($user['id'] ?? '')) : null;

    $res = auth_db_post('/db/analytics/visit', [
        'visitor_id' => $visitorId,
        'ip_hash' => $ipHash,
        'user_agent' => $userAgent,
        'page' => substr($page, 0, 64),
        'user_id' => $userId !== '' ? $userId : null,
    ]);
    if (is_array($res) && ($res['status'] ?? '') === 'success') {
        return;
    }

    // Fallback JSON nếu Python API tạm chưa chạy
    $path = analytics_fallback_path();
    $dir = dirname($path);
    if (!is_dir($dir)) {
        @mkdir($dir, 0777, true);
    }
    $raw = is_file($path) ? @file_get_contents($path) : false;
    $store = is_string($raw) ? json_decode($raw, true) : null;
    if (!is_array($store) || !isset($store['visits']) || !is_array($store['visits'])) {
        $store = ['visits' => []];
    }
    $store['visits'][] = [
        'visitor_id' => $visitorId,
        'page' => $page,
        'user_id' => $userId,
        'visited_at' => gmdate('c'),
    ];
    if (count($store['visits']) > 2000) {
        $store['visits'] = array_slice($store['visits'], -2000);
    }
    @file_put_contents($path, json_encode($store, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
}

function analytics_get_admin_stats(): array
{
    $dbRes = auth_db_request('GET', '/db/admin/stats');
    if (is_array($dbRes) && ($dbRes['status'] ?? '') === 'success' && is_array($dbRes['data'] ?? null)) {
        return $dbRes['data'];
    }

    // Fallback khi backend :8000 chưa bật
    $path = analytics_fallback_path();
    $raw = is_file($path) ? @file_get_contents($path) : false;
    $store = is_string($raw) ? json_decode($raw, true) : null;
    $visits = is_array($store['visits'] ?? null) ? $store['visits'] : [];
    $uniqueMap = [];
    $today = gmdate('Y-m-d');
    $todayCount = 0;
    $dailyMap = [];
    foreach ($visits as $v) {
        $vid = (string) ($v['visitor_id'] ?? '');
        if ($vid !== '') {
            $uniqueMap[$vid] = true;
        }
        $day = substr((string) ($v['visited_at'] ?? ''), 0, 10);
        if ($day === $today) {
            $todayCount++;
        }
        if ($day !== '') {
            if (!isset($dailyMap[$day])) {
                $dailyMap[$day] = ['day' => $day, 'visits' => 0, 'visitors' => []];
            }
            $dailyMap[$day]['visits']++;
            if ($vid !== '') {
                $dailyMap[$day]['visitors'][$vid] = true;
            }
        }
    }
    krsort($dailyMap);
    $dailyList = [];
    foreach (array_slice($dailyMap, 0, 14) as $d) {
        $dailyList[] = [
            'day' => $d['day'],
            'visits' => $d['visits'],
            'unique_visitors' => count($d['visitors']),
        ];
    }

    $usersList = auth_with_store(function (array &$data, bool &$changed): array {
        $out = [];
        foreach ($data['users'] as $u) {
            $lc = (int) ($u['login_count'] ?? 0);
            $label = $lc >= 5 ? 'Thường xuyên' : ($lc >= 2 ? 'Quay lại' : ($lc === 1 ? 'Mới' : 'Chưa đăng nhập'));
            $out[] = [
                'id' => (string) ($u['id'] ?? ''),
                'name' => (string) ($u['name'] ?? ''),
                'email' => (string) ($u['email'] ?? ''),
                'role' => ($u['role'] ?? 'user') === 'admin' ? 'admin' : 'user',
                'login_count' => $lc,
                'videos_processed' => (int) ($u['monthly_usage']['videos_processed'] ?? 0),
                'last_login_at' => $u['last_login_at'] ?? null,
                'created_at' => (string) ($u['created_at'] ?? ''),
                'retention_label' => $label,
            ];
        }
        usort($out, fn($a, $b) => $b['login_count'] <=> $a['login_count']);
        return $out;
    }, false);

    $returning = count(array_filter($usersList, fn($u) => $u['login_count'] >= 2));
    $frequent = count(array_filter($usersList, fn($u) => $u['login_count'] >= 5));
    $totalUsers = count($usersList);

    return [
        'visits' => [
            'total_visits' => count($visits),
            'unique_visitors' => count($uniqueMap),
            'today_visits' => $todayCount,
            'daily' => $dailyList,
        ],
        'videos' => [
            'total_videos' => 0,
            'total_exports' => 0,
            'with_duration' => 0,
            'avg_duration_sec' => 0.0,
            'min_duration_sec' => 0.0,
            'max_duration_sec' => 0.0,
            'most_common_bucket' => 'Chưa kết nối API :8000',
            'duration_buckets' => [
                ['key' => 'lt_30', 'label' => 'Dưới 30 giây', 'count' => 0],
                ['key' => '30_60', 'label' => '30 giây – 1 phút', 'count' => 0],
                ['key' => '60_180', 'label' => '1 – 3 phút', 'count' => 0],
                ['key' => '180_300', 'label' => '3 – 5 phút', 'count' => 0],
                ['key' => 'gt_300', 'label' => 'Trên 5 phút', 'count' => 0],
            ],
            'recent' => [],
        ],
        'users' => [
            'total_users' => $totalUsers,
            'total_logins' => array_sum(array_column($usersList, 'login_count')),
            'returning_users' => $returning,
            'frequent_users' => $frequent,
            'return_rate_percent' => $totalUsers > 0 ? round(($returning / $totalUsers) * 100, 1) : 0.0,
            'list' => $usersList,
        ],
    ];
}
