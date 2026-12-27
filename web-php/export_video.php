<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/subtitle_style.php';

$allowedExtensions = ['mp4', 'mkv', 'avi', 'mov', 'webm'];
$id = preg_replace('/[^a-zA-Z0-9_]/', '', $_GET['id'] ?? '');
$ext = preg_replace('/[^a-zA-Z0-9]/', '', strtolower($_GET['ext'] ?? 'mp4'));
$uploadDir = __DIR__ . '/uploads/';
$inputVideo = $uploadDir . $id . '.' . $ext;
$srtFile = $uploadDir . $id . '.srt';
$outputVideo = $uploadDir . $id . '_subbed.mp4';

if ($id === '' || !in_array($ext, $allowedExtensions, true) || !file_exists($inputVideo) || !file_exists($srtFile)) {
    http_response_code(404);
    die('Thiếu file nguồn để xuất video.');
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
    die('Không tìm thấy FFmpeg trong PATH. Hãy cài đặt Gyan.FFmpeg và khởi động lại ứng dụng.');
}

$inputName = basename($inputVideo);
$srtName = basename($srtFile);
$outputName = basename($outputVideo);

// Nạp style đã lưu và cho phép ghi đè trực tiếp qua query parameters đã kiểm định nghiêm ngặt
$savedStyle = subtitle_style_load($uploadDir, $id);
$exportStyle = subtitle_style_normalize([
    'font_size' => $_GET['font_size'] ?? $savedStyle['font_size'],
    'text_color' => $_GET['text_color'] ?? $savedStyle['text_color'],
    'bg_color' => $_GET['bg_color'] ?? $savedStyle['bg_color'],
    'bg_opacity' => $_GET['bg_opacity'] ?? $savedStyle['bg_opacity'],
], $savedStyle);
$forceStyle = subtitle_style_to_ffmpeg_force_style($exportStyle);
$subtitleFilter = 'subtitles=' . $srtName . ":force_style='" . $forceStyle . "'";

// Bất biến Windows libass: chdir($uploadDir) + basename() + escapeshellarg()
$renderStart = microtime(true);
chdir($uploadDir);
$command = escapeshellarg($ffmpegPath) . ' -y -threads 0 -i '
    . escapeshellarg($inputName)
    . ' -vf ' . escapeshellarg($subtitleFilter)
    . ' -c:v libx264 -preset ultrafast -crf 23 -movflags +faststart -c:a copy '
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
    header('X-Subtitle-Style: ' . json_encode($exportStyle, JSON_UNESCAPED_SLASHES));
    header('Cache-Control: no-store');
    readfile($outputVideo);
    exit;
}

http_response_code(500);
echo 'Lỗi FFmpeg khi gắn phụ đề:<br><pre>'
    . htmlspecialchars(implode("\n", $output), ENT_QUOTES, 'UTF-8')
    . '</pre>';
