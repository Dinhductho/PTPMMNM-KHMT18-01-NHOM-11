<?php
declare(strict_types=1);

$allowedExtensions = ['mp4', 'mkv', 'avi', 'mov', 'webm'];
$id = preg_replace('/[^a-zA-Z0-9_]/', '', $_GET['id'] ?? '');
$ext = preg_replace('/[^a-zA-Z0-9]/', '', strtolower($_GET['ext'] ?? 'mp4'));
$uploadDir = __DIR__ . '/uploads/';
$inputVideo = $uploadDir . $id . '.' . $ext;
$srtFile = $uploadDir . $id . '.srt';
$outputVideo = $uploadDir . $id . '_subbed.mp4';

if ($id === '' || !in_array($ext, $allowedExtensions, true) || !file_exists($inputVideo) || !file_exists($srtFile)) {
    http_response_code(404);
    die("Thiếu file nguồn để xuất video.");
}

$ffmpegPath = trim((string) shell_exec('where.exe ffmpeg 2>NUL'));
if ($ffmpegPath !== '') {
    $ffmpegPath = trim(preg_split('/\R/', $ffmpegPath)[0] ?? '');
}
if ($ffmpegPath === '' || !file_exists($ffmpegPath)) {
    $localAppData = getenv('LOCALAPPDATA');
    $matches = $localAppData
        ? glob($localAppData . '\\Microsoft\\WinGet\\Packages\\Gyan.FFmpeg*\\ffmpeg-*\\bin\\ffmpeg.exe')
        : [];
    $ffmpegPath = $matches[0] ?? '';
}
if ($ffmpegPath === '') {
    die("Không tìm thấy FFmpeg trong PATH.");
}

$inputName = basename($inputVideo);
$srtName = basename($srtFile);
$outputName = basename($outputVideo);

chdir($uploadDir);
$command = escapeshellarg($ffmpegPath) . ' -y -threads 0 -i '
    . escapeshellarg($inputName)
    . ' -vf ' . escapeshellarg('subtitles=' . $srtName)
    . ' -c:v libx264 -preset ultrafast -crf 23 -c:a copy '
    . escapeshellarg($outputName)
    . ' 2>&1';

exec($command, $output, $returnCode);

if ($returnCode === 0 && file_exists($outputVideo)) {
    $logPayload = json_encode(['output_file' => basename($outputVideo)], JSON_UNESCAPED_SLASHES);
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
    header('Cache-Control: no-store');
    readfile($outputVideo);
    exit;
}

http_response_code(500);
echo "Lỗi FFmpeg khi gắn phụ đề:<br><pre>"
    . htmlspecialchars(implode("\n", $output))
    . "</pre>";
