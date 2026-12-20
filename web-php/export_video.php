<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

$allowedExtensions = ['mp4', 'mkv', 'avi', 'mov', 'webm'];
$id = preg_replace('/[^a-zA-Z0-9_]/', '', $_GET['id'] ?? '');
$ext = preg_replace('/[^a-zA-Z0-9]/', '', strtolower($_GET['ext'] ?? 'mp4'));
$isDemoProject = in_array($id, ['vid_demo_64s', 'vid_demo_short'], true);

$user = auth_current_user();
if (!$isDemoProject && $user === null) {
    http_response_code(401);
    echo "<!DOCTYPE html><html lang='vi'><head><meta charset='UTF-8'><meta name='viewport' content='width=device-width,initial-scale=1'><title>Yêu cầu đăng nhập</title><style>body{margin:0;min-height:100vh;display:grid;place-items:center;padding:24px;font-family:Inter,Segoe UI,sans-serif;background:#071429 url('assets/pepe-meditation-poster.jpg') center/cover no-repeat fixed;color:#fff}.glass{max-width:520px;width:100%;padding:28px;border-radius:24px;background:linear-gradient(135deg,rgba(255,255,255,.16),rgba(12,26,48,.58));backdrop-filter:blur(22px);border:1px solid rgba(255,255,255,.28);box-shadow:0 24px 60px rgba(0,0,0,.45)}h1{margin:0 0 10px;font-size:21px}p{margin:0 0 20px;color:#e2e8f0;line-height:1.55}.actions{display:flex;gap:10px;flex-wrap:wrap}a{display:inline-flex;align-items:center;justify-content:center;padding:10px 18px;border-radius:12px;font-weight:700;text-decoration:none}.btn-primary{background:#00C3FF;color:#002B36}.btn-ghost{background:rgba(255,255,255,.14);color:#fff;border:1px solid rgba(255,255,255,.3)}</style></head><body><div class='glass'><h1>Yêu cầu đăng nhập để xuất Video Hardsub</h1><p>Vui lòng đăng nhập hoặc đăng ký tài khoản để gắn cứng phụ đề vào video MP4.</p><div class='actions'><a class='btn-primary' href='index.php?auth=login'>Đăng nhập / Đăng ký</a><a class='btn-ghost' href='javascript:history.back()'>Quay lại Editor</a></div></div></body></html>";
    exit;
}

$uploadDir = __DIR__ . '/uploads/';
$inputVideo = $uploadDir . $id . '.' . $ext;
$srtFile = $uploadDir . $id . '.srt';
$outputVideo = $uploadDir . $id . '_subbed.mp4';

if ($id === '' || !in_array($ext, $allowedExtensions, true) || !file_exists($inputVideo) || !file_exists($srtFile)) {
    http_response_code(404);
    die("Thiếu file nguồn để xuất video.");
}

// [Tăng tốc kết xuất Video Demo & Dự án đã render] Nếu bản Hardsub MP4 đã mới hơn cả video gốc và file .srt -> trả về tức thì (< 0.01s)!
$sourceNewestMtime = max((int) @filemtime($inputVideo), (int) @filemtime($srtFile));
if (file_exists($outputVideo) && filesize($outputVideo) > 256 && ((int) @filemtime($outputVideo) >= $sourceNewestMtime)) {
    header('Content-Type: video/mp4');
    header('Content-Disposition: attachment; filename="' . basename($outputVideo) . '"');
    header('Content-Length: ' . (string) filesize($outputVideo));
    header('X-Render-Elapsed-Sec: 0.00');
    header('X-Render-Cache: HIT');
    header('Cache-Control: no-store');
    readfile($outputVideo);
    exit;
}

$ffmpegPath = '';
if (PHP_OS_FAMILY === 'Windows') {
    $ffmpegPath = trim((string) shell_exec('where.exe ffmpeg 2>NUL'));
} else {
    $ffmpegPath = trim((string) shell_exec('command -v ffmpeg 2>/dev/null'));
}
if ($ffmpegPath !== '') {
    $ffmpegPath = trim(preg_split('/\R/', $ffmpegPath)[0] ?? '');
}
if ($ffmpegPath === '' || !file_exists($ffmpegPath)) {
    $candidates = ['/usr/bin/ffmpeg', '/usr/local/bin/ffmpeg'];
    $localAppData = getenv('LOCALAPPDATA');
    if ($localAppData) {
        $winGetMatches = glob($localAppData . '\\Microsoft\\WinGet\\Packages\\Gyan.FFmpeg*\\ffmpeg-*\\bin\\ffmpeg.exe') ?: [];
        $candidates = array_merge($candidates, $winGetMatches);
    }
    $candidates[] = 'C:\\ffmpeg\\bin\\ffmpeg.exe';
    $candidates = array_merge($candidates, glob('C:\\laragon\\bin\\ffmpeg*\\bin\\ffmpeg.exe') ?: []);
    foreach ($candidates as $candidate) {
        if ($candidate !== '' && file_exists($candidate)) {
            $ffmpegPath = $candidate;
            break;
        }
    }
}
if ($ffmpegPath === '' || !file_exists($ffmpegPath)) {
    http_response_code(500);
    die("Không tìm thấy FFmpeg trong PATH. Hãy cài đặt Gyan.FFmpeg và khởi động lại ứng dụng.");
}

$inputName = basename($inputVideo);
$srtName = basename($srtFile);
$outputName = basename($outputVideo);

// [Nhiệm vụ 6 - Dương Anh Tài] Bất biến Windows libass: chdir($uploadDir) + basename() + escapeshellarg()
// Kết hợp đa luồng (-threads 0), -preset ultrafast -tune fastdecode và -c:a copy giúp kết xuất video 1 phút cực nhanh.
$renderStart = microtime(true);
chdir($uploadDir);
$command = escapeshellarg($ffmpegPath) . ' -y -threads 0 -i '
    . escapeshellarg($inputName)
    . ' -vf ' . escapeshellarg('subtitles=' . $srtName)
    . ' -c:v libx264 -preset ultrafast -tune fastdecode -crf 23 -movflags +faststart -c:a copy '
    . escapeshellarg($outputName)
    . ' 2>&1';

exec($command, $output, $returnCode);
$renderElapsedSec = round(microtime(true) - $renderStart, 2);

if ($returnCode === 0 && file_exists($outputVideo)) {
    $logPayload = json_encode([
        'output_file' => basename($outputVideo),
        'render_elapsed_sec' => $renderElapsedSec,
    ], JSON_UNESCAPED_SLASHES);
    if ($logPayload !== false) {
        $logCtx = stream_context_create([
            'http' => [
                'method' => 'POST',
                'header' => "Content-Type: application/json\r\n",
                'content' => $logPayload,
                'timeout' => 2,
                'ignore_errors' => true,
            ],
        ]);
        @file_get_contents('http://127.0.0.1:8000/projects/' . rawurlencode($id) . '/export-log', false, $logCtx);
    }

    header('Content-Type: video/mp4');
    header('Content-Disposition: attachment; filename="' . basename($outputVideo) . '"');
    header('Content-Length: ' . (string) filesize($outputVideo));
    header('X-Render-Elapsed-Sec: ' . (string) $renderElapsedSec);
    header('X-Render-Cache: MISS');
    header('Cache-Control: no-store');
    readfile($outputVideo);
    exit;
}

http_response_code(500);
echo "Lỗi FFmpeg khi gắn phụ đề:<br><pre>"
    . htmlspecialchars(implode("\n", $output), ENT_QUOTES, 'UTF-8')
    . "</pre>";
