<?php
declare(strict_types=1);

$sample = (string) ($_GET['sample'] ?? '64s');
$samples = [
    '64s' => [
        'id' => 'vid_demo_64s',
        'ext' => 'mp4',
        'langs' => 'en,fr',
        'mp4' => 'demo_1min_64s_input.mp4',
        'srt' => 'demo_1min_64s_subtitles.srt',
        'vtt' => 'demo_1min_64s_subtitles.vtt',
    ],
    'short' => [
        'id' => 'vid_demo_short',
        'ext' => 'mp4',
        'langs' => 'en',
        'mp4' => 'demo_input_english.mp4',
        'srt' => 'demo_output_subtitles.srt',
        'vtt' => 'demo_output_subtitles.vtt',
    ],
];

if (!isset($samples[$sample])) {
    http_response_code(404);
    die('Không tìm thấy mẫu demo.');
}

$cfg = $samples[$sample];
$demoDir = realpath(__DIR__ . '/../demo-evidence');
$uploadDir = __DIR__ . '/uploads/';
if ($demoDir === false || (!is_dir($uploadDir) && !mkdir($uploadDir, 0777, true) && !is_dir($uploadDir))) {
    http_response_code(500);
    die('Không thể khởi tạo thư mục uploads.');
}

$files = [
    [$demoDir . DIRECTORY_SEPARATOR . $cfg['mp4'], $uploadDir . $cfg['id'] . '.' . $cfg['ext']],
    [$demoDir . DIRECTORY_SEPARATOR . $cfg['srt'], $uploadDir . $cfg['id'] . '.srt'],
    [$demoDir . DIRECTORY_SEPARATOR . $cfg['vtt'], $uploadDir . $cfg['id'] . '.vtt'],
];

foreach ($files as [$src, $dst]) {
    if (!is_file($src) || !copy($src, $dst)) {
        http_response_code(500);
        die('Không thể nạp dữ liệu demo vào trình biên tập.');
    }
}

header('Location: editor.php?id=' . rawurlencode($cfg['id']) . '&ext=' . rawurlencode($cfg['ext']) . '&langs=' . rawurlencode($cfg['langs']));
exit;
