<?php
declare(strict_types=1);

/**
 * Subtitle Studio AI — Chuẩn hóa, lưu trữ và chuyển đổi style phụ đề
 * (cỡ chữ, màu chữ, màu nền, độ trong nền) đồng bộ giữa Preview HTML5
 * và bộ lọc FFmpeg libass (force_style).
 */

const SUBTITLE_STYLE_MIN_FONT_SIZE = 12;
const SUBTITLE_STYLE_MAX_FONT_SIZE = 48;
const SUBTITLE_STYLE_DEFAULT_FONT_SIZE = 20;
const SUBTITLE_STYLE_DEFAULT_TEXT_COLOR = '#FFFFFF';
const SUBTITLE_STYLE_DEFAULT_BG_COLOR = '#000000';
const SUBTITLE_STYLE_DEFAULT_BG_OPACITY = 70;

function subtitle_style_defaults(): array
{
    return [
        'font_size' => SUBTITLE_STYLE_DEFAULT_FONT_SIZE,
        'text_color' => SUBTITLE_STYLE_DEFAULT_TEXT_COLOR,
        'bg_color' => SUBTITLE_STYLE_DEFAULT_BG_COLOR,
        'bg_opacity' => SUBTITLE_STYLE_DEFAULT_BG_OPACITY,
    ];
}

function subtitle_style_normalize_hex(mixed $value, string $fallback): string
{
    if (!is_string($value)) {
        return $fallback;
    }
    $trimmed = trim($value);
    if (preg_match('/^#[0-9a-fA-F]{6}$/', $trimmed) === 1) {
        return strtoupper($trimmed);
    }
    return $fallback;
}

function subtitle_style_clamp_int(mixed $value, int $min, int $max, int $fallback): int
{
    if (is_int($value)) {
        $num = $value;
    } elseif (is_float($value) && is_finite($value)) {
        $num = (int) round($value);
    } elseif (is_string($value) && preg_match('/^-?\d+(?:\.\d+)?$/', trim($value)) === 1) {
        $num = (int) round((float) trim($value));
    } else {
        return $fallback;
    }

    if ($num < $min) {
        return $min;
    }
    if ($num > $max) {
        return $max;
    }
    return $num;
}

function subtitle_style_normalize(array $input, ?array $base = null): array
{
    $defaults = $base ?? subtitle_style_defaults();

    return [
        'font_size' => subtitle_style_clamp_int(
            $input['font_size'] ?? null,
            SUBTITLE_STYLE_MIN_FONT_SIZE,
            SUBTITLE_STYLE_MAX_FONT_SIZE,
            (int) ($defaults['font_size'] ?? SUBTITLE_STYLE_DEFAULT_FONT_SIZE)
        ),
        'text_color' => subtitle_style_normalize_hex(
            $input['text_color'] ?? null,
            (string) ($defaults['text_color'] ?? SUBTITLE_STYLE_DEFAULT_TEXT_COLOR)
        ),
        'bg_color' => subtitle_style_normalize_hex(
            $input['bg_color'] ?? null,
            (string) ($defaults['bg_color'] ?? SUBTITLE_STYLE_DEFAULT_BG_COLOR)
        ),
        'bg_opacity' => subtitle_style_clamp_int(
            $input['bg_opacity'] ?? null,
            0,
            100,
            (int) ($defaults['bg_opacity'] ?? SUBTITLE_STYLE_DEFAULT_BG_OPACITY)
        ),
    ];
}

function subtitle_style_hex_to_rgb(string $hex): array
{
    $clean = subtitle_style_normalize_hex($hex, '#000000');
    return [
        hexdec(substr($clean, 1, 2)),
        hexdec(substr($clean, 3, 2)),
        hexdec(substr($clean, 5, 2)),
    ];
}

function subtitle_style_to_rgba(string $hex, int $opacityPercent): string
{
    [$r, $g, $b] = subtitle_style_hex_to_rgb($hex);
    $clamped = subtitle_style_clamp_int($opacityPercent, 0, 100, SUBTITLE_STYLE_DEFAULT_BG_OPACITY);
    $alpha = round($clamped / 100, 2);
    return sprintf('rgba(%d, %d, %d, %s)', $r, $g, $b, rtrim(rtrim(number_format($alpha, 2, '.', ''), '0'), '.') ?: '0');
}

