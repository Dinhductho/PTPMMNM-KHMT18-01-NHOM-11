<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

auth_send_nocache_headers();
$currentUser = auth_current_user();
$isAdmin = auth_is_admin($currentUser);
$csrfToken = auth_csrf_token();
analytics_track_visit('index.php', $currentUser);
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Subtitle Studio AI — Tạo &amp; Biên Tập Phụ Đề Tiếng Việt</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=JetBrains+Mono:wght@400;500;600&family=Space+Grotesk:wght@600;700&display=swap" rel="stylesheet">
    <style>
        :root {
            --hg-ink: #FFFFFF;
            --hg-body: rgba(241, 245, 249, 0.92);
            --hg-muted: rgba(203, 213, 225, 0.85);
            --hg-teal-dark: #002B36;
            --hg-cyan: #00C3FF;
            --hg-cyan-soft: rgba(0, 195, 255, 0.2);
            --hg-border: rgba(255, 255, 255, 0.24);
            --hg-border-strong: rgba(255, 255, 255, 0.36);
            --hg-danger: #FCA5A5;
            --hg-danger-bg: rgba(185, 28, 28, 0.38);
            --hg-success: #6EE7B7;
            --hg-success-bg: rgba(6, 95, 70, 0.44);
            --hg-ring: #38E4FF;
            --glass-bg: linear-gradient(135deg, rgba(255, 255, 255, 0.16) 0%, rgba(15, 28, 52, 0.34) 100%);
            --glass-bg-card: linear-gradient(145deg, rgba(255, 255, 255, 0.15) 0%, rgba(10, 22, 42, 0.38) 100%);
            --glass-bg-inner: rgba(255, 255, 255, 0.08);
            --glass-blur: blur(22px) saturate(185%);
            --glass-rim: inset 0 1.5px 0 rgba(255, 255, 255, 0.42), inset 0 -1px 0 rgba(255, 255, 255, 0.1);
            --font-display: 'Space Grotesk', 'Inter', system-ui, sans-serif;
            --font-sans: 'Inter', 'Segoe UI', system-ui, sans-serif;
            --font-mono: 'JetBrains Mono', Consolas, monospace;
            --shadow-card: 0 24px 60px rgba(2, 6, 23, 0.38);
            --transition-fast: 180ms cubic-bezier(0.2, 0.8, 0.2, 1);
            --spring-bounce: cubic-bezier(0.34, 1.56, 0.64, 1);
        }

        *, *::before, *::after { box-sizing: border-box; }
        body {
            margin: 0;
            min-height: 100dvh;
            font-family: var(--font-sans);
            background-color: #071429;
            color: var(--hg-ink);
            line-height: 1.55;
            overflow-x: hidden;
            -webkit-font-smoothing: antialiased;
        }

        .bg-video-layer {
            position: fixed;
            inset: 0;
            z-index: 0;
            pointer-events: none;
            overflow: hidden;
            background: #071429 url('assets/pepe-meditation-poster.jpg') center / cover no-repeat;
        }
        .bg-video-media { width: 100%; height: 100%; object-fit: cover; display: block; }
        .bg-video-scrim {
            position: fixed;
            inset: 0;
            z-index: 0;
            pointer-events: none;
            background: linear-gradient(180deg, rgba(4, 10, 22, 0.26) 0%, rgba(4, 14, 24, 0.24) 50%, rgba(4, 10, 20, 0.44) 100%);
        }

        .site-header-wrap, main, .site-footer { position: relative; z-index: 1; }
        .container { width: 100%; max-width: 1180px; margin: 0 auto; padding: 0 24px; }

        /* Navbar */
        .site-header-wrap { position: sticky; top: 14px; z-index: 100; padding: 0 16px; margin-top: 14px; }
        .site-header {
            max-width: 1180px;
            margin: 0 auto;
            min-height: 64px;
            padding: 8px 14px 8px 18px;
            border-radius: 9999px;
            background: var(--glass-bg);
            backdrop-filter: var(--glass-blur);
            -webkit-backdrop-filter: var(--glass-blur);
            border: 1px solid var(--hg-border-strong);
            box-shadow: 0 12px 36px rgba(2, 6, 23, 0.3), var(--glass-rim);
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            flex-wrap: wrap;
        }
        .brand-logo {
            display: inline-flex;
            align-items: center;
            gap: 10px;
            text-decoration: none;
            color: var(--hg-ink);
            font-family: var(--font-display);
            font-weight: 700;
            font-size: 18px;
            letter-spacing: -0.02em;
        }
        .brand-logo-sub {
            display: block;
            font-size: 11px;
            font-weight: 600;
            color: var(--hg-muted);
            font-family: var(--font-sans);
        }
        .nav-actions { display: flex; align-items: center; gap: 8px; flex-wrap: wrap; }

        .btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 7px;
            min-height: 40px;
            padding: 8px 16px;
            border-radius: 12px;
            font-family: var(--font-sans);
            font-size: 13.5px;
            font-weight: 700;
            text-decoration: none;
            border: 1px solid transparent;
            cursor: pointer;
            transition: transform 240ms var(--spring-bounce), background-color var(--transition-fast), border-color var(--transition-fast);
        }
        .btn:hover:not(:disabled) { transform: translateY(-2px); }
        .btn:active:not(:disabled) { transform: translateY(1px) scale(0.96); }
        .btn:disabled { opacity: 0.65; cursor: not-allowed; }
        .btn:focus-visible { outline: 2px solid var(--hg-ring); outline-offset: 2px; }
        .btn svg { width: 16px; height: 16px; flex-shrink: 0; }
        .btn-cyan { background: var(--hg-cyan); color: var(--hg-teal-dark); box-shadow: 0 8px 22px rgba(0, 195, 255, 0.28); }
        .btn-cyan:hover:not(:disabled) { background: #5AE0FF; }
        .btn-ghost {
            background: rgba(255, 255, 255, 0.14);
            color: #FFFFFF;
            border-color: var(--hg-border);
        }
        .btn-ghost:hover:not(:disabled) { background: rgba(255, 255, 255, 0.24); border-color: var(--hg-border-strong); }
        .btn-admin {
            background: rgba(168, 85, 247, 0.24);
            color: #F3E8FF;
            border-color: rgba(216, 180, 254, 0.5);
        }
        .btn-admin:hover:not(:disabled) { background: rgba(168, 85, 247, 0.38); }
        .bg-toggle-btn {
            width: 38px;
            height: 38px;
            border-radius: 9999px;
            border: 1px solid var(--hg-border);
            background: rgba(255, 255, 255, 0.14);
            color: #FFFFFF;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
        }
        .bg-toggle-btn:hover { background: var(--hg-cyan-soft); border-color: var(--hg-cyan); }
        .bg-toggle-btn svg { width: 15px; height: 15px; }

        .account-pill {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 5px 12px 5px 6px;
            border-radius: 9999px;
            background: rgba(8, 20, 38, 0.48);
            border: 1px solid var(--hg-border);
            font-size: 13px;
            font-weight: 600;
        }
        .account-avatar {
            width: 26px;
            height: 26px;
            border-radius: 9999px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            background: var(--hg-cyan);
            color: var(--hg-teal-dark);
            font-weight: 800;
            font-size: 12px;
        }
        .role-chip {
            padding: 2px 7px;
            border-radius: 9999px;
            font-size: 10.5px;
            font-weight: 700;
            text-transform: uppercase;
            background: rgba(56, 228, 255, 0.22);
            color: #A5F3FC;
        }
        .role-chip.is-admin {
            background: rgba(168, 85, 247, 0.34);
            color: #E9D5FF;
        }

        /* Hero */
        .hero-section { padding: 48px 0 36px; }
        .hero-grid {
            display: grid;
            grid-template-columns: minmax(0, 1fr) minmax(0, 1.05fr);
            gap: 40px;
            align-items: center;
        }
        .hero-title {
            font-family: var(--font-display);
            font-size: clamp(2.1rem, 4.2vw, 3.6rem);
            font-weight: 700;
            line-height: 1.08;
            letter-spacing: -0.03em;
            margin: 0 0 16px;
            text-shadow: 0 4px 24px rgba(0, 0, 0, 0.5);
        }
        .hero-subtitle {
            font-size: 16px;
            line-height: 1.6;
            color: rgba(248, 250, 252, 0.94);
            text-shadow: 0 2px 14px rgba(0, 0, 0, 0.5);
            margin: 0 0 24px;
            max-width: 50ch;
        }
        .hero-cta-row { display: flex; flex-wrap: wrap; gap: 10px; }

        /* Upload Card */
        .upload-card {
            background: var(--glass-bg-card);
            backdrop-filter: var(--glass-blur);
            -webkit-backdrop-filter: var(--glass-blur);
            border: 1px solid var(--hg-border-strong);
            border-radius: 26px;
            padding: 24px;
            box-shadow: var(--shadow-card), var(--glass-rim);
        }
        .form-alert {
            display: none;
            align-items: flex-start;
            gap: 10px;
            background: var(--hg-danger-bg);
            border: 1px solid rgba(252, 165, 165, 0.45);
            color: #FEE2E2;
            padding: 11px 14px;
            border-radius: 12px;
            font-size: 13.5px;
            margin-bottom: 14px;
        }
        .form-alert.visible { display: flex; }

        .dropzone {
            background: var(--glass-bg-inner);
            border: 1.5px dashed rgba(255, 255, 255, 0.36);
            border-radius: 18px;
            padding: 36px 20px;
            text-align: center;
            cursor: pointer;
            transition: border-color var(--transition-fast), background-color var(--transition-fast);
        }
        .dropzone:hover, .dropzone.dragover {
            border-color: var(--hg-cyan);
            background: rgba(0, 195, 255, 0.14);
        }
        .dropzone.has-error { border-color: var(--hg-danger); }
        .dropzone-input { display: none; }
        .drop-icon-circle {
            width: 54px;
            height: 54px;
            margin: 0 auto 14px;
            border-radius: 16px;
            background: rgba(0, 195, 255, 0.2);
            border: 1px solid rgba(56, 228, 255, 0.45);
            color: #7DD3FC;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        .drop-icon-circle svg { width: 26px; height: 26px; }
        .drop-title { font-size: 17px; font-weight: 700; margin-bottom: 6px; }
        .drop-hint { font-size: 13px; color: var(--hg-muted); margin-bottom: 16px; }
        .file-chip {
            display: none;
            align-items: center;
            gap: 8px;
            margin-top: 14px;
            padding: 8px 14px;
            border-radius: 9999px;
            background: var(--hg-success-bg);
            border: 1px solid rgba(110, 231, 183, 0.45);
            color: #ECFDF5;
            font-size: 13px;
            font-weight: 600;
            max-width: 100%;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }
        .file-chip.visible { display: inline-flex; }

        .submit-bar {
            margin-top: 16px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 12px;
        }
        .auto-note {
            font-size: 12.5px;
            color: var(--hg-muted);
        }
        .processing-options {
            margin: 16px 0 0;
            padding: 14px;
            border: 1px solid var(--hg-border);
            border-radius: 14px;
            background: rgba(8, 20, 38, 0.3);
        }
        .processing-options legend {
            padding: 0 7px;
            font-size: 13px;
            font-weight: 700;
            color: var(--hg-body);
        }
        .processing-option {
            display: flex;
            align-items: flex-start;
            gap: 10px;
            padding: 7px 2px;
            color: var(--hg-body);
            cursor: pointer;
            font-size: 13px;
        }
        .processing-option input {
            width: 18px;
            height: 18px;
            margin: 1px 0 0;
            flex: 0 0 auto;
            accent-color: var(--hg-cyan);
        }
        .processing-option strong { color: #FFFFFF; }
        .processing-option small {
            display: block;
            margin-top: 2px;
            color: var(--hg-muted);
            font-size: 11.5px;
        }
        .submit-cta {
            min-height: 46px;
            padding: 12px 26px;
            font-size: 15px;
        }

        /* Loading State */
        #loading { display: none; margin-top: 18px; text-align: center; }
        #loading.visible { display: block; }
        .loader-spinner {
            width: 34px;
            height: 34px;
            margin: 0 auto 10px;
            border-radius: 9999px;
            border: 3px solid rgba(255, 255, 255, 0.22);
            border-top-color: var(--hg-cyan);
            animation: spin 0.8s linear infinite;
        }
        @keyframes spin { to { transform: rotate(360deg); } }
        .loader-text { font-size: 13.5px; color: var(--hg-body); font-weight: 600; }
        .progress-wrap { margin-top: 12px; text-align: left; }
        .progress-meta {
            display: flex;
            align-items: baseline;
            justify-content: space-between;
            gap: 12px;
            margin-bottom: 7px;
            font-size: 12px;
            color: var(--hg-muted);
        }
        .progress-percent { color: #FFFFFF; font-weight: 800; font-family: var(--font-mono); }
        .progress-track {
            height: 10px;
            overflow: hidden;
            border-radius: 9999px;
            background: rgba(255, 255, 255, 0.16);
            border: 1px solid rgba(255, 255, 255, 0.2);
        }
        .progress-fill {
            width: 0;
            height: 100%;
            border-radius: inherit;
            background: linear-gradient(90deg, #00C3FF, #6EE7B7);
            transition: width 350ms ease;
        }
        @media (prefers-reduced-motion: reduce) {
            .progress-fill { transition: none; }
            .loader-spinner { animation: none; }
        }

        /* 3 Core Feature Cards */
        .features-strip {
            padding: 16px 0 40px;
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 16px;
        }
        .feat-card {
            background: var(--glass-bg);
            backdrop-filter: var(--glass-blur);
            -webkit-backdrop-filter: var(--glass-blur);
            border: 1px solid var(--hg-border);
            border-radius: 20px;
            padding: 18px 20px;
            box-shadow: 0 12px 32px rgba(2, 6, 23, 0.26), var(--glass-rim);
        }
        .feat-card h2 {
            margin: 0 0 6px;
            font-family: var(--font-display);
            font-size: 16px;
            font-weight: 700;
            color: #FFFFFF;
        }
        .feat-card p {
            margin: 0;
            font-size: 13.5px;
            color: var(--hg-body);
            line-height: 1.5;
        }

        .site-footer {
            padding: 16px 0 28px;
            text-align: center;
            font-size: 12.5px;
            color: rgba(226, 232, 240, 0.78);
        }
        .site-footer a { color: #7DD3FC; text-decoration: none; }
        .site-footer a:hover { text-decoration: underline; }

        /* Auth Modal */
        .modal-backdrop {
            display: none;
            position: fixed;
            inset: 0;
            z-index: 500;
            background: rgba(2, 6, 23, 0.62);
            backdrop-filter: blur(8px);
            align-items: center;
            justify-content: center;
            padding: 20px;
        }
        .modal-backdrop.open { display: flex; }
        .modal-dialog {
            width: 100%;
            max-width: 440px;
            background: linear-gradient(145deg, rgba(20, 38, 66, 0.92) 0%, rgba(8, 18, 36, 0.96) 100%);
            border: 1px solid var(--hg-border-strong);
            border-radius: 24px;
            padding: 24px;
            box-shadow: 0 28px 70px rgba(0, 0, 0, 0.55);
        }
        .modal-head {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 16px;
        }
        .modal-title { margin: 0; font-family: var(--font-display); font-size: 20px; }
        .modal-close {
            width: 36px;
            height: 36px;
            border-radius: 9999px;
            border: 1px solid var(--hg-border);
            background: rgba(255, 255, 255, 0.08);
            color: #FFFFFF;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            justify-content: center;
        }
        .auth-tabs {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 6px;
            padding: 4px;
            border-radius: 12px;
            background: rgba(255, 255, 255, 0.08);
            margin-bottom: 14px;
        }
        .auth-tab-btn {
            min-height: 38px;
            border: 0;
            border-radius: 9px;
            background: transparent;
            color: var(--hg-muted);
            font-weight: 700;
            font-size: 13.5px;
            cursor: pointer;
        }
        .auth-tab-btn[aria-selected="true"] {
            background: var(--hg-cyan);
            color: var(--hg-teal-dark);
        }
        .form-field { margin-bottom: 12px; }
        .form-field label { display: block; font-size: 13px; font-weight: 600; margin-bottom: 5px; color: var(--hg-body); }
        .glass-input {
            width: 100%;
            min-height: 42px;
            padding: 9px 12px;
            border-radius: 10px;
            border: 1px solid var(--hg-border);
            background: rgba(4, 12, 26, 0.65);
            color: #FFFFFF;
            font-family: inherit;
            font-size: 14px;
        }
        .glass-input:focus { outline: 2px solid var(--hg-ring); border-color: var(--hg-cyan); }
        .auth-alert {
            display: none;
            padding: 10px 12px;
            border-radius: 10px;
            font-size: 13px;
            margin-bottom: 12px;
        }
        .auth-alert.is-error { display: block; background: var(--hg-danger-bg); border: 1px solid rgba(252, 165, 165, 0.45); color: #FEE2E2; }
        .auth-alert.is-success { display: block; background: var(--hg-success-bg); border: 1px solid rgba(110, 231, 183, 0.45); color: #ECFDF5; }

        @media (max-width: 900px) {
            .hero-grid { grid-template-columns: 1fr; gap: 24px; }
            .features-strip { grid-template-columns: 1fr; }
        }
        @media (max-width: 600px) {
            .site-header { border-radius: 20px; }
            .hero-section { padding-top: 28px; }
            .submit-bar { flex-direction: column; align-items: stretch; }
            .submit-cta { width: 100%; }
        }
    </style>
</head>
<body>
    <div class="bg-video-layer" aria-hidden="true">
        <video class="bg-video-media" id="bgWallpaperVideo" autoplay muted loop playsinline poster="assets/pepe-meditation-poster.jpg">
            <source src="assets/pepe-meditation-bg.mp4" type="video/mp4">
        </video>
    </div>
    <div class="bg-video-scrim" aria-hidden="true"></div>

    <div class="site-header-wrap">
        <header class="site-header">
            <a href="index.php" class="brand-logo">
                <svg width="32" height="32" viewBox="0 0 32 32" fill="none" aria-hidden="true">
                    <defs>
                        <linearGradient id="hgPrism" x1="2" y1="2" x2="30" y2="30" gradientUnits="userSpaceOnUse">
                            <stop stop-color="#00C3FF"/>
                            <stop offset="0.55" stop-color="#6366F1"/>
                            <stop offset="1" stop-color="#EC4899"/>
                        </linearGradient>
                    </defs>
                    <rect x="2" y="2" width="28" height="28" rx="9" fill="url(#hgPrism)"/>
                    <path d="M16 7L24 16L16 25L8 16L16 7Z" fill="#FFFFFF" fill-opacity="0.92"/>
                    <path d="M16 11.5L20.5 16L16 20.5L11.5 16L16 11.5Z" fill="#002B36"/>
                </svg>
                <span>
                    SubtitleAI
                    <span class="brand-logo-sub">Nhóm 11 Studio</span>
                </span>
            </a>

            <div class="nav-actions">
                <button type="button" class="bg-toggle-btn" id="toggleBgBtn" aria-pressed="true" aria-label="Tạm dừng video nền" title="Tạm dừng / Phát video nền">
                    <svg id="bgIconPause" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2">
                        <rect x="6" y="4" width="4" height="16"/>
                        <rect x="14" y="4" width="4" height="16"/>
                    </svg>
                    <svg id="bgIconPlay" viewBox="0 0 24 24" fill="currentColor" style="display:none;">
                        <polygon points="6 4 20 12 6 20 6 4"/>
                    </svg>
                </button>
                <a href="admin.php" class="btn btn-admin">Quản trị</a>
                <div id="navAuthArea" style="display:inline-flex;align-items:center;gap:8px;flex-wrap:wrap;">
                    <?php if ($currentUser !== null): ?>
                        <?php $uInitial = strtoupper((string) (iconv_substr((string) $currentUser['name'], 0, 1, 'UTF-8') ?: 'U')); ?>
                        <div class="account-pill">
                            <span class="account-avatar" aria-hidden="true"><?= htmlspecialchars($uInitial, ENT_QUOTES, 'UTF-8') ?></span>
                            <span><?= htmlspecialchars((string) $currentUser['name'], ENT_QUOTES, 'UTF-8') ?></span>
                            <span class="role-chip <?= $isAdmin ? 'is-admin' : '' ?>"><?= $isAdmin ? 'Admin' : 'Thành viên' ?></span>
                        </div>
                        <button type="button" class="btn btn-ghost" id="logoutBtn">Đăng xuất</button>
                    <?php else: ?>
                        <button type="button" class="btn btn-ghost" id="openLoginBtn">Đăng nhập</button>
                        <button type="button" class="btn btn-cyan" id="openRegisterBtn">Đăng ký</button>
                    <?php endif; ?>
                </div>
            </div>
        </header>
    </div>

    <main class="container">
        <section class="hero-section">
            <div class="hero-grid">
                <div>
                    <h1 class="hero-title">Tạo phụ đề tiếng Việt tự động</h1>
                    <p class="hero-subtitle">
                    Tải video hoặc tệp ghi âm lên, tự chọn từng lớp xử lý — hệ thống có thể lọc nhạc nền, gắn nhãn
                        <strong>♪ [Âm nhạc] ♪</strong> / <strong>[Tiếng động vật]</strong>, nhận diện đa ngôn ngữ,
                        dịch sang tiếng Việt và mở sẵn trình biên tập <strong>.SRT / .VTT</strong> + xuất Hardsub MP4.
                    </p>
                </div>

                <div class="upload-card">
                    <div id="formAlert" class="form-alert" role="alert" aria-live="polite">
                        <span id="formAlertText"></span>
                    </div>

                    <form id="uploadForm" action="process.php" method="POST" enctype="multipart/form-data" novalidate>
                        <div class="dropzone" id="dropzone">
                            <input
                                type="file"
                                id="videoInput"
                                class="dropzone-input"
                                name="video"
                                accept=".mp4,.mkv,.avi,.mov,.webm,.m4a,.mp3,.wav,.ogg,.aac"
                            >
                            <div class="drop-icon-circle" aria-hidden="true">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                    <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/>
                                    <polyline points="17 8 12 3 7 8"/>
                                    <line x1="12" y1="3" x2="12" y2="15"/>
                                </svg>
                            </div>
                            <div class="drop-title">Kéo thả hoặc chọn Video / Âm thanh</div>
                            <div class="drop-hint">MP4, MKV, AVI, MOV, WebM, M4A, MP3, WAV, OGG, AAC • Tối đa 200 MB</div>
                            <button type="button" class="btn btn-ghost" id="pickFileBtn">Chọn tệp từ máy</button>
                            <div>
                                <div class="file-chip" id="fileChip" aria-live="polite">
                                    <span id="fileChipText"></span>
                                </div>
                            </div>
                        </div>

                        <fieldset class="processing-options">
                            <legend>Chọn các lớp xử lý</legend>
                            <label class="processing-option" for="denoiseOption">
                                <input type="checkbox" id="denoiseOption" name="denoise" value="1" checked>
                                <span><strong>Khử nhiễu âm thanh</strong><small>Tốn thêm thời gian chuyển đổi âm thanh; bỏ chọn để chạy nhanh hơn.</small></span>
                            </label>
                            <label class="processing-option" for="eventsOption">
                                <input type="checkbox" id="eventsOption" name="detect_events" value="1" checked>
                                <span><strong>Nhận diện nhạc và tiếng động vật</strong><small>Phân tích âm thanh nền và thêm nhãn sự kiện vào phụ đề.</small></span>
                            </label>
                            <label class="processing-option" for="translateOption">
                                <input type="checkbox" id="translateOption" name="translate" value="1" checked>
                                <span><strong>Dịch phụ đề sang tiếng Việt</strong><small>Bỏ chọn để giữ nguyên ngôn ngữ được nhận diện.</small></span>
                            </label>
                            <label class="processing-option" for="normalizeOption">
                                <input type="checkbox" id="normalizeOption" name="normalize" value="1">
                                <span><strong>Làm sạch câu nói nhanh/lặp từ</strong><small>Chuẩn hóa nhẹ văn bản nhận dạng trước khi xuất.</small></span>
                            </label>
                        </fieldset>

                        <div class="submit-bar">
                            <span class="auto-note">Tối ưu Whisper luôn bật; nếu chọn dịch, hệ thống sẽ dịch gộp lô.</span>
                            <button type="submit" class="btn btn-cyan submit-cta" id="submitBtn">
                                <span id="submitBtnLabel">Tạo phụ đề ngay</span>
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                    <line x1="5" y1="12" x2="19" y2="12"/>
                                    <polyline points="12 5 19 12 12 19"/>
                                </svg>
                            </button>
                        </div>
                    </form>

                    <div id="loading" role="status" aria-live="polite">
                        <div class="loader-spinner" aria-hidden="true"></div>
                        <div class="progress-wrap">
                            <div class="progress-meta">
                                <span class="loader-text" id="progressStage">Đang chờ xử lý</span>
                                <span class="progress-percent" id="progressPercent">0%</span>
                            </div>
                            <div
                                class="progress-track"
                                id="progressTrack"
                                role="progressbar"
                                aria-label="Tiến độ xử lý phụ đề"
                                aria-valuemin="0"
                                aria-valuemax="100"
                                aria-valuenow="0"
                                aria-valuetext="0 phần trăm"
                            >
                                <div class="progress-fill" id="progressFill"></div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        <section class="features-strip" aria-label="Các lớp xử lý có thể lựa chọn">
            <article class="feat-card">
                <h2>Lọc nhạc nền &amp; Tiếng động vật</h2>
                <p>Bật tùy chọn để nhận diện nhạc nền và tiếng động vật, rồi thêm nhãn <strong>♪ [Âm nhạc] ♪</strong> / <strong>[Tiếng động vật]</strong> vào phụ đề.</p>
            </article>
            <article class="feat-card">
                <h2>Đa ngôn ngữ tự động</h2>
                <p>Có thể bật/tắt riêng việc nhận diện ngôn ngữ từng câu và dịch sang tiếng Việt; câu tiếng Việt gốc được giữ nguyên.</p>
            </article>
            <article class="feat-card">
                <h2>Biên tập &amp; Xuất Hardsub MP4</h2>
                <p>Chỉnh sửa trực tiếp câu thoại và mốc thời gian trên trình phát HTML5, lưu đồng bộ <strong>.SRT / .VTT / .TXT</strong> và gắn cứng phụ đề bằng FFmpeg tốc độ cao.</p>
            </article>
        </section>
    </main>

    <footer class="site-footer container">
        Subtitle Studio AI — Nhóm 11 (PTPMMNM KHMT18-01) • <a href="admin.php">Trang quản trị Admin</a>
    </footer>

    <!-- Modal Đăng nhập / Đăng ký -->
    <div id="authModal" class="modal-backdrop" role="dialog" aria-modal="true" aria-labelledby="authModalTitle">
        <div class="modal-dialog">
            <div class="modal-head">
                <h2 class="modal-title" id="authModalTitle">Tài khoản</h2>
                <button type="button" class="modal-close" id="closeAuthModalBtn" aria-label="Đóng">✕</button>
            </div>
            <div class="auth-tabs" role="tablist">
                <button type="button" class="auth-tab-btn" id="tabLoginBtn" role="tab" aria-selected="true">Đăng nhập</button>
                <button type="button" class="auth-tab-btn" id="tabRegisterBtn" role="tab" aria-selected="false">Đăng ký</button>
            </div>
            <div id="authAlert" class="auth-alert" role="alert"></div>

            <form id="loginForm" novalidate>
                <div class="form-field">
                    <label for="loginEmail">Email</label>
                    <input type="email" id="loginEmail" class="glass-input" placeholder="ban@example.com" required autocomplete="email">
                </div>
                <div class="form-field">
                    <label for="loginPassword">Mật khẩu</label>
                    <input type="password" id="loginPassword" class="glass-input" placeholder="Nhập mật khẩu" required autocomplete="current-password">
                </div>
                <button type="submit" class="btn btn-cyan" id="loginSubmitBtn" style="width:100%;">Đăng nhập</button>
            </form>

            <form id="registerForm" style="display:none;" novalidate>
                <div class="form-field">
                    <label for="regName">Họ và tên</label>
                    <input type="text" id="regName" class="glass-input" placeholder="Nguyễn Văn A" required autocomplete="name">
                </div>
                <div class="form-field">
                    <label for="regEmail">Email</label>
                    <input type="email" id="regEmail" class="glass-input" placeholder="ban@example.com" required autocomplete="email">
                </div>
                <div class="form-field">
                    <label for="regPassword">Mật khẩu (tối thiểu 6 ký tự)</label>
                    <input type="password" id="regPassword" class="glass-input" placeholder="Tạo mật khẩu" required autocomplete="new-password">
                </div>
                <button type="submit" class="btn btn-cyan" id="registerSubmitBtn" style="width:100%;">Tạo tài khoản</button>
            </form>
        </div>
    </div>

    <script>
        const ALLOWED_EXTS = ['mp4', 'mkv', 'avi', 'mov', 'webm', 'm4a', 'mp3', 'wav', 'ogg', 'aac'];
        const MAX_SIZE_BYTES = 200 * 1024 * 1024;
        let currentCsrfToken = <?= json_encode($csrfToken, JSON_UNESCAPED_SLASHES) ?>;

        // Nền video toggle
        const bgVideo = document.getElementById('bgWallpaperVideo');
        const toggleBgBtn = document.getElementById('toggleBgBtn');
        const bgIconPause = document.getElementById('bgIconPause');
        const bgIconPlay = document.getElementById('bgIconPlay');
        if (bgVideo && toggleBgBtn) {
            const syncBg = (playing) => {
                toggleBgBtn.setAttribute('aria-pressed', String(playing));
                if (bgIconPause) bgIconPause.style.display = playing ? 'block' : 'none';
                if (bgIconPlay) bgIconPlay.style.display = playing ? 'none' : 'block';
            };
            bgVideo.play().then(() => syncBg(true)).catch(() => syncBg(!bgVideo.paused));
            toggleBgBtn.addEventListener('click', () => {
                if (bgVideo.paused) { bgVideo.play().catch(() => {}); syncBg(true); }
                else { bgVideo.pause(); syncBg(false); }
            });
        }

        // Upload & Drag-drop
        const dropzone = document.getElementById('dropzone');
        const videoInput = document.getElementById('videoInput');
        const pickFileBtn = document.getElementById('pickFileBtn');
        const fileChip = document.getElementById('fileChip');
        const fileChipText = document.getElementById('fileChipText');
        const formAlert = document.getElementById('formAlert');
        const formAlertText = document.getElementById('formAlertText');
        const uploadForm = document.getElementById('uploadForm');
        const submitBtn = document.getElementById('submitBtn');
        const submitBtnLabel = document.getElementById('submitBtnLabel');
        const loadingBox = document.getElementById('loading');
        const progressTrack = document.getElementById('progressTrack');
        const progressFill = document.getElementById('progressFill');
        const progressPercent = document.getElementById('progressPercent');
        const progressStage = document.getElementById('progressStage');

        function setProgress(percent, stage) {
            const safePercent = Math.min(100, Math.max(0, Number(percent) || 0));
            progressTrack.setAttribute('aria-valuenow', String(safePercent));
            progressTrack.setAttribute('aria-valuetext', `${safePercent} phần trăm`);
            progressFill.style.width = `${safePercent}%`;
            progressPercent.textContent = `${safePercent}%`;
            progressStage.textContent = stage || 'Đang xử lý';
        }

        function showAlert(msg) {
            formAlertText.textContent = msg;
            formAlert.classList.add('visible');
            dropzone.classList.add('has-error');
        }
        function clearAlert() {
            formAlertText.textContent = '';
            formAlert.classList.remove('visible');
            dropzone.classList.remove('has-error');
        }
        function validateFile(file) {
            if (!file) return 'Vui lòng chọn tệp video hoặc âm thanh trước khi tiếp tục.';
            const ext = (file.name.split('.').pop() || '').toLowerCase();
            if (!ALLOWED_EXTS.includes(ext)) {
                return 'Định dạng không hỗ trợ. Chọn MP4, MKV, AVI, MOV, WebM, M4A, MP3, WAV, OGG hoặc AAC.';
            }
            if (file.size > MAX_SIZE_BYTES) {
                return 'Dung lượng tệp vượt quá giới hạn 200 MB.';
            }
            return '';
        }
        function updateSelectedFile(file) {
            if (!file) { fileChip.classList.remove('visible'); fileChipText.textContent = ''; return; }
            const err = validateFile(file);
            if (err) { fileChip.classList.remove('visible'); showAlert(err); return; }
            clearAlert();
            const mb = (file.size / (1024 * 1024)).toFixed(2);
            fileChipText.textContent = `Đã chọn: ${file.name} (${mb} MB)`;
            fileChip.classList.add('visible');
        }

        pickFileBtn.addEventListener('click', () => videoInput.click());
        dropzone.addEventListener('click', (e) => {
            if (e.target !== pickFileBtn && !pickFileBtn.contains(e.target)) videoInput.click();
        });
        videoInput.addEventListener('change', () => updateSelectedFile(videoInput.files && videoInput.files[0]));
        ['dragenter', 'dragover'].forEach(evt => dropzone.addEventListener(evt, (e) => { e.preventDefault(); dropzone.classList.add('dragover'); }));
        ['dragleave', 'drop'].forEach(evt => dropzone.addEventListener(evt, (e) => { e.preventDefault(); dropzone.classList.remove('dragover'); }));
        dropzone.addEventListener('drop', (e) => {
            const files = e.dataTransfer && e.dataTransfer.files;
            if (files && files.length > 0) {
                const dt = new DataTransfer();
                dt.items.add(files[0]);
                videoInput.files = dt.files;
                updateSelectedFile(files[0]);
            }
        });

        uploadForm.addEventListener('submit', async (e) => {
            e.preventDefault();
            const file = videoInput.files && videoInput.files[0];
            const err = validateFile(file);
            if (err) {
                showAlert(err);
                pickFileBtn.focus();
                return;
            }
            clearAlert();
            loadingBox.classList.add('visible');
            submitBtn.disabled = true;
            submitBtnLabel.textContent = 'Đang xử lý...';
            setProgress(0, 'Đang tải tệp và khởi tạo tác vụ');

            try {
                const startResponse = await fetch(uploadForm.action, {
                    method: 'POST',
                    body: new FormData(uploadForm)
                });
                const started = await startResponse.json().catch(() => ({}));
                if (!startResponse.ok || started.status !== 'queued' || !started.job_id) {
                    throw new Error(started.message || 'Không thể khởi tạo tiến trình xử lý.');
                }

                while (true) {
                    await new Promise(resolve => setTimeout(resolve, 900));
                    const statusResponse = await fetch(
                        `${uploadForm.action}?job_id=${encodeURIComponent(started.job_id)}`,
                        { headers: { 'Accept': 'application/json' } }
                    );
                    const state = await statusResponse.json().catch(() => ({}));
                    if (!statusResponse.ok || state.status === 'error') {
                        throw new Error(state.message || 'Không thể đọc tiến trình xử lý.');
                    }

                    setProgress(state.progress, state.stage);
                    if (state.status === 'success') {
                        const params = new URLSearchParams({
                            id: state.id,
                            ext: state.ext,
                            langs: state.detected_languages || 'auto',
                            elapsed: state.elapsed_sec || ''
                        });
                        window.location.assign(`editor.php?${params.toString()}`);
                        return;
                    }
                }
            } catch (error) {
                loadingBox.classList.remove('visible');
                submitBtn.disabled = false;
                submitBtnLabel.textContent = 'Tạo phụ đề ngay';
                showAlert(error instanceof Error ? error.message : 'Đã xảy ra lỗi khi xử lý tệp.');
            }
        });
        window.addEventListener('pageshow', () => {
            loadingBox.classList.remove('visible');
            submitBtn.disabled = false;
            submitBtnLabel.textContent = 'Tạo phụ đề ngay';
        });

        // Auth Modal Controller
        (function initAuth() {
            const authModal = document.getElementById('authModal');
            const closeBtn = document.getElementById('closeAuthModalBtn');
            const tabLogin = document.getElementById('tabLoginBtn');
            const tabReg = document.getElementById('tabRegisterBtn');
            const loginForm = document.getElementById('loginForm');
            const registerForm = document.getElementById('registerForm');
            const authAlert = document.getElementById('authAlert');
            const openLoginBtn = document.getElementById('openLoginBtn');
            const openRegisterBtn = document.getElementById('openRegisterBtn');
            const logoutBtn = document.getElementById('logoutBtn');

            function setTab(mode) {
                const isReg = mode === 'register';
                tabLogin.setAttribute('aria-selected', String(!isReg));
                tabReg.setAttribute('aria-selected', String(isReg));
                loginForm.style.display = isReg ? 'none' : 'block';
                registerForm.style.display = isReg ? 'block' : 'none';
                authAlert.className = 'auth-alert';
                authAlert.textContent = '';
            }
            function showAuthMsg(msg, ok = false) {
                authAlert.textContent = msg;
                authAlert.className = 'auth-alert ' + (ok ? 'is-success' : 'is-error');
            }
            function openModal(mode = 'login') {
                setTab(mode);
                authModal.classList.add('open');
            }
            function closeModal() { authModal.classList.remove('open'); }

            if (openLoginBtn) openLoginBtn.addEventListener('click', () => openModal('login'));
            if (openRegisterBtn) openRegisterBtn.addEventListener('click', () => openModal('register'));
            closeBtn.addEventListener('click', closeModal);
            authModal.addEventListener('click', (e) => { if (e.target === authModal) closeModal(); });
            tabLogin.addEventListener('click', () => setTab('login'));
            tabReg.addEventListener('click', () => setTab('register'));

            if (logoutBtn) {
                logoutBtn.addEventListener('click', async () => {
                    const resp = await fetch('auth_action.php', {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json' },
                        body: JSON.stringify({ action: 'logout', csrf_token: currentCsrfToken })
                    });
                    if (resp.ok) window.location.reload();
                });
            }

            loginForm.addEventListener('submit', async (e) => {
                e.preventDefault();
                const email = document.getElementById('loginEmail').value.trim();
                const password = document.getElementById('loginPassword').value;
                const resp = await fetch('auth_action.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ action: 'login', email, password, csrf_token: currentCsrfToken })
                });
                const data = await resp.json();
                if (!resp.ok || data.status !== 'success') {
                    showAuthMsg(data.message || 'Đăng nhập thất bại.');
                    return;
                }
                showAuthMsg(data.message, true);
                setTimeout(() => window.location.reload(), 300);
            });

            registerForm.addEventListener('submit', async (e) => {
                e.preventDefault();
                const name = document.getElementById('regName').value.trim();
                const email = document.getElementById('regEmail').value.trim();
                const password = document.getElementById('regPassword').value;
                const resp = await fetch('auth_action.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ action: 'register', name, email, password, csrf_token: currentCsrfToken })
                });
                const data = await resp.json();
                if (!resp.ok || data.status !== 'success') {
                    showAuthMsg(data.message || 'Đăng ký thất bại.');
                    return;
                }
                showAuthMsg(data.message, true);
                setTimeout(() => window.location.reload(), 300);
            });

            const qAuth = new URLSearchParams(window.location.search).get('auth');
            if ((qAuth === 'login' || qAuth === 'register') && openLoginBtn) {
                openModal(qAuth);
            }
        })();
    </script>
</body>
</html>
