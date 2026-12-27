<?php
declare(strict_types=1);

function assert_false(bool $condition, string $message): void
{
    if ($condition) {
        fwrite(STDERR, "[FAIL] {$message}\n");
        exit(1);
    }
    echo "[PASS] {$message}\n";
}

$index = file_get_contents(dirname(__DIR__) . DIRECTORY_SEPARATOR . 'index.php');
if ($index === false) {
    fwrite(STDERR, "[FAIL] Không thể đọc web-php/index.php\n");
    exit(1);
}

assert_false(
    str_contains($index, 'Ghi âm trực tiếp'),
    'Trang chủ không hiển thị tính năng ghi âm trực tiếp'
);
assert_false(
    str_contains($index, 'recordMicBtn') ||
    str_contains($index, 'MediaRecorder') ||
    str_contains($index, 'getUserMedia'),
    'Trang chủ không chứa mã tạo và điều khiển ghi âm từ micro'
);
assert_false(
    str_contains($index, 'mic-row') ||
    str_contains($index, 'mic-btn') ||
    str_contains($index, 'mic-preview'),
    'Trang chủ không còn CSS dành cho ghi âm trực tiếp'
);

echo "\nALL DIRECT RECORDING REMOVAL TESTS PASSED (3/3)\n";
