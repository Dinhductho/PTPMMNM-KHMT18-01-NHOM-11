<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/subtitle_style.php';

function assert_same(mixed $actual, mixed $expected, string $msg): void
{
    if ($actual !== $expected) {
        fwrite(STDERR, "[FAIL] {$msg}\n  Expected: " . var_export($expected, true) . "\n  Actual:   " . var_export($actual, true) . "\n");
        exit(1);
    }
    echo "[PASS] {$msg}\n";
}

function assert_true(bool $cond, string $msg): void
{
    if (!$cond) {
        fwrite(STDERR, "[FAIL] {$msg}\n");
        exit(1);
    }
    echo "[PASS] {$msg}\n";
}

$tempDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'subtitle_style_test_' . bin2hex(random_bytes(4));
mkdir($tempDir, 0777, true);

try {
    // 1. Kiểm tra giá trị mặc định
    assert_same(subtitle_style_defaults(), [
        'font_size' => 20,
        'text_color' => '#FFFFFF',
        'bg_color' => '#000000',
        'bg_opacity' => 70,
    ], 'Trả về đúng cấu hình mặc định');

    // 2. Kiểm tra clamp và chống input độc hại (injection)
    $sanitized = subtitle_style_normalize([
        'font_size' => '999',
        'text_color' => "red'; rm -rf /",
        'bg_color' => '#1e3a8a',
        'bg_opacity' => -20,
    ]);
    assert_same($sanitized, [
        'font_size' => 48,
        'text_color' => '#FFFFFF',
        'bg_color' => '#1E3A8A',
        'bg_opacity' => 0,
    ], 'Clamp cỡ chữ/độ trong và chặn chuỗi màu độc hại');

    // 3. Kiểm tra RGBA cho preview CSS
    assert_same(subtitle_style_to_rgba('#FFE600', 70), 'rgba(255, 230, 0, 0.7)', 'Chuyển #FFE600 (70%) -> rgba đúng');
    assert_same(subtitle_style_to_rgba('#000000', 0), 'rgba(0, 0, 0, 0)', 'Độ trong 0% -> alpha 0');
    assert_same(subtitle_style_to_rgba('#1E3A8A', 100), 'rgba(30, 58, 138, 1)', 'Độ trong 100% -> alpha 1');

    // 4. Kiểm tra chuyển đổi màu ASS (&HAABBGGRR, đảo ngược alpha & BGR)
    assert_same(subtitle_style_to_ass_color('#FF0000', 100), '&H000000FF', 'Màu đỏ RGB -> ASS BGR &H000000FF');
    assert_same(subtitle_style_to_ass_color('#00FF00', 50), '&H8000FF00', 'Màu xanh lá 50% -> ASS &H8000FF00');
    assert_same(subtitle_style_to_ass_color('#0000FF', 0), '&HFFFF0000', 'Màu xanh dương 0% -> ASS &HFFFF0000');

    // 5. Kiểm tra sinh force_style khi có nền (BorderStyle=3) và không nền (BorderStyle=1)
    $boxStyle = subtitle_style_to_ffmpeg_force_style([
        'font_size' => 24,
        'text_color' => '#FFE600',
        'bg_color' => '#1E3A8A',
        'bg_opacity' => 75,
    ]);
    assert_true(
        str_contains($boxStyle, 'FontSize=18')
        && str_contains($boxStyle, 'PrimaryColour=&H0000E6FF')
        && str_contains($boxStyle, 'OutlineColour=&H408A3A1E')
        && str_contains($boxStyle, 'BackColour=&H408A3A1E')
        && str_contains($boxStyle, 'BorderStyle=3'),
        'force_style sinh đúng hộp nền mờ BorderStyle=3 với màu BGR + alpha đảo'
    );

    $transparentStyle = subtitle_style_to_ffmpeg_force_style([
        'font_size' => 20,
        'text_color' => '#FFFFFF',
        'bg_color' => '#000000',
        'bg_opacity' => 0,
    ]);
    assert_true(
        str_contains($transparentStyle, 'BorderStyle=1')
        && str_contains($transparentStyle, 'PrimaryColour=&H00FFFFFF'),
        'force_style chuyển sang viền mảnh BorderStyle=1 khi độ trong nền = 0%'
    );

    // 6. Kiểm tra lưu/đọc JSON
    assert_true(subtitle_style_save($tempDir, 'vid_abc123', [
        'font_size' => 30,
        'text_color' => '#a7f3d0',
        'bg_color' => '#0f172a',
        'bg_opacity' => 60,
    ]), 'Lưu file .style.json thành công');

    assert_same(subtitle_style_load($tempDir, 'vid_abc123'), [
        'font_size' => 30,
        'text_color' => '#A7F3D0',
        'bg_color' => '#0F172A',
        'bg_opacity' => 60,
    ], 'Đọc lại đúng style đã lưu');

    echo "\nALL SUBTITLE STYLE TESTS PASSED (10/10)\n";
} finally {
    foreach (glob($tempDir . DIRECTORY_SEPARATOR . '*') ?: [] as $f) {
        @unlink($f);
    }
    @rmdir($tempDir);
}
