<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/subtitle_style.php';

auth_send_nocache_headers();
$currentUser = auth_current_user();
$isAdmin = auth_is_admin($currentUser);
analytics_track_visit('editor.php', $currentUser);

$allowedExtensions = ['mp4', 'mkv', 'avi', 'mov', 'webm', 'm4a', 'mp3', 'wav', 'ogg', 'aac'];
$audioOnlyExtensions = ['m4a', 'mp3', 'wav', 'ogg', 'aac'];
$id = preg_replace('/[^a-zA-Z0-9_]/', '', $_GET['id'] ?? '');
$ext = preg_replace('/[^a-zA-Z0-9]/', '', strtolower($_GET['ext'] ?? 'mp4'));
$isAudioOnly = in_array($ext, $audioOnlyExtensions, true);
$langs = preg_replace('/[^a-zA-Z0-9_, -]/', '', $_GET['langs'] ?? '');
$elapsed = preg_replace('/[^0-9.]/', '', $_GET['elapsed'] ?? '');
$saved = isset($_GET['saved']) && $_GET['saved'] === '1';

$srtFile = __DIR__ . "/uploads/{$id}.srt";
$videoFile = __DIR__ . "/uploads/{$id}.{$ext}";

if ($id === '' || !in_array($ext, $allowedExtensions, true) || !file_exists($srtFile) || !file_exists($videoFile)) {
    http_response_code(404);
    die("Không tìm thấy dữ liệu phụ đề.");
}

$rawSrt = trim((string) file_get_contents($srtFile));
$blocks = $rawSrt !== '' ? (preg_split('/\R\R+/', $rawSrt) ?: []) : [];
$subtitles = [];

