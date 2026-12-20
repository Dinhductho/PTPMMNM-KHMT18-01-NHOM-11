<?php
declare(strict_types=1);

/**
 * Subtitle Studio AI — Basic User Authentication Helper (Login / Register / Logout).
 * Mọi tài khoản đăng nhập đều được mở khóa đầy đủ 100% tính năng AI, URL Import và Xuất Hardsub MP4 (tối đa 200 MB).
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
const SUBTITLE_MAX_UPLOAD_MB = 200;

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
    return [
        'id' => (string) ($user['id'] ?? ''),
        'name' => (string) ($user['name'] ?? ''),
        'email' => (string) ($user['email'] ?? ''),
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

    $dbRes = auth_db_post('/db/auth/by-id', ['user_id' => $userId]);
    if (is_array($dbRes) && ($dbRes['status'] ?? '') === 'success') {
        $dbUser = $dbRes['user'] ?? null;
        if (is_array($dbUser)) {
            $clean = auth_sanitize_public_user($dbUser);
            $_SESSION['auth_user_id'] = $clean['id'];
            auth_set_persistent_cookie($clean);
            return $clean;
        }
        if ($cookieUser !== null && ($cookieUser['id'] ?? '') === $userId) {
            $upsertRes = auth_db_post('/db/auth/upsert', [
                'user_id' => (string) $cookieUser['id'],
                'name' => (string) $cookieUser['name'],
                'email' => (string) $cookieUser['email'],
                'created_at' => (string) ($cookieUser['created_at'] ?? ''),
            ]);
            if (is_array($upsertRes) && ($upsertRes['status'] ?? '') === 'success' && is_array($upsertRes['user'] ?? null)) {
                $restored = auth_sanitize_public_user($upsertRes['user']);
                $_SESSION['auth_user_id'] = $restored['id'];
                auth_set_persistent_cookie($restored);
                return $restored;
            }
        }
        unset($_SESSION['auth_user_id']);
        return null;
    }

    $found = auth_with_store(function (array &$data) use ($userId): ?array {
        foreach ($data['users'] as $user) {
            if (($user['id'] ?? '') === $userId) {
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
                'created_at' => (string) ($cookieUser['created_at'] ?? gmdate('c')),
            ];
            $data['users'][] = $record;
            $changed = true;
            return auth_sanitize_public_user($record);
        }, true);
        $_SESSION['auth_user_id'] = $restored['id'];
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

    $dbRes = auth_db_post('/db/auth/register', [
        'user_id' => $userId,
        'name' => $cleanName,
        'email' => $cleanEmail,
        'password_hash' => $passwordHash,
    ]);
    if (is_array($dbRes)) {
        if (($dbRes['status'] ?? '') === 'success' && is_array($dbRes['user'] ?? null)) {
            $pubUser = auth_sanitize_public_user($dbRes['user']);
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
        $_SESSION['auth_user_id'] = $pubUser['id'];
        auth_set_persistent_cookie($pubUser);
        return ['ok' => true, 'code' => 200, 'user' => $pubUser];
    }

    $result = auth_with_store(function (array &$data) use ($cleanEmail, $password): array {
        foreach ($data['users'] as $user) {
            if (strtolower((string) ($user['email'] ?? '')) === $cleanEmail) {
                $hash = (string) ($user['password_hash'] ?? '');
                if ($hash === '' || !password_verify($password, $hash)) {
                    return ['ok' => false, 'code' => 401, 'message' => 'Email hoặc mật khẩu không chính xác.'];
                }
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

function auth_user_permissions(?array $user): array
{
    $maxMb = SUBTITLE_MAX_UPLOAD_MB;
    $isAuthenticated = ($user !== null);
    return [
        'authenticated' => $isAuthenticated,
        'max_file_mb' => $maxMb,
        'max_file_bytes' => $maxMb * 1024 * 1024,
        'allow_url_import' => $isAuthenticated,
        'allow_advanced_ai' => true,
        'allow_hardsub_export' => true,
    ];
}

function auth_can_process_request(?array $user, int $fileSizeBytes, bool $isUrlImport = false): array
{
    $perms = auth_user_permissions($user);
    if (!$perms['authenticated']) {
        return [
            'ok' => false,
            'code' => 401,
            'error_type' => 'auth_required',
            'message' => 'Vui lòng đăng nhập hoặc đăng ký tài khoản để tải lên và dịch phụ đề video của bạn.',
        ];
    }

    if ($fileSizeBytes > $perms['max_file_bytes']) {
        return [
            'ok' => false,
            'code' => 413,
            'error_type' => 'size_limit_exceeded',
            'message' => sprintf('Dung lượng tệp vượt quá giới hạn tối đa %d MB của hệ thống.', $perms['max_file_mb']),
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