/**
 * Chuyển #RRGGBB + opacity (0..100%) sang định dạng màu ASS/SSA (&HAABBGGRR).
 * Trong ASS: AA = 00 là đặc 100%, AA = FF là trong suốt 100% (đảo ngược với CSS),
 * và thứ tự kênh màu là BGR thay vì RGB.
 */
function subtitle_style_to_ass_color(string $hex, int $opacityPercent = 100): string
{
    [$r, $g, $b] = subtitle_style_hex_to_rgb($hex);
    $clamped = subtitle_style_clamp_int($opacityPercent, 0, 100, 100);
    $assAlpha = (int) round((1 - ($clamped / 100)) * 255);
    $assAlpha = max(0, min(255, $assAlpha));
    return sprintf('&H%02X%02X%02X%02X', $assAlpha, $b, $g, $r);
}

/**
 * Sinh chuỗi force_style an toàn cho bộ lọc FFmpeg subtitles=...:force_style='...'.
 * Toàn bộ giá trị đều xuất phát từ số nguyên đã clamp và mã hex đã kiểm định regex.
 */
function subtitle_style_to_ffmpeg_force_style(array $style): string
{
    $norm = subtitle_style_normalize($style);
    // Quy đổi cỡ chữ CSS (12..48px) sang hệ tọa độ ASS PlayResY=288 của SRT
    $assFontSize = max(10, min(40, (int) round($norm['font_size'] * 0.75)));
    $primaryColour = subtitle_style_to_ass_color($norm['text_color'], 100);

    if ($norm['bg_opacity'] > 0) {
        $boxColour = subtitle_style_to_ass_color($norm['bg_color'], $norm['bg_opacity']);
        // libass dùng OutlineColour cho nền hộp khi BorderStyle=3; đồng bộ cả BackColour để tương thích mọi bản FFmpeg
        return implode(',', [
            'FontSize=' . $assFontSize,
            'PrimaryColour=' . $primaryColour,
            'OutlineColour=' . $boxColour,
            'BackColour=' . $boxColour,
            'BorderStyle=3',
            'Outline=3',
            'Shadow=0',
        ]);
    }

    // Khi nền trong suốt hoàn toàn (0%): dùng viền mảnh tối để chữ luôn dễ đọc trên khung hình sáng
    return implode(',', [
        'FontSize=' . $assFontSize,
        'PrimaryColour=' . $primaryColour,
        'OutlineColour=&H00000000',
        'BackColour=&H80000000',
        'BorderStyle=1',
        'Outline=1.5',
        'Shadow=1',
    ]);
}

function subtitle_style_path(string $uploadDir, string $id): string
{
    $safeId = preg_replace('/[^a-zA-Z0-9_]/', '', $id) ?? '';
    return rtrim($uploadDir, '/\\') . DIRECTORY_SEPARATOR . $safeId . '.style.json';
}

function subtitle_style_load(string $uploadDir, string $id): array
{
    $defaults = subtitle_style_defaults();
    $safeId = preg_replace('/[^a-zA-Z0-9_]/', '', $id) ?? '';
    if ($safeId === '') {
        return $defaults;
    }
    $path = subtitle_style_path($uploadDir, $safeId);
    if (!is_file($path)) {
        return $defaults;
    }
    $raw = @file_get_contents($path);
    if (!is_string($raw) || trim($raw) === '') {
        return $defaults;
    }
    $decoded = json_decode($raw, true);
    if (!is_array($decoded)) {
        return $defaults;
    }
    return subtitle_style_normalize($decoded, $defaults);
}

function subtitle_style_save(string $uploadDir, string $id, array $style): bool
{
    $safeId = preg_replace('/[^a-zA-Z0-9_]/', '', $id) ?? '';
    if ($safeId === '') {
        return false;
    }
    $norm = subtitle_style_normalize($style);
    $json = json_encode($norm, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
    if ($json === false) {
        return false;
    }
    $path = subtitle_style_path($uploadDir, $safeId);
    return file_put_contents($path, $json . "\n") !== false;
}