foreach ($blocks as $block) {
    $lines = preg_split('/\R/', trim($block)) ?: [];
    if (count($lines) >= 3) {
        $index = trim($lines[0]);
        $timeRange = trim($lines[1]);
        $text = implode("\n", array_slice($lines, 2));

        $startSeconds = 0.0;
        $endSeconds = 0.0;
        if (preg_match('/(\d{2}):(\d{2}):(\d{2}),(\d{3})\s*-->\s*(\d{2}):(\d{2}):(\d{2}),(\d{3})/', $timeRange, $match)) {
            $startSeconds = (float) ($match[1] * 3600 + $match[2] * 60 + $match[3]) + ((int) $match[4] / 1000);
            $endSeconds = (float) ($match[5] * 3600 + $match[6] * 60 + $match[7]) + ((int) $match[8] / 1000);
        }

        $tagType = 'speech';
        if (strpos($text, '♪') !== false || stripos($text, '[Âm nhạc') !== false) {
            $tagType = 'music';
        } elseif (stripos($text, '[Tiếng động vật') !== false) {
            $tagType = 'animal';
        }

        $subtitles[] = [
            'index' => $index,
            'time' => $timeRange,
            'text' => $text,
            'start_sec' => $startSeconds,
            'end_sec' => $endSeconds,
            'tag_type' => $tagType,
        ];
    }
}
$totalCues = count($subtitles);
$subtitleStyle = subtitle_style_load(__DIR__ . '/uploads', $id);
$exportUrl = 'export_video.php?id=' . rawurlencode($id) . '&ext=' . rawurlencode($ext);
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Subtitle Studio Editor — Chỉnh Sửa &amp; Xuất Video Hardsub</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Onest:wght@400;500&family=JetBrains+Mono:wght@400;500&display=swap" rel="stylesheet">
    <script type="importmap">{ "imports": { "lenis": "https://unpkg.com/lenis@1.3.19/dist/lenis.mjs" } }</script>
    <style>
        :root {
            /* Flowstate Dark Glass Tokens over ThreeUI Flow Field */
            --hero-base: #0a0a0a;
            --scrim: rgba(10, 10, 10, 0.22);
            --scrim-strong: rgba(10, 10, 10, 0.42);
            --scrim-soft: rgba(10, 10, 10, 0.04);
            --action-inverse: #ffffff;
            --action-inverse-fg: #2f2f33;

            --glass-bg: rgba(10, 12, 24, 0.56);
            --glass-bg-soft: rgba(255, 255, 255, 0.06);
            --glass-bg-strong: rgba(10, 12, 24, 0.88);
            --glass-blur: blur(18px);
            --glass-highlight: inset 0 1px 0 rgba(255, 255, 255, 0.14);

            --hg-white: rgba(255, 255, 255, 0.08);
            --hg-mist: rgba(255, 255, 255, 0.06);
            --hg-ink: #eef0f6;
            --hg-body: rgba(238, 240, 246, 0.88);
            --hg-muted: #b9becf;
            --hg-teal-dark: #2f2f33;
            --hg-cyan: #67e8f9;
            --hg-cyan-soft: rgba(103, 232, 249, 0.14);
            --hg-mint: rgba(16, 185, 129, 0.18);
            --hg-dark-green: #a7f3d0;
            --hg-gray-cloud: rgba(255, 255, 255, 0.14);
            --hg-border: rgba(255, 255, 255, 0.16);
            --hg-border-strong: rgba(255, 255, 255, 0.28);
            --hg-danger: #fca5a5;
            --hg-danger-soft: rgba(220, 38, 38, 0.22);
            --hg-warn-bg: rgba(245, 158, 11, 0.18);
            --hg-warn-text: #fde68a;
            --hg-warn-border: rgba(252, 211, 77, 0.4);
            --hg-music-bg: rgba(168, 85, 247, 0.2);
            --hg-music-text: #e9d5ff;
            --hg-music-border: rgba(216, 180, 254, 0.4);
            --hg-animal-bg: rgba(245, 158, 11, 0.18);
            --hg-animal-text: #fde68a;
            --hg-animal-border: rgba(252, 211, 77, 0.4);
            --hg-ring: rgba(255, 255, 255, 0.7);

            --font-display: 'Onest', system-ui, -apple-system, sans-serif;
            --font-sans: 'Onest', system-ui, -apple-system, 'Segoe UI', sans-serif;
            --font-mono: 'JetBrains Mono', Consolas, monospace;
            --radius-sm: 10px;
            --radius-md: 16px;
            --radius-lg: 22px;
            --shadow-card: 0 20px 48px rgba(0, 0, 0, 0.42), var(--glass-highlight);
            --transition-fast: 150ms cubic-bezier(0.2, 0, 0, 1);
            --spring-bounce: cubic-bezier(0.2, 0, 0, 1);
            --spring-smooth: cubic-bezier(0.2, 0, 0, 1);
        }

        *, *::before, *::after {
            box-sizing: border-box;
        }

        html {
            scroll-padding-top: 96px;
        }

        body {
            font-family: var(--font-sans);
            background-color: var(--hero-base);
            color: var(--hg-ink);
            margin: 0;
            min-height: 100dvh;
            padding: 16px 24px 28px;
            line-height: 1.5;
            -webkit-font-smoothing: antialiased;
        }

        .fluid-canvas {
            position: fixed;
            inset: 0;
            width: 100%;
            height: 100%;
            z-index: 0;
            pointer-events: none;
            display: block;
        }
        .bg-video-scrim {
            position: fixed;
            inset: 0;
            z-index: 0;
            pointer-events: none;
            background: radial-gradient(
                115% 95% at 50% 46%,
                var(--scrim-strong) 0%,
                var(--scrim-strong) 24%,
                var(--scrim) 52%,
                var(--scrim-soft) 100%
            );
        }
        .page-shell {
            position: relative;
            z-index: 1;
            max-width: 1320px;
            margin: 0 auto;
        }

        .sr-only {
            position: absolute;
            width: 1px;
            height: 1px;
            padding: 0;
            margin: -1px;
            overflow: hidden;
            clip: rect(0, 0, 0, 0);
            white-space: nowrap;
            border: 0;
        }

        .skip-link {
            position: absolute;
            left: -9999px;
            top: 12px;
            background: var(--hg-teal-dark);
            color: var(--hg-cyan);
            padding: 10px 16px;
            border-radius: var(--radius-sm);
            font-weight: 700;
            font-size: 14px;
            text-decoration: none;
            z-index: 200;
        }
        .skip-link:focus {
            left: 16px;
            outline: 2px solid var(--hg-ring);
            outline-offset: 2px;
        }

        .topbar {
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 12px;
            background: var(--glass-bg);
            backdrop-filter: var(--glass-blur);
            -webkit-backdrop-filter: var(--glass-blur);
            border: 1px solid var(--hg-border);
            border-radius: 9999px;
            padding: 10px 18px;
            margin-bottom: 18px;
            box-shadow: 0 12px 34px rgba(2, 8, 23, 0.28), var(--glass-highlight);
        }

        .brand {
            display: flex;
            align-items: center;
            flex-wrap: wrap;
            gap: 12px;
        }

        .back-link {
            display: inline-flex;
            align-items: center;
            gap: 7px;
            min-height: 42px;
            color: var(--hg-ink);
            text-decoration: none;
            font-size: 13.5px;
            font-weight: 700;
            background: rgba(255, 255, 255, 0.12);
            border: 1px solid var(--hg-border);
            padding: 8px 14px;
            border-radius: 9999px;
            position: relative;
            overflow: hidden;
            box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.3);
            transition: transform 280ms var(--spring-bounce), background-color var(--transition-fast), border-color var(--transition-fast), box-shadow 220ms ease;
        }
        .back-link:hover {
            background: rgba(255, 255, 255, 0.22);
            border-color: var(--hg-cyan);
            transform: translateY(-2px) scale(1.03);
            box-shadow: 0 8px 20px rgba(0, 210, 255, 0.22), inset 0 1px 0 rgba(255, 255, 255, 0.45);
        }
        .back-link:active {
            transform: scale(0.94);
        }
        .back-link:focus-visible {
            outline: 2px solid var(--hg-ring);
            outline-offset: 2px;
        }
        .back-link svg {
            width: 16px;
            height: 16px;
            flex-shrink: 0;
            transition: transform 260ms var(--spring-bounce);
        }
        .back-link:hover svg {
            transform: translateX(-3px);
        }

        .brand h1 {
            margin: 0;
            font-family: var(--font-display);
            font-size: 18px;
            font-weight: 700;
            letter-spacing: -0.02em;
            color: #FFFFFF;
            text-shadow: 0 1px 8px rgba(0, 0, 0, 0.3);
        }

        .stats {
            display: flex;
            gap: 8px;
            flex-wrap: wrap;
            align-items: center;
        }

        .pill {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            background: rgba(255, 255, 255, 0.12);
            border: 1px solid var(--hg-border);
            padding: 6px 12px;
            border-radius: 9999px;
            font-size: 12.5px;
            font-weight: 600;
            color: var(--hg-body);
            font-variant-numeric: tabular-nums;
            backdrop-filter: blur(12px);
        }

        .pill-dirty {
            display: none;
            background: var(--hg-warn-bg);
            border-color: var(--hg-warn-border);
            color: var(--hg-warn-text);
        }
        .pill-dirty.visible {
            display: inline-flex;
        }
        .pill-dirty svg {
            width: 14px;
            height: 14px;
        }

        .toast {
            display: flex;
            align-items: center;
            gap: 10px;
            background: var(--hg-mint);
            backdrop-filter: blur(16px);
            -webkit-backdrop-filter: blur(16px);
            border: 1px solid rgba(167, 243, 208, 0.45);
            color: var(--hg-dark-green);
            padding: 12px 16px;
            border-radius: var(--radius-md);
            margin-bottom: 16px;
            font-size: 14px;
            font-weight: 600;
            box-shadow: 0 10px 26px rgba(2, 8, 23, 0.25), var(--glass-highlight);
        }
        .toast.hidden {
            display: none;
        }
        .toast svg {
            width: 18px;
            height: 18px;
            flex-shrink: 0;
        }

        .workspace {
            display: grid;
            grid-template-columns: minmax(0, 1fr) minmax(0, 1.08fr);
            gap: 20px;
            align-items: stretch;
        }

        .left-column {
            display: flex;
            flex-direction: column;
            gap: 16px;
            min-width: 0;
            height: calc(100dvh - 110px);
            position: sticky;
            top: 16px;
        }

        .video-panel,
        .style-panel,
        .editor-panel,
        .nyan-companion-card {
            background: var(--glass-bg);
            backdrop-filter: var(--glass-blur);
            -webkit-backdrop-filter: var(--glass-blur);
            border: 1px solid var(--hg-border);
            border-radius: var(--radius-lg);
            padding: 18px;
            box-shadow: var(--shadow-card);
            min-width: 0;
        }

        .video-panel {
            flex-shrink: 0;
        }

        /* Bảng điều chỉnh giao diện phụ đề (Liquid Glass) */
        .style-panel {
            flex-shrink: 0;
            padding: 14px 16px;
        }
        .style-panel-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            flex-wrap: wrap;
        }
        .style-panel-title {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            margin: 0;
            font-family: var(--font-display);
            font-size: 14.5px;
            font-weight: 700;
            color: #FFFFFF;
        }
        .style-panel-title svg {
            width: 17px;
            height: 17px;
            color: var(--hg-cyan);
            flex-shrink: 0;
        }
        .style-panel-actions {
            display: inline-flex;
            align-items: center;
            gap: 8px;
        }
        .style-mini-btn {
            min-height: 30px;
            padding: 4px 10px;
            border-radius: 9999px;
            border: 1px solid var(--hg-border);
            background: rgba(255, 255, 255, 0.12);
            color: var(--hg-ink);
            font-family: inherit;
            font-size: 12px;
            font-weight: 600;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            gap: 5px;
            transition: background-color var(--transition-fast), border-color var(--transition-fast), transform 220ms var(--spring-bounce);
        }
        .style-mini-btn:hover {
            background: rgba(255, 255, 255, 0.22);
            border-color: var(--hg-cyan);
            transform: translateY(-1px);
        }
        .style-mini-btn:focus-visible {
            outline: 2px solid var(--hg-ring);
            outline-offset: 2px;
        }
        .style-mini-btn svg {
            width: 13px;
            height: 13px;
            transition: transform 220ms ease;
        }
        .style-panel.collapsed .style-toggle-icon {
            transform: rotate(-90deg);
        }
        .style-panel.collapsed .style-panel-body {
            display: none;
        }
        .style-panel-body {
            margin-top: 12px;
            display: flex;
            flex-direction: column;
            gap: 11px;
        }
        .style-preview-stage {
            min-height: 54px;
            padding: 10px 14px;
            border-radius: var(--radius-md);
            background: linear-gradient(135deg, rgba(15, 23, 42, 0.72) 0%, rgba(14, 116, 144, 0.36) 55%, rgba(88, 28, 135, 0.36) 100%);
            border: 1px solid rgba(255, 255, 255, 0.18);
            display: flex;
            align-items: center;
            justify-content: center;
            text-align: center;
            overflow: hidden;
        }
        .style-preview-text {
            display: inline-block;
            padding: 4px 12px;
            border-radius: 6px;
            font-weight: 600;
            line-height: 1.35;
            max-width: 100%;
            word-break: break-word;
            transition: color 90ms linear, background-color 90ms linear, font-size 90ms linear;
        }
        .style-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 10px 14px;
        }
        .style-control {
            display: flex;
            flex-direction: column;
            gap: 5px;
            min-width: 0;
        }
        .style-label-row {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 8px;
            font-size: 12.5px;
            font-weight: 600;
            color: var(--hg-body);
        }
        .style-value-badge {
            font-family: var(--font-mono);
            font-size: 11.5px;
            font-weight: 600;
            color: #A5F3FC;
            background: rgba(0, 210, 255, 0.14);
            border: 1px solid rgba(0, 210, 255, 0.32);
            padding: 1px 7px;
            border-radius: 9999px;
            font-variant-numeric: tabular-nums;
        }
        .style-range {
            width: 100%;
            height: 28px;
            margin: 0;
            accent-color: var(--hg-cyan);
            cursor: pointer;
        }
        .style-range:focus-visible {
            outline: 2px solid var(--hg-ring);
            outline-offset: 2px;
            border-radius: 6px;
        }
        .style-color-row {
            display: flex;
            align-items: center;
            gap: 8px;
            flex-wrap: wrap;
        }
        .style-color-input {
            width: 34px;
            height: 30px;
            padding: 2px;
            border: 1px solid var(--hg-border-strong);
            border-radius: 8px;
            background: rgba(8, 20, 38, 0.55);
            cursor: pointer;
            flex-shrink: 0;
        }
        .style-color-input:focus-visible {
            outline: 2px solid var(--hg-ring);
            outline-offset: 2px;
        }
        .style-swatches {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            flex-wrap: wrap;
        }
        .style-swatch {
            width: 22px;
            height: 22px;
            border-radius: 9999px;
            border: 1.5px solid rgba(255, 255, 255, 0.45);
            cursor: pointer;
            padding: 0;
            transition: transform 180ms var(--spring-bounce), border-color 140ms ease, box-shadow 140ms ease;
        }
        .style-swatch:hover {
            transform: scale(1.16);
        }
        .style-swatch.active {
            border-color: var(--hg-cyan);
            box-shadow: 0 0 0 2px rgba(0, 210, 255, 0.45);
            transform: scale(1.12);
        }
        .style-swatch:focus-visible {
            outline: 2px solid var(--hg-ring);
            outline-offset: 2px;
        }
        .export-style-summary {
            display: flex;
            align-items: center;
            gap: 8px;
            flex-wrap: wrap;
            background: rgba(8, 20, 38, 0.42);
            border: 1px solid rgba(255, 255, 255, 0.18);
            border-radius: var(--radius-sm);
            padding: 8px 12px;
            margin-bottom: 14px;
            font-size: 12.5px;
            color: var(--hg-body);
        }
        .export-style-summary strong {
            color: #A5F3FC;
            font-family: var(--font-mono);
            font-size: 12px;
        }

        .nyan-companion-card {
            flex: 1 1 auto;
            min-height: 112px;
            padding: 10px;
            display: flex;
            position: relative;
            overflow: hidden;
            transition: transform 300ms var(--spring-bounce), border-color var(--transition-fast);
        }
        .nyan-companion-card:hover {
            border-color: var(--hg-border-strong);
            transform: translateY(-2px);
        }
        .nyan-companion-media {
            width: 100%;
            height: 100%;
            border-radius: var(--radius-md);
            overflow: hidden;
            position: relative;
            background: #071429;
        }
        .nyan-companion-video {
            width: 100%;
            height: 100%;
            max-height: none;
            object-fit: cover;
            object-position: center;
            display: block;
            background: #071429;
        }
        .nyan-companion-pill {
            position: absolute;
            top: 10px;
            right: 10px;
            padding: 4px 10px;
            border-radius: 9999px;
            font-size: 11px;
            font-weight: 700;
            letter-spacing: 0.03em;
            color: #E0F2FE;
            background: rgba(8, 20, 38, 0.56);
            backdrop-filter: blur(12px);
            -webkit-backdrop-filter: blur(12px);
            border: 1px solid rgba(255, 255, 255, 0.25);
            pointer-events: none;
        }

        .video-frame {
            position: relative;
            background: #0F172A;
            border-radius: var(--radius-md);
            overflow: hidden;
        }

        .video-live-caption-wrap {
            position: absolute;
            left: 5%;
            right: 5%;
            bottom: 48px;
            display: flex;
            justify-content: center;
            pointer-events: none;
            z-index: 4;
        }
        .video-live-caption {
            display: inline-block;
            max-width: 100%;
            text-align: center;
            padding: 4px 12px;
            border-radius: 6px;
            font-weight: 600;
            line-height: 1.35;
            white-space: pre-line;
            word-break: break-word;
            opacity: 0;
            transition: opacity 90ms linear;
        }
        .video-live-caption.visible {
            opacity: 1;
        }

        video#player {
            width: 100%;
            max-height: 42vh;
            display: block;
            background: #000000;
        }
        video#player:focus-visible {
            outline: 2px solid var(--hg-ring);
            outline-offset: 2px;
        }

        .actions {
            margin-top: 14px;
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
        }

        .btn {
            min-height: 40px;
            padding: 8px 16px;
            text-decoration: none;
            border: 1px solid transparent;
            border-radius: 9999px;
            cursor: pointer;
            font-family: var(--font-sans);
            font-size: 13.5px;
            font-weight: 500;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            position: relative;
            overflow: hidden;
            transition: background-color var(--transition-fast), color var(--transition-fast), border-color var(--transition-fast), transform var(--transition-fast);
        }
        .btn::after,
        .back-link::after,
        .cue-seek-btn::after {
            content: "";
            position: absolute;
            top: 0;
            left: -130%;
            width: 75%;
            height: 100%;
            background: linear-gradient(110deg, transparent 0%, rgba(255, 255, 255, 0.34) 50%, transparent 100%);
            transform: skewX(-20deg);
            pointer-events: none;
            transition: left 620ms cubic-bezier(0.2, 0.8, 0.2, 1);
        }
        .btn:hover::after,
        .back-link:hover::after,
        .cue-seek-btn:hover::after {
            left: 140%;
        }
        .btn:hover {
            transform: translateY(-2.5px) scale(1.025);
        }
        .btn:active {
            transform: translateY(1px) scale(0.94);
        }
        .btn:focus-visible {
            outline: 2px solid var(--hg-ring);
            outline-offset: 2px;
        }
        .btn svg {
            width: 16px;
            height: 16px;
            flex-shrink: 0;
            transition: transform 260ms var(--spring-bounce);
        }
        .btn:hover svg {
            transform: scale(1.14) rotate(-4deg);
        }

        .btn-save {
            background: rgba(255, 255, 255, 0.16);
            color: #eef0f6;
            border-color: rgba(255, 255, 255, 0.28);
        }
        .btn-save:hover {
            background: rgba(255, 255, 255, 0.24);
            border-color: rgba(255, 255, 255, 0.42);
        }

        .btn-add {
            background: rgba(255, 255, 255, 0.08);
            color: var(--hg-ink);
            border-color: var(--hg-border);
        }
        .btn-add:hover {
            background: rgba(255, 255, 255, 0.15);
            border-color: var(--hg-border-strong);
        }

        .btn-srt {
            background: rgba(255, 255, 255, 0.08);
            color: var(--hg-ink);
            border-color: var(--hg-border);
        }
        .btn-srt:hover {
            border-color: var(--hg-border-strong);
            background: rgba(255, 255, 255, 0.15);
        }

        .btn-export {
            background: var(--action-inverse);
            color: var(--action-inverse-fg);
            box-shadow: 0 1px 2px rgba(0, 0, 0, 0.08);
        }
        .btn-export:hover {
            background: rgba(255, 255, 255, 0.85);
            color: var(--action-inverse-fg);
        }

        .btn-ghost {
            background: rgba(255, 255, 255, 0.08);
            color: var(--hg-ink);
            border-color: var(--hg-border);
        }
        .btn-ghost:hover {
            background: rgba(255, 255, 255, 0.15);
            border-color: var(--hg-border-strong);
        }

        .editor-panel {
            height: calc(100dvh - 110px);
            max-height: calc(100dvh - 110px);
            display: flex;
            flex-direction: column;
            background: var(--glass-bg);
        }

        .toolbar {
            display: flex;
            gap: 10px;
            align-items: center;
            margin-bottom: 12px;
        }

        .search-wrap {
            position: relative;
            flex: 1;
            min-width: 0;
        }

        .search-icon {
            position: absolute;
            left: 13px;
            top: 50%;
            transform: translateY(-50%);
            width: 16px;
            height: 16px;
            color: var(--hg-muted);
            pointer-events: none;
        }

        .search-box {
            width: 100%;
            min-height: 44px;
            background: rgba(8, 20, 38, 0.34);
            border: 1px solid var(--hg-border);
            color: var(--hg-ink);
            padding: 9px 12px 9px 38px;
            border-radius: 12px;
            font-family: inherit;
            font-size: 14px;
            transition: border-color var(--transition-fast), background-color var(--transition-fast);
        }
        .search-box::placeholder {
            color: var(--hg-muted);
        }
        .search-box:focus-visible {
            outline: 2px solid var(--hg-ring);
            outline-offset: 2px;
            border-color: var(--hg-cyan);
            background: rgba(8, 20, 38, 0.52);
        }

        .cue-list {
            overflow-y: auto;
            padding-right: 4px;
            flex: 1;
            scroll-padding-top: 12px;
        }

        .empty-search {
            display: none;
            text-align: center;
            padding: 28px 16px;
            background: var(--glass-bg-soft);
            border: 1px dashed var(--hg-border);
            border-radius: var(--radius-md);
            color: var(--hg-muted);
            font-size: 14px;
        }
        .empty-search.visible {
            display: block;
        }
        .empty-search button {
            margin-top: 10px;
        }

        .sub-item {
            background: var(--glass-bg-soft);
            border: 1px solid rgba(255, 255, 255, 0.24);
            border-radius: var(--radius-md);
            padding: 13px;
            margin-bottom: 10px;
            box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.28);
            transition: transform 260ms var(--spring-bounce), border-color var(--transition-fast), box-shadow var(--transition-fast), background var(--transition-fast);
        }
        .sub-item:hover {
            transform: translateY(-2px);
            border-color: rgba(255, 255, 255, 0.42);
        }
        .sub-item.is-just-added {
            animation: pillPopIn 380ms var(--spring-bounce) both;
        }
        .sub-item.active-cue {
            border-color: var(--hg-cyan);
            box-shadow: 0 0 0 2px rgba(0, 210, 255, 0.35), inset 0 1px 0 rgba(255, 255, 255, 0.45);
            background: linear-gradient(135deg, rgba(0, 210, 255, 0.22) 0%, rgba(12, 26, 48, 0.38) 100%);
        }
        .sub-item.has-invalid-time {
            border-color: var(--hg-danger);
        }

        .sub-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 8px;
            margin-bottom: 10px;
            flex-wrap: wrap;
        }

        .cue-meta {
            display: flex;
            align-items: center;
            flex-wrap: wrap;
            gap: 8px;
        }

        .cue-seek-btn {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            min-height: 36px;
            padding: 6px 11px;
            background: var(--hg-cyan-soft);
            border: 1px solid rgba(0, 210, 255, 0.48);
            color: #A5F3FC;
            border-radius: 9999px;
            font-family: var(--font-mono);
            font-size: 12.5px;
            font-weight: 700;
            font-variant-numeric: tabular-nums;
            cursor: pointer;
            position: relative;
            overflow: hidden;
            transition: transform 280ms var(--spring-bounce), background-color var(--transition-fast), border-color var(--transition-fast), color var(--transition-fast);
        }
        .cue-seek-btn:hover {
            background: var(--hg-cyan);
            border-color: var(--hg-cyan);
            color: var(--hg-teal-dark);
            transform: scale(1.06);
        }
        .cue-seek-btn:active {
            transform: scale(0.92);
        }
        .cue-seek-btn:focus-visible {
            outline: 2px solid var(--hg-ring);
            outline-offset: 2px;
        }
        .cue-seek-btn svg {
            width: 12px;
            height: 12px;
        }

        .tag-badge {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            font-size: 11.5px;
            padding: 3px 9px;
            border-radius: 9999px;
            font-weight: 700;
            white-space: nowrap;
        }
        .tag-badge svg {
            width: 13px;
            height: 13px;
            flex-shrink: 0;
        }
        .tag-music {
            background: var(--hg-music-bg);
            color: var(--hg-music-text);
            border: 1px solid var(--hg-music-border);
        }
        .tag-animal {
            background: var(--hg-animal-bg);
            color: var(--hg-animal-text);
            border: 1px solid var(--hg-animal-border);
        }

        .cue-controls {
            display: flex;
            align-items: center;
            gap: 8px;
            flex-wrap: wrap;
        }

        .time-input {
            width: 248px;
            max-width: 100%;
            min-height: 40px;
            font-family: var(--font-mono);
            font-variant-numeric: tabular-nums;
            background: rgba(8, 20, 38, 0.34);
            border: 1px solid var(--hg-border);
            color: var(--hg-ink);
            border-radius: var(--radius-sm);
            padding: 6px 10px;
            font-size: 13px;
            font-weight: 500;
        }
        .time-input:focus-visible {
            outline: 2px solid var(--hg-ring);
            outline-offset: 2px;
            border-color: var(--hg-cyan);
            background: rgba(8, 20, 38, 0.56);
        }

        .btn-del {
            min-width: 44px;
            min-height: 44px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            background: rgba(220, 38, 38, 0.14);
            border: 1px solid rgba(252, 165, 165, 0.35);
            color: var(--hg-danger);
            border-radius: var(--radius-sm);
            cursor: pointer;
            transition: transform 280ms var(--spring-bounce), background-color var(--transition-fast), border-color var(--transition-fast);
        }
        .btn-del:hover {
            background: var(--hg-danger-soft);
            border-color: var(--hg-danger);
            transform: scale(1.08);
        }
        .btn-del:active {
            transform: scale(0.91);
        }
        .btn-del svg {
            width: 16px;
            height: 16px;
            transition: transform 260ms var(--spring-bounce);
        }
        .btn-del:hover svg {
            transform: rotate(-10deg) scale(1.1);
        }
        .btn-del:focus-visible {
            outline: 2px solid var(--hg-ring);
            outline-offset: 2px;
        }

        .text-input {
            width: 100%;
            min-height: 58px;
            background: rgba(8, 20, 38, 0.34);
            border: 1px solid var(--hg-border);
            color: var(--hg-ink);
            border-radius: var(--radius-sm);
            padding: 9px 11px;
            font-size: 14.5px;
            line-height: 1.5;
            resize: vertical;
            font-family: inherit;
        }
        .text-input:focus-visible {
            outline: 2px solid var(--hg-ring);
            outline-offset: 2px;
            border-color: var(--hg-cyan);
            background: rgba(8, 20, 38, 0.56);
        }

        .field-error {
            display: none;
            margin-top: 6px;
            font-size: 12.5px;
            font-weight: 600;
            color: var(--hg-danger);
        }
        .sub-item.has-invalid-time .field-error {
            display: block;
        }

        /* Accessible Confirmation Modal */
        .modal-backdrop {
            position: fixed;
            inset: 0;
            background: rgba(4, 10, 22, 0.54);
            backdrop-filter: blur(8px);
            display: none;
            align-items: center;
            justify-content: center;
            padding: 16px;
            z-index: 1000;
        }
        .modal-backdrop.open {
            display: flex;
        }
        .modal-backdrop.open .modal-dialog {
            animation: modalSpringIn 360ms var(--spring-bounce) both;
        }

        .scroll-progress-track {
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            height: 3.5px;
            z-index: 9999;
            pointer-events: none;
            background: rgba(255, 255, 255, 0.06);
        }
        .scroll-progress-fill {
            width: 100%;
            height: 100%;
            transform-origin: left center;
            transform: scaleX(0);
            background: linear-gradient(90deg, #38BDF8 0%, #6EE7B7 50%, #F472B6 100%);
            box-shadow: 0 0 14px rgba(56, 228, 255, 0.85);
            transition: transform 90ms linear;
        }

        @keyframes pillPopIn {
            0% { opacity: 0; transform: translateY(10px) scale(0.94); }
            100% { opacity: 1; transform: translateY(0) scale(1); }
        }
        @keyframes modalSpringIn {
            0% { opacity: 0; transform: translateY(18px) scale(0.9); }
            100% { opacity: 1; transform: translateY(0) scale(1); }
        }
        @keyframes tapSparkleFly {
            0% { opacity: 1; transform: translate(-50%, -50%) scale(0.5) rotate(0deg); }
            65% { opacity: 0.95; }
            100% { opacity: 0; transform: translate(calc(-50% + var(--tx)), calc(-50% + var(--ty))) scale(1.15) rotate(var(--rot)); }
        }
        .tap-sparkle {
            position: fixed;
            z-index: 10000;
            pointer-events: none;
            width: var(--sz, 7px);
            height: var(--sz, 7px);
            border-radius: 9999px;
            background: var(--sp-color, #38BDF8);
            box-shadow: 0 0 10px var(--sp-color, #38BDF8);
            animation: tapSparkleFly 540ms cubic-bezier(0.16, 1, 0.3, 1) forwards;
        }

        .modal-dialog {
            width: 100%;
            max-width: 480px;
            background: var(--glass-bg-strong);
            backdrop-filter: blur(28px) saturate(190%);
            -webkit-backdrop-filter: blur(28px) saturate(190%);
            border: 1px solid var(--hg-border-strong);
            border-radius: var(--radius-lg);
            padding: 24px;
            box-shadow: 0 28px 68px rgba(2, 8, 23, 0.55), var(--glass-highlight);
        }

        .modal-header {
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            gap: 12px;
            margin-bottom: 10px;
        }

        .modal-title {
            margin: 0;
            font-family: var(--font-display);
            font-size: 18px;
            font-weight: 700;
            color: #FFFFFF;
            display: flex;
            align-items: center;
            gap: 9px;
        }
        .modal-title svg {
            width: 20px;
            height: 20px;
            color: var(--hg-cyan);
            flex-shrink: 0;
        }

        .modal-close {
            min-width: 40px;
            min-height: 40px;
            background: rgba(255, 255, 255, 0.12);
            border: 1px solid var(--hg-border);
            color: var(--hg-body);
            border-radius: var(--radius-sm);
            display: inline-flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            transition: transform 280ms var(--spring-bounce), background-color var(--transition-fast), border-color var(--transition-fast), color var(--transition-fast);
        }
        .modal-close:hover {
            color: #FFFFFF;
            background: rgba(255, 255, 255, 0.22);
            border-color: var(--hg-border-strong);
            transform: rotate(90deg) scale(1.06);
        }
        .modal-close:active {
            transform: scale(0.9);
        }
        .modal-close:focus-visible {
            outline: 2px solid var(--hg-ring);
            outline-offset: 2px;
        }
        .modal-close svg {
            width: 18px;
            height: 18px;
        }

        .modal-desc {
            margin: 0 0 14px;
            font-size: 14.5px;
            color: var(--hg-body);
        }

        .modal-warning {
            display: none;
            align-items: flex-start;
            gap: 8px;
            background: var(--hg-warn-bg);
            border: 1px solid var(--hg-warn-border);
            color: var(--hg-warn-text);
            padding: 10px 12px;
            border-radius: var(--radius-sm);
            font-size: 13px;
            font-weight: 500;
            margin-bottom: 16px;
        }
        .modal-warning.visible {
            display: flex;
        }
        .modal-warning svg {
            width: 16px;
            height: 16px;
            flex-shrink: 0;
            margin-top: 2px;
        }

        .modal-actions {
            display: flex;
            justify-content: flex-end;
            gap: 10px;
            flex-wrap: wrap;
        }

        @media (prefers-reduced-motion: reduce) {
            .back-link, .btn, .search-box, .sub-item, .cue-seek-btn, .btn-del, .modal-close {
                transition: none;
            }
            .btn::after, .back-link::after, .cue-seek-btn::after {
                display: none;
            }
            .sub-item.is-just-added, .modal-backdrop.open .modal-dialog {
                animation: none;
            }
        }

        @media (max-width: 960px) {
            .workspace {
                grid-template-columns: 1fr;
            }
            .left-column {
                position: static;
                height: auto;
            }
            .nyan-companion-card {
                flex: none;
                aspect-ratio: 16 / 9;
                min-height: 190px;
            }
            .editor-panel {
                height: auto;
                max-height: none;
            }
        }

        @media (max-width: 640px) {
            body {
                padding: 12px;
            }
            .topbar {
                border-radius: 20px;
                padding: 12px;
            }
            .video-panel,
            .style-panel,
            .editor-panel {
                padding: 12px;
                border-radius: 18px;
            }
            .style-grid {
                grid-template-columns: 1fr;
            }
            .actions .btn {
                flex: 1 1 calc(50% - 5px);
            }
            .cue-controls {
                width: 100%;
                justify-content: space-between;
            }
            .time-input {
                flex: 1;
                min-width: 0;
                font-size: 15px;
            }
            .text-input,
            .search-box {
                font-size: 16px;
            }
        }
    </style>
    <link rel="stylesheet" href="assets/flowstate-buttons.css">
    <link rel="stylesheet" href="assets/liquid-glass.css">
</head>
<body>
    <div class="scroll-progress-track" aria-hidden="true">
        <div class="scroll-progress-fill" id="scrollProgressFill"></div>
    </div>
    <canvas class="fluid-canvas" id="flowFieldCanvas" aria-hidden="true"></canvas>
    <canvas class="fluid-ink-overlay" id="fluidInkCanvas" aria-hidden="true"></canvas>
    <div class="bg-video-scrim" aria-hidden="true"></div>

    <a class="skip-link" href="#subForm">Chuyển tới danh sách phụ đề</a>

    <div class="page-shell">
        <header class="topbar">
            <div class="brand">
                <a href="index.php" class="back-link" id="backToUploadLink">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <line x1="19" y1="12" x2="5" y2="12"/>
                        <polyline points="12 19 5 12 12 5"/>
                    </svg>
                    Trang chủ
                </a>
                <h1 style="display:inline-flex;align-items:center;gap:9px;">
                    <svg viewBox="0 0 24 24" fill="none" style="width:22px;height:22px;color:#fff;" aria-hidden="true">
                        <path d="M2.5 9c2.5 0 2.5 4.2 5 4.2S10 9 12 9s2.5 4.2 5 4.2S19.5 9 21.5 9" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/>
                        <path d="M2.5 15c2.5 0 2.5 4.2 5 4.2S10 15 12 15s2.5 4.2 5 4.2S19.5 15 21.5 15" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" opacity="0.5"/>
                    </svg>
                    SubtitleAI Editor
                </h1>
            </div>
            <div class="stats">
                <?php if ($isAdmin): ?>
                    <a href="admin.php" class="pill" style="text-decoration: none;">
                        <strong style="color: #E9D5FF;">Quản trị Admin</strong>
                    </a>
                <?php endif; ?>
                <span class="pill" role="status" aria-atomic="true">
                    Tổng số dòng: <strong id="cueCountBadge"><?= (int) $totalCues ?></strong>
                </span>
                <span class="pill pill-dirty" id="unsavedPill" role="status" aria-live="polite">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <circle cx="12" cy="12" r="10"/>
                        <line x1="12" y1="8" x2="12" y2="12"/>
                        <line x1="12" y1="16" x2="12.01" y2="16"/>
                    </svg>
                    Chưa lưu thay đổi
                </span>
                <?php if ($langs !== ''): ?>
                    <span class="pill">Ngôn ngữ: <strong><?= htmlspecialchars($langs, ENT_QUOTES, 'UTF-8') ?></strong></span>
                <?php endif; ?>
                <?php if ($elapsed !== ''): ?>
                    <span class="pill">Xử lý AI: <strong><?= htmlspecialchars($elapsed, ENT_QUOTES, 'UTF-8') ?>s</strong></span>
                <?php endif; ?>
            </div>
        </header>

        <div id="statusToast" class="toast <?= $saved ? '' : 'hidden' ?>" role="status" aria-live="polite" aria-atomic="true">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <polyline points="20 6 9 17 4 12"/>
            </svg>
            <span id="statusToastText">
                <?= $saved ? 'Đã lưu và đồng bộ cặp tệp phụ đề .SRT &amp; .VTT thành công!' : '' ?>
            </span>
        </div>

        <main class="workspace">
            <div class="left-column">
            <section class="video-panel" aria-label="Xem trước media và thao tác chính">
                <div class="video-frame" style="<?= $isAudioOnly ? 'padding:22px 18px;display:flex;flex-direction:column;gap:14px;background:radial-gradient(circle at top right, rgba(0,195,255,0.22), rgba(6,20,40,0.86));' : '' ?>">
                    <?php if ($isAudioOnly): ?>
                        <div style="display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap;">
                            <span style="display:inline-flex;align-items:center;gap:6px;padding:4px 10px;border-radius:9999px;background:rgba(0,195,255,0.18);border:1px solid rgba(56,228,255,0.38);color:#A5F3FC;font-size:12px;font-weight:700;">
                                ÂM THANH • <?= htmlspecialchars(strtoupper($ext), ENT_QUOTES, 'UTF-8') ?>
                            </span>
                            <span style="font-size:12px;color:rgba(226,232,240,0.85);">Phụ đề đồng bộ trực tiếp theo mốc giây</span>
                        </div>
                        <div id="audioLiveCaption" aria-live="polite" style="min-height:66px;display:flex;align-items:center;justify-content:center;text-align:center;padding:12px 16px;border-radius:14px;background:rgba(4,18,36,0.68);border:1px solid rgba(255,255,255,0.16);color:#FFFFFF;font-size:15.5px;font-weight:600;line-height:1.45;">
                            Nhấn Phát để nghe và xem phụ đề tiếng Việt đồng bộ từng câu...
                        </div>
                        <audio id="player" controls style="width:100%;">
                            <source src="uploads/<?= htmlspecialchars($id . '.' . $ext, ENT_QUOTES, 'UTF-8') ?>">
                        </audio>
                    <?php else: ?>
                        <video id="player" controls>
                            <source src="uploads/<?= htmlspecialchars($id . '.' . $ext, ENT_QUOTES, 'UTF-8') ?>">
                            <track label="Tiếng Việt" kind="subtitles" srclang="vi"
                                   src="uploads/<?= htmlspecialchars($id . '.vtt?t=' . time(), ENT_QUOTES, 'UTF-8') ?>" default>
                        </video>
                        <div class="video-live-caption-wrap" aria-hidden="true">
                            <div id="videoLiveCaption" class="video-live-caption"></div>
                        </div>
                    <?php endif; ?>
                </div>
                <div class="actions">
                    <button type="submit" form="subForm" class="btn btn-save" id="saveBtn">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M19 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11l5 5v11a2 2 0 0 1-2 2z"/>
                            <polyline points="17 21 17 13 7 13 7 21"/>
                            <polyline points="7 3 7 8 15 8"/>
                        </svg>
                        Lưu thay đổi
                    </button>
                    <button type="button" class="btn btn-add" id="addCueBtn">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <line x1="12" y1="5" x2="12" y2="19"/>
                            <line x1="5" y1="12" x2="19" y2="12"/>
                        </svg>
                        Thêm dòng
                    </button>
                    <a href="uploads/<?= htmlspecialchars($id . '.srt', ENT_QUOTES, 'UTF-8') ?>" download class="btn btn-srt">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/>
                            <polyline points="7 10 12 15 17 10"/>
                            <line x1="12" y1="15" x2="12" y2="3"/>
                        </svg>
                        Tải file .SRT
                    </a>
                    <button type="button" class="btn btn-srt" id="downloadTxtBtn">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/>
                            <polyline points="14 2 14 8 20 8"/>
                            <line x1="16" y1="13" x2="8" y2="13"/>
                            <line x1="16" y1="17" x2="8" y2="17"/>
                        </svg>
                        Tải file .TXT
                    </button>
                    <?php if (!$isAudioOnly): ?>
                    <button type="button" class="btn btn-export" id="openExportModalBtn">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <polygon points="23 7 16 12 23 17 23 7"/>
                            <rect x="1" y="5" width="15" height="14" rx="2" ry="2"/>
                        </svg>
                        Xuất Video Hardsub
                    </button>
                    <?php endif; ?>
                </div>
            </section>

            <section class="style-panel" id="subtitleStylePanel" aria-label="Điều chỉnh giao diện phụ đề">
                <div class="style-panel-header">
                    <h2 class="style-panel-title">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <circle cx="13.5" cy="6.5" r=".5" fill="currentColor"/>
                            <circle cx="17.5" cy="10.5" r=".5" fill="currentColor"/>
                            <circle cx="8.5" cy="7.5" r=".5" fill="currentColor"/>
                            <circle cx="6.5" cy="12.5" r=".5" fill="currentColor"/>
                            <path d="M12 2C6.5 2 2 6.5 2 12s4.5 10 10 10c.926 0 1.648-.746 1.648-1.688 0-.437-.18-.835-.437-1.125-.29-.289-.438-.652-.438-1.125a1.64 1.64 0 0 1 1.668-1.668h1.996c3.051 0 5.555-2.503 5.555-5.554C21.965 6.012 17.461 2 12 2z"/>
                        </svg>
                        Tùy chỉnh giao diện phụ đề
                    </h2>
                    <div class="style-panel-actions">
                        <button type="button" class="style-mini-btn" id="resetStyleBtn" title="Khôi phục giao diện mặc định">
                            Đặt lại mặc định
                        </button>
                        <button type="button" class="style-mini-btn" id="toggleStylePanelBtn" aria-expanded="true" aria-controls="stylePanelBody" aria-label="Thu gọn hoặc mở rộng bảng tùy chỉnh phụ đề">
                            <svg class="style-toggle-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <polyline points="6 9 12 15 18 9"/>
                            </svg>
                        </button>
                    </div>
                </div>
                <div class="style-panel-body" id="stylePanelBody">
                    <div class="style-preview-stage" aria-live="polite">
                        <span id="stylePreviewText" class="style-preview-text">Xin chào! Xem trước phụ đề tiếng Việt</span>
                    </div>
                    <div class="style-grid">
                        <div class="style-control">
                            <div class="style-label-row">
                                <label for="subFontSizeInput">Cỡ chữ</label>
                                <span class="style-value-badge" id="subFontSizeValue"><?= (int) $subtitleStyle['font_size'] ?>px</span>
                            </div>
                            <input type="range" id="subFontSizeInput" class="style-range"
                                   min="<?= (int) SUBTITLE_STYLE_MIN_FONT_SIZE ?>"
                                   max="<?= (int) SUBTITLE_STYLE_MAX_FONT_SIZE ?>"
                                   step="1"
                                   value="<?= (int) $subtitleStyle['font_size'] ?>">
                        </div>

                        <div class="style-control">
                            <div class="style-label-row">
                                <label for="subBgOpacityInput">Độ trong nền</label>
                                <span class="style-value-badge" id="subBgOpacityValue"><?= (int) $subtitleStyle['bg_opacity'] ?>%</span>
                            </div>
                            <input type="range" id="subBgOpacityInput" class="style-range"
                                   min="0" max="100" step="5"
                                   value="<?= (int) $subtitleStyle['bg_opacity'] ?>">
                        </div>

                        <div class="style-control">
                            <div class="style-label-row">
                                <label for="subTextColorInput">Màu chữ</label>
                                <span class="style-value-badge" id="subTextColorValue"><?= htmlspecialchars($subtitleStyle['text_color'], ENT_QUOTES, 'UTF-8') ?></span>
                            </div>
                            <div class="style-color-row">
                                <input type="color" id="subTextColorInput" class="style-color-input"
                                       value="<?= htmlspecialchars($subtitleStyle['text_color'], ENT_QUOTES, 'UTF-8') ?>"
                                       aria-label="Chọn màu chữ phụ đề">
                                <div class="style-swatches" role="group" aria-label="Mẫu màu chữ nhanh">
                                    <button type="button" class="style-swatch" data-target="text_color" data-color="#FFFFFF" style="background:#FFFFFF" title="Trắng" aria-label="Màu chữ trắng"></button>
                                    <button type="button" class="style-swatch" data-target="text_color" data-color="#FFE600" style="background:#FFE600" title="Vàng" aria-label="Màu chữ vàng"></button>
                                    <button type="button" class="style-swatch" data-target="text_color" data-color="#00D2FF" style="background:#00D2FF" title="Cyan" aria-label="Màu chữ xanh cyan"></button>
                                    <button type="button" class="style-swatch" data-target="text_color" data-color="#A7F3D0" style="background:#A7F3D0" title="Xanh mint" aria-label="Màu chữ xanh mint"></button>
                                    <button type="button" class="style-swatch" data-target="text_color" data-color="#F472B6" style="background:#F472B6" title="Hồng" aria-label="Màu chữ hồng"></button>
                                </div>
                            </div>
                        </div>

                        <div class="style-control">
                            <div class="style-label-row">
                                <label for="subBgColorInput">Màu nền</label>
                                <span class="style-value-badge" id="subBgColorValue"><?= htmlspecialchars($subtitleStyle['bg_color'], ENT_QUOTES, 'UTF-8') ?></span>
                            </div>
                            <div class="style-color-row">
                                <input type="color" id="subBgColorInput" class="style-color-input"
                                       value="<?= htmlspecialchars($subtitleStyle['bg_color'], ENT_QUOTES, 'UTF-8') ?>"
                                       aria-label="Chọn màu nền phụ đề">
                                <div class="style-swatches" role="group" aria-label="Mẫu màu nền nhanh">
                                    <button type="button" class="style-swatch" data-target="bg_color" data-color="#000000" style="background:#000000" title="Đen" aria-label="Màu nền đen"></button>
                                    <button type="button" class="style-swatch" data-target="bg_color" data-color="#0F172A" style="background:#0F172A" title="Xanh đậm" aria-label="Màu nền xanh đậm"></button>
                                    <button type="button" class="style-swatch" data-target="bg_color" data-color="#1E3A8A" style="background:#1E3A8A" title="Xanh dương" aria-label="Màu nền xanh dương"></button>
                                    <button type="button" class="style-swatch" data-target="bg_color" data-color="#3B0764" style="background:#3B0764" title="Tím đậm" aria-label="Màu nền tím đậm"></button>
                                    <button type="button" class="style-swatch" data-target="bg_color" data-color="#FFFFFF" style="background:#FFFFFF" title="Trắng" aria-label="Màu nền trắng"></button>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </section>

            </div>

            <section class="editor-panel" aria-label="Biên tập từng dòng phụ đề">
                <div class="toolbar">
                    <div class="search-wrap">
                        <label for="searchInput" class="sr-only">Tìm nhanh nội dung phụ đề hoặc nhãn âm thanh</label>
                        <svg class="search-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <circle cx="11" cy="11" r="8"/>
                            <line x1="21" y1="21" x2="16.65" y2="16.65"/>
                        </svg>
                        <input type="search" id="searchInput" class="search-box"
                               placeholder="Tìm nội dung phụ đề, [Âm nhạc] hoặc [Tiếng động vật]...">
                    </div>
                </div>

                <div class="empty-search" id="emptySearchState" role="status">
                    <div>Không tìm thấy dòng phụ đề nào khớp với từ khóa đang tìm.</div>
                    <button type="button" class="btn btn-ghost" id="clearSearchBtn">Xóa bộ lọc tìm kiếm</button>
                </div>

                <form id="subForm" action="save.php" method="POST" class="cue-list" novalidate>
                    <input type="hidden" name="id" value="<?= htmlspecialchars($id, ENT_QUOTES, 'UTF-8') ?>">
                    <input type="hidden" name="ext" value="<?= htmlspecialchars($ext, ENT_QUOTES, 'UTF-8') ?>">
                    <input type="hidden" name="style_font_size" id="hiddenStyleFontSize" value="<?= (int) $subtitleStyle['font_size'] ?>">
                    <input type="hidden" name="style_text_color" id="hiddenStyleTextColor" value="<?= htmlspecialchars($subtitleStyle['text_color'], ENT_QUOTES, 'UTF-8') ?>">
                    <input type="hidden" name="style_bg_color" id="hiddenStyleBgColor" value="<?= htmlspecialchars($subtitleStyle['bg_color'], ENT_QUOTES, 'UTF-8') ?>">
                    <input type="hidden" name="style_bg_opacity" id="hiddenStyleBgOpacity" value="<?= (int) $subtitleStyle['bg_opacity'] ?>">
                    <?php foreach ($subtitles as $idx => $sub): ?>
                        <?php $cueNum = $idx + 1; ?>
                        <article class="sub-item"
                                 data-start="<?= (float) $sub['start_sec'] ?>"
                                 data-end="<?= (float) $sub['end_sec'] ?>">
                            <div class="sub-header">
                                <div class="cue-meta">
                                    <button type="button" class="cue-seek-btn"
                                            aria-label="Tua video tới dòng phụ đề số <?= $cueNum ?>">
                                        <svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                                            <polygon points="5 3 19 12 5 21 5 3"/>
                                        </svg>
                                        <span class="cue-num">#<?= htmlspecialchars((string) $sub['index'], ENT_QUOTES, 'UTF-8') ?></span>
                                    </button>
                                    <?php if ($sub['tag_type'] === 'music'): ?>
                                        <span class="tag-badge tag-music">
                                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                                <path d="M9 18V5l12-2v13"/>
                                                <circle cx="6" cy="18" r="3"/>
                                                <circle cx="18" cy="16" r="3"/>
                                            </svg>
                                            Âm nhạc
                                        </span>
                                    <?php elseif ($sub['tag_type'] === 'animal'): ?>
                                        <span class="tag-badge tag-animal">
                                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                                <polygon points="11 5 6 9 2 9 2 15 6 15 11 19 11 5"/>
                                                <path d="M15.54 8.46a5 5 0 0 1 0 7.07"/>
                                            </svg>
                                            Tiếng động vật
                                        </span>
                                    <?php endif; ?>
                                </div>
                                <div class="cue-controls">
                                    <label class="sr-only" for="time_<?= $cueNum ?>">Mốc thời gian dòng <?= $cueNum ?></label>
                                    <input type="text" id="time_<?= $cueNum ?>" class="time-input" name="times[]"
                                           value="<?= htmlspecialchars($sub['time'], ENT_QUOTES, 'UTF-8') ?>"
                                           pattern="\d{2}:\d{2}:\d{2},\d{3}\s*-->\s*\d{2}:\d{2}:\d{2},\d{3}">
                                    <button type="button" class="btn-del"
                                            aria-label="Xóa dòng phụ đề #<?= $cueNum ?>"
                                            title="Xóa dòng này">
                                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                            <polyline points="3 6 5 6 21 6"/>
                                            <path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6"/>
                                            <path d="M10 11v6"/>
                                            <path d="M14 11v6"/>
                                        </svg>
                                    </button>
                                </div>
                            </div>
                            <label class="sr-only" for="text_<?= $cueNum ?>">Nội dung phụ đề dòng <?= $cueNum ?></label>
                            <textarea id="text_<?= $cueNum ?>" class="text-input" name="texts[]"><?= htmlspecialchars($sub['text'], ENT_QUOTES, 'UTF-8') ?></textarea>
                            <div class="field-error" role="alert">Định dạng mốc thời gian phải theo mẫu <code>HH:MM:SS,mmm --&gt; HH:MM:SS,mmm</code>.</div>
                        </article>
                    <?php endforeach; ?>
                </form>
            </section>
        </main>
    </div>

    <!-- Modal xác nhận xuất video Hardsub -->
    <div id="exportModal" class="modal-backdrop" role="dialog" aria-modal="true" aria-labelledby="exportModalTitle" aria-describedby="exportModalDesc">
        <div class="modal-dialog">
            <div class="modal-header">
                <h2 class="modal-title" id="exportModalTitle">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <polygon points="23 7 16 12 23 17 23 7"/>
                        <rect x="1" y="5" width="15" height="14" rx="2" ry="2"/>
                    </svg>
                    Xác nhận xuất Video Hardsub
                </h2>
                <button type="button" class="modal-close" id="closeExportModalBtn" aria-label="Đóng hộp thoại">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <line x1="18" y1="6" x2="6" y2="18"/>
                        <line x1="6" y1="6" x2="18" y2="18"/>
                    </svg>
                </button>
            </div>
            <p class="modal-desc" id="exportModalDesc">
                FFmpeg sẽ gắn cứng phụ đề tiếng Việt vào video bằng cấu hình đa luồng tốc độ cao và tải về tệp MP4 mới.
            </p>
            <div class="export-style-summary" id="exportStyleSummary">
                <span>Kiểu phụ đề Hardsub:</span>
                <strong id="exportStyleSummaryText"></strong>
            </div>
            <div class="modal-warning" id="exportUnsavedWarning">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/>
                    <line x1="12" y1="9" x2="12" y2="13"/>
                    <line x1="12" y1="17" x2="12.01" y2="17"/>
                </svg>
                <span>Bạn đang có chỉnh sửa chưa lưu. Video Hardsub sẽ sử dụng bản phụ đề đã lưu gần nhất nếu bạn không lưu trước.</span>
            </div>
            <div class="modal-actions">
                <button type="button" class="btn btn-ghost" id="cancelExportBtn">Hủy</button>
                <button type="button" class="btn btn-save" id="saveBeforeExportBtn" style="display:none;">Lưu thay đổi ngay</button>
                <button type="button" class="btn btn-export" id="confirmExportBtn">Bắt đầu xuất MP4</button>
            </div>
        </div>
    </div>

    <script src="assets/flow-field.js"></script>
    <script src="assets/flowstate-fluid.js"></script>
    <script src="assets/flowstate-buttons.js" defer></script>
    <script type="module">
        import Lenis from "lenis";
        const lenis = new Lenis({ smoothWheel: true });
        function raf(t) {
            lenis.raf(t);
            requestAnimationFrame(raf);
        }
        requestAnimationFrame(raf);
    </script>
    <script>
        const flowFieldCanvas = document.getElementById('flowFieldCanvas');
        if (flowFieldCanvas && typeof mountFlowField === 'function') {
            mountFlowField(flowFieldCanvas, {
                speed: 1.00,
                size: 1.00,
                length: 1.00,
                density: 1.00,
                opacity: 1.00,
                hue: 0,
                saturation: 1.00,
                brightness: 1.00
            });
        }
        const fluidInkCanvas = document.getElementById('fluidInkCanvas');
        if (fluidInkCanvas && typeof fluidSimulation === 'function') {
            fluidSimulation(fluidInkCanvas, { interactiveOnly: true, overlay: true });
        }
        const EXPORT_URL = <?= json_encode($exportUrl, JSON_UNESCAPED_SLASHES) ?>;
        const VIDEO_ID = <?= json_encode($id, JSON_UNESCAPED_SLASHES) ?>;
        const SAVED_JUST_NOW = <?= $saved ? 'true' : 'false' ?>;
        const DEFAULT_SUBTITLE_STYLE = <?= json_encode(subtitle_style_defaults(), JSON_UNESCAPED_SLASHES) ?>;
        const INITIAL_SUBTITLE_STYLE = <?= json_encode($subtitleStyle, JSON_UNESCAPED_SLASHES) ?>;
        const HAS_SERVER_STYLE = <?= is_file(subtitle_style_path(__DIR__ . '/uploads', $id)) ? 'true' : 'false' ?>;
        const ALLOW_HARDSUB_EXPORT = true;
        const SRT_RANGE_RE = /^(\d{2}):(\d{2}):(\d{2}),(\d{3})\s*-->\s*(\d{2}):(\d{2}):(\d{2}),(\d{3})$/;

        const player = document.getElementById('player');
        const videoLiveCaption = document.getElementById('videoLiveCaption');
        const audioLiveCaption = document.getElementById('audioLiveCaption');
        const subtitleStylePanel = document.getElementById('subtitleStylePanel');
        const toggleStylePanelBtn = document.getElementById('toggleStylePanelBtn');
        const resetStyleBtn = document.getElementById('resetStyleBtn');
        const stylePreviewText = document.getElementById('stylePreviewText');
        const subFontSizeInput = document.getElementById('subFontSizeInput');
        const subFontSizeValue = document.getElementById('subFontSizeValue');
        const subTextColorInput = document.getElementById('subTextColorInput');
        const subTextColorValue = document.getElementById('subTextColorValue');
        const subBgColorInput = document.getElementById('subBgColorInput');
        const subBgColorValue = document.getElementById('subBgColorValue');
        const subBgOpacityInput = document.getElementById('subBgOpacityInput');
        const subBgOpacityValue = document.getElementById('subBgOpacityValue');
        const hiddenStyleFontSize = document.getElementById('hiddenStyleFontSize');
        const hiddenStyleTextColor = document.getElementById('hiddenStyleTextColor');
        const hiddenStyleBgColor = document.getElementById('hiddenStyleBgColor');
        const hiddenStyleBgOpacity = document.getElementById('hiddenStyleBgOpacity');
        const exportStyleSummaryText = document.getElementById('exportStyleSummaryText');
        const styleSwatches = Array.from(document.querySelectorAll('.style-swatch'));

        const STYLE_STORAGE_KEY = `subtitle_style_${VIDEO_ID}`;
        const STYLE_HEX_RE = /^#[0-9a-fA-F]{6}$/;

        function normalizeClientStyle(raw, fallback) {
            const base = fallback || DEFAULT_SUBTITLE_STYLE;
            const parsedSize = Number(raw?.font_size);
            const font_size = Number.isFinite(parsedSize)
                ? Math.min(48, Math.max(12, Math.round(parsedSize)))
                : base.font_size;
            const text_color = (typeof raw?.text_color === 'string' && STYLE_HEX_RE.test(raw.text_color.trim()))
                ? raw.text_color.trim().toUpperCase()
                : base.text_color;
            const bg_color = (typeof raw?.bg_color === 'string' && STYLE_HEX_RE.test(raw.bg_color.trim()))
                ? raw.bg_color.trim().toUpperCase()
                : base.bg_color;
            const parsedOpacity = Number(raw?.bg_opacity);
            const bg_opacity = Number.isFinite(parsedOpacity)
                ? Math.min(100, Math.max(0, Math.round(parsedOpacity)))
                : base.bg_opacity;
            return { font_size, text_color, bg_color, bg_opacity };
        }

        function hexToRgba(hex, opacityPercent) {
            const clean = STYLE_HEX_RE.test(hex) ? hex : '#000000';
            const r = parseInt(clean.slice(1, 3), 16);
            const g = parseInt(clean.slice(3, 5), 16);
            const b = parseInt(clean.slice(5, 7), 16);
            const a = Math.min(1, Math.max(0, opacityPercent / 100));
            return `rgba(${r}, ${g}, ${b}, ${Number(a.toFixed(2))})`;
        }

        function getInitialClientStyle() {
            const serverStyle = normalizeClientStyle(INITIAL_SUBTITLE_STYLE, DEFAULT_SUBTITLE_STYLE);
            if (SAVED_JUST_NOW || HAS_SERVER_STYLE) {
                try {
                    localStorage.setItem(STYLE_STORAGE_KEY, JSON.stringify(serverStyle));
                } catch (_) {}
                return serverStyle;
            }
            try {
                const cached = localStorage.getItem(STYLE_STORAGE_KEY);
                if (cached) {
                    return normalizeClientStyle(JSON.parse(cached), serverStyle);
                }
            } catch (_) {}
            return serverStyle;
        }

        let currentSubtitleStyle = getInitialClientStyle();

        function ensureDynamicCueStyleEl() {
            let el = document.getElementById('dynamicCueStyle');
            if (!el) {
                el = document.createElement('style');
                el.id = 'dynamicCueStyle';
                document.head.appendChild(el);
            }
            return el;
        }

        function syncNativeTrackMode() {
            if (!player || player.tagName !== 'VIDEO' || !player.textTracks || player.textTracks.length === 0) {
                return;
            }
            const isFs = document.fullscreenElement === player
                || document.webkitFullscreenElement === player;
            for (let i = 0; i < player.textTracks.length; i++) {
                player.textTracks[i].mode = isFs ? 'showing' : 'hidden';
            }
        }

        function applyCaptionElementStyle(el, style, scaleFactor) {
            if (!el) return;
            const bgRgba = hexToRgba(style.bg_color, style.bg_opacity);
            const scaledSize = Math.max(11, Math.round(style.font_size * (scaleFactor || 1)));
            el.style.fontSize = `${scaledSize}px`;
            el.style.color = style.text_color;
            el.style.backgroundColor = bgRgba;
            el.style.textShadow = style.bg_opacity < 35
                ? '0 1px 4px rgba(0, 0, 0, 0.92), 0 0 2px rgba(0, 0, 0, 0.98)'
                : 'none';
            el.style.border = style.bg_opacity === 0 ? 'none' : '';
        }

        function buildExportUrlWithStyle() {
            const url = new URL(EXPORT_URL, window.location.href);
            url.searchParams.set('font_size', String(currentSubtitleStyle.font_size));
            url.searchParams.set('text_color', currentSubtitleStyle.text_color);
            url.searchParams.set('bg_color', currentSubtitleStyle.bg_color);
            url.searchParams.set('bg_opacity', String(currentSubtitleStyle.bg_opacity));
            return url.pathname + url.search;
        }

        function applySubtitleStyle(style, persistLocal = true) {
            currentSubtitleStyle = normalizeClientStyle(style, DEFAULT_SUBTITLE_STYLE);
            const { font_size, text_color, bg_color, bg_opacity } = currentSubtitleStyle;
            const bgRgba = hexToRgba(bg_color, bg_opacity);

            if (subFontSizeInput) subFontSizeInput.value = String(font_size);
            if (subFontSizeValue) subFontSizeValue.textContent = `${font_size}px`;
            if (subTextColorInput) subTextColorInput.value = text_color.toLowerCase();
            if (subTextColorValue) subTextColorValue.textContent = text_color;
            if (subBgColorInput) subBgColorInput.value = bg_color.toLowerCase();
            if (subBgColorValue) subBgColorValue.textContent = bg_color;
            if (subBgOpacityInput) subBgOpacityInput.value = String(bg_opacity);
            if (subBgOpacityValue) subBgOpacityValue.textContent = `${bg_opacity}%`;

            if (hiddenStyleFontSize) hiddenStyleFontSize.value = String(font_size);
            if (hiddenStyleTextColor) hiddenStyleTextColor.value = text_color;
            if (hiddenStyleBgColor) hiddenStyleBgColor.value = bg_color;
            if (hiddenStyleBgOpacity) hiddenStyleBgOpacity.value = String(bg_opacity);

            styleSwatches.forEach((btn) => {
                const target = btn.dataset.target;
                const color = (btn.dataset.color || '').toUpperCase();
                btn.classList.toggle('active', currentSubtitleStyle[target] === color);
            });

            // Xem trước tức thì ở cả khung mẫu, video overlay và audio live caption
            applyCaptionElementStyle(stylePreviewText, currentSubtitleStyle, 1);
            applyCaptionElementStyle(videoLiveCaption, currentSubtitleStyle, 0.9);
            applyCaptionElementStyle(audioLiveCaption, currentSubtitleStyle, 1);

            // Áp dụng đồng thời cho ::cue khi người dùng xem toàn màn hình (Fullscreen)
            const cueTextShadow = bg_opacity < 35
                ? '0 1px 4px rgba(0, 0, 0, 0.95), 0 0 2px rgba(0, 0, 0, 0.98)'
                : 'none';
            ensureDynamicCueStyleEl().textContent = `
                video#player::cue {
                    font-size: ${font_size}px;
                    color: ${text_color};
                    background-color: ${bgRgba};
                    text-shadow: ${cueTextShadow};
                }
            `;

            if (exportStyleSummaryText) {
                exportStyleSummaryText.textContent = `Cỡ ${font_size}px • Chữ ${text_color} • Nền ${bg_color} (${bg_opacity}%)`;
            }

            if (persistLocal) {
                try {
                    localStorage.setItem(STYLE_STORAGE_KEY, JSON.stringify(currentSubtitleStyle));
                } catch (_) {}
            }
        }
        const subForm = document.getElementById('subForm');
        const searchInput = document.getElementById('searchInput');
        const emptySearchState = document.getElementById('emptySearchState');
        const clearSearchBtn = document.getElementById('clearSearchBtn');
        const cueCountBadge = document.getElementById('cueCountBadge');
        const unsavedPill = document.getElementById('unsavedPill');
        const statusToast = document.getElementById('statusToast');
        const statusToastText = document.getElementById('statusToastText');
        const addCueBtn = document.getElementById('addCueBtn');
        const backToUploadLink = document.getElementById('backToUploadLink');

        const exportModal = document.getElementById('exportModal');
        const openExportModalBtn = document.getElementById('openExportModalBtn');
        const closeExportModalBtn = document.getElementById('closeExportModalBtn');
        const cancelExportBtn = document.getElementById('cancelExportBtn');
        const confirmExportBtn = document.getElementById('confirmExportBtn');
        const saveBeforeExportBtn = document.getElementById('saveBeforeExportBtn');
        const exportUnsavedWarning = document.getElementById('exportUnsavedWarning');

        let isSubmittingSave = false;
        let lastFocusedBeforeModal = null;
        let nextCueUid = document.querySelectorAll('.sub-item').length + 1;

        function parseSrtRange(rangeStr) {
            const m = SRT_RANGE_RE.exec((rangeStr || '').trim());
            if (!m) return null;
            const start = (+m[1]) * 3600 + (+m[2]) * 60 + (+m[3]) + (+m[4]) / 1000;
            const end = (+m[5]) * 3600 + (+m[6]) * 60 + (+m[7]) + (+m[8]) / 1000;
            return { start, end };
        }

        function serializeFormState() {
            const items = Array.from(subForm.querySelectorAll('.sub-item'));
            return JSON.stringify({
                cues: items.map(item => ({
                    t: item.querySelector('.time-input').value,
                    x: item.querySelector('.text-input').value
                })),
                style: {
                    font_size: hiddenStyleFontSize ? hiddenStyleFontSize.value : String(currentSubtitleStyle.font_size),
                    text_color: hiddenStyleTextColor ? hiddenStyleTextColor.value : currentSubtitleStyle.text_color,
                    bg_color: hiddenStyleBgColor ? hiddenStyleBgColor.value : currentSubtitleStyle.bg_color,
                    bg_opacity: hiddenStyleBgOpacity ? hiddenStyleBgOpacity.value : String(currentSubtitleStyle.bg_opacity)
                }
            });
        }

        // Áp dụng style trước khi chụp snapshot ban đầu
        applySubtitleStyle(currentSubtitleStyle, false);
        const initialSnapshot = serializeFormState();
        let isDirty = false;

        function updateDirtyState() {
            isDirty = serializeFormState() !== initialSnapshot;
            unsavedPill.classList.toggle('visible', isDirty);
        }

        function reindexCues() {
            const items = subForm.querySelectorAll('.sub-item');
            items.forEach((item, index) => {
                const num = index + 1;
                const numEl = item.querySelector('.cue-num');
                const seekBtn = item.querySelector('.cue-seek-btn');
                const delBtn = item.querySelector('.btn-del');
                if (numEl) numEl.textContent = `#${num}`;
                if (seekBtn) seekBtn.setAttribute('aria-label', `Tua video tới dòng phụ đề số ${num}`);
                if (delBtn) delBtn.setAttribute('aria-label', `Xóa dòng phụ đề #${num}`);
            });
            cueCountBadge.textContent = String(items.length);
        }

        function seekVideo(seconds) {
            player.currentTime = Number.isFinite(seconds) ? seconds : 0;
            player.play().catch(() => {});
        }

        function syncCueTimes(item) {
            const input = item.querySelector('.time-input');
            const parsed = parseSrtRange(input.value);
            if (parsed) {
                item.dataset.start = String(parsed.start);
                item.dataset.end = String(parsed.end);
                item.classList.remove('has-invalid-time');
                input.setAttribute('aria-invalid', 'false');
                return true;
            }
            item.classList.add('has-invalid-time');
            input.setAttribute('aria-invalid', 'true');
            return false;
        }

        function attachCueHandlers(item) {
            const seekBtn = item.querySelector('.cue-seek-btn');
            const delBtn = item.querySelector('.btn-del');
            const timeInput = item.querySelector('.time-input');
            const textInput = item.querySelector('.text-input');

            seekBtn.addEventListener('click', () => {
                seekVideo(parseFloat(item.dataset.start || '0'));
            });

            delBtn.addEventListener('click', () => {
                item.remove();
                reindexCues();
                filterCues(searchInput.value);
                updateDirtyState();
            });

            timeInput.addEventListener('input', () => {
                if (item.classList.contains('has-invalid-time')) {
                    syncCueTimes(item);
                } else {
                    const parsed = parseSrtRange(timeInput.value);
                    if (parsed) {
                        item.dataset.start = String(parsed.start);
                        item.dataset.end = String(parsed.end);
                    }
                }
                updateDirtyState();
            });

            timeInput.addEventListener('blur', () => {
                if (timeInput.value.trim() !== '') {
                    syncCueTimes(item);
                }
            });

            textInput.addEventListener('input', () => {
                updateLiveCaption();
                updateDirtyState();
            });
        }

        document.querySelectorAll('.sub-item').forEach(attachCueHandlers);

        function updateLiveCaption() {
            const now = player ? (player.currentTime || 0) : 0;
            const activeTexts = [];
            document.querySelectorAll('.sub-item').forEach(item => {
                const s = parseFloat(item.dataset.start || '0');
                const e = parseFloat(item.dataset.end || '0');
                const isActive = now >= s && now <= e;
                item.classList.toggle('active-cue', isActive);
                if (isActive) {
                    const txt = (item.querySelector('.text-input')?.value || '').trim();
                    if (txt) activeTexts.push(txt);
                }
            });
            const joined = activeTexts.join('\n');
            if (videoLiveCaption) {
                const isFs = document.fullscreenElement === player
                    || document.webkitFullscreenElement === player;
                if (joined && !isFs) {
                    videoLiveCaption.textContent = joined;
                    videoLiveCaption.classList.add('visible');
                } else {
                    videoLiveCaption.textContent = '';
                    videoLiveCaption.classList.remove('visible');
                }
            }
            if (audioLiveCaption) {
                audioLiveCaption.textContent = activeTexts.length
                    ? activeTexts.join(' ')
                    : '...';
            }
        }

        player.addEventListener('timeupdate', updateLiveCaption);
        player.addEventListener('seeked', updateLiveCaption);
        player.addEventListener('loadedmetadata', () => {
            syncNativeTrackMode();
            updateLiveCaption();
        });
        document.addEventListener('fullscreenchange', () => {
            syncNativeTrackMode();
            updateLiveCaption();
        });
        document.addEventListener('webkitfullscreenchange', () => {
            syncNativeTrackMode();
            updateLiveCaption();
        });
        setTimeout(syncNativeTrackMode, 120);

        if (subFontSizeInput) {
            subFontSizeInput.addEventListener('input', () => {
                applySubtitleStyle({ ...currentSubtitleStyle, font_size: Number(subFontSizeInput.value) });
                updateDirtyState();
            });
        }
        if (subBgOpacityInput) {
            subBgOpacityInput.addEventListener('input', () => {
                applySubtitleStyle({ ...currentSubtitleStyle, bg_opacity: Number(subBgOpacityInput.value) });
                updateDirtyState();
            });
        }
        if (subTextColorInput) {
            subTextColorInput.addEventListener('input', () => {
                applySubtitleStyle({ ...currentSubtitleStyle, text_color: subTextColorInput.value });
                updateDirtyState();
            });
        }
        if (subBgColorInput) {
            subBgColorInput.addEventListener('input', () => {
                applySubtitleStyle({ ...currentSubtitleStyle, bg_color: subBgColorInput.value });
                updateDirtyState();
            });
        }
        styleSwatches.forEach((btn) => {
            btn.addEventListener('click', () => {
                const target = btn.dataset.target;
                const color = btn.dataset.color;
                if (!target || !color) return;
                applySubtitleStyle({ ...currentSubtitleStyle, [target]: color });
                updateDirtyState();
            });
        });
        if (resetStyleBtn) {
            resetStyleBtn.addEventListener('click', () => {
                applySubtitleStyle(DEFAULT_SUBTITLE_STYLE);
                updateDirtyState();
            });
        }
        if (toggleStylePanelBtn && subtitleStylePanel) {
            toggleStylePanelBtn.addEventListener('click', () => {
                const collapsed = subtitleStylePanel.classList.toggle('collapsed');
                toggleStylePanelBtn.setAttribute('aria-expanded', collapsed ? 'false' : 'true');
            });
        }

        const downloadTxtBtn = document.getElementById('downloadTxtBtn');
        if (downloadTxtBtn) {
            downloadTxtBtn.addEventListener('click', () => {
                const blocks = [];
                document.querySelectorAll('.sub-item').forEach(item => {
                    const tm = (item.querySelector('.time-input')?.value || '').trim();
                    const txt = (item.querySelector('.text-input')?.value || '').trim();
                    if (!tm || !txt) return;
                    const shortTm = tm.replace(/(\d{2}:\d{2}:\d{2}),\d{3}/g, '$1').replace(/\s*-->\s*/g, ' - ');
                    blocks.push(`[${shortTm}]\n${txt}`);
                });
                const content = (blocks.join('\n\n') || 'Chưa có nội dung phụ đề.') + '\n';
                const blob = new Blob([content], { type: 'text/plain;charset=utf-8' });
                const url = URL.createObjectURL(blob);
                const a = document.createElement('a');
                a.href = url;
                a.download = <?= json_encode($id . '.txt', JSON_UNESCAPED_SLASHES) ?>;
                document.body.appendChild(a);
                a.click();
                a.remove();
                URL.revokeObjectURL(url);
                statusToastText.textContent = 'Đã tải xuống bản transcript .TXT thành công!';
                statusToast.classList.remove('hidden');
            });
        }

        function filterCues(query) {
            const q = query.trim().toLowerCase();
            const items = document.querySelectorAll('.sub-item');
            let visibleCount = 0;
            items.forEach(item => {
                const txt = item.querySelector('.text-input').value.toLowerCase();
                const tm = item.querySelector('.time-input').value.toLowerCase();
                const match = !q || txt.includes(q) || tm.includes(q);
                item.style.display = match ? '' : 'none';
                if (match) visibleCount++;
            });
            emptySearchState.classList.toggle('visible', q !== '' && visibleCount === 0);
        }

        let searchTimer = null;
        searchInput.addEventListener('input', () => {
            clearTimeout(searchTimer);
            searchTimer = setTimeout(() => filterCues(searchInput.value), 80);
        });

        clearSearchBtn.addEventListener('click', () => {
            searchInput.value = '';
            filterCues('');
            searchInput.focus();
        });

        addCueBtn.addEventListener('click', () => {
            const uid = nextCueUid++;
            const num = document.querySelectorAll('.sub-item').length + 1;
            const currentSec = Math.max(0, Math.floor(player.currentTime || 0));
            const fmt = (sec) => {
                const h = String(Math.floor(sec / 3600)).padStart(2, '0');
                const m = String(Math.floor((sec % 3600) / 60)).padStart(2, '0');
                const s = String(sec % 60).padStart(2, '0');
                return `${h}:${m}:${s},000`;
            };
            const defaultRange = `${fmt(currentSec)} --> ${fmt(currentSec + 2)}`;

            const wrapper = document.createElement('article');
            wrapper.className = 'sub-item is-just-added';
            wrapper.dataset.start = String(currentSec);
            wrapper.dataset.end = String(currentSec + 2);
            wrapper.innerHTML = `
                <div class="sub-header">
                    <div class="cue-meta">
                        <button type="button" class="cue-seek-btn" aria-label="Tua video tới dòng phụ đề số ${num}">
                            <svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                                <polygon points="5 3 19 12 5 21 5 3"/>
                            </svg>
                            <span class="cue-num">#${num}</span>
                        </button>
                    </div>
                    <div class="cue-controls">
                        <label class="sr-only" for="time_new_${uid}">Mốc thời gian dòng ${num}</label>
                        <input type="text" id="time_new_${uid}" class="time-input" name="times[]" value="${defaultRange}">
                        <button type="button" class="btn-del" aria-label="Xóa dòng phụ đề #${num}" title="Xóa dòng này">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <polyline points="3 6 5 6 21 6"/>
                                <path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6"/>
                                <path d="M10 11v6"/>
                                <path d="M14 11v6"/>
                            </svg>
                        </button>
                    </div>
                </div>
                <label class="sr-only" for="text_new_${uid}">Nội dung phụ đề dòng ${num}</label>
                <textarea id="text_new_${uid}" class="text-input" name="texts[]" placeholder="Nhập nội dung phụ đề..."></textarea>
                <div class="field-error" role="alert">Định dạng mốc thời gian phải theo mẫu <code>HH:MM:SS,mmm --&gt; HH:MM:SS,mmm</code>.</div>
            `;
            subForm.appendChild(wrapper);
            attachCueHandlers(wrapper);
            reindexCues();
            updateDirtyState();

            const behavior = window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth';
            wrapper.scrollIntoView({ behavior, block: 'nearest' });
            wrapper.querySelector('.text-input').focus();
        });

        subForm.addEventListener('submit', (e) => {
            const items = Array.from(subForm.querySelectorAll('.sub-item'));
            let firstInvalid = null;
            for (const item of items) {
                const tVal = item.querySelector('.time-input').value.trim();
                const xVal = item.querySelector('.text-input').value.trim();
                if (tVal !== '' && xVal !== '' && !syncCueTimes(item)) {
                    if (!firstInvalid) firstInvalid = item.querySelector('.time-input');
                }
            }
            if (firstInvalid) {
                e.preventDefault();
                firstInvalid.focus();
                return;
            }
            isSubmittingSave = true;
            isDirty = false;
        });

        window.addEventListener('beforeunload', (e) => {
            if (isDirty && !isSubmittingSave) {
                e.preventDefault();
                e.returnValue = '';
            }
        });

        backToUploadLink.addEventListener('click', (e) => {
            if (isDirty && !window.confirm('Bạn có thay đổi phụ đề chưa lưu. Vẫn rời khỏi trình biên tập?')) {
                e.preventDefault();
            } else {
                isDirty = false;
            }
        });

        function getModalFocusable() {
            return Array.from(
                exportModal.querySelectorAll('button:not([disabled]), [href], input, select, textarea, [tabindex]:not([tabindex="-1"])')
            ).filter(el => el.offsetParent !== null);
        }

        function openExportModal() {
            lastFocusedBeforeModal = document.activeElement;
            exportUnsavedWarning.classList.toggle('visible', isDirty && ALLOW_HARDSUB_EXPORT);
            saveBeforeExportBtn.style.display = (isDirty && ALLOW_HARDSUB_EXPORT) ? 'inline-flex' : 'none';
            exportModal.classList.add('open');
            confirmExportBtn.focus();
        }

        function closeExportModal() {
            exportModal.classList.remove('open');
            if (lastFocusedBeforeModal && typeof lastFocusedBeforeModal.focus === 'function') {
                lastFocusedBeforeModal.focus();
            }
        }

        if (openExportModalBtn) openExportModalBtn.addEventListener('click', openExportModal);
        if (closeExportModalBtn) closeExportModalBtn.addEventListener('click', closeExportModal);
        if (cancelExportBtn) cancelExportBtn.addEventListener('click', closeExportModal);

        saveBeforeExportBtn.addEventListener('click', () => {
            if (!ALLOW_HARDSUB_EXPORT) return;
            closeExportModal();
            subForm.requestSubmit();
        });

        confirmExportBtn.addEventListener('click', (e) => {
            if (!ALLOW_HARDSUB_EXPORT) {
                isDirty = false;
                return;
            }
            e.preventDefault();
            closeExportModal();
            statusToastText.textContent = 'Đang kết xuất video Hardsub với kiểu phụ đề đã chọn... Tệp MP4 sẽ tự động tải về.';
            statusToast.classList.remove('hidden');
            window.location.assign(buildExportUrlWithStyle());
        });

        exportModal.addEventListener('click', (e) => {
            if (e.target === exportModal) {
                closeExportModal();
            }
        });

        document.addEventListener('keydown', (e) => {
            if (!exportModal.classList.contains('open')) return;
            if (e.key === 'Escape') {
                e.preventDefault();
                closeExportModal();
                return;
            }
            if (e.key === 'Tab') {
                const focusables = getModalFocusable();
                if (focusables.length === 0) return;
                const first = focusables[0];
                const last = focusables[focusables.length - 1];
                if (e.shiftKey && document.activeElement === first) {
                    e.preventDefault();
                    last.focus();
                } else if (!e.shiftKey && document.activeElement === last) {
                    e.preventDefault();
                    first.focus();
                }
            }
        });

        // Flowstate minimal scroll progress bar
        (function initEditorProgress() {
            const scrollProgressFill = document.getElementById('scrollProgressFill');
            const cueListEl = document.querySelector('.cue-list');

            function updateProgress() {
                if (!scrollProgressFill) return;
                let progress = 0;
                if (cueListEl && cueListEl.scrollHeight > cueListEl.clientHeight + 8) {
                    const maxScroll = cueListEl.scrollHeight - cueListEl.clientHeight;
                    progress = maxScroll > 0 ? Math.min(1, Math.max(0, cueListEl.scrollTop / maxScroll)) : 0;
                } else {
                    const docMax = document.documentElement.scrollHeight - window.innerHeight;
                    progress = docMax > 0 ? Math.min(1, Math.max(0, window.scrollY / docMax)) : 0;
                }
                scrollProgressFill.style.transform = `scaleX(${progress.toFixed(4)})`;
            }

            if (cueListEl) cueListEl.addEventListener('scroll', updateProgress, { passive: true });
            window.addEventListener('scroll', updateProgress, { passive: true });
            updateProgress();
        })();
    </script>
</body>
</html>
