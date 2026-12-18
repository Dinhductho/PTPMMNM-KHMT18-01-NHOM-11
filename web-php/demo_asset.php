<?php
declare(strict_types=1);

$demoDir = realpath(__DIR__ . '/../demo-evidence');
$assetKey = (string) ($_GET['asset'] ?? '');

$allowedAssets = [
    'demo_64s_input' => ['file' => 'demo_1min_64s_input.mp4', 'mime' => 'video/mp4'],
    'demo_64s_hardsub' => ['file' => 'demo_1min_64s_hardsub_vi.mp4', 'mime' => 'video/mp4'],
    'demo_64s_vtt' => ['file' => 'demo_1min_64s_subtitles.vtt', 'mime' => 'text/vtt; charset=utf-8'],
    'demo_64s_srt' => ['file' => 'demo_1min_64s_subtitles.srt', 'mime' => 'text/plain; charset=utf-8'],
    'demo_short_input' => ['file' => 'demo_input_english.mp4', 'mime' => 'video/mp4'],
    'demo_short_hardsub' => ['file' => 'demo_output_hardsub_vi.mp4', 'mime' => 'video/mp4'],
    'demo_short_vtt' => ['file' => 'demo_output_subtitles.vtt', 'mime' => 'text/vtt; charset=utf-8'],
];

if ($demoDir === false || !isset($allowedAssets[$assetKey])) {
    http_response_code(404);
    die('Asset not found.');
}

$meta = $allowedAssets[$assetKey];
$targetPath = $demoDir . DIRECTORY_SEPARATOR . $meta['file'];
if (!is_file($targetPath)) {
    http_response_code(404);
    die('Asset file missing.');
}

$size = filesize($targetPath);
if ($size === false) {
    http_response_code(500);
    die('Cannot read asset size.');
}

header('Content-Type: ' . $meta['mime']);
header('Accept-Ranges: bytes');
header('Cache-Control: public, max-age=3600');

if (isset($_SERVER['HTTP_RANGE']) && preg_match('/bytes=(\d+)-(\d*)/', $_SERVER['HTTP_RANGE'], $matches)) {
    $start = (int) $matches[1];
    $end = $matches[2] !== '' ? min((int) $matches[2], $size - 1) : ($size - 1);
    if ($start > $end || $start >= $size) {
        http_response_code(416);
        header("Content-Range: bytes */{$size}");
        exit;
    }
    $length = $end - $start + 1;
    http_response_code(206);
    header("Content-Range: bytes {$start}-{$end}/{$size}");
    header("Content-Length: {$length}");
    $fp = fopen($targetPath, 'rb');
    if ($fp !== false) {
        fseek($fp, $start);
        $remaining = $length;
        while ($remaining > 0 && !feof($fp)) {
            $chunk = fread($fp, min(8192, $remaining));
            if ($chunk === false) {
                break;
            }
            echo $chunk;
            $remaining -= strlen($chunk);
        }
        fclose($fp);
    }
    exit;
}

header("Content-Length: {$size}");
readfile($targetPath);
exit;
