<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

auth_send_nocache_headers();
$currentUser = auth_current_user();
$userPerms = auth_user_permissions($currentUser);
$planCatalog = auth_plan_catalog();
$csrfToken = auth_csrf_token();
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Công cụ dịch phụ đề video bằng AI — Subtitle Studio AI (Nhóm 11)</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=JetBrains+Mono:wght@400;500;600&family=Space+Grotesk:wght@600;700&display=swap" rel="stylesheet">
    <style>
        :root {
            /* iOS 26/27 Liquid Glass + HeyGen Accent Tokens */
            --hg-white: #FFFFFF;
            --hg-mist: rgba(12, 26, 48, 0.24);
            --hg-mist-hover: rgba(255, 255, 255, 0.2);
            --hg-black: rgba(4, 10, 20, 0.56);
            --hg-ink: #FFFFFF;
            --hg-body: rgba(241, 245, 249, 0.92);
            --hg-muted: rgba(203, 213, 225, 0.85);
            --hg-teal-dark: #002B36;
            --hg-teal-accent: #38E4FF;
            --hg-cyan: #00C3FF;
            --hg-cyan-hover: #38E4FF;
            --hg-cyan-soft: rgba(0, 195, 255, 0.2);
            --hg-pink-prism: linear-gradient(135deg, rgba(244, 114, 182, 0.34) 0%, rgba(192, 132, 252, 0.24) 100%);
            --hg-mint: rgba(16, 185, 129, 0.2);
            --hg-dark-green: #ECFDF5;
            --hg-dark-bento: rgba(3, 43, 48, 0.34);
            --hg-gray-cloud: rgba(255, 255, 255, 0.14);
            --hg-gray-cloud-hover: rgba(255, 255, 255, 0.24);
            --hg-border: rgba(255, 255, 255, 0.24);
            --hg-border-strong: rgba(255, 255, 255, 0.36);
            --hg-danger: #FCA5A5;
            --hg-danger-bg: rgba(185, 28, 28, 0.35);
            --hg-success: #6EE7B7;
            --hg-success-bg: rgba(6, 95, 70, 0.42);
            --hg-ring: #38E4FF;

            --glass-bg: linear-gradient(135deg, rgba(255, 255, 255, 0.16) 0%, rgba(15, 28, 52, 0.28) 100%);
            --glass-bg-card: linear-gradient(145deg, rgba(255, 255, 255, 0.15) 0%, rgba(10, 22, 42, 0.3) 100%);
            --glass-bg-inner: rgba(255, 255, 255, 0.08);
            --glass-blur: blur(22px) saturate(185%);
            --glass-rim: inset 0 1.5px 0 rgba(255, 255, 255, 0.42), inset 0 -1px 0 rgba(255, 255, 255, 0.1);

            --font-display: 'Space Grotesk', 'Inter', system-ui, -apple-system, sans-serif;
            --font-sans: 'Inter', 'Segoe UI', system-ui, -apple-system, sans-serif;
            --font-mono: 'JetBrains Mono', Consolas, monospace;
            --container-max: 1240px;
            --radius-pill: 9999px;
            --radius-card: 24px;
            --radius-section: 44px;
            --shadow-card: 0 24px 60px rgba(2, 6, 23, 0.35);
            --shadow-nav: 0 12px 36px rgba(2, 6, 23, 0.28);
            --transition-fast: 180ms cubic-bezier(0.2, 0.8, 0.2, 1);
            --spring-bounce: cubic-bezier(0.34, 1.56, 0.64, 1);
            --spring-smooth: cubic-bezier(0.22, 1.32, 0.36, 1);
        }

        *, *::before, *::after {
            box-sizing: border-box;
        }

        html {
            scroll-behavior: smooth;
            scroll-padding-top: 112px;
        }

        body {
            margin: 0;
            font-family: var(--font-sans);
            background-color: #071429;
            color: var(--hg-ink);
            line-height: 1.55;
            overflow-x: hidden;
            -webkit-font-smoothing: antialiased;
        }

        /* Full-page Live Wallpaper Background */
        .bg-video-layer {
            position: fixed;
            inset: 0;
            z-index: 0;
            pointer-events: none;
            overflow: hidden;
            background: #071429 url('assets/pepe-meditation-poster.jpg') center / cover no-repeat;
        }
        .bg-video-media {
            width: 100%;
            height: 100%;
            object-fit: cover;
            display: block;
        }
        .bg-video-scrim {
            position: fixed;
            inset: 0;
            z-index: 0;
            pointer-events: none;
            background: linear-gradient(
                180deg,
                rgba(4, 10, 22, 0.22) 0%,
                rgba(4, 14, 24, 0.16) 50%,
                rgba(4, 10, 20, 0.34) 100%
            );
        }
        .site-header-wrap,
        main,
        .site-footer {
            position: relative;
            z-index: 1;
        }
        .bg-toggle-btn {
            min-width: 40px;
            min-height: 40px;
            padding: 8px;
            border-radius: 9999px;
            border: 1px solid var(--hg-border);
            background: rgba(255, 255, 255, 0.14);
            color: #FFFFFF;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            position: relative;
            overflow: hidden;
            transition: transform 280ms var(--spring-bounce), background-color var(--transition-fast), border-color var(--transition-fast), box-shadow 220ms ease;
        }
        .bg-toggle-btn:hover {
            background: var(--hg-cyan-soft);
            border-color: var(--hg-cyan);
            transform: translateY(-2px) scale(1.06);
            box-shadow: 0 8px 20px rgba(0, 195, 255, 0.28);
        }
        .bg-toggle-btn:active {
            transform: translateY(1px) scale(0.92);
        }
        .bg-toggle-btn:focus-visible {
            outline: 2px solid var(--hg-ring);
            outline-offset: 2px;
        }
        .bg-toggle-btn svg {
            width: 16px;
            height: 16px;
            transition: transform 280ms var(--spring-bounce);
        }
        .bg-toggle-btn:hover svg {
            transform: scale(1.16) rotate(-6deg);
        }

        /* ================= SCROLL PROGRESS & CUTE MOTION SYSTEM ================= */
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
            background: linear-gradient(90deg, #38E4FF 0%, #6EE7B7 50%, #F472B6 100%);
            box-shadow: 0 0 14px rgba(56, 228, 255, 0.85);
            transition: transform 90ms linear;
        }

        .scroll-top-bubble {
            position: fixed;
            right: 22px;
            bottom: 22px;
            z-index: 120;
            width: 48px;
            height: 48px;
            border-radius: 9999px;
            border: 1px solid rgba(255, 255, 255, 0.38);
            background: linear-gradient(135deg, rgba(56, 228, 255, 0.28) 0%, rgba(12, 26, 48, 0.56) 100%);
            backdrop-filter: blur(20px) saturate(185%);
            -webkit-backdrop-filter: blur(20px) saturate(185%);
            color: #FFFFFF;
            box-shadow: 0 12px 30px rgba(2, 8, 23, 0.42), inset 0 1.5px 0 rgba(255, 255, 255, 0.46);
            display: inline-flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            opacity: 0;
            transform: translateY(20px) scale(0.7);
            pointer-events: none;
            transition: transform 320ms var(--spring-bounce), opacity 220ms ease, border-color 180ms ease, box-shadow 220ms ease;
        }
        .scroll-top-bubble.visible {
            opacity: 1;
            transform: translateY(0) scale(1);
            pointer-events: auto;
        }
        .scroll-top-bubble:hover {
            transform: translateY(-4px) scale(1.09);
            border-color: var(--hg-cyan);
            box-shadow: 0 16px 34px rgba(0, 195, 255, 0.38), inset 0 1.5px 0 rgba(255, 255, 255, 0.6);
        }
        .scroll-top-bubble:active {
            transform: translateY(1px) scale(0.91);
        }
        .scroll-top-bubble:focus-visible {
            outline: 2px solid var(--hg-ring);
            outline-offset: 2px;
        }
        .scroll-top-bubble svg {
            width: 20px;
            height: 20px;
            transition: transform 280ms var(--spring-bounce);
        }
        .scroll-top-bubble:hover svg {
            transform: translateY(-2px);
        }

        @keyframes cuteFloat {
            0%, 100% { transform: translateY(0); }
            50% { transform: translateY(-5px); }
        }
        @keyframes heroFloatIn {
            from { opacity: 0; transform: translateY(20px) scale(0.975); }
            to { opacity: 1; transform: translateY(0) scale(1); }
        }
        @keyframes pillPopIn {
            0% { opacity: 0; transform: translateY(8px) scale(0.92); }
            100% { opacity: 1; transform: translateY(0) scale(1); }
        }
        @keyframes cuteWiggle {
            0%, 100% { transform: translateX(0); }
            22% { transform: translateX(-6px) rotate(-0.6deg); }
            45% { transform: translateX(5px) rotate(0.6deg); }
            70% { transform: translateX(-3px); }
        }
        @keyframes tapSparkleFly {
            0% {
                opacity: 1;
                transform: translate(-50%, -50%) scale(0.5) rotate(0deg);
            }
            65% {
                opacity: 0.95;
            }
            100% {
                opacity: 0;
                transform: translate(calc(-50% + var(--tx)), calc(-50% + var(--ty))) scale(1.15) rotate(var(--rot));
            }
        }
        .tap-sparkle {
            position: fixed;
            z-index: 10000;
            pointer-events: none;
            width: var(--sz, 7px);
            height: var(--sz, 7px);
            border-radius: 9999px;
            background: var(--sp-color, #38E4FF);
            box-shadow: 0 0 10px var(--sp-color, #38E4FF);
            animation: tapSparkleFly 540ms cubic-bezier(0.16, 1, 0.3, 1) forwards;
        }

        /* Kinetic Scroll Reveal */
        .reveal-ready {
            opacity: 0;
            transform: translateY(26px) scale(0.965);
            transition: opacity 540ms ease, transform 660ms var(--spring-smooth);
            transition-delay: var(--reveal-delay, 0ms);
        }
        .reveal-ready.is-revealed {
            opacity: 1;
            transform: translateY(0) scale(1);
        }

        /* Cursor Radial Glass Spotlight & Card Float */
        .glass-spotlight {
            position: relative;
        }
        .glass-spotlight::before {
            content: "";
            position: absolute;
            inset: 0;
            border-radius: inherit;
            pointer-events: none;
            opacity: 0;
            background: radial-gradient(360px circle at var(--mx, 50%) var(--my, 50%), rgba(56, 228, 255, 0.16), transparent 65%);
            transition: opacity 260ms ease;
            z-index: 0;
        }
        .glass-spotlight:hover::before {
            opacity: 1;
        }
        .glass-spotlight > * {
            position: relative;
            z-index: 1;
        }

        .hero-copy {
            animation: heroFloatIn 640ms var(--spring-smooth) both;
        }
        .translator-card {
            animation: heroFloatIn 740ms 90ms var(--spring-smooth) both;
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
            top: 16px;
            background: var(--hg-teal-dark);
            color: var(--hg-cyan);
            padding: 10px 18px;
            border-radius: 10px;
            font-weight: 700;
            font-size: 14px;
            text-decoration: none;
            z-index: 999;
        }
        .skip-link:focus {
            left: 16px;
            outline: 2px solid var(--hg-cyan);
            outline-offset: 2px;
        }

        .container {
            width: 100%;
            max-width: var(--container-max);
            margin: 0 auto;
            padding: 0 24px;
        }

        /* ================= STICKY FLOATING PILL NAVBAR ================= */
        .site-header-wrap {
            position: sticky;
            top: 16px;
            z-index: 100;
            padding: 0 16px;
            margin-top: 16px;
        }

        .site-header {
            max-width: 1320px;
            margin: 0 auto;
            min-height: 68px;
            padding: 8px 14px 8px 20px;
            border-radius: var(--radius-pill);
            background: var(--glass-bg);
            backdrop-filter: var(--glass-blur);
            -webkit-backdrop-filter: var(--glass-blur);
            border: 1px solid var(--hg-border-strong);
            box-shadow: var(--shadow-nav), var(--glass-rim);
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            transition: box-shadow var(--transition-fast), background-color var(--transition-fast);
        }

        .site-header.is-scrolled {
            background: linear-gradient(135deg, rgba(255, 255, 255, 0.2) 0%, rgba(10, 22, 42, 0.44) 100%);
            box-shadow: 0 16px 40px rgba(2, 6, 23, 0.42), var(--glass-rim);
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
            line-height: 1.05;
            letter-spacing: -0.02em;
            flex-shrink: 0;
            transition: transform 280ms var(--spring-bounce);
        }
        .brand-logo svg {
            transition: transform 320ms var(--spring-bounce), filter 220ms ease;
        }
        .brand-logo:hover {
            transform: scale(1.02);
        }
        .brand-logo:hover svg {
            transform: rotate(-10deg) scale(1.1);
            filter: drop-shadow(0 0 10px rgba(56, 228, 255, 0.6));
        }
        .brand-logo:active {
            transform: scale(0.96);
        }
        .brand-logo:focus-visible {
            outline: 2px solid var(--hg-ring);
            outline-offset: 4px;
            border-radius: 8px;
        }
        .brand-logo-sub {
            display: block;
            font-size: 11px;
            font-weight: 600;
            color: var(--hg-muted);
            font-family: var(--font-sans);
            letter-spacing: 0.01em;
        }

        .nav-links {
            display: flex;
            align-items: center;
            gap: 2px;
            flex-wrap: nowrap;
        }

        .nav-link {
            display: inline-flex;
            align-items: center;
            min-height: 38px;
            padding: 7px 10px;
            border-radius: var(--radius-pill);
            color: var(--hg-ink);
            text-decoration: none;
            font-size: 13.5px;
            font-weight: 600;
            white-space: nowrap;
            position: relative;
            overflow: hidden;
            transition: transform 260ms var(--spring-bounce), background-color var(--transition-fast), color var(--transition-fast), box-shadow 220ms ease;
        }
        .nav-link:hover,
        .nav-link.is-active {
            background: rgba(255, 255, 255, 0.2);
            color: #FFFFFF;
            box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.36);
        }
        .nav-link:hover {
            transform: translateY(-2px);
        }
        .nav-link:active {
            transform: scale(0.95);
        }
        .nav-link.is-active {
            background: rgba(0, 195, 255, 0.24);
            color: #E0F9FF;
        }
        .nav-link:focus-visible {
            outline: 2px solid var(--hg-ring);
            outline-offset: 2px;
        }

        .nav-actions {
            display: flex;
            align-items: center;
            gap: 10px;
            flex-shrink: 0;
        }

        .lang-pill {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 7px 12px;
            border-radius: var(--radius-pill);
            font-size: 13.5px;
            font-weight: 700;
            color: var(--hg-ink);
            background: transparent;
        }
        .lang-pill svg {
            width: 16px;
            height: 16px;
        }

        .btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            min-height: 44px;
            padding: 10px 20px;
            border-radius: 12px;
            font-family: var(--font-sans);
            font-size: 15px;
            font-weight: 700;
            text-decoration: none;
            border: 1px solid transparent;
            cursor: pointer;
            position: relative;
            overflow: hidden;
            transition: transform 280ms var(--spring-bounce), background-color var(--transition-fast), color var(--transition-fast), border-color var(--transition-fast), box-shadow 260ms ease;
        }
        .btn::after,
        .drop-pick-btn::after,
        .url-search-btn::after,
        .target-combobox::after,
        .play-pill-btn::after,
        .switcher-tab::after,
        .seo-pill::after {
            content: "";
            position: absolute;
            top: 0;
            left: -130%;
            width: 75%;
            height: 100%;
            background: linear-gradient(110deg, transparent 0%, rgba(255, 255, 255, 0.36) 50%, transparent 100%);
            transform: skewX(-20deg);
            pointer-events: none;
            transition: left 640ms cubic-bezier(0.2, 0.8, 0.2, 1);
        }
        .btn:hover:not(:disabled)::after,
        .drop-pick-btn:hover::after,
        .url-search-btn:hover:not(:disabled)::after,
        .target-combobox:hover::after,
        .play-pill-btn:hover::after,
        .switcher-tab:hover::after,
        .seo-pill:hover::after {
            left: 140%;
        }
        .btn:hover:not(:disabled) {
            transform: translateY(-2.5px) scale(1.025);
        }
        .btn:active:not(:disabled) {
            transform: translateY(1px) scale(0.95);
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
        .btn:hover:not(:disabled) svg {
            transform: translateX(2.5px) scale(1.1);
        }

        .btn-cyan {
            background: var(--hg-cyan);
            color: var(--hg-teal-dark);
            box-shadow: 0 8px 22px rgba(0, 195, 255, 0.26);
        }
        .btn-cyan:hover:not(:disabled) {
            background: var(--hg-teal-dark);
            color: var(--hg-cyan);
            box-shadow: 0 12px 28px rgba(0, 195, 255, 0.38);
        }

        .btn-dark {
            background: #111315;
            color: var(--hg-white);
            box-shadow: 0 8px 20px rgba(0, 0, 0, 0.28);
        }
        .btn-dark:hover:not(:disabled) {
            background: var(--hg-teal-dark);
            color: var(--hg-cyan);
            box-shadow: 0 12px 26px rgba(0, 195, 255, 0.26);
        }

        .btn-gray {
            background: var(--hg-gray-cloud);
            color: var(--hg-ink);
        }
        .btn-gray:hover:not(:disabled) {
            background: var(--hg-gray-cloud-hover);
            box-shadow: 0 10px 24px rgba(0, 0, 0, 0.22);
        }

        .btn-nav-compact {
            min-height: 42px;
            padding: 9px 16px;
            font-size: 14px;
        }

        .mobile-menu-btn {
            display: none;
            min-width: 44px;
            min-height: 44px;
            border-radius: 50%;
            border: 1px solid var(--hg-border);
            background: rgba(255, 255, 255, 0.14);
            color: #FFFFFF;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            transition: transform 280ms var(--spring-bounce), background-color var(--transition-fast);
        }
        .mobile-menu-btn:hover {
            transform: scale(1.06);
            background: rgba(255, 255, 255, 0.24);
        }
        .mobile-menu-btn:active {
            transform: scale(0.92);
        }
        .mobile-menu-btn:focus-visible {
            outline: 2px solid var(--hg-ring);
            outline-offset: 2px;
        }

        .mobile-drawer {
            display: none;
            max-width: 1240px;
            margin: 8px auto 0;
            background: rgba(10, 22, 42, 0.72);
            backdrop-filter: var(--glass-blur);
            -webkit-backdrop-filter: var(--glass-blur);
            border: 1px solid var(--hg-border-strong);
            border-radius: 20px;
            padding: 14px;
            box-shadow: var(--shadow-card), var(--glass-rim);
        }
        .mobile-drawer.open {
            display: grid;
            gap: 8px;
        }

        /* ================= HERO + TRANSLATOR WIDGET ================= */
        .hero-section {
            position: relative;
            padding: 46px 0 64px;
            overflow: hidden;
        }

        .hero-ribbon-glow {
            position: absolute;
            top: -110px;
            right: -120px;
            width: 680px;
            height: 520px;
            background:
                radial-gradient(circle at 60% 40%, rgba(0, 195, 255, 0.34), transparent 58%),
                radial-gradient(circle at 35% 60%, rgba(217, 70, 239, 0.24), transparent 60%);
            filter: blur(42px);
            pointer-events: none;
            z-index: 0;
        }

        .hero-grid {
            position: relative;
            z-index: 1;
            display: grid;
            grid-template-columns: minmax(0, 1fr) minmax(0, 1.05fr);
            gap: 44px;
            align-items: center;
        }

        .breadcrumb {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            font-size: 13px;
            font-weight: 600;
            color: rgba(241, 245, 249, 0.92);
            background: rgba(7, 19, 36, 0.52);
            backdrop-filter: blur(10px);
            border: 1px solid rgba(255, 255, 255, 0.16);
            padding: 6px 14px;
            border-radius: 9999px;
            margin-bottom: 18px;
            flex-wrap: wrap;
        }
        .breadcrumb a {
            color: rgba(226, 232, 240, 0.9);
            text-decoration: none;
        }
        .breadcrumb a:hover {
            color: #FFFFFF;
        }
        .breadcrumb .current {
            color: #38E4FF;
            font-weight: 700;
        }

        .hero-title {
            font-family: var(--font-display);
            font-size: clamp(2.15rem, 4.4vw, 4.1rem);
            font-weight: 700;
            line-height: 1.06;
            letter-spacing: -0.03em;
            color: #FFFFFF;
            text-shadow: 0 4px 24px rgba(0, 0, 0, 0.48);
            margin: 0 0 18px;
            text-wrap: balance;
        }

        .hero-subtitle {
            font-size: 16.5px;
            line-height: 1.6;
            color: rgba(248, 250, 252, 0.95);
            text-shadow: 0 2px 14px rgba(0, 0, 0, 0.5);
            margin: 0 0 28px;
            max-width: 54ch;
        }

        .hero-cta-row {
            display: flex;
            align-items: center;
            flex-wrap: wrap;
            gap: 12px;
        }

        .hero-trust-note {
            margin-top: 18px;
            display: flex;
            align-items: center;
            gap: 10px;
            flex-wrap: wrap;
            font-size: 13px;
            color: #F1F5F9;
        }
        .hero-trust-item {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            background: rgba(7, 19, 36, 0.52);
            backdrop-filter: blur(8px);
            border: 1px solid rgba(255, 255, 255, 0.16);
            padding: 5px 11px;
            border-radius: 9999px;
            transition: transform 260ms var(--spring-bounce), border-color 180ms ease;
        }
        .hero-trust-item:hover {
            transform: translateY(-2px) scale(1.03);
            border-color: rgba(56, 228, 255, 0.55);
        }
        .hero-trust-item svg {
            width: 15px;
            height: 15px;
            color: var(--hg-cyan);
        }

        /* Elevated Liquid Glass Translator Card */
        .translator-card {
            background: var(--glass-bg-card);
            backdrop-filter: var(--glass-blur);
            -webkit-backdrop-filter: var(--glass-blur);
            border: 1px solid var(--hg-border-strong);
            border-radius: 28px;
            padding: 22px;
            box-shadow: var(--shadow-card), var(--glass-rim);
        }

        .form-alert {
            display: none;
            align-items: flex-start;
            gap: 10px;
            background: var(--hg-danger-bg);
            backdrop-filter: blur(12px);
            border: 1px solid rgba(252, 165, 165, 0.45);
            color: #FEE2E2;
            padding: 11px 14px;
            border-radius: 12px;
            font-size: 13.5px;
            margin-bottom: 14px;
        }
        .form-alert.visible {
            display: flex;
            animation: cuteWiggle 420ms var(--spring-bounce);
        }
        .form-alert svg {
            width: 18px;
            height: 18px;
            flex-shrink: 0;
            margin-top: 2px;
        }

        .dropzone {
            background: var(--glass-bg-inner);
            border: 1.5px dashed rgba(255, 255, 255, 0.34);
            border-radius: 18px;
            padding: 26px 20px;
            text-align: center;
            cursor: pointer;
            transition: border-color var(--transition-fast), background-color var(--transition-fast);
            position: relative;
        }
        .dropzone:hover,
        .dropzone.dragover {
            border-color: var(--hg-cyan);
            background: rgba(0, 195, 255, 0.14);
        }
        .dropzone.has-error {
            border-color: var(--hg-danger);
            background: var(--hg-danger-bg);
        }
        .dropzone:focus-within {
            border-color: var(--hg-ring);
            box-shadow: 0 0 0 3px rgba(56, 228, 255, 0.25);
        }

        .dropzone-input {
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

        .drop-icon-circle {
            width: 48px;
            height: 48px;
            border-radius: 14px;
            margin: 0 auto 12px;
            background: rgba(255, 255, 255, 0.14);
            border: 1px solid var(--hg-border-strong);
            color: #FFFFFF;
            display: flex;
            align-items: center;
            justify-content: center;
            box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.4);
            animation: cuteFloat 3.4s ease-in-out infinite;
            transition: transform 320ms var(--spring-bounce), border-color 180ms ease, background 180ms ease;
        }
        .dropzone:hover .drop-icon-circle,
        .dropzone.dragover .drop-icon-circle {
            animation-play-state: paused;
            transform: scale(1.14) rotate(-6deg);
            border-color: var(--hg-cyan);
            background: rgba(0, 195, 255, 0.24);
        }
        .drop-icon-circle svg {
            width: 22px;
            height: 22px;
        }

        .drop-title {
            font-weight: 700;
            font-size: 16px;
            color: #FFFFFF;
            margin-bottom: 4px;
        }

        .drop-hint {
            font-size: 13px;
            color: var(--hg-muted);
            margin-bottom: 14px;
        }

        .drop-pick-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            min-height: 44px;
            padding: 9px 18px;
            background: rgba(255, 255, 255, 0.16);
            color: #FFFFFF;
            border: 1px solid var(--hg-border-strong);
            border-radius: 12px;
            font-family: var(--font-sans);
            font-size: 14px;
            font-weight: 600;
            cursor: pointer;
            position: relative;
            overflow: hidden;
            box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.35);
            transition: transform 280ms var(--spring-bounce), border-color var(--transition-fast), background-color var(--transition-fast), box-shadow 220ms ease;
        }
        .drop-pick-btn:hover {
            border-color: var(--hg-cyan);
            background: rgba(255, 255, 255, 0.26);
            transform: translateY(-2px) scale(1.03);
            box-shadow: 0 10px 22px rgba(0, 195, 255, 0.24), inset 0 1px 0 rgba(255, 255, 255, 0.5);
        }
        .drop-pick-btn:active {
            transform: translateY(1px) scale(0.94);
        }
        .drop-pick-btn:focus-visible {
            outline: 2px solid var(--hg-ring);
            outline-offset: 2px;
        }
        .drop-pick-btn svg {
            width: 16px;
            height: 16px;
            transition: transform 260ms var(--spring-bounce);
        }
        .drop-pick-btn:hover svg {
            transform: scale(1.16) rotate(-5deg);
        }

        .file-chip {
            display: none;
            align-items: center;
            justify-content: center;
            gap: 8px;
            margin: 14px auto 0;
            max-width: 100%;
            background: var(--hg-success-bg);
            border: 1px solid rgba(110, 231, 183, 0.45);
            color: #A7F3D0;
            padding: 7px 14px;
            border-radius: 10px;
            font-size: 13px;
            font-weight: 600;
            overflow-wrap: anywhere;
        }
        .file-chip.visible {
            display: inline-flex;
            animation: pillPopIn 340ms var(--spring-bounce) both;
        }
        .file-chip svg {
            width: 16px;
            height: 16px;
            flex-shrink: 0;
        }

        /* YouTube / TikTok URL Search & Preview */
        .url-search-block {
            margin-top: 14px;
        }
        .url-search-label {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 8px;
            font-size: 13px;
            font-weight: 700;
            color: var(--hg-body);
            margin-bottom: 7px;
        }
        .url-platform-hints {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            font-size: 11.5px;
            font-weight: 600;
            color: var(--hg-muted);
        }
        .url-input-row {
            display: flex;
            align-items: stretch;
            gap: 8px;
        }
        .url-input-wrap {
            position: relative;
            flex: 1;
            min-width: 0;
        }
        .url-input-icon {
            position: absolute;
            left: 12px;
            top: 50%;
            transform: translateY(-50%);
            width: 17px;
            height: 17px;
            color: var(--hg-muted);
            pointer-events: none;
        }
        .url-input {
            width: 100%;
            min-height: 44px;
            padding: 9px 12px 9px 38px;
            border-radius: 12px;
            border: 1px solid var(--hg-border-strong);
            background: rgba(8, 18, 36, 0.34);
            color: #FFFFFF;
            font-family: var(--font-sans);
            font-size: 13.5px;
            transition: border-color var(--transition-fast), background-color var(--transition-fast);
        }
        .url-input::placeholder {
            color: rgba(203, 213, 225, 0.72);
        }
        .url-input:focus-visible {
            outline: 2px solid var(--hg-ring);
            outline-offset: 2px;
            border-color: var(--hg-cyan);
            background: rgba(8, 18, 36, 0.52);
        }
        .url-search-btn {
            min-height: 44px;
            padding: 9px 14px;
            border-radius: 12px;
            border: 1px solid var(--hg-border-strong);
            background: rgba(255, 255, 255, 0.14);
            color: #FFFFFF;
            font-family: var(--font-sans);
            font-size: 13.5px;
            font-weight: 700;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            cursor: pointer;
            flex-shrink: 0;
            position: relative;
            overflow: hidden;
            transition: transform 280ms var(--spring-bounce), background-color var(--transition-fast), border-color var(--transition-fast), box-shadow 220ms ease;
        }
        .url-search-btn:hover:not(:disabled) {
            background: var(--hg-cyan-soft);
            border-color: var(--hg-cyan);
            transform: translateY(-2px) scale(1.03);
            box-shadow: 0 8px 20px rgba(0, 195, 255, 0.24);
        }
        .url-search-btn:active:not(:disabled) {
            transform: translateY(1px) scale(0.94);
        }
        .url-search-btn:focus-visible {
            outline: 2px solid var(--hg-ring);
            outline-offset: 2px;
        }
        .url-search-btn:disabled {
            opacity: 0.65;
            cursor: wait;
        }
        .url-search-btn svg {
            width: 15px;
            height: 15px;
            transition: transform 260ms var(--spring-bounce);
        }
        .url-search-btn:hover:not(:disabled) svg {
            transform: rotate(-10deg) scale(1.16);
        }

        .url-preview-card {
            display: none;
            margin-top: 10px;
            padding: 10px 12px;
            border-radius: 14px;
            border: 1px solid rgba(56, 228, 255, 0.45);
            background: rgba(0, 195, 255, 0.16);
            backdrop-filter: blur(14px);
            gap: 12px;
            align-items: center;
        }
        .url-preview-card.visible {
            display: flex;
            animation: pillPopIn 360ms var(--spring-bounce) both;
        }
        .url-preview-thumb {
            width: 92px;
            height: 54px;
            border-radius: 8px;
            object-fit: cover;
            background: #0F172A;
            flex-shrink: 0;
        }
        .url-preview-meta {
            flex: 1;
            min-width: 0;
        }
        .url-preview-badges {
            display: flex;
            align-items: center;
            gap: 6px;
            flex-wrap: wrap;
            margin-bottom: 3px;
        }
        .url-platform-badge {
            display: inline-flex;
            align-items: center;
            padding: 2px 8px;
            border-radius: 9999px;
            font-size: 11px;
            font-weight: 700;
            text-transform: uppercase;
            background: var(--hg-teal-dark);
            color: var(--hg-cyan);
        }
        .url-duration-badge {
            font-family: var(--font-mono);
            font-size: 11.5px;
            font-weight: 600;
            color: var(--hg-body);
            font-variant-numeric: tabular-nums;
        }
        .url-preview-title {
            font-size: 13px;
            font-weight: 700;
            color: var(--hg-ink);
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }
        .url-preview-uploader {
            font-size: 11.5px;
            color: var(--hg-muted);
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }
        .url-clear-btn {
            min-width: 36px;
            min-height: 36px;
            border-radius: 8px;
            border: 1px solid var(--hg-border);
            background: rgba(255, 255, 255, 0.12);
            color: #E2E8F0;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            flex-shrink: 0;
            transition: transform 280ms var(--spring-bounce), color 160ms ease, border-color 160ms ease, background 160ms ease;
        }
        .url-clear-btn:hover {
            color: #FCA5A5;
            border-color: rgba(252, 165, 165, 0.55);
            background: rgba(220, 38, 38, 0.22);
            transform: scale(1.08);
        }
        .url-clear-btn:hover svg {
            transform: rotate(90deg);
        }
        .url-clear-btn svg {
            transition: transform 260ms var(--spring-bounce);
        }
        .url-clear-btn:active {
            transform: scale(0.9);
        }
        .url-clear-btn:focus-visible {
            outline: 2px solid var(--hg-ring);
            outline-offset: 2px;
        }

        /* Live Mic Recorder & EN/VI Controls (Speech-To-Text Enhanced) */
        .mic-record-box {
            margin-top: 12px;
            padding: 12px 14px;
            border-radius: 14px;
            border: 1px solid var(--hg-border);
            background: var(--glass-bg-inner);
            display: flex;
            flex-direction: column;
            gap: 10px;
        }
        .mic-record-top {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            flex-wrap: wrap;
        }
        .mic-record-btn {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            min-height: 40px;
            padding: 8px 14px;
            border-radius: 12px;
            border: 1px solid rgba(56, 228, 255, 0.45);
            background: rgba(0, 195, 255, 0.18);
            color: #FFFFFF;
            font-family: var(--font-sans);
            font-size: 13px;
            font-weight: 700;
            cursor: pointer;
            transition: transform 260ms var(--spring-bounce), background-color 180ms ease, border-color 180ms ease;
        }
        .mic-record-btn:hover {
            background: rgba(0, 195, 255, 0.30);
            transform: translateY(-1px) scale(1.02);
        }
        .mic-record-btn.is-recording {
            border-color: rgba(248, 113, 113, 0.78);
            background: rgba(220, 38, 38, 0.32);
            color: #FEE2E2;
        }
        .mic-record-dot {
            width: 8px;
            height: 8px;
            border-radius: 9999px;
            background: #22D3EE;
        }
        .mic-record-btn.is-recording .mic-record-dot {
            background: #EF4444;
            box-shadow: 0 0 0 4px rgba(239, 68, 68, 0.32);
            animation: pulse 1s infinite;
        }
        @keyframes pulse {
            0%, 100% { opacity: 1; transform: scale(1); }
            50% { opacity: 0.45; transform: scale(1.25); }
        }
        .mic-timer-pill {
            font-size: 12px;
            font-weight: 700;
            font-variant-numeric: tabular-nums;
            color: #BAE6FD;
            padding: 4px 10px;
            border-radius: 9999px;
            background: rgba(8, 26, 48, 0.45);
            border: 1px solid rgba(255, 255, 255, 0.16);
        }
        .mic-progress-track {
            width: 100%;
            height: 6px;
            border-radius: 9999px;
            background: rgba(255, 255, 255, 0.12);
            overflow: hidden;
            display: none;
        }
        .mic-progress-track.visible { display: block; }
        .mic-progress-fill {
            width: 0%;
            height: 100%;
            border-radius: 9999px;
            background: linear-gradient(90deg, #22D3EE, #38BDF8);
            transition: width 220ms linear;
        }
        .mic-preview-audio {
            width: 100%;
            height: 36px;
            display: none;
        }
        .mic-preview-audio.visible { display: block; }

        .en-vi-controls-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 10px;
            margin-bottom: 10px;
        }
        @media (max-width: 600px) {
            .en-vi-controls-grid { grid-template-columns: 1fr; }
        }
        .en-vi-field {
            display: flex;
            flex-direction: column;
            gap: 5px;
        }
        .en-vi-field label {
            font-size: 12px;
            font-weight: 700;
            color: var(--hg-body);
        }
        .en-vi-select {
            min-height: 40px;
            padding: 7px 10px;
            border-radius: 11px;
            border: 1px solid var(--hg-border);
            background: rgba(8, 25, 48, 0.56);
            color: #FFFFFF;
            font-family: var(--font-sans);
            font-size: 13px;
            font-weight: 600;
            outline: none;
            cursor: pointer;
            transition: border-color 180ms ease;
        }
        .en-vi-select:focus {
            border-color: var(--hg-cyan);
        }

        /* 3 Real AI Pipeline Toggles inside Card */
        .pipeline-options {
            border: 0;
            margin: 16px 0 0;
            padding: 0;
        }
        .pipeline-legend {
            font-size: 12.5px;
            font-weight: 700;
            color: var(--hg-muted);
            margin-bottom: 8px;
            display: block;
        }
        .options-stack {
            display: grid;
            gap: 8px;
        }
        .opt-row {
            display: flex;
            align-items: flex-start;
            gap: 10px;
            min-height: 44px;
            padding: 10px 12px;
            border-radius: 12px;
            border: 1px solid var(--hg-border);
            background: var(--glass-bg-inner);
            cursor: pointer;
            transition: transform 260ms var(--spring-bounce), border-color var(--transition-fast), background-color var(--transition-fast), box-shadow 200ms ease;
        }
        .opt-row:hover {
            border-color: rgba(56, 228, 255, 0.65);
            background: rgba(255, 255, 255, 0.14);
            transform: translateX(3px);
        }
        .opt-row:active {
            transform: scale(0.985);
        }
        .opt-row:has(input:focus-visible) {
            outline: 2px solid var(--hg-ring);
            outline-offset: 2px;
        }
        .opt-row input[type="checkbox"] {
            width: 18px;
            height: 18px;
            margin: 2px 0 0;
            accent-color: var(--hg-cyan);
            cursor: pointer;
            flex-shrink: 0;
        }
        .opt-title {
            display: block;
            font-size: 13.5px;
            font-weight: 700;
            color: var(--hg-ink);
        }
        .opt-desc {
            display: block;
            font-size: 12px;
            color: var(--hg-muted);
            margin-top: 1px;
        }

        /* Bottom Target Row (Dịch sang + Submit CTA) */
        .widget-footer-row {
            margin-top: 16px;
            padding-top: 14px;
            border-top: 1px solid var(--hg-border);
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            flex-wrap: wrap;
        }

        .target-lang-group {
            display: flex;
            align-items: center;
            gap: 10px;
            position: relative;
        }
        .target-label {
            font-size: 13.5px;
            font-weight: 600;
            color: var(--hg-body);
        }
        .target-combobox {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            min-height: 44px;
            padding: 8px 14px;
            border-radius: 12px;
            border: 1px solid var(--hg-border-strong);
            background: rgba(255, 255, 255, 0.14);
            color: #FFFFFF;
            font-family: var(--font-sans);
            font-size: 14px;
            font-weight: 700;
            cursor: pointer;
            position: relative;
            overflow: hidden;
            transition: transform 280ms var(--spring-bounce), background-color var(--transition-fast), border-color var(--transition-fast), box-shadow 220ms ease;
        }
        .target-combobox:hover {
            background: rgba(255, 255, 255, 0.24);
            border-color: var(--hg-cyan);
            transform: translateY(-2px) scale(1.03);
            box-shadow: 0 8px 20px rgba(0, 195, 255, 0.24);
        }
        .target-combobox:active {
            transform: translateY(1px) scale(0.95);
        }
        .target-combobox:focus-visible {
            outline: 2px solid var(--hg-ring);
            outline-offset: 2px;
        }

        .lang-popover {
            position: absolute;
            bottom: calc(100% + 8px);
            left: 0;
            width: 280px;
            background: rgba(10, 22, 42, 0.86);
            backdrop-filter: blur(24px) saturate(180%);
            -webkit-backdrop-filter: blur(24px) saturate(180%);
            border: 1px solid var(--hg-border-strong);
            border-radius: 14px;
            padding: 12px;
            box-shadow: 0 18px 40px rgba(0, 0, 0, 0.4), var(--glass-rim);
            display: none;
            z-index: 40;
            font-size: 12.5px;
            color: var(--hg-body);
        }
        .lang-popover.open {
            display: block;
            animation: pillPopIn 280ms var(--spring-bounce) both;
        }
        .lang-popover-title {
            font-weight: 700;
            color: #FFFFFF;
            margin-bottom: 6px;
        }
        .lang-popover-list {
            display: flex;
            flex-wrap: wrap;
            gap: 6px;
            margin-top: 8px;
        }
        .lang-chip-mini {
            background: rgba(255, 255, 255, 0.12);
            border: 1px solid var(--hg-border);
            color: #FFFFFF;
            padding: 3px 8px;
            border-radius: 999px;
            font-size: 11.5px;
            font-weight: 600;
        }

        .submit-cta {
            flex: 1;
            min-width: 190px;
            min-height: 46px;
        }
        .submit-cta:disabled {
            opacity: 0.65;
            cursor: wait;
        }

        #loading {
            display: none;
            margin-top: 14px;
            background: linear-gradient(135deg, rgba(255, 255, 255, 0.14) 0%, rgba(0, 195, 255, 0.14) 100%);
            backdrop-filter: blur(18px) saturate(165%);
            -webkit-backdrop-filter: blur(18px) saturate(165%);
            border: 1px solid rgba(56, 228, 255, 0.45);
            box-shadow: 0 14px 32px rgba(2, 8, 23, 0.28), inset 0 1px 0 rgba(255, 255, 255, 0.32);
            padding: 16px 18px;
            border-radius: 18px;
        }
        #loading.visible {
            display: flex;
            flex-direction: column;
            align-items: center;
            gap: 10px;
            animation: pillPopIn 340ms var(--spring-bounce) both;
        }
        .spinner-row {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            font-weight: 700;
            font-size: 13.5px;
            color: #E0F7FF;
            text-align: center;
        }

        /* Cute Long Cat Loader (Meowish CSS Cat Spinner, transparent Liquid Glass) */
        .cat-loader-stage {
            position: relative;
            width: 164px;
            height: 164px;
            display: grid;
            place-items: center;
            margin: 2px auto 0;
        }
        .cat-center-text {
            font-family: var(--font-sans);
            font-size: 14px;
            font-weight: 800;
            letter-spacing: 0.03em;
            color: #FFFFFF;
            text-shadow: 0 2px 12px rgba(0, 195, 255, 0.65);
            user-select: none;
            z-index: 4;
        }
        .cat {
            position: absolute;
            inset: 0;
            font-size: 10.5px;
            filter: drop-shadow(0 6px 14px rgba(2, 8, 23, 0.35));
        }
        .cat__segment,
        .cat__head-seg,
        .cat__tail-seg {
            position: absolute;
            top: 0;
            left: 50%;
            width: 2.7em;
            height: 100%;
            margin-left: -1.35em;
            transform-origin: 50% 50%;
            will-change: transform;
            animation: catSegmentLoop 2s cubic-bezier(0.6, 0, 0.4, 1) infinite running;
            animation-delay: calc(var(--i, 0) * -0.031s);
        }
        .cat__segment::before {
            content: "";
            display: block;
            width: 100%;
            height: 2.55em;
            margin-top: 0.65em;
            background: linear-gradient(180deg, #ffffff 20%, #e6e6e6 20% 80%, #ffffff 80%);
            border-radius: 0.38em;
        }
        .cat__head-seg {
            z-index: 3;
            animation-delay: 0s;
        }
        .cat__head-art {
            position: absolute;
            top: -0.15em;
            left: -0.82em;
            width: 4.35em;
            height: 4.15em;
            transform: rotate(90deg);
            pointer-events: none;
        }
        .cat__tail-seg {
            z-index: 1;
            animation-delay: -0.73s;
        }
        .cat__tail-art {
            position: absolute;
            top: 0.55em;
            left: -0.35em;
            width: 3.3em;
            height: 2.65em;
            transform: rotate(0deg);
            pointer-events: none;
        }
        @keyframes catSegmentLoop {
            from { transform: rotate(0deg); }
            to { transform: rotate(360deg); }
        }
        @keyframes spin { to { transform: rotate(360deg); } }

        /* ================= SECTION 2: STATS & STACK LOGOS ================= */
        .mist-band {
            background: var(--glass-bg);
            backdrop-filter: var(--glass-blur);
            -webkit-backdrop-filter: var(--glass-blur);
            border: 1px solid var(--hg-border-strong);
            box-shadow: var(--shadow-card), var(--glass-rim);
            border-radius: var(--radius-section);
            padding: 44px 36px;
            margin: 0 auto;
            max-width: 1340px;
        }

        .counters-grid {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 18px;
        }

        .dark-counter-card {
            background: rgba(6, 14, 28, 0.42);
            backdrop-filter: blur(16px);
            border: 1px solid rgba(255, 255, 255, 0.22);
            box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.28);
            color: var(--hg-white);
            border-radius: 20px;
            padding: 26px 22px;
            text-align: center;
            transition: transform 340ms var(--spring-bounce), border-color 220ms ease, box-shadow 260ms ease;
        }
        .dark-counter-card:hover {
            transform: translateY(-5px) scale(1.015);
            border-color: rgba(56, 228, 255, 0.55);
            box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.42), 0 18px 36px rgba(0, 195, 255, 0.2);
        }
        .dark-counter-num {
            font-family: var(--font-display);
            font-size: clamp(1.9rem, 3vw, 2.75rem);
            font-weight: 700;
            letter-spacing: -0.02em;
            font-variant-numeric: tabular-nums;
            line-height: 1.1;
            margin-bottom: 6px;
        }
        .dark-counter-label {
            font-size: 13.5px;
            color: #CBD5E1;
            font-weight: 500;
        }

        .stack-strip {
            margin-top: 32px;
            padding-top: 26px;
            border-top: 1px solid var(--hg-border);
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 18px;
        }
        .stack-caption {
            font-size: 13.5px;
            font-weight: 600;
            color: var(--hg-muted);
        }
        .stack-logos {
            display: flex;
            align-items: center;
            flex-wrap: wrap;
            gap: 22px;
        }
        .stack-logo-item {
            font-family: var(--font-display);
            font-weight: 700;
            font-size: 16px;
            color: #E2E8F0;
            letter-spacing: -0.01em;
        }

        /* ================= SECTION HEADINGS & SHARED ================= */
        .section-pad {
            padding: 84px 0;
        }
        .section-header-center {
            text-align: center;
            max-width: 820px;
            margin: 0 auto 40px;
        }
        .section-header-split {
            display: flex;
            align-items: flex-end;
            justify-content: space-between;
            gap: 24px;
            flex-wrap: wrap;
            margin-bottom: 36px;
        }
        .section-h2 {
            font-family: var(--font-display);
            font-size: clamp(1.85rem, 3.6vw, 3.35rem);
            font-weight: 700;
            line-height: 1.08;
            letter-spacing: -0.025em;
            color: #FFFFFF;
            text-shadow: 0 2px 16px rgba(0, 0, 0, 0.35);
            margin: 0 0 14px;
            text-wrap: balance;
        }
        .on-video-text .section-h2 {
            color: #FFFFFF;
            text-shadow: 0 4px 22px rgba(0, 0, 0, 0.5);
        }
        .on-video-text .hl-teal {
            color: #38E4FF;
        }
        .on-video-text .section-desc {
            color: rgba(241, 245, 249, 0.95);
            text-shadow: 0 2px 12px rgba(0, 0, 0, 0.5);
        }
        .hl-teal {
            color: var(--hg-teal-accent);
        }
        .hl-green {
            color: #6EE7B7;
        }
        .section-desc {
            font-size: 16px;
            color: var(--hg-body);
            line-height: 1.6;
            margin: 0;
            max-width: 66ch;
        }

        /* ================= SECTION 3: FLAGSHIP 3-VIDEO SHOWCASE ================= */
        .showcase-cyan-box {
            background: linear-gradient(135deg, rgba(0, 195, 255, 0.22) 0%, rgba(12, 26, 48, 0.34) 100%);
            backdrop-filter: var(--glass-blur);
            -webkit-backdrop-filter: var(--glass-blur);
            border-radius: 32px;
            padding: 26px;
            border: 1px solid rgba(56, 228, 255, 0.38);
            box-shadow: var(--shadow-card), var(--glass-rim);
        }

        .video-trio-grid {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 18px;
        }

        .demo-video-card {
            background: var(--glass-bg-card);
            backdrop-filter: blur(18px);
            border-radius: 20px;
            overflow: hidden;
            border: 1px solid var(--hg-border);
            box-shadow: 0 14px 32px rgba(2, 6, 23, 0.28), var(--glass-rim);
            display: flex;
            flex-direction: column;
            transition: transform 360ms var(--spring-bounce), border-color 220ms ease, box-shadow 260ms ease;
        }
        .demo-video-card:hover {
            transform: translateY(-6px) scale(1.015);
            border-color: rgba(56, 228, 255, 0.65);
            box-shadow: 0 24px 52px rgba(0, 195, 255, 0.22), var(--glass-rim);
        }

        .demo-video-frame {
            position: relative;
            background: #0F172A;
            aspect-ratio: 16 / 9;
        }
        .demo-video-frame video {
            width: 100%;
            height: 100%;
            object-fit: cover;
            display: block;
        }

        .demo-card-meta {
            padding: 14px 16px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
        }
        .demo-card-label {
            display: flex;
            align-items: center;
            gap: 10px;
            min-width: 0;
        }
        .demo-card-title {
            font-weight: 700;
            font-size: 14px;
            color: #FFFFFF;
        }
        .demo-card-sub {
            font-size: 12px;
            color: var(--hg-muted);
        }

        .play-pill-btn {
            min-width: 40px;
            min-height: 40px;
            padding: 8px 12px;
            border-radius: var(--radius-pill);
            border: 1px solid var(--hg-border-strong);
            background: rgba(255, 255, 255, 0.16);
            color: #FFFFFF;
            font-family: var(--font-sans);
            font-size: 12.5px;
            font-weight: 700;
            display: inline-flex;
            align-items: center;
            gap: 5px;
            cursor: pointer;
            flex-shrink: 0;
            position: relative;
            overflow: hidden;
            transition: transform 280ms var(--spring-bounce), background-color var(--transition-fast), border-color var(--transition-fast), color var(--transition-fast), box-shadow 220ms ease;
        }
        .play-pill-btn:hover {
            background: var(--hg-cyan);
            border-color: var(--hg-cyan);
            color: var(--hg-teal-dark);
            transform: translateY(-2px) scale(1.05);
            box-shadow: 0 8px 20px rgba(0, 195, 255, 0.32);
        }
        .play-pill-btn:active {
            transform: scale(0.92);
        }
        .play-pill-btn:focus-visible {
            outline: 2px solid var(--hg-ring);
            outline-offset: 2px;
        }
        .play-pill-btn svg {
            width: 14px;
            height: 14px;
            transition: transform 260ms var(--spring-bounce);
        }
        .play-pill-btn:hover svg {
            transform: scale(1.22);
        }

        /* ================= SECTION 4: BENTO GRID ================= */
        .bento-grid {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 18px;
        }

        .bento-card {
            border-radius: var(--radius-card);
            border: 1px solid var(--hg-border);
            padding: 26px;
            background: var(--glass-bg-card);
            backdrop-filter: blur(18px);
            -webkit-backdrop-filter: blur(18px);
            box-shadow: inset 0 1.5px 0 rgba(255, 255, 255, 0.34), 0 14px 32px rgba(2, 6, 23, 0.22);
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            gap: 16px;
            transition: transform 360ms var(--spring-bounce), border-color 220ms ease, box-shadow 260ms ease;
        }
        .bento-card:hover {
            transform: translateY(-6px) scale(1.012);
            border-color: rgba(255, 255, 255, 0.5);
            box-shadow: inset 0 1.5px 0 rgba(255, 255, 255, 0.52), 0 22px 46px rgba(2, 6, 23, 0.36);
        }
        .bento-card:hover .bento-icon {
            transform: scale(1.12) rotate(-6deg);
            border-color: var(--hg-cyan);
        }
        .bento-card-pink {
            background: var(--hg-pink-prism);
            border-color: rgba(244, 114, 182, 0.48);
        }
        .bento-card-dark {
            background: var(--hg-dark-bento);
            color: var(--hg-white);
            border-color: rgba(56, 228, 255, 0.32);
        }

        .bento-icon {
            width: 42px;
            height: 42px;
            border-radius: 50%;
            background: rgba(255, 255, 255, 0.16);
            border: 1px solid rgba(255, 255, 255, 0.28);
            color: #FFFFFF;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            margin-bottom: 14px;
            transition: transform 320ms var(--spring-bounce), border-color 200ms ease, background 200ms ease;
        }
        .bento-card-dark .bento-icon {
            background: rgba(0, 195, 255, 0.2);
            color: var(--hg-cyan);
        }
        .bento-icon svg {
            width: 20px;
            height: 20px;
        }

        .bento-h3 {
            margin: 0 0 8px;
            font-family: var(--font-display);
            font-size: 20px;
            font-weight: 700;
            line-height: 1.25;
            letter-spacing: -0.015em;
            color: #FFFFFF;
        }
        .bento-p {
            margin: 0;
            font-size: 14.5px;
            line-height: 1.55;
            color: var(--hg-body);
        }
        .bento-card-pink .bento-p {
            color: #FDF4FF;
        }
        .bento-card-dark .bento-p {
            color: #E2E8F0;
        }

        .bento-lang-pills {
            display: flex;
            flex-wrap: wrap;
            gap: 8px;
            margin-top: 12px;
        }
        .bento-lang-btn {
            display: inline-flex;
            align-items: center;
            gap: 7px;
            min-height: 36px;
            padding: 6px 12px;
            border-radius: var(--radius-pill);
            border: 1px solid rgba(255, 255, 255, 0.22);
            background: rgba(255, 255, 255, 0.06);
            color: var(--hg-white);
            font-family: var(--font-sans);
            font-size: 13px;
            font-weight: 600;
            cursor: pointer;
            transition: transform 260ms var(--spring-bounce), background-color var(--transition-fast), color var(--transition-fast), border-color var(--transition-fast), box-shadow 200ms ease;
        }
        .bento-lang-btn:hover,
        .bento-lang-btn.active {
            background: var(--hg-cyan);
            color: var(--hg-black);
            border-color: var(--hg-cyan);
            box-shadow: 0 6px 18px rgba(0, 195, 255, 0.28);
        }
        .bento-lang-btn:hover {
            transform: translateY(-2px) scale(1.04);
        }
        .bento-lang-btn:active {
            transform: scale(0.93);
        }
        .bento-lang-btn:focus-visible {
            outline: 2px solid var(--hg-cyan);
            outline-offset: 2px;
        }

        .bento-lang-preview {
            margin-top: 12px;
            padding: 10px 12px;
            border-radius: 12px;
            background: rgba(0, 0, 0, 0.34);
            border: 1px solid rgba(0, 195, 255, 0.28);
            font-size: 12.5px;
            color: #E2E8F0;
            line-height: 1.5;
        }
        .bento-lang-preview code {
            font-family: var(--font-mono);
            color: #7DD3FC;
        }

        /* ================= SECTION 5: INTERACTIVE LANGUAGE SWITCHER ================= */
        .switcher-shell {
            display: grid;
            grid-template-columns: minmax(0, 1.35fr) minmax(0, 0.85fr);
            gap: 28px;
            align-items: center;
        }
        .switcher-video-wrap {
            background: #0B1120;
            border-radius: 26px;
            overflow: hidden;
            border: 1px solid var(--hg-border-strong);
            box-shadow: var(--shadow-card);
            position: relative;
        }
        .switcher-video-wrap video {
            width: 100%;
            aspect-ratio: 16 / 9;
            display: block;
            background: #000;
        }
        .switcher-controls {
            background: var(--glass-bg-card);
            backdrop-filter: var(--glass-blur);
            -webkit-backdrop-filter: var(--glass-blur);
            border-radius: 24px;
            padding: 24px;
            border: 1px solid var(--hg-border-strong);
            box-shadow: var(--shadow-card), var(--glass-rim);
        }
        .switcher-tabs {
            display: grid;
            gap: 10px;
            margin: 14px 0 18px;
        }
        .switcher-tab {
            display: flex;
            align-items: center;
            justify-content: space-between;
            min-height: 46px;
            padding: 10px 14px;
            border-radius: 12px;
            border: 1px solid var(--hg-border);
            background: var(--glass-bg-inner);
            color: #FFFFFF;
            font-family: var(--font-sans);
            font-size: 14px;
            font-weight: 700;
            cursor: pointer;
            position: relative;
            overflow: hidden;
            transition: transform 280ms var(--spring-bounce), background-color var(--transition-fast), border-color var(--transition-fast), box-shadow 220ms ease;
        }
        .switcher-tab:hover {
            transform: translateX(4px) scale(1.015);
            border-color: rgba(56, 228, 255, 0.6);
            background: rgba(255, 255, 255, 0.14);
        }
        .switcher-tab:active {
            transform: scale(0.96);
        }
        .switcher-tab[aria-pressed="true"] {
            background: var(--hg-cyan);
            color: var(--hg-teal-dark);
            border-color: var(--hg-cyan);
            box-shadow: 0 10px 26px rgba(0, 195, 255, 0.34);
        }
        .switcher-tab:focus-visible {
            outline: 2px solid var(--hg-ring);
            outline-offset: 2px;
        }

        .sub-features-3 {
            margin-top: 36px;
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 20px;
        }
        .sub-feature-box {
            padding: 20px;
            border-radius: 18px;
            background: var(--glass-bg-card);
            backdrop-filter: var(--glass-blur);
            -webkit-backdrop-filter: var(--glass-blur);
            border: 1px solid var(--hg-border);
            box-shadow: var(--glass-rim);
            transition: transform 340ms var(--spring-bounce), border-color 220ms ease, box-shadow 260ms ease;
        }
        .sub-feature-box:hover {
            transform: translateY(-5px) scale(1.015);
            border-color: rgba(56, 228, 255, 0.55);
            box-shadow: var(--glass-rim), 0 18px 38px rgba(0, 195, 255, 0.18);
        }
        .sub-feature-box h3 {
            margin: 0 0 6px;
            font-family: var(--font-display);
            font-size: 17px;
            color: #38E4FF;
        }
        .sub-feature-box p {
            margin: 0;
            font-size: 14px;
            color: var(--hg-body);
        }

        /* ================= SECTION 6: 3-STEP MINT CARDS ================= */
        .steps-grid {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 18px;
        }
        .step-card {
            background: linear-gradient(145deg, rgba(16, 185, 129, 0.24) 0%, rgba(6, 78, 59, 0.34) 100%);
            backdrop-filter: blur(18px);
            -webkit-backdrop-filter: blur(18px);
            border: 1px solid rgba(110, 231, 183, 0.42);
            box-shadow: inset 0 1.5px 0 rgba(255, 255, 255, 0.38), 0 14px 32px rgba(2, 6, 23, 0.22);
            border-radius: 24px;
            padding: 26px;
            color: #ECFDF5;
            display: flex;
            flex-direction: column;
            gap: 12px;
            transition: transform 360ms var(--spring-bounce), border-color 220ms ease, box-shadow 260ms ease;
        }
        .step-card:hover {
            transform: translateY(-6px) scale(1.015);
            border-color: rgba(167, 243, 208, 0.72);
            box-shadow: inset 0 1.5px 0 rgba(255, 255, 255, 0.56), 0 22px 46px rgba(16, 185, 129, 0.25);
        }
        .step-card:hover .step-badge {
            transform: scale(1.08) rotate(-2deg);
        }
        .step-badge {
            display: inline-flex;
            align-items: center;
            align-self: flex-start;
            padding: 4px 12px;
            border-radius: var(--radius-pill);
            background: rgba(110, 231, 183, 0.24);
            border: 1px solid rgba(110, 231, 183, 0.4);
            color: #A7F3D0;
            font-family: var(--font-display);
            font-size: 14px;
            font-weight: 700;
            transition: transform 280ms var(--spring-bounce);
        }
        .step-card h3 {
            margin: 0;
            font-family: var(--font-display);
            font-size: 21px;
            line-height: 1.25;
            color: #FFFFFF;
        }
        .step-card p {
            margin: 0;
            font-size: 14.5px;
            color: #D1FAE5;
            line-height: 1.55;
        }

        /* ================= SECTION 7: BENCHMARK NUMBERS ================= */
        .numbers-grid {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 18px;
            align-items: stretch;
        }
        .stat-col-card {
            border-radius: 24px;
            padding: 34px 24px;
            text-align: center;
            background: var(--glass-bg-card);
            backdrop-filter: blur(18px);
            border: 1px solid var(--hg-border);
            box-shadow: var(--glass-rim);
            transition: transform 360ms var(--spring-bounce), border-color 220ms ease, box-shadow 260ms ease;
        }
        .stat-col-card:hover {
            transform: translateY(-6px) scale(1.018);
            border-color: rgba(56, 228, 255, 0.65);
            box-shadow: var(--glass-rim), 0 22px 46px rgba(0, 195, 255, 0.24);
        }
        .stat-col-highlight {
            background: linear-gradient(145deg, rgba(0, 195, 255, 0.42) 0%, rgba(14, 116, 144, 0.42) 100%);
            border-color: rgba(56, 228, 255, 0.65);
            color: #FFFFFF;
            box-shadow: inset 0 1.5px 0 rgba(255, 255, 255, 0.5), 0 18px 40px rgba(0, 195, 255, 0.25);
        }
        .stat-big {
            font-family: var(--font-display);
            font-size: clamp(2.25rem, 4vw, 3.25rem);
            font-weight: 700;
            line-height: 1.05;
            font-variant-numeric: tabular-nums;
            margin-bottom: 10px;
            color: #FFFFFF;
        }
        .stat-caption {
            font-size: 14.5px;
            font-weight: 600;
            color: var(--hg-body);
        }

        /* ================= SECTION 8: CAPABILITY PILLS ================= */
        .seo-pills-grid {
            display: flex;
            flex-wrap: wrap;
            justify-content: center;
            gap: 12px;
        }
        .seo-pill {
            display: inline-flex;
            align-items: center;
            gap: 10px;
            padding: 12px 18px;
            border-radius: 30px;
            background: var(--glass-bg);
            backdrop-filter: var(--glass-blur);
            -webkit-backdrop-filter: var(--glass-blur);
            border: 1px solid var(--hg-border-strong);
            box-shadow: var(--glass-rim);
            font-size: 14px;
            font-weight: 600;
            color: #FFFFFF;
            text-decoration: none;
            position: relative;
            overflow: hidden;
            transition: transform 280ms var(--spring-bounce), border-color var(--transition-fast), box-shadow var(--transition-fast), background-color var(--transition-fast);
        }
        .seo-pill:hover {
            border-color: var(--hg-cyan);
            background: rgba(0, 195, 255, 0.24);
            box-shadow: 0 12px 28px rgba(0, 195, 255, 0.28);
            transform: translateY(-3px) scale(1.04);
        }
        .seo-pill:active {
            transform: scale(0.95);
        }
        .seo-pill:focus-visible {
            outline: 2px solid var(--hg-ring);
            outline-offset: 2px;
        }

        /* ================= SECTION 9: FAQ STICKY LEFT ================= */
        .faq-grid {
            display: grid;
            grid-template-columns: minmax(0, 0.85fr) minmax(0, 1.15fr);
            gap: 40px;
            align-items: start;
        }
        .faq-sticky {
            position: sticky;
            top: 112px;
        }
        .faq-list {
            display: grid;
            gap: 16px;
        }
        .faq-card {
            background: var(--glass-bg-card);
            backdrop-filter: var(--glass-blur);
            -webkit-backdrop-filter: var(--glass-blur);
            border: 1px solid var(--hg-border-strong);
            box-shadow: var(--shadow-card), var(--glass-rim);
            border-radius: 20px;
            padding: 24px 26px;
            transition: transform 320ms var(--spring-bounce), border-color 200ms ease, box-shadow 260ms ease;
        }
        .faq-card:hover {
            transform: translateY(-4px) translateX(4px);
            border-color: rgba(56, 228, 255, 0.52);
            box-shadow: var(--shadow-card), var(--glass-rim), 0 14px 32px rgba(0, 195, 255, 0.16);
        }
        .faq-card h3 {
            margin: 0 0 8px;
            font-family: var(--font-display);
            font-size: 18px;
            color: #FFFFFF;
        }
        .faq-card p {
            margin: 0;
            font-size: 14.5px;
            color: var(--hg-body);
            line-height: 1.6;
        }

        /* ================= SECTION 10: BOTTOM PASTEL CTA ================= */
        .bottom-cta-band {
            max-width: 1340px;
            margin: 0 auto 36px;
            border-radius: 36px;
            padding: 72px 24px;
            text-align: center;
            background:
                radial-gradient(620px 420px at 12% 50%, rgba(0, 195, 255, 0.34), transparent 65%),
                radial-gradient(560px 420px at 88% 45%, rgba(232, 121, 249, 0.28), transparent 65%),
                var(--glass-bg-card);
            backdrop-filter: var(--glass-blur);
            -webkit-backdrop-filter: var(--glass-blur);
            border: 1px solid var(--hg-border-strong);
            box-shadow: var(--shadow-card), var(--glass-rim);
        }
        .bottom-cta-band h2 {
            font-family: var(--font-display);
            font-size: clamp(2rem, 3.8vw, 3.1rem);
            margin: 0 0 12px;
            color: #FFFFFF;
            line-height: 1.1;
            letter-spacing: -0.025em;
        }
        .bottom-cta-band p {
            margin: 0 auto 26px;
            max-width: 54ch;
            color: var(--hg-body);
            font-size: 16px;
        }

        /* ================= SECTION 11: LIQUID GLASS FOOTER ================= */
        .site-footer {
            background: rgba(4, 10, 22, 0.56);
            backdrop-filter: blur(22px) saturate(160%);
            -webkit-backdrop-filter: blur(22px) saturate(160%);
            border-top: 1px solid rgba(255, 255, 255, 0.22);
            color: var(--hg-white);
            padding: 40px 0 36px;
        }
        .footer-top-bar {
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 16px;
            padding-bottom: 28px;
            border-bottom: 1px solid rgba(255, 255, 255, 0.14);
            margin-bottom: 32px;
        }
        .footer-grid {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 24px;
            margin-bottom: 32px;
        }
        .footer-col h3 {
            margin: 0 0 12px;
            font-size: 14px;
            font-weight: 700;
            color: var(--hg-white);
        }
        .footer-col ul {
            list-style: none;
            padding: 0;
            margin: 0;
            display: grid;
            gap: 8px;
        }
        .footer-col a {
            color: #9CA3AF;
            text-decoration: none;
            font-size: 13.5px;
        }
        .footer-col a:hover {
            color: var(--hg-cyan);
        }
        .footer-bottom-bar {
            padding-top: 22px;
            border-top: 1px solid rgba(255, 255, 255, 0.14);
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 12px;
            font-size: 13px;
            color: #9CA3AF;
        }

        .flag-svg {
            width: 20px;
            height: 20px;
            border-radius: 50%;
            flex-shrink: 0;
            border: 1px solid rgba(0, 0, 0, 0.12);
        }

        @media (prefers-reduced-motion: reduce) {
            html { scroll-behavior: auto; }
            .btn, .site-header, .dropzone, .opt-row, .play-pill-btn, .bento-lang-btn, .switcher-tab,
            .drop-pick-btn, .url-search-btn, .url-clear-btn, .bg-toggle-btn, .target-combobox,
            .seo-pill, .nav-link, .brand-logo, .scroll-top-bubble, .bento-card, .step-card,
            .stat-col-card, .demo-video-card, .faq-card, .dark-counter-card, .sub-feature-box {
                transition: none;
            }
            .btn::after, .drop-pick-btn::after, .url-search-btn::after, .target-combobox::after,
            .play-pill-btn::after, .switcher-tab::after, .seo-pill::after {
                display: none;
            }
            .hero-copy, .translator-card, .drop-icon-circle {
                animation: none;
            }
            .cat__segment, .cat__head-seg, .cat__tail-seg {
                animation-duration: 2.4s;
            }
            .reveal-ready {
                opacity: 1 !important;
                transform: none !important;
            }
        }

        /* ================= AUTH, TIER PERMISSIONS & VNĐ PRICING (LIQUID GLASS) ================= */
        .tier-badge {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            padding: 3px 10px;
            border-radius: 9999px;
            font-size: 11px;
            font-weight: 800;
            letter-spacing: 0.04em;
            text-transform: uppercase;
            border: 1px solid transparent;
        }
        .tier-badge-guest {
            background: rgba(148, 163, 184, 0.22);
            color: #E2E8F0;
            border-color: rgba(255, 255, 255, 0.24);
        }
        .tier-badge-free {
            background: rgba(16, 185, 129, 0.22);
            color: #A7F3D0;
            border-color: rgba(110, 231, 183, 0.45);
        }
        .tier-badge-plus {
            background: rgba(0, 195, 255, 0.24);
            color: #7DD3FC;
            border-color: rgba(56, 228, 255, 0.58);
            box-shadow: 0 0 14px rgba(0, 195, 255, 0.28);
        }
        .tier-badge-pro {
            background: linear-gradient(135deg, rgba(244, 114, 182, 0.36) 0%, rgba(168, 85, 247, 0.38) 100%);
            color: #FCE7F3;
            border-color: rgba(244, 114, 182, 0.65);
            box-shadow: 0 0 16px rgba(236, 72, 153, 0.32);
        }

        .account-pill {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 5px 12px 5px 7px;
            border-radius: 9999px;
            background: rgba(255, 255, 255, 0.12);
            border: 1px solid var(--hg-border-strong);
            color: #FFFFFF;
            font-size: 13px;
            font-weight: 600;
            box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.35);
        }
        .account-avatar {
            width: 28px;
            height: 28px;
            border-radius: 50%;
            background: linear-gradient(135deg, #38E4FF 0%, #6366F1 55%, #EC4899 100%);
            color: #FFFFFF;
            font-weight: 800;
            font-size: 12.5px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
        }
        .account-name {
            max-width: 112px;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }
        .btn-logout-mini {
            min-height: 36px;
            padding: 6px 11px;
            border-radius: 9999px;
            font-size: 12.5px;
            background: rgba(255, 255, 255, 0.1);
            border: 1px solid var(--hg-border);
            color: #E2E8F0;
        }
        .btn-logout-mini:hover {
            background: rgba(220, 38, 38, 0.25);
            border-color: rgba(252, 165, 165, 0.55);
            color: #FECACA;
        }

        .quota-banner {
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 8px;
            padding: 10px 14px;
            margin-bottom: 14px;
            border-radius: 14px;
            background: rgba(8, 20, 40, 0.42);
            border: 1px solid rgba(255, 255, 255, 0.22);
            font-size: 12.5px;
            color: var(--hg-body);
        }
        .quota-banner-left {
            display: flex;
            align-items: center;
            gap: 8px;
            flex-wrap: wrap;
        }
        .quota-action-link {
            border: 0;
            background: rgba(0, 195, 255, 0.2);
            border: 1px solid rgba(56, 228, 255, 0.5);
            color: #A5F3FC;
            font-family: inherit;
            font-size: 12px;
            font-weight: 700;
            padding: 5px 10px;
            border-radius: 9999px;
            cursor: pointer;
            transition: transform 240ms var(--spring-bounce), background 180ms ease;
        }
        .quota-action-link:hover {
            background: var(--hg-cyan);
            color: var(--hg-teal-dark);
            transform: scale(1.05);
        }

        .lock-pill {
            display: inline-flex;
            align-items: center;
            gap: 4px;
            padding: 2px 8px;
            border-radius: 9999px;
            font-size: 11px;
            font-weight: 700;
            background: rgba(245, 158, 11, 0.22);
            border: 1px solid rgba(252, 211, 77, 0.48);
            color: #FDE68A;
        }
        .opt-row.is-locked-opt {
            opacity: 0.78;
        }

        /* ================= PRICING SECTION (#pricing) ================= */
        .pricing-toggle-wrap {
            display: flex;
            justify-content: center;
            margin: 18px 0 34px;
        }
        .billing-switch-pill {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 6px;
            border-radius: 9999px;
            background: rgba(8, 20, 40, 0.46);
            backdrop-filter: blur(18px);
            border: 1px solid var(--hg-border-strong);
            box-shadow: var(--glass-rim);
        }
        .billing-cycle-btn {
            min-height: 40px;
            padding: 8px 18px;
            border-radius: 9999px;
            border: 0;
            background: transparent;
            color: var(--hg-body);
            font-family: inherit;
            font-size: 14px;
            font-weight: 700;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            transition: transform 260ms var(--spring-bounce), background 200ms ease, color 180ms ease;
        }
        .billing-cycle-btn[aria-pressed="true"] {
            background: var(--hg-cyan);
            color: var(--hg-teal-dark);
            box-shadow: 0 8px 20px rgba(0, 195, 255, 0.35);
        }
        .billing-cycle-btn:hover {
            transform: scale(1.03);
        }
        .save-badge-mini {
            background: rgba(16, 185, 129, 0.25);
            border: 1px solid rgba(110, 231, 183, 0.55);
            color: #A7F3D0;
            padding: 2px 7px;
            border-radius: 9999px;
            font-size: 11px;
            font-weight: 800;
        }
        .billing-cycle-btn[aria-pressed="true"] .save-badge-mini {
            background: #042F2E;
            color: #6EE7B7;
            border-color: transparent;
        }

        .pricing-grid {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 20px;
            align-items: stretch;
        }
        .pricing-card {
            border-radius: 26px;
            padding: 28px 24px;
            background: var(--glass-bg-card);
            backdrop-filter: var(--glass-blur);
            -webkit-backdrop-filter: var(--glass-blur);
            border: 1px solid var(--hg-border-strong);
            box-shadow: var(--shadow-card), var(--glass-rim);
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            gap: 20px;
            transition: transform 340ms var(--spring-bounce), border-color 220ms ease, box-shadow 260ms ease;
        }
        .pricing-card:hover {
            transform: translateY(-6px) scale(1.014);
        }
        .pricing-card-plus {
            background: linear-gradient(145deg, rgba(0, 195, 255, 0.22) 0%, rgba(10, 34, 62, 0.42) 100%);
            border-color: rgba(56, 228, 255, 0.62);
            box-shadow: 0 22px 54px rgba(0, 195, 255, 0.22), var(--glass-rim);
        }
        .pricing-card-pro {
            background: linear-gradient(145deg, rgba(244, 114, 182, 0.24) 0%, rgba(67, 24, 96, 0.4) 100%);
            border-color: rgba(244, 114, 182, 0.62);
            box-shadow: 0 22px 54px rgba(236, 72, 153, 0.22), var(--glass-rim);
        }
        .pricing-head {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
        }
        .pricing-name {
            margin: 0;
            font-family: var(--font-display);
            font-size: 24px;
            font-weight: 700;
            color: #FFFFFF;
        }
        .pricing-price-row {
            margin: 14px 0 6px;
            display: flex;
            align-items: baseline;
            gap: 6px;
            flex-wrap: wrap;
        }
        .pricing-amount {
            font-family: var(--font-display);
            font-size: clamp(1.9rem, 3vw, 2.55rem);
            font-weight: 700;
            color: #FFFFFF;
            font-variant-numeric: tabular-nums;
            line-height: 1.05;
        }
        .pricing-period {
            font-size: 14px;
            color: var(--hg-muted);
            font-weight: 600;
        }
        .pricing-subnote {
            min-height: 20px;
            font-size: 12.5px;
            color: #A7F3D0;
            font-weight: 600;
            margin-bottom: 10px;
        }
        .pricing-tagline {
            margin: 0 0 16px;
            font-size: 14px;
            color: var(--hg-body);
        }
        .plan-feature-list {
            list-style: none;
            padding: 0;
            margin: 0;
            display: grid;
            gap: 10px;
        }
        .plan-feature-list li {
            display: flex;
            align-items: flex-start;
            gap: 9px;
            font-size: 13.5px;
            color: var(--hg-body);
            line-height: 1.45;
        }
        .plan-feature-list li.is-muted-feat {
            color: rgba(203, 213, 225, 0.58);
        }
        .plan-feature-list svg {
            width: 17px;
            height: 17px;
            flex-shrink: 0;
            margin-top: 2px;
        }

        /* ================= LIQUID GLASS AUTH & CHECKOUT MODALS ================= */
        .glass-modal-backdrop {
            position: fixed;
            inset: 0;
            z-index: 2000;
            display: none;
            align-items: center;
            justify-content: center;
            padding: 16px;
            background: rgba(4, 10, 22, 0.62);
            backdrop-filter: blur(10px);
        }
        .glass-modal-backdrop.open {
            display: flex;
        }
        .glass-modal-dialog {
            width: 100%;
            max-width: 480px;
            max-height: 92dvh;
            overflow-y: auto;
            padding: 26px;
            border-radius: 26px;
            background: linear-gradient(135deg, rgba(255, 255, 255, 0.2) 0%, rgba(10, 22, 42, 0.58) 100%);
            backdrop-filter: blur(28px) saturate(195%);
            -webkit-backdrop-filter: blur(28px) saturate(195%);
            border: 1px solid rgba(255, 255, 255, 0.36);
            box-shadow: 0 28px 72px rgba(2, 8, 23, 0.6), var(--glass-rim);
            animation: pillPopIn 340ms var(--spring-bounce) both;
        }
        .glass-modal-head {
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            gap: 12px;
            margin-bottom: 14px;
        }
        .glass-modal-title {
            margin: 0;
            font-family: var(--font-display);
            font-size: 21px;
            font-weight: 700;
            color: #FFFFFF;
        }
        .glass-modal-close {
            width: 38px;
            height: 38px;
            border-radius: 10px;
            border: 1px solid var(--hg-border);
            background: rgba(255, 255, 255, 0.12);
            color: #FFFFFF;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            transition: transform 260ms var(--spring-bounce), background 180ms ease;
        }
        .glass-modal-close:hover {
            background: rgba(255, 255, 255, 0.24);
            transform: rotate(90deg) scale(1.06);
        }
        .auth-tabs {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 8px;
            padding: 5px;
            border-radius: 14px;
            background: rgba(8, 18, 36, 0.45);
            border: 1px solid var(--hg-border);
            margin-bottom: 16px;
        }
        .auth-tab-btn {
            min-height: 40px;
            border-radius: 10px;
            border: 0;
            background: transparent;
            color: var(--hg-muted);
            font-family: inherit;
            font-size: 14px;
            font-weight: 700;
            cursor: pointer;
            transition: transform 240ms var(--spring-bounce), background 180ms ease, color 180ms ease;
        }
        .auth-tab-btn[aria-selected="true"] {
            background: var(--hg-cyan);
            color: var(--hg-teal-dark);
        }
        .form-field {
            margin-bottom: 13px;
        }
        .form-field label {
            display: block;
            font-size: 13px;
            font-weight: 700;
            color: var(--hg-body);
            margin-bottom: 6px;
        }
        .glass-input {
            width: 100%;
            min-height: 44px;
            padding: 10px 14px;
            border-radius: 12px;
            border: 1px solid var(--hg-border-strong);
            background: rgba(6, 15, 32, 0.46);
            color: #FFFFFF;
            font-family: inherit;
            font-size: 14.5px;
        }
        .glass-input:focus-visible {
            outline: 2px solid var(--hg-ring);
            outline-offset: 2px;
            border-color: var(--hg-cyan);
        }
        .auth-alert {
            display: none;
            padding: 10px 12px;
            border-radius: 12px;
            font-size: 13px;
            font-weight: 600;
            margin-bottom: 14px;
        }
        .auth-alert.is-error {
            display: block;
            background: rgba(185, 28, 28, 0.38);
            border: 1px solid rgba(252, 165, 165, 0.5);
            color: #FEE2E2;
        }
        .auth-alert.is-success {
            display: block;
            background: rgba(6, 95, 70, 0.48);
            border: 1px solid rgba(110, 231, 183, 0.5);
            color: #D1FAE5;
        }
        .free-tier-note {
            padding: 9px 12px;
            border-radius: 12px;
            background: rgba(16, 185, 129, 0.16);
            border: 1px solid rgba(110, 231, 183, 0.36);
            color: #A7F3D0;
            font-size: 12.5px;
            font-weight: 600;
            margin-bottom: 14px;
        }
        .checkout-summary {
            padding: 14px;
            border-radius: 16px;
            background: rgba(8, 20, 40, 0.48);
            border: 1px solid var(--hg-border);
            margin-bottom: 16px;
            display: grid;
            gap: 8px;
        }
        .checkout-row {
            display: flex;
            align-items: center;
            justify-content: space-between;
            font-size: 14px;
            color: var(--hg-body);
        }
        .checkout-total {
            padding-top: 8px;
            border-top: 1px solid var(--hg-border);
            font-size: 18px;
            font-weight: 800;
            color: #38E4FF;
        }
        .pay-method-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 8px;
            margin-bottom: 16px;
        }
        .pay-method-card {
            display: flex;
            align-items: center;
            gap: 8px;
            padding: 10px 12px;
            border-radius: 12px;
            border: 1px solid var(--hg-border);
            background: rgba(255, 255, 255, 0.08);
            color: #FFFFFF;
            font-size: 13px;
            font-weight: 600;
            cursor: pointer;
            transition: transform 240ms var(--spring-bounce), border-color 180ms ease, background 180ms ease;
        }
        .pay-method-card:has(input:checked) {
            border-color: var(--hg-cyan);
            background: rgba(0, 195, 255, 0.22);
        }
        .pay-method-card input {
            accent-color: var(--hg-cyan);
        }

        @media (max-width: 1024px) {
            .hero-grid,
            .switcher-shell,
            .faq-grid {
                grid-template-columns: 1fr;
            }
            .faq-sticky {
                position: static;
            }
            .bento-grid,
            .video-trio-grid,
            .pricing-grid {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }
            .footer-grid {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }
        }

        @media (max-width: 1080px) {
            .nav-links,
            .nav-actions .lang-pill,
            .nav-actions .btn-gray {
                display: none;
            }
            .mobile-menu-btn {
                display: inline-flex;
            }
        }

        @media (max-width: 680px) {
            .mist-band {
                border-radius: 26px;
                padding: 28px 18px;
            }
            .counters-grid,
            .bento-grid,
            .video-trio-grid,
            .sub-features-3,
            .steps-grid,
            .numbers-grid,
            .pricing-grid,
            .footer-grid {
                grid-template-columns: 1fr;
            }
            .site-header {
                padding: 8px 12px 8px 16px;
            }
            .btn-nav-compact {
                padding: 8px 12px;
                font-size: 13px;
            }
            .drop-pick-btn,
            .submit-cta,
            .url-input {
                font-size: 16px;
            }
            .url-input-row {
                flex-direction: column;
            }
        }
    </style>
</head>
<body>
    <!-- Liquid Scroll Progress Ribbon -->
    <div class="scroll-progress-track" aria-hidden="true">
        <div class="scroll-progress-fill" id="scrollProgressFill"></div>
    </div>

    <!-- Full-page Live Wallpaper Background (Pepe Meditation) -->
    <div class="bg-video-layer" aria-hidden="true">
        <video id="bgWallpaperVideo" class="bg-video-media" autoplay muted loop playsinline poster="assets/pepe-meditation-poster.jpg">
            <source src="assets/pepe-meditation-bg.mp4" type="video/mp4">
        </video>
    </div>
    <div class="bg-video-scrim" aria-hidden="true"></div>

    <a class="skip-link" href="#uploadForm">Chuyển tới công cụ tải video và tạo phụ đề</a>

    <!-- ================= STICKY FLOATING PILL HEADER ================= -->
    <div class="site-header-wrap">
        <header class="site-header" id="siteHeader">
            <a href="index.php" class="brand-logo" aria-label="Subtitle Studio AI Trang chủ">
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

            <nav class="nav-links" aria-label="Điều hướng chính">
                <a href="#features" class="nav-link">Tính năng</a>
                <a href="#showcase" class="nav-link">Đa ngôn ngữ</a>
                <a href="#how-it-works" class="nav-link">Quy trình</a>
                <a href="#numbers" class="nav-link">Hiệu năng</a>
                <a href="#pricing" class="nav-link">Bảng giá</a>
                <a href="#faq" class="nav-link">Hỏi đáp</a>
            </nav>

            <div class="nav-actions">
                <button type="button" class="bg-toggle-btn" id="toggleBgBtn" aria-pressed="true" aria-label="Tạm dừng video nền" title="Tạm dừng / Phát video nền">
                    <svg id="bgIconPause" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <rect x="6" y="4" width="4" height="16"/>
                        <rect x="14" y="4" width="4" height="16"/>
                    </svg>
                    <svg id="bgIconPlay" viewBox="0 0 24 24" fill="currentColor" style="display:none;" aria-hidden="true">
                        <polygon points="6 4 20 12 6 20 6 4"/>
                    </svg>
                </button>
                <a href="load_demo.php?sample=64s" class="btn btn-gray btn-nav-compact">Mở Demo 64s</a>
                <div id="navAuthArea" style="display: inline-flex; align-items: center; gap: 8px;">
                    <?php if ($currentUser !== null): ?>
                        <?php
                            $uTier = (string) $userPerms['tier'];
                            $uInitial = strtoupper((string) (iconv_substr((string) $currentUser['name'], 0, 1, 'UTF-8') ?: 'U'));
                        ?>
                        <div class="account-pill" id="navAccountPill">
                            <span class="account-avatar" aria-hidden="true"><?= htmlspecialchars($uInitial, ENT_QUOTES, 'UTF-8') ?></span>
                            <span class="account-name"><?= htmlspecialchars((string) $currentUser['name'], ENT_QUOTES, 'UTF-8') ?></span>
                            <span class="tier-badge tier-badge-<?= htmlspecialchars($uTier, ENT_QUOTES, 'UTF-8') ?>">
                                <?= htmlspecialchars(strtoupper($uTier), ENT_QUOTES, 'UTF-8') ?>
                            </span>
                        </div>
                        <?php if ($uTier !== 'pro'): ?>
                            <a href="#pricing" class="btn btn-cyan btn-nav-compact">Nâng cấp</a>
                        <?php endif; ?>
                        <button type="button" class="btn btn-logout-mini" id="logoutBtn">Đăng xuất</button>
                    <?php else: ?>
                        <button type="button" class="btn btn-gray btn-nav-compact" id="openLoginBtn">Đăng nhập</button>
                        <button type="button" class="btn btn-cyan btn-nav-compact" id="openRegisterBtn">Đăng ký</button>
                    <?php endif; ?>
                </div>
                <button type="button" class="mobile-menu-btn" id="mobileMenuBtn" aria-expanded="false" aria-controls="mobileDrawer" aria-label="Mở menu điều hướng">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <line x1="3" y1="6" x2="21" y2="6"/>
                        <line x1="3" y1="12" x2="21" y2="12"/>
                        <line x1="3" y1="18" x2="21" y2="18"/>
                    </svg>
                </button>
            </div>
        </header>

        <nav class="mobile-drawer" id="mobileDrawer" aria-label="Menu di động">
            <a href="#features" class="nav-link">Tính năng AI</a>
            <a href="#showcase" class="nav-link">Xem trước Đa ngôn ngữ</a>
            <a href="#how-it-works" class="nav-link">Quy trình 3 bước</a>
            <a href="#numbers" class="nav-link">Hiệu năng benchmark</a>
            <a href="#pricing" class="nav-link">Bảng giá Free / Plus / Pro</a>
            <a href="#faq" class="nav-link">Câu hỏi thường gặp</a>
            <a href="load_demo.php?sample=64s" class="btn btn-gray">Mở Demo 64s trong Editor</a>
            <?php if ($currentUser === null): ?>
                <button type="button" class="btn btn-cyan" id="mobileLoginBtn">Đăng nhập / Đăng ký miễn phí</button>
            <?php endif; ?>
        </nav>
    </div>

    <main>
        <!-- ================= SECTION 1: HERO & INTERACTIVE VIDEO UPLOAD CARD ================= -->
        <section class="hero-section">
            <div class="hero-ribbon-glow" aria-hidden="true"></div>
            <div class="container hero-grid">
                <div>
                    <div class="breadcrumb" aria-label="Đường dẫn">
                        <a href="index.php">Trang chủ</a>
                        <span aria-hidden="true">→</span>
                        <span class="current">Công cụ dịch phụ đề video bằng AI</span>
                    </div>
                    <h1 class="hero-title">Công cụ dịch video bằng AI</h1>
                    <p class="hero-subtitle">
                        Nhận diện giọng nói đa ngôn ngữ pha trộn (Anh • Việt • Pháp...), lọc tạp âm nền FFT,
                        tự động gắn nhãn <strong>♪ [Âm nhạc] ♪</strong> / <strong>[Tiếng động vật]</strong>,
                        biên tập trực quan <strong>.SRT/.VTT</strong> và xuất Video Hardsub siêu tốc.
                    </p>
                    <div class="hero-cta-row">
                        <button type="button" class="btn btn-cyan" id="heroStartBtn">
                            Bắt đầu miễn phí
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <line x1="5" y1="12" x2="19" y2="12"/>
                                <polyline points="12 5 19 12 12 19"/>
                            </svg>
                        </button>
                        <a href="load_demo.php?sample=64s" class="btn btn-dark">
                            Thử Editor với Demo 64s
                        </a>
                    </div>
                    <div class="hero-trust-note">
                        <span class="hero-trust-item">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="20 6 9 17 4 12"/></svg>
                            Faster-Whisper int8 cục bộ
                        </span>
                        <span class="hero-trust-item">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="20 6 9 17 4 12"/></svg>
                            Dịch gộp lô + MyMemory Fallback
                        </span>
                        <span class="hero-trust-item">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="20 6 9 17 4 12"/></svg>
                            FFmpeg Hardsub 3–4×
                        </span>
                    </div>
                </div>

                <!-- Real Interactive Upload & AI Processing Card -->
                <div class="translator-card" id="translator-widget">
                    <div class="quota-banner" id="quotaBanner">
                        <div class="quota-banner-left" id="quotaBannerText">
                            <?php if ($currentUser !== null): ?>
                                <?php
                                    $tKey = (string) $userPerms['tier'];
                                    $usedCount = (int) $userPerms['used_this_month'];
                                    $limitCount = (int) $userPerms['monthly_limit'];
                                    $quotaText = $tKey === 'pro'
                                        ? "Đã dùng {$usedCount} video (Không giới hạn)"
                                        : "Còn " . max(0, $limitCount - $usedCount) . "/{$limitCount} video tháng này";
                                ?>
                                <span class="tier-badge tier-badge-<?= htmlspecialchars($tKey, ENT_QUOTES, 'UTF-8') ?>">
                                    <?= htmlspecialchars(strtoupper($tKey), ENT_QUOTES, 'UTF-8') ?>
                                </span>
                                <span><?= htmlspecialchars($quotaText, ENT_QUOTES, 'UTF-8') ?> • Tối đa <?= (int) $userPerms['max_file_mb'] ?> MB</span>
                            <?php else: ?>
                                <span class="tier-badge tier-badge-guest">KHÁCH</span>
                                <span>Đăng nhập hoặc đăng ký tài khoản Free (0 đ) để dịch video của bạn</span>
                            <?php endif; ?>
                        </div>
                        <button type="button" class="quota-action-link" id="quotaBannerActionBtn">
                            <?php if ($currentUser === null): ?>
                                Đăng nhập / Đăng ký
                            <?php elseif ($userPerms['tier'] === 'pro'): ?>
                                Gói Pro đã kích hoạt
                            <?php else: ?>
                                Nâng cấp Plus / Pro
                            <?php endif; ?>
                        </button>
                    </div>

                    <div id="formAlert" class="form-alert" role="alert" aria-live="polite">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <circle cx="12" cy="12" r="10"/>
                            <line x1="12" y1="8" x2="12" y2="12"/>
                            <line x1="12" y1="16" x2="12.01" y2="16"/>
                        </svg>
                        <span id="formAlertText"></span>
                    </div>

                    <form id="uploadForm" action="process.php" method="POST" enctype="multipart/form-data" novalidate>
                        <div class="dropzone" id="dropzone">
                            <input
                                type="file"
                                id="videoInput"
                                class="dropzone-input"
                                name="video"
                                accept="video/mp4,video/x-matroska,video/x-msvideo,video/quicktime,video/webm,audio/mp4,audio/mpeg,audio/wav,audio/ogg,audio/aac,.mp4,.mkv,.avi,.mov,.webm,.m4a,.mp3,.wav,.ogg,.aac"
                                aria-describedby="uploadHint fileChip"
                            >
                            <div class="drop-icon-circle" aria-hidden="true">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                    <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/>
                                    <polyline points="17 8 12 3 7 8"/>
                                    <line x1="12" y1="3" x2="12" y2="15"/>
                                </svg>
                            </div>
                            <div class="drop-title">Tải lên Video hoặc Ghi âm (.M4A, MP3, WAV)!</div>
                            <div class="drop-hint" id="uploadHint">Kéo thả MP4, MKV, AVI, MOV, WebM hoặc ghi âm iPhone .M4A, MP3, WAV (Tối đa <?= (int) $userPerms['max_file_mb'] ?> MB)</div>
                            <button type="button" class="drop-pick-btn" id="pickFileBtn">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                    <polygon points="23 7 16 12 23 17 23 7"/>
                                    <rect x="1" y="5" width="15" height="14" rx="2" ry="2"/>
                                </svg>
                                Chọn tệp video
                            </button>
                            <div>
                                <div class="file-chip" id="fileChip" aria-live="polite">
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                        <polyline points="20 6 9 17 4 12"/>
                                    </svg>
                                    <span id="fileChipText"></span>
                                </div>
                            </div>
                        </div>

                        <div class="url-search-block">
                            <label class="url-search-label" for="videoUrlInput">
                                <span>Hoặc tìm video theo liên kết YouTube / TikTok:</span>
                                <span class="url-platform-hints" id="urlAccessHint">
                                    YouTube • TikTok
                                    <?php if (!$userPerms['allow_url_import']): ?>
                                        <span class="lock-pill">Plus / Pro</span>
                                    <?php endif; ?>
                                </span>
                            </label>
                            <div class="url-input-row">
                                <div class="url-input-wrap">
                                    <svg class="url-input-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                        <path d="M10 13a5 5 0 0 0 7.54.54l3-3a5 5 0 0 0-7.07-7.07l-1.72 1.71"/>
                                        <path d="M14 11a5 5 0 0 0-7.54-.54l-3 3a5 5 0 0 0 7.07 7.07l1.71-1.71"/>
                                    </svg>
                                    <input
                                        type="url"
                                        id="videoUrlInput"
                                        class="url-input"
                                        name="video_url"
                                        placeholder="https://www.youtube.com/watch?v=... hoặc https://www.tiktok.com/@.../video/..."
                                        autocomplete="off"
                                    >
                                </div>
                                <button type="button" class="url-search-btn" id="searchUrlBtn">
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                        <circle cx="11" cy="11" r="8"/>
                                        <line x1="21" y1="21" x2="16.65" y2="16.65"/>
                                    </svg>
                                    <span id="searchUrlBtnLabel">Tìm video</span>
                                </button>
                            </div>
                            <div class="url-preview-card" id="urlPreviewCard" role="status" aria-live="polite">
                                <img id="urlPreviewThumb" class="url-preview-thumb" alt="Ảnh thu nhỏ video" referrerpolicy="no-referrer">
                                <div class="url-preview-meta">
                                    <div class="url-preview-badges">
                                        <span class="url-platform-badge" id="urlPlatformBadge">YouTube</span>
                                        <span class="url-duration-badge" id="urlDurationBadge">--:--</span>
                                    </div>
                                    <div class="url-preview-title" id="urlPreviewTitle"></div>
                                    <div class="url-preview-uploader" id="urlPreviewUploader"></div>
                                </div>
                                <button type="button" class="url-clear-btn" id="clearUrlBtn" aria-label="Xóa liên kết video" title="Xóa liên kết">
                                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                        <line x1="18" y1="6" x2="6" y2="18"/>
                                        <line x1="6" y1="6" x2="18" y2="18"/>
                                    </svg>
                                </button>
                            </div>
                        </div>

                        <div class="mic-record-box" id="micRecordBox">
                            <div class="mic-record-top">
                                <button type="button" class="mic-record-btn" id="recordMicBtn" aria-pressed="false">
                                    <span class="mic-record-dot" aria-hidden="true"></span>
                                    <span id="recordMicLabel">Ghi âm trực tiếp (Micro 60s)</span>
                                </button>
                                <span class="mic-timer-pill" id="micTimerText">Sẵn sàng • 00:00 / 01:00</span>
                            </div>
                            <div class="mic-progress-track" id="micProgressTrack" aria-hidden="true">
                                <div class="mic-progress-fill" id="micProgressFill"></div>
                            </div>
                            <audio class="mic-preview-audio" id="micPreviewAudio" controls></audio>
                        </div>

                        <fieldset class="pipeline-options">
                            <legend class="pipeline-legend" id="pipelineLegend">
                                Ngôn ngữ nguồn &amp; Tùy chọn AI Pipeline
                                <?php if (!$userPerms['allow_advanced_ai']): ?>
                                    <span class="lock-pill" style="margin-left: 6px;">Lọc nhiễu nâng cao mở ở Plus / Pro</span>
                                <?php endif; ?>
                            </legend>
                            <div class="en-vi-controls-grid">
                                <div class="en-vi-field">
                                    <label for="sourceLangSelect">Ngôn ngữ giọng nói (Nguồn)</label>
                                    <select id="sourceLangSelect" name="source_lang" class="en-vi-select">
                                        <option value="auto" selected>Tự động đa ngôn ngữ (Không sót chữ)</option>
                                        <option value="mixed">Pha trộn nhiều thứ tiếng (Code-Switching)</option>
                                        <option value="en">Tiếng Anh (en-US / Lời nhạc)</option>
                                        <option value="vi">Tiếng Việt (vi-VN / Chuẩn dấu)</option>
                                        <option value="zh-cn">Tiếng Trung (zh-CN)</option>
                                        <option value="ja">Tiếng Nhật (ja-JP)</option>
                                        <option value="ko">Tiếng Hàn (ko-KR)</option>
                                        <option value="fr">Tiếng Pháp (fr-FR)</option>
                                        <option value="de">Tiếng Đức (de-DE)</option>
                                        <option value="es">Tiếng Tây Ban Nha (es-ES)</option>
                                        <option value="ru">Tiếng Nga (ru-RU)</option>
                                        <option value="th">Tiếng Thái (th-TH)</option>
                                        <option value="pt">Tiếng Bồ Đào Nha (pt-PT)</option>
                                        <option value="it">Tiếng Ý (it-IT)</option>
                                        <option value="id">Tiếng Indonesia (id-ID)</option>
                                    </select>
                                </div>
                                <div class="en-vi-field">
                                    <label for="splitModeSelect">Kiểu phân tích âm thanh</label>
                                    <select id="splitModeSelect" name="split_mode" class="en-vi-select">
                                        <option value="auto" selected>Tự động thông minh (Khôi phục đoạn lặp)</option>
                                        <option value="vocal">Chuyên Bài hát / Rap / Hát nhanh (Tách Vocal)</option>
                                        <option value="silence">Cắt theo khoảng lặng (Speech-To-Text)</option>
                                        <option value="fixed">Chia lát 40 giây (Hội thoại dài)</option>
                                    </select>
                                </div>
                            </div>
                            <?php $advChecked = $userPerms['allow_advanced_ai'] ? 'checked' : ''; ?>
                            <div class="options-stack" id="aiOptionsStack">
                                <label class="opt-row <?= $userPerms['allow_advanced_ai'] ? '' : 'is-locked-opt' ?>" for="optDenoise">
                                    <input type="checkbox" id="optDenoise" name="denoise" value="1" <?= $advChecked ?>>
                                    <span>
                                        <span class="opt-title">Lọc tạp âm FFT &amp; Đa ngôn ngữ pha trộn (Code-Switching)</span>
                                        <span class="opt-desc">Khử nhiễu 85Hz–7800Hz và nhận diện từng câu Anh / Việt / Pháp độc lập.</span>
                                    </span>
                                </label>
                                <label class="opt-row <?= $userPerms['allow_advanced_ai'] ? '' : 'is-locked-opt' ?>" for="optEvents">
                                    <input type="checkbox" id="optEvents" name="detect_events" value="1" <?= $advChecked ?>>
                                    <span>
                                        <span class="opt-title">Nhận diện ♪ [Âm nhạc] ♪ &amp; [Tiếng động vật]</span>
                                        <span class="opt-desc">Phân tích RMS, peak ratio và ZCR ở các đoạn phi lời thoại.</span>
                                    </span>
                                </label>
                                <label class="opt-row <?= $userPerms['allow_advanced_ai'] ? '' : 'is-locked-opt' ?>" for="optFast">
                                    <input type="checkbox" id="optFast" name="fast_mode" value="1" <?= $advChecked ?>>
                                    <span>
                                        <span class="opt-title">Tăng tốc đa luồng CPU &amp; Dịch gộp lô + Cache</span>
                                        <span class="opt-desc">Tối ưu luồng Whisper int8 và dịch song song giảm &gt;80% độ trễ mạng.</span>
                                    </span>
                                </label>
                            </div>
                        </fieldset>

                        <div class="widget-footer-row">
                            <div class="target-lang-group">
                                <span class="target-label">Dịch sang:</span>
                                <button type="button" class="target-combobox" id="langInfoBtn" aria-expanded="false" aria-controls="langPopover">
                                    <svg class="flag-svg" viewBox="0 0 24 24" aria-hidden="true">
                                        <rect width="24" height="24" fill="#DA251D"/>
                                        <polygon points="12,5.5 13.8,10.8 19.4,10.8 14.9,14.1 16.6,19.4 12,16.1 7.4,19.4 9.1,14.1 4.6,10.8 10.2,10.8" fill="#FFCD00"/>
                                    </svg>
                                    <span>Tiếng Việt</span>
                                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                        <polyline points="6 9 12 15 18 9"/>
                                    </svg>
                                </button>
                                <div class="lang-popover" id="langPopover" role="region" aria-label="Ngôn ngữ nguồn được tự động nhận diện">
                                    <div class="lang-popover-title">Tự động phát hiện ngôn ngữ nguồn:</div>
                                    <div>Nhận diện từng câu riêng biệt và giữ nguyên câu đã là Tiếng Việt.</div>
                                    <div class="lang-popover-list">
                                        <span class="lang-chip-mini">Tiếng Anh</span>
                                        <span class="lang-chip-mini">Tiếng Việt</span>
                                        <span class="lang-chip-mini">Tiếng Trung</span>
                                        <span class="lang-chip-mini">Tiếng Nhật</span>
                                        <span class="lang-chip-mini">Tiếng Hàn</span>
                                        <span class="lang-chip-mini">Tiếng Pháp</span>
                                        <span class="lang-chip-mini">Tiếng Đức</span>
                                        <span class="lang-chip-mini">Tiếng Tây Ban Nha</span>
                                        <span class="lang-chip-mini">Tiếng Nga</span>
                                        <span class="lang-chip-mini">Tiếng Thái</span>
                                        <span class="lang-chip-mini">Tiếng Bồ Đào Nha</span>
                                        <span class="lang-chip-mini">Tiếng Ý</span>
                                        <span class="lang-chip-mini">Tiếng Indonesia</span>
                                    </div>
                                </div>
                            </div>

                            <button type="submit" class="btn btn-cyan submit-cta" id="submitBtn">
                                <span id="submitBtnLabel">Dịch video</span>
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                    <line x1="5" y1="12" x2="19" y2="12"/>
                                    <polyline points="12 5 19 12 12 19"/>
                                </svg>
                            </button>
                        </div>
                    </form>

                    <div id="loading" role="status" aria-live="polite" aria-atomic="true">
                        <div class="cat-loader-stage" aria-hidden="true">
                            <span class="cat-center-text">Loading...</span>
                            <div class="cat">
                                <div class="cat__tail-seg">
                                    <svg class="cat__tail-art" viewBox="0 0 60 54" fill="none">
                                        <path d="M56 14 C38 8, 22 6, 12 10 C4 14, 4 21, 14 21 C20 21, 24 23, 18 29 C8 36, 4 42, 12 45 C22 48, 38 42, 56 38 Z" fill="#FFFFFF"/>
                                        <path d="M55 19 C38 14, 24 14, 16 17 C24 22, 26 28, 17 34 C25 36, 39 34, 55 32 Z" fill="#E6E6E6"/>
                                    </svg>
                                </div>
                                <?php for ($catSeg = 23; $catSeg >= 1; $catSeg--): ?>
                                    <div class="cat__segment" style="--i:<?= $catSeg ?>;"></div>
                                <?php endfor; ?>
                                <div class="cat__head-seg">
                                    <svg class="cat__head-art" viewBox="0 0 72 72" fill="none">
                                        <path d="M18 32 L13 11 C12 8, 16 7, 19 10 L29 22 Z" fill="#FFFFFF"/>
                                        <path d="M19 28 L16 15 L25 23 Z" fill="#F9A8D4"/>
                                        <path d="M54 32 L59 11 C60 8, 56 7, 53 10 L43 22 Z" fill="#FFFFFF"/>
                                        <path d="M53 28 L56 15 L47 23 Z" fill="#F9A8D4"/>
                                        <ellipse cx="36" cy="39" rx="22" ry="18.5" fill="#FFFFFF"/>
                                        <ellipse cx="22" cy="43" rx="4.2" ry="2.6" fill="#FBCFE8" opacity="0.8"/>
                                        <ellipse cx="50" cy="43" rx="4.2" ry="2.6" fill="#FBCFE8" opacity="0.8"/>
                                        <circle cx="27" cy="37" r="4" fill="#1E293B"/>
                                        <circle cx="25.8" cy="35.6" r="1.4" fill="#FFFFFF"/>
                                        <circle cx="45" cy="37" r="4" fill="#1E293B"/>
                                        <circle cx="43.8" cy="35.6" r="1.4" fill="#FFFFFF"/>
                                        <ellipse cx="36" cy="42.2" rx="2.5" ry="1.8" fill="#FB7185"/>
                                        <path d="M32 45.2 Q34 48 36 45.2 Q38 48 40 45.2" stroke="#475569" stroke-width="1.8" stroke-linecap="round" fill="none"/>
                                        <ellipse cx="22" cy="57" rx="5.5" ry="4.5" fill="#FFFFFF"/>
                                        <ellipse cx="50" cy="57" rx="5.5" ry="4.5" fill="#FFFFFF"/>
                                    </svg>
                                </div>
                            </div>
                        </div>
                        <div class="spinner-row">
                            <span>Đang lọc tạp âm, phân tích giọng nói đa ngôn ngữ và dịch phụ đề...</span>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        <!-- ================= SECTION 2: PLATFORM COUNTERS & TECH STACK ================= -->
        <section class="container">
            <div class="mist-band">
                <div class="counters-grid">
                    <div class="dark-counter-card">
                        <div class="dark-counter-num">93.67%</div>
                        <div class="dark-counter-label">Giảm độ trễ dịch mạng (Batch + Cache)</div>
                    </div>
                    <div class="dark-counter-card">
                        <div class="dark-counter-num">3× – 4×</div>
                        <div class="dark-counter-label">Tăng tốc xuất Hardsub FFmpeg ultrafast</div>
                    </div>
                    <div class="dark-counter-card">
                        <div class="dark-counter-num">64.0s</div>
                        <div class="dark-counter-label">Video kiểm chứng thực tế (&gt; 1 phút)</div>
                    </div>
                </div>
                <div class="stack-strip">
                    <span class="stack-caption">Công nghệ mã nguồn mở tích hợp trong Subtitle Studio AI (Nhóm 11):</span>
                    <div class="stack-logos">
                        <span class="stack-logo-item">FastAPI</span>
                        <span class="stack-logo-item">Faster-Whisper</span>
                        <span class="stack-logo-item">Deep-Translator</span>
                        <span class="stack-logo-item">PHP 8.3</span>
                        <span class="stack-logo-item">FFmpeg libass</span>
                        <span class="stack-logo-item">SQLite 3</span>
                    </div>
                </div>
            </div>
        </section>

        <!-- ================= SECTION 3: FLAGSHIP REAL DEMO SHOWCASE ================= -->
        <section class="section-pad">
            <div class="container">
                <div class="section-header-center on-video-text">
                    <h2 class="section-h2">
                        Vì sao Subtitle Studio là <span class="hl-teal">công cụ dịch phụ đề AI</span> hiệu quả
                    </h2>
                    <p class="section-desc" style="margin: 0 auto 24px;">
                        Ứng dụng kết hợp Faster-Whisper int8, lọc tạp âm phổ FFmpeg và dịch gộp lô đa luồng để chuyển ngữ video tiếng Anh, tiếng Pháp pha trộn sang phụ đề tiếng Việt chuẩn xác, đồng bộ từng khung hình.
                    </p>
                    <a href="load_demo.php?sample=64s" class="btn btn-dark">
                        Mở Demo 64s trong Trình biên tập
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <line x1="5" y1="12" x2="19" y2="12"/>
                            <polyline points="12 5 19 12 12 19"/>
                        </svg>
                    </a>
                </div>

                <div class="showcase-cyan-box">
                    <div class="video-trio-grid">
                        <!-- Card 1: Input Video 64s -->
                        <article class="demo-video-card">
                            <div class="demo-video-frame">
                                <video id="demoVid1" preload="metadata" playsinline>
                                    <source src="demo_asset.php?asset=demo_64s_input" type="video/mp4">
                                </video>
                            </div>
                            <div class="demo-card-meta">
                                <div class="demo-card-label">
                                    <svg class="flag-svg" viewBox="0 0 24 24" aria-hidden="true">
                                        <rect width="24" height="24" fill="#B22234"/>
                                        <rect y="3" width="24" height="3" fill="#FFF"/>
                                        <rect y="9" width="24" height="3" fill="#FFF"/>
                                        <rect y="15" width="24" height="3" fill="#FFF"/>
                                        <rect y="21" width="24" height="3" fill="#FFF"/>
                                        <rect width="11" height="13" fill="#3C3B6E"/>
                                    </svg>
                                    <div>
                                        <div class="demo-card-title">Video gốc (64s)</div>
                                        <div class="demo-card-sub">EN/FR + Nhạc + Động vật</div>
                                    </div>
                                </div>
                                <button type="button" class="play-pill-btn" data-video-target="demoVid1" aria-label="Phát video gốc 64 giây">
                                    <svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><polygon points="6 4 20 12 6 20 6 4"/></svg>
                                    <span>Phát</span>
                                </button>
                            </div>
                        </article>

                        <!-- Card 2: WebVTT Preview 64s -->
                        <article class="demo-video-card">
                            <div class="demo-video-frame">
                                <video id="demoVid2" preload="metadata" playsinline>
                                    <source src="demo_asset.php?asset=demo_64s_input" type="video/mp4">
                                    <track label="Tiếng Việt" kind="subtitles" srclang="vi" src="demo_asset.php?asset=demo_64s_vtt" default>
                                </video>
                            </div>
                            <div class="demo-card-meta">
                                <div class="demo-card-label">
                                    <svg class="flag-svg" viewBox="0 0 24 24" aria-hidden="true">
                                        <rect width="24" height="24" fill="#DA251D"/>
                                        <polygon points="12,5.5 13.8,10.8 19.4,10.8 14.9,14.1 16.6,19.4 12,16.1 7.4,19.4 9.1,14.1 4.6,10.8 10.2,10.8" fill="#FFCD00"/>
                                    </svg>
                                    <div>
                                        <div class="demo-card-title">Xem trước WebVTT</div>
                                        <div class="demo-card-sub">10 cues đồng bộ trình duyệt</div>
                                    </div>
                                </div>
                                <button type="button" class="play-pill-btn" data-video-target="demoVid2" aria-label="Phát video xem trước WebVTT">
                                    <svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><polygon points="6 4 20 12 6 20 6 4"/></svg>
                                    <span>Phát</span>
                                </button>
                            </div>
                        </article>

                        <!-- Card 3: Hardsub VI 64s -->
                        <article class="demo-video-card">
                            <div class="demo-video-frame">
                                <video id="demoVid3" preload="metadata" playsinline>
                                    <source src="demo_asset.php?asset=demo_64s_hardsub" type="video/mp4">
                                </video>
                            </div>
                            <div class="demo-card-meta">
                                <div class="demo-card-label">
                                    <svg class="flag-svg" viewBox="0 0 24 24" aria-hidden="true">
                                        <rect width="24" height="24" fill="#DA251D"/>
                                        <polygon points="12,5.5 13.8,10.8 19.4,10.8 14.9,14.1 16.6,19.4 12,16.1 7.4,19.4 9.1,14.1 4.6,10.8 10.2,10.8" fill="#FFCD00"/>
                                    </svg>
                                    <div>
                                        <div class="demo-card-title">Hardsub Tiếng Việt</div>
                                        <div class="demo-card-sub">FFmpeg libass ultrafast</div>
                                    </div>
                                </div>
                                <button type="button" class="play-pill-btn" data-video-target="demoVid3" aria-label="Phát video thành phẩm Hardsub tiếng Việt">
                                    <svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><polygon points="6 4 20 12 6 20 6 4"/></svg>
                                    <span>Phát</span>
                                </button>
                            </div>
                        </article>
                    </div>
                </div>
            </div>
        </section>

        <!-- ================= SECTION 4: BENTO FEATURE GRID ================= -->
        <section id="features" class="container">
            <div class="mist-band">
                <div class="section-header-split">
                    <h2 class="section-h2" style="max-width: 720px; margin: 0;">
                        Vì sao bạn nên dùng <span class="hl-teal">công cụ dịch phụ đề bằng AI</span>
                    </h2>
                    <button type="button" class="btn btn-dark" onclick="focusUploadWidget()">
                        Bắt đầu miễn phí
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <line x1="5" y1="12" x2="19" y2="12"/>
                            <polyline points="12 5 19 12 12 19"/>
                        </svg>
                    </button>
                </div>

                <div class="bento-grid">
                    <!-- Card 1: Pink Prism -->
                    <article class="bento-card bento-card-pink">
                        <div>
                            <div class="bento-icon" aria-hidden="true">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                    <polygon points="13 2 3 14 12 14 11 22 21 10 12 10 13 2"/>
                                </svg>
                            </div>
                            <h3 class="bento-h3">Nhanh chóng, dễ dàng và tối ưu hiệu năng</h3>
                            <p class="bento-p">
                                Kéo thả trực tiếp MP4, MKV, AVI, MOV, WebM tới 200 MB. Khởi chạy đồng thời FastAPI (:8000) và PHP (:8080) chỉ bằng một lệnh duy nhất.
                            </p>
                        </div>
                    </article>

                    <!-- Card 2: Dark Teal Multilingual Interactive Card -->
                    <article class="bento-card bento-card-dark">
                        <div>
                            <div class="bento-icon" aria-hidden="true">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                    <circle cx="12" cy="12" r="10"/>
                                    <line x1="2" y1="12" x2="22" y2="12"/>
                                    <path d="M12 2a15.3 15.3 0 0 1 4 10 15.3 15.3 0 0 1-4 10 15.3 15.3 0 0 1-4-10 15.3 15.3 0 0 1 4-10z"/>
                                </svg>
                            </div>
                            <h3 class="bento-h3">Xử lý đa ngôn ngữ pha trộn trong cùng video</h3>
                            <p class="bento-p">
                                Phân tích ngôn ngữ riêng từng câu: giữ nguyên câu gốc tiếng Việt và chỉ gửi các câu ngoại ngữ đi dịch.
                            </p>
                            <div class="bento-lang-pills" role="group" aria-label="Xem thử xử lý đa ngôn ngữ">
                                <button type="button" class="bento-lang-btn active" data-lang-sample="en">Tiếng Anh</button>
                                <button type="button" class="bento-lang-btn" data-lang-sample="fr">Tiếng Pháp</button>
                                <button type="button" class="bento-lang-btn" data-lang-sample="vi">Tiếng Việt</button>
                                <button type="button" class="bento-lang-btn" data-lang-sample="de">Tiếng Đức</button>
                                <button type="button" class="bento-lang-btn" data-lang-sample="ja">Tiếng Nhật</button>
                            </div>
                        </div>
                        <div class="bento-lang-preview" id="bentoLangPreview" aria-live="polite">
                            <code>[en → vi]</code> "Welcome to Group 11 Studio" → <strong>"Chào mừng đến với Group 11 Studio"</strong>
                        </div>
                    </article>

                    <!-- Card 3: Task 1 Fast/Slurred Speech -->
                    <article class="bento-card">
                        <div>
                            <div class="bento-icon" aria-hidden="true">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                    <path d="M12 1a3 3 0 0 0-3 3v8a3 3 0 0 0 6 0V4a3 3 0 0 0-3-3z"/>
                                    <path d="M19 10v2a7 7 0 0 1-14 0v-2"/>
                                    <line x1="12" y1="19" x2="12" y2="23"/>
                                </svg>
                            </div>
                            <h3 class="bento-h3">Chuẩn hóa giọng đọc nhanh &amp; níu chữ</h3>
                            <p class="bento-p">
                                Tinh chỉnh VAD độ nhạy cao (threshold 0.35), giải mã đa nhiệt độ, khử lặp từ/từ đệm và tách câu thông minh theo word_timestamps (≤ 16 từ / ≤ 6.5 giây).
                            </p>
                        </div>
                    </article>

                    <!-- Card 4: Task 2 Music & Animal Sound Events -->
                    <article class="bento-card">
                        <div>
                            <div class="bento-icon" aria-hidden="true">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                    <path d="M9 18V5l12-2v13"/>
                                    <circle cx="6" cy="18" r="3"/>
                                    <circle cx="18" cy="16" r="3"/>
                                </svg>
                            </div>
                            <h3 class="bento-h3">Nhận diện ♪ [Âm nhạc] ♪ &amp; [Tiếng động vật]</h3>
                            <p class="bento-p">
                                Kết hợp phân loại thẻ Whisper với phân tích năng lượng RMS, tỷ số đỉnh xung và Zero-Crossing Rate để gắn nhãn đoạn nhạc nền hoặc tiếng chó sủa, mèo kêu, chim hót.
                            </p>
                        </div>
                    </article>

                    <!-- Card 5: Task 6 Batch Translation + Cache -->
                    <article class="bento-card">
                        <div>
                            <div class="bento-icon" aria-hidden="true">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                    <polyline points="16 3 21 3 21 8"/>
                                    <line x1="4" y1="20" x2="21" y2="3"/>
                                    <polyline points="21 16 21 21 16 21"/>
                                    <line x1="15" y1="15" x2="21" y2="21"/>
                                </svg>
                            </div>
                            <h3 class="bento-h3">Dịch gộp lô đa luồng + Bộ nhớ đệm LRU</h3>
                            <p class="bento-p">
                                Khử trùng lặp câu, gộp lô an toàn ≤ 450 ký tự qua ThreadPoolExecutor (giảm 93.67% độ trễ) và tự fallback sang MyMemoryTranslator nếu gặp giới hạn 429.
                            </p>
                        </div>
                    </article>

                    <!-- Card 6: Editor & FFmpeg Hardsub -->
                    <article class="bento-card">
                        <div>
                            <div class="bento-icon" aria-hidden="true">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                    <rect x="2" y="4" width="20" height="16" rx="2"/>
                                    <path d="M7 15h4M15 15h2M7 11h2M13 11h4"/>
                                </svg>
                            </div>
                            <h3 class="bento-h3">Biên tập .SRT/.VTT &amp; Xuất Hardsub 3–4×</h3>
                            <p class="bento-p">
                                Trình sửa trực quan đồng bộ kép .SRT (UTF-8 không BOM) và .VTT, chống lỗi IEEE-754 và gắn cứng phụ đề vào MP4 qua FFmpeg -threads 0 -preset ultrafast.
                            </p>
                        </div>
                    </article>
                </div>
            </div>
        </section>

        <!-- ================= SECTION 5: INTERACTIVE PREVIEW SWITCHER ================= -->
        <section id="showcase" class="section-pad">
            <div class="container">
                <div class="section-header-split on-video-text">
                    <div>
                        <h2 class="section-h2" style="max-width: 820px;">
                            Chuyển đổi mượt mà giữa bản gốc, phụ đề WebVTT và video Hardsub tiếng Việt.
                        </h2>
                        <p class="section-desc">
                            Kiểm chứng trực tiếp trên video thực tế dài 64 giây và video mẫu tiếng Anh trước khi bạn tải video của mình lên xử lý.
                        </p>
                    </div>
                    <a href="load_demo.php?sample=64s" class="btn btn-dark">Mở trong Editor</a>
                </div>

                <div class="switcher-shell">
                    <div class="switcher-video-wrap">
                        <video id="switcherPlayer" controls playsinline>
                            <source id="switcherSource" src="demo_asset.php?asset=demo_64s_hardsub" type="video/mp4">
                            <track id="switcherTrack" label="Tiếng Việt" kind="subtitles" srclang="vi" src="demo_asset.php?asset=demo_64s_vtt">
                        </video>
                    </div>

                    <div class="switcher-controls">
                        <div style="font-size: 13px; font-weight: 700; color: var(--hg-muted); text-transform: uppercase; letter-spacing: 0.05em;">
                            Chọn chế độ xem thử thực tế
                        </div>
                        <div class="switcher-tabs" role="group" aria-label="Chọn nguồn video kiểm chứng">
                            <button type="button" class="switcher-tab" data-mode="hardsub64" aria-pressed="true">
                                <span>Hardsub Tiếng Việt (64s)</span>
                                <span>MP4</span>
                            </button>
                            <button type="button" class="switcher-tab" data-mode="vtt64" aria-pressed="false">
                                <span>Bản gốc + Phụ đề WebVTT (64s)</span>
                                <span>VTT</span>
                            </button>
                            <button type="button" class="switcher-tab" data-mode="short_hardsub" aria-pressed="false">
                                <span>Mẫu hội thoại Tiếng Anh → Việt</span>
                                <span>Hardsub</span>
                            </button>
                            <button type="button" class="switcher-tab" data-mode="short_vtt" aria-pressed="false">
                                <span>Mẫu Tiếng Anh + Phụ đề WebVTT</span>
                                <span>VTT</span>
                            </button>
                        </div>
                        <p id="switcherDesc" style="margin: 0; font-size: 13.5px; color: var(--hg-body);">
                            Đang phát video thành phẩm 64 giây đã được FFmpeg gắn cứng phụ đề tiếng Việt chuẩn UTF-8 không vỡ dấu.
                        </p>
                    </div>
                </div>

                <div class="sub-features-3">
                    <div class="sub-feature-box">
                        <h3>Khử tạp âm dải thoại FFmpeg</h3>
                        <p>Áp dụng highpass=85Hz, lowpass=7800Hz, afftdn=nf=-20 và dynaudnorm=p=0.9 trước khi đưa vào Faster-Whisper.</p>
                    </div>
                    <div class="sub-feature-box">
                        <h3>Chuẩn làm tròn mili-giây IEEE-754</h3>
                        <p>Dùng int(round(seconds * 1000)) + divmod tránh sai số dấu phẩy động 2.505s bị lệch thành 2,504s.</p>
                    </div>
                    <div class="sub-feature-box">
                        <h3>Bảo toàn luồng âm thanh gốc</h3>
                        <p>Xuất Hardsub với -c:v libx264 -preset ultrafast -crf 23 -c:a copy để giữ nguyên chất lượng âm thanh.</p>
                    </div>
                </div>
            </div>
        </section>

        <!-- ================= SECTION 6: 3-STEP MINT GUIDE ================= -->
        <section id="how-it-works" class="container">
            <div class="mist-band">
                <div class="section-header-split">
                    <h2 class="section-h2" style="margin: 0;">
                        Cách dịch video bằng <span class="hl-green">Subtitle Studio AI</span>
                    </h2>
                    <button type="button" class="btn btn-dark" onclick="focusUploadWidget()">Bắt đầu ngay →</button>
                </div>

                <div class="steps-grid">
                    <article class="step-card">
                        <span class="step-badge">Bước 1</span>
                        <h3>Tải video &amp; Chọn chế độ AI</h3>
                        <p>
                            Tải lên MP4, MKV, AVI, MOV hoặc WebM (tối đa 200 MB). Bật tùy chọn lọc tạp âm đa ngôn ngữ, nhận diện âm nhạc/động vật và tăng tốc đa luồng.
                        </p>
                    </article>
                    <article class="step-card">
                        <span class="step-badge">Bước 2</span>
                        <h3>Nhận diện &amp; Dịch gộp lô</h3>
                        <p>
                            FastAPI xử lý âm thanh, phân đoạn theo từng từ bằng Faster-Whisper int8, phân loại ngôn ngữ từng câu và dịch gộp lô đa luồng có LRU Cache về tiếng Việt.
                        </p>
                    </article>
                    <article class="step-card">
                        <span class="step-badge">Bước 3</span>
                        <h3>Biên tập &amp; Xuất Hardsub MP4</h3>
                        <p>
                            Xem trước phụ đề trên trình phát HTML5, chỉnh sửa nội dung/timestamp, lưu đồng bộ kép .SRT &amp; .VTT hoặc xuất ngay video Hardsub bằng FFmpeg.
                        </p>
                    </article>
                </div>
            </div>
        </section>

        <!-- ================= SECTION 7: NUMBERS & BENCHMARK ================= -->
        <section id="numbers" class="section-pad">
            <div class="container">
                <div class="mist-band">
                    <div class="section-header-split">
                        <div>
                            <h2 class="section-h2" style="margin-bottom: 10px;">Những con số đã nói lên tất cả</h2>
                            <p class="section-desc">
                                Kết quả đo kiểm thực nghiệm trên bộ benchmark dịch gộp lô (`speed_optimizer.py`) và bộ video kiểm chứng đa ngôn ngữ dài 64 giây (`build_demo_1min_64s.py`).
                            </p>
                        </div>
                        <button type="button" class="btn btn-dark" onclick="focusUploadWidget()">Thử nghiệm ngay →</button>
                    </div>

                    <div class="numbers-grid">
                        <div class="stat-col-card">
                            <div class="stat-big">93.67%</div>
                            <div class="stat-caption">Độ trễ dịch mạng được cắt giảm so với dịch từng câu tuần tự</div>
                        </div>
                        <div class="stat-col-card stat-col-highlight">
                            <div class="stat-big">64.0s</div>
                            <div class="stat-caption">Thời lượng video demo kiểm chứng trọn vẹn 10 phân cảnh đa ngôn ngữ</div>
                        </div>
                        <div class="stat-col-card">
                            <div class="stat-big">3–4×</div>
                            <div class="stat-caption">Tốc độ kết xuất Hardsub FFmpeg với -threads 0 -preset ultrafast</div>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        <!-- ================= SECTION 8: CAPABILITY PILLS ================= -->
        <section class="container" style="padding-bottom: 64px;">
            <div class="seo-pills-grid" aria-label="Các kịch bản hỗ trợ">
                <a href="#translator-widget" class="seo-pill">Dịch video Tiếng Anh sang Tiếng Việt ↗</a>
                <a href="#translator-widget" class="seo-pill">Dịch video Tiếng Pháp sang Tiếng Việt ↗</a>
                <a href="#translator-widget" class="seo-pill">Xử lý Anh – Việt – Pháp pha trộn ↗</a>
                <a href="#translator-widget" class="seo-pill">Nhận diện giọng đọc nhanh &amp; níu chữ ↗</a>
                <a href="#translator-widget" class="seo-pill">Gắn nhãn ♪ [Âm nhạc] ♪ tự động ↗</a>
                <a href="#translator-widget" class="seo-pill">Gắn nhãn [Tiếng động vật] theo phổ RMS ↗</a>
                <a href="#translator-widget" class="seo-pill">Xuất tệp .SRT &amp; .VTT chuẩn UTF-8 ↗</a>
                <a href="#translator-widget" class="seo-pill">Gắn cứng phụ đề Hardsub MP4 FFmpeg ↗</a>
            </div>
        </section>

        <!-- ================= SECTION 8.5: PRICING & PERMISSIONS (FREE / PLUS / PRO VNĐ) ================= -->
        <section id="pricing" class="section-pad">
            <div class="container">
                <div class="section-header-center on-video-text">
                    <h2 class="section-h2">Chọn gói thành viên &amp; <span class="hl-cyan">Phân quyền AI</span></h2>
                    <p class="section-desc">
                        Khi mới tạo tài khoản, bạn được kích hoạt mặc định hạng <strong>Free (0 đ)</strong>. Nâng cấp lên <strong>Plus</strong> hoặc <strong>Pro</strong> theo tháng hoặc năm bằng tiền Việt Nam (VNĐ) để mở khóa toàn bộ sức mạnh AI &amp; Hardsub MP4.
                    </p>

                    <div class="pricing-toggle-wrap">
                        <div class="billing-switch-pill" role="group" aria-label="Chọn chu kỳ thanh toán VNĐ">
                            <button type="button" class="billing-cycle-btn" data-cycle="monthly" aria-pressed="true">
                                Thanh toán theo Tháng
                            </button>
                            <button type="button" class="billing-cycle-btn" data-cycle="yearly" aria-pressed="false">
                                Thanh toán theo Năm
                                <span class="save-badge-mini">Tiết kiệm ~17%</span>
                            </button>
                        </div>
                    </div>
                </div>

                <div class="pricing-grid">
                    <!-- FREE -->
                    <article class="pricing-card" data-plan-card="free">
                        <div>
                            <div class="pricing-head">
                                <h3 class="pricing-name">Free</h3>
                                <span class="tier-badge tier-badge-free">Mặc định khi tạo acc</span>
                            </div>
                            <div class="pricing-price-row">
                                <span class="pricing-amount" data-price-plan="free">0 đ</span>
                                <span class="pricing-period" data-period-plan="free">/ vĩnh viễn</span>
                            </div>
                            <div class="pricing-subnote">Khởi tạo tự động ngay khi đăng ký tài khoản</div>
                            <p class="pricing-tagline"><?= htmlspecialchars((string) $planCatalog['free']['tagline'], ENT_QUOTES, 'UTF-8') ?></p>
                            <ul class="plan-feature-list">
                                <?php foreach ($planCatalog['free']['features'] as $idx => $feat): ?>
                                    <li class="<?= $idx >= 4 ? 'is-muted-feat' : '' ?>">
                                        <svg viewBox="0 0 24 24" fill="none" stroke="<?= $idx >= 4 ? '#FCA5A5' : '#6EE7B7' ?>" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                            <?php if ($idx >= 4): ?>
                                                <line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/>
                                            <?php else: ?>
                                                <polyline points="20 6 9 17 4 12"/>
                                            <?php endif; ?>
                                        </svg>
                                        <span><?= htmlspecialchars((string) $feat, ENT_QUOTES, 'UTF-8') ?></span>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                        </div>
                        <button type="button" class="btn btn-gray" id="planBtnFree" data-select-plan="free">
                            <?php if ($currentUser === null): ?>
                                Tạo tài khoản Free (0 đ)
                            <?php elseif ($userPerms['tier'] === 'free'): ?>
                                Đang sử dụng hạng Free
                            <?php else: ?>
                                Hạng cơ bản (0 đ)
                            <?php endif; ?>
                        </button>
                    </article>

                    <!-- PLUS -->
                    <article class="pricing-card pricing-card-plus" data-plan-card="plus">
                        <div>
                            <div class="pricing-head">
                                <h3 class="pricing-name">Plus</h3>
                                <span class="tier-badge tier-badge-plus">Phổ biến</span>
                            </div>
                            <div class="pricing-price-row">
                                <span class="pricing-amount" data-price-plan="plus">79.000 đ</span>
                                <span class="pricing-period" data-period-plan="plus">/ tháng</span>
                            </div>
                            <div class="pricing-subnote" data-subnote-plan="plus">Hoặc 790.000 đ / năm (tặng ~2 tháng)</div>
                            <p class="pricing-tagline"><?= htmlspecialchars((string) $planCatalog['plus']['tagline'], ENT_QUOTES, 'UTF-8') ?></p>
                            <ul class="plan-feature-list">
                                <?php foreach ($planCatalog['plus']['features'] as $feat): ?>
                                    <li>
                                        <svg viewBox="0 0 24 24" fill="none" stroke="#38E4FF" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                            <polyline points="20 6 9 17 4 12"/>
                                        </svg>
                                        <span><?= htmlspecialchars((string) $feat, ENT_QUOTES, 'UTF-8') ?></span>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                        </div>
                        <button type="button" class="btn btn-cyan" id="planBtnPlus" data-select-plan="plus">
                            <?= $userPerms['tier'] === 'plus' ? 'Gia hạn / Đổi chu kỳ Plus' : 'Mua gói Plus (79.000 đ)' ?>
                        </button>
                    </article>

                    <!-- PRO -->
                    <article class="pricing-card pricing-card-pro" data-plan-card="pro">
                        <div>
                            <div class="pricing-head">
                                <h3 class="pricing-name">Pro</h3>
                                <span class="tier-badge tier-badge-pro">Studio Không Giới Hạn</span>
                            </div>
                            <div class="pricing-price-row">
                                <span class="pricing-amount" data-price-plan="pro">199.000 đ</span>
                                <span class="pricing-period" data-period-plan="pro">/ tháng</span>
                            </div>
                            <div class="pricing-subnote" data-subnote-plan="pro">Hoặc 1.990.000 đ / năm (tặng ~2 tháng)</div>
                            <p class="pricing-tagline"><?= htmlspecialchars((string) $planCatalog['pro']['tagline'], ENT_QUOTES, 'UTF-8') ?></p>
                            <ul class="plan-feature-list">
                                <?php foreach ($planCatalog['pro']['features'] as $feat): ?>
                                    <li>
                                        <svg viewBox="0 0 24 24" fill="none" stroke="#F472B6" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                            <polyline points="20 6 9 17 4 12"/>
                                        </svg>
                                        <span><?= htmlspecialchars((string) $feat, ENT_QUOTES, 'UTF-8') ?></span>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                        </div>
                        <button type="button" class="btn btn-dark" id="planBtnPro" data-select-plan="pro" style="border-color: rgba(244, 114, 182, 0.65);">
                            <?= $userPerms['tier'] === 'pro' ? 'Gia hạn / Đổi chu kỳ Pro' : 'Mua gói Pro (199.000 đ)' ?>
                        </button>
                    </article>
                </div>
            </div>
        </section>

        <!-- ================= SECTION 9: FAQ STICKY LEFT ================= -->
        <section id="faq" class="section-pad" style="padding-top: 24px;">
            <div class="container faq-grid">
                <div class="faq-sticky on-video-text">
                    <h2 class="section-h2" style="font-size: clamp(1.75rem, 3vw, 2.5rem);">
                        Câu hỏi thường gặp về Subtitle Studio AI
                    </h2>
                    <p class="section-desc">
                        Tổng hợp các giải đáp kỹ thuật về luồng xử lý, định dạng tệp và cơ chế bảo toàn độ chính xác phụ đề tiếng Việt.
                    </p>
                </div>

                <div class="faq-list">
                    <article class="faq-card">
                        <h3>Ứng dụng hỗ trợ những định dạng và dung lượng video nào?</h3>
                        <p>
                            Trang tải lên hỗ trợ 5 định dạng phổ biến gồm MP4, MKV, AVI, MOV và WebM với dung lượng tối đa 200 MB (được cấu hình trực tiếp khi khởi chạy PHP built-in server qua main.py).
                        </p>
                    </article>
                    <article class="faq-card">
                        <h3>Video có nhiều ngôn ngữ pha trộn (Anh – Việt – Pháp) được xử lý ra sao?</h3>
                        <p>
                            Mô-đun multilingual_noise.py lọc tạp âm nền bằng FFmpeg FFT, sau đó kiểm tra ngôn ngữ độc lập trên từng câu phụ đề. Câu đã là tiếng Việt được giữ nguyên gốc, chỉ các câu ngoại ngữ mới đưa vào hàng đợi dịch gộp lô.
                        </p>
                    </article>
                    <article class="faq-card">
                        <h3>Hệ thống nhận diện giọng đọc nhanh, níu từ và âm thanh phi lời thoại bằng cách nào?</h3>
                        <p>
                            Mô-đun speech_accuracy_events.py dùng VAD độ nhạy 0.35, giải mã đa nhiệt độ (0.0, 0.2, 0.4), khử lặp từ/từ đệm, chia câu theo word_timestamps và quét các khoảng trống bằng RMS / peak_ratio / ZCR để chèn nhãn ♪ [Âm nhạc] ♪ hoặc [Tiếng động vật].
                        </p>
                    </article>
                    <article class="faq-card">
                        <h3>Nếu Google Translate bị giới hạn tần suất (429) thì có bị lỗi không?</h3>
                        <p>
                            Không. Bộ dịch gộp lô chia kích thước an toàn ≤ 450 ký tự/lô, có bộ nhớ đệm LRU 2048 mục và tự động chuyển dự phòng sang MyMemoryTranslator hoặc dịch lẻ từng câu nếu có sự cố mạng.
                        </p>
                    </article>
                    <article class="faq-card">
                        <h3>Tôi có thể chỉnh sửa, tải tệp .SRT và xuất video gắn cứng phụ đề không?</h3>
                        <p>
                            Có. Sau khi AI xử lý xong, bạn được chuyển sang editor.php để xem trước video kèm phụ đề WebVTT, chỉnh sửa từng câu/mốc thời gian, lưu đồng bộ cả .SRT &amp; .VTT, tải xuống .SRT hoặc xuất MP4 Hardsub tốc độ cao bằng FFmpeg.
                        </p>
                    </article>
                </div>
            </div>
        </section>

        <!-- ================= SECTION 10: BOTTOM PASTEL GRADIENT CTA ================= -->
        <section class="container">
            <div class="bottom-cta-band">
                <h2>Bắt đầu tạo phụ đề video bằng AI</h2>
                <p>
                    Tải lên video của bạn ngay bây giờ hoặc mở bộ Demo 64 giây để kiểm chứng toàn bộ quy trình nhận diện, biên tập và xuất Hardsub tiếng Việt.
                </p>
                <div class="hero-cta-row" style="justify-content: center;">
                    <button type="button" class="btn btn-cyan" onclick="focusUploadWidget()">Tải video lên ngay →</button>
                    <a href="load_demo.php?sample=64s" class="btn btn-dark">Mở Demo 64s trong Editor</a>
                </div>
            </div>
        </section>
    </main>

    <!-- ================= SECTION 11: BLACK FOOTER ================= -->
    <footer class="site-footer">
        <div class="container">
            <div class="footer-top-bar">
                <div class="breadcrumb" style="margin: 0; color: #D1D5DB;">
                    <span>Trang chủ</span>
                    <span aria-hidden="true">→</span>
                    <span style="color: #FFFFFF; font-weight: 600;">Công cụ dịch phụ đề video bằng AI</span>
                </div>
                <span class="lang-pill" style="color: #FFFFFF; border: 1px solid rgba(255,255,255,0.2);">
                    Tiếng Việt
                </span>
            </div>

            <div class="footer-grid">
                <div class="footer-col">
                    <h3>Kiến trúc Backend</h3>
                    <ul>
                        <li><a href="#features">python-api/main.py (:8000)</a></li>
                        <li><a href="#features">speech_accuracy_events.py</a></li>
                        <li><a href="#features">multilingual_noise.py</a></li>
                        <li><a href="#numbers">speed_optimizer.py</a></li>
                        <li><a href="#how-it-works">python-api/db.py (SQLite 3)</a></li>
                    </ul>
                </div>
                <div class="footer-col">
                    <h3>Giao diện &amp; Media PHP</h3>
                    <ul>
                        <li><a href="index.php">web-php/index.php (:8080)</a></li>
                        <li><a href="#translator-widget">web-php/process.php</a></li>
                        <li><a href="load_demo.php?sample=64s">web-php/editor.php</a></li>
                        <li><a href="#how-it-works">web-php/save.php</a></li>
                        <li><a href="#how-it-works">web-php/export_video.php</a></li>
                    </ul>
                </div>
                <div class="footer-col">
                    <h3>Thành viên Nhóm 11</h3>
                    <ul>
                        <li><a href="#features">Đinh Đức Thọ (UI &amp; Đa ngôn ngữ)</a></li>
                        <li><a href="#numbers">Dương Anh Tài (Tốc độ &amp; Demo 64s)</a></li>
                        <li><a href="#features">Văn Đình Ninh (AI ASR &amp; Sự kiện)</a></li>
                    </ul>
                </div>
                <div class="footer-col">
                    <h3>Kiểm định &amp; Kỹ năng AI</h3>
                    <ul>
                        <li><a href="#showcase">Demo thực tế 64 giây</a></li>
                        <li><a href="#faq">10 Unit Tests TDD (Mocked)</a></li>
                        <li><a href="#faq">ui-ux-pro-max + .agents/skills/</a></li>
                    </ul>
                </div>
            </div>

            <div class="footer-bottom-bar">
                <span>Bản quyền © 2026 Subtitle Studio AI — PTPMMNM KHMT18-01 Nhóm 11</span>
                <span>FastAPI + Faster-Whisper int8 + PHP 8.3 + FFmpeg</span>
            </div>
        </div>
    </footer>

    <!-- Floating Cute Scroll-to-Top Liquid Bubble -->
    <button type="button" class="scroll-top-bubble" id="scrollTopBtn" aria-label="Lên đầu trang" title="Lên đầu trang">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <polyline points="18 15 12 9 6 15"/>
        </svg>
    </button>

    <!-- ================= AUTH MODAL (LOGIN / REGISTER - DEFAULT FREE TIER) ================= -->
    <div id="authModal" class="glass-modal-backdrop" role="dialog" aria-modal="true" aria-labelledby="authModalTitle">
        <div class="glass-modal-dialog">
            <div class="glass-modal-head">
                <h2 class="glass-modal-title" id="authModalTitle">Tài khoản Subtitle Studio AI</h2>
                <button type="button" class="glass-modal-close" id="closeAuthModalBtn" aria-label="Đóng hộp thoại">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/>
                    </svg>
                </button>
            </div>

            <div class="auth-tabs" role="tablist">
                <button type="button" class="auth-tab-btn" id="tabLoginBtn" role="tab" aria-selected="true">Đăng nhập</button>
                <button type="button" class="auth-tab-btn" id="tabRegisterBtn" role="tab" aria-selected="false">Đăng ký (Free)</button>
            </div>

            <div id="authAlert" class="auth-alert" role="alert"></div>

            <!-- Login Form -->
            <form id="loginForm" novalidate>
                <div class="form-field">
                    <label for="loginEmail">Email</label>
                    <input type="email" id="loginEmail" class="glass-input" placeholder="ban@example.com" required autocomplete="email">
                </div>
                <div class="form-field">
                    <label for="loginPassword">Mật khẩu</label>
                    <input type="password" id="loginPassword" class="glass-input" placeholder="Nhập mật khẩu..." required autocomplete="current-password">
                </div>
                <button type="submit" class="btn btn-cyan" id="loginSubmitBtn" style="width: 100%; margin-top: 6px;">
                    Đăng nhập ngay
                </button>
            </form>

            <!-- Register Form -->
            <form id="registerForm" style="display: none;" novalidate>
                <div class="free-tier-note">
                    Tài khoản mới đăng ký sẽ được cấp mặc định hạng <strong>Free (0 đ — 3 video/tháng, tối đa 50 MB)</strong>. Bạn có thể nâng cấp Plus hoặc Pro bất cứ lúc nào.
                </div>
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
                    <input type="password" id="regPassword" class="glass-input" placeholder="Tạo mật khẩu bảo mật..." required autocomplete="new-password">
                </div>
                <button type="submit" class="btn btn-cyan" id="registerSubmitBtn" style="width: 100%; margin-top: 6px;">
                    Tạo tài khoản hạng Free
                </button>
            </form>
        </div>
    </div>

    <!-- ================= VNĐ BILLING CHECKOUT MODAL (PLUS / PRO MONTHLY OR YEARLY) ================= -->
    <div id="checkoutModal" class="glass-modal-backdrop" role="dialog" aria-modal="true" aria-labelledby="checkoutModalTitle">
        <div class="glass-modal-dialog">
            <div class="glass-modal-head">
                <h2 class="glass-modal-title" id="checkoutModalTitle">Nâng cấp gói thành viên (VNĐ)</h2>
                <button type="button" class="glass-modal-close" id="closeCheckoutModalBtn" aria-label="Đóng hộp thoại">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/>
                    </svg>
                </button>
            </div>

            <div id="checkoutAlert" class="auth-alert" role="alert"></div>

            <form id="checkoutForm" novalidate>
                <input type="hidden" id="checkoutTierInput" value="plus">
                <div class="form-field">
                    <label>Chọn chu kỳ gói:</label>
                    <div class="auth-tabs" style="margin-bottom: 10px;">
                        <button type="button" class="auth-tab-btn" id="checkoutMonthlyBtn" aria-selected="true">Gói Tháng (30 ngày)</button>
                        <button type="button" class="auth-tab-btn" id="checkoutYearlyBtn" aria-selected="false">Gói Năm (365 ngày -17%)</button>
                    </div>
                </div>

                <div class="checkout-summary">
                    <div class="checkout-row">
                        <span>Hạng nâng cấp:</span>
                        <strong id="checkoutTierLabel">PLUS</strong>
                    </div>
                    <div class="checkout-row">
                        <span>Chu kỳ thanh toán:</span>
                        <strong id="checkoutCycleLabel">Theo tháng (30 ngày)</strong>
                    </div>
                    <div class="checkout-row checkout-total">
                        <span>Tổng thanh toán (VNĐ):</span>
                        <strong id="checkoutTotalVnd">79.000 đ</strong>
                    </div>
                </div>

                <div class="form-field">
                    <label>Phương thức thanh toán tại Việt Nam:</label>
                    <div class="pay-method-grid">
                        <label class="pay-method-card">
                            <input type="radio" name="payment_method" value="vietqr" checked>
                            <span>VietQR / Ngân hàng</span>
                        </label>
                        <label class="pay-method-card">
                            <input type="radio" name="payment_method" value="momo">
                            <span>Ví MoMo</span>
                        </label>
                        <label class="pay-method-card">
                            <input type="radio" name="payment_method" value="zalopay">
                            <span>ZaloPay</span>
                        </label>
                        <label class="pay-method-card">
                            <input type="radio" name="payment_method" value="card">
                            <span>Thẻ ATM / Visa</span>
                        </label>
                    </div>
                </div>

                <button type="submit" class="btn btn-cyan" id="confirmCheckoutBtn" style="width: 100%;">
                    Xác nhận thanh toán &amp; Kích hoạt ngay
                </button>
            </form>
        </div>
    </div>

    <script>
        const APP_BOOT = <?= json_encode([
            'user' => $currentUser,
            'permissions' => $userPerms,
            'plans' => $planCatalog,
            'csrf_token' => $csrfToken,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
        const ALLOWED_EXTS = ['mp4', 'mkv', 'avi', 'mov', 'webm', 'm4a', 'mp3', 'wav', 'ogg', 'aac'];
        let currentCsrfToken = APP_BOOT.csrf_token || '';
        let currentUserState = APP_BOOT.user || null;
        let currentPermsState = APP_BOOT.permissions;
        const PLAN_CATALOG = APP_BOOT.plans;
        let MAX_SIZE_BYTES = (currentPermsState.max_file_mb || 50) * 1024 * 1024;

        const siteHeader = document.getElementById('siteHeader');
        const bgWallpaperVideo = document.getElementById('bgWallpaperVideo');
        const toggleBgBtn = document.getElementById('toggleBgBtn');
        const bgIconPause = document.getElementById('bgIconPause');
        const bgIconPlay = document.getElementById('bgIconPlay');

        if (bgWallpaperVideo && toggleBgBtn) {
            const syncBgBtn = (playing) => {
                toggleBgBtn.setAttribute('aria-pressed', String(playing));
                toggleBgBtn.setAttribute('aria-label', playing ? 'Tạm dừng video nền' : 'Phát video nền');
                if (bgIconPause) bgIconPause.style.display = playing ? 'block' : 'none';
                if (bgIconPlay) bgIconPlay.style.display = playing ? 'none' : 'block';
            };
            bgWallpaperVideo.play().then(() => syncBgBtn(true)).catch(() => syncBgBtn(!bgWallpaperVideo.paused));
            toggleBgBtn.addEventListener('click', () => {
                if (bgWallpaperVideo.paused) {
                    bgWallpaperVideo.play().catch(() => {});
                    syncBgBtn(true);
                } else {
                    bgWallpaperVideo.pause();
                    syncBgBtn(false);
                }
            });
        }
        const mobileMenuBtn = document.getElementById('mobileMenuBtn');
        const mobileDrawer = document.getElementById('mobileDrawer');

        const videoInput = document.getElementById('videoInput');
        const pickFileBtn = document.getElementById('pickFileBtn');
        const heroStartBtn = document.getElementById('heroStartBtn');
        const fileChip = document.getElementById('fileChip');
        const fileChipText = document.getElementById('fileChipText');
        const dropzone = document.getElementById('dropzone');
        const uploadForm = document.getElementById('uploadForm');
        const submitBtn = document.getElementById('submitBtn');
        const submitBtnLabel = document.getElementById('submitBtnLabel');
        const formAlert = document.getElementById('formAlert');
        const formAlertText = document.getElementById('formAlertText');
        const loadingBox = document.getElementById('loading');

        // Con mèo Cat Loader CHỈ hiện khi bấm "Dịch video"; luôn ẩn khi mở trang hoặc quay lại bằng nút Back
        function resetTranslateLoadingState() {
            if (loadingBox) loadingBox.classList.remove('visible');
            if (submitBtn) submitBtn.disabled = false;
            if (submitBtnLabel) submitBtnLabel.textContent = 'Dịch video';
        }
        resetTranslateLoadingState();
        window.addEventListener('pageshow', resetTranslateLoadingState);

        const videoUrlInput = document.getElementById('videoUrlInput');
        const searchUrlBtn = document.getElementById('searchUrlBtn');
        const searchUrlBtnLabel = document.getElementById('searchUrlBtnLabel');
        const urlPreviewCard = document.getElementById('urlPreviewCard');
        const urlPreviewThumb = document.getElementById('urlPreviewThumb');
        const urlPlatformBadge = document.getElementById('urlPlatformBadge');
        const urlDurationBadge = document.getElementById('urlDurationBadge');
        const urlPreviewTitle = document.getElementById('urlPreviewTitle');
        const urlPreviewUploader = document.getElementById('urlPreviewUploader');
        const clearUrlBtn = document.getElementById('clearUrlBtn');

        const langInfoBtn = document.getElementById('langInfoBtn');
        const langPopover = document.getElementById('langPopover');

        const SUPPORTED_URL_HOSTS = new Set([
            'youtube.com', 'www.youtube.com', 'm.youtube.com', 'music.youtube.com', 'youtu.be', 'www.youtu.be',
            'tiktok.com', 'www.tiktok.com', 'm.tiktok.com', 'vm.tiktok.com', 'vt.tiktok.com'
        ]);

        // Scroll behavior on floating navbar
        window.addEventListener('scroll', () => {
            siteHeader.classList.toggle('is-scrolled', window.scrollY > 36);
        }, { passive: true });

        mobileMenuBtn.addEventListener('click', () => {
            const next = !mobileDrawer.classList.contains('open');
            mobileDrawer.classList.toggle('open', next);
            mobileMenuBtn.setAttribute('aria-expanded', String(next));
        });

        mobileDrawer.querySelectorAll('a').forEach(link => {
            link.addEventListener('click', () => {
                mobileDrawer.classList.remove('open');
                mobileMenuBtn.setAttribute('aria-expanded', 'false');
            });
        });

        function focusUploadWidget() {
            const widget = document.getElementById('translator-widget');
            const behavior = window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth';
            widget.scrollIntoView({ behavior, block: 'center' });
            setTimeout(() => pickFileBtn.focus(), 220);
        }
        window.focusUploadWidget = focusUploadWidget;

        heroStartBtn.addEventListener('click', focusUploadWidget);

        // Target language popover
        langInfoBtn.addEventListener('click', (e) => {
            e.stopPropagation();
            const isOpen = langPopover.classList.toggle('open');
            langInfoBtn.setAttribute('aria-expanded', String(isOpen));
        });
        document.addEventListener('click', (e) => {
            if (!langPopover.contains(e.target) && e.target !== langInfoBtn) {
                langPopover.classList.remove('open');
                langInfoBtn.setAttribute('aria-expanded', 'false');
            }
        });

        // File Validation & Dropzone
        function showAlert(message) {
            formAlertText.textContent = message;
            formAlert.classList.add('visible');
            dropzone.classList.add('has-error');
        }

        function clearAlert() {
            formAlertText.textContent = '';
            formAlert.classList.remove('visible');
            dropzone.classList.remove('has-error');
        }

        function validateFile(file) {
            if (!file) {
                return 'Vui lòng chọn hoặc kéo thả một tệp video trước khi dịch.';
            }
            const ext = (file.name.split('.').pop() || '').toLowerCase();
            if (!ALLOWED_EXTS.includes(ext)) {
                return 'Định dạng không hỗ trợ. Chọn MP4, MKV, AVI, MOV, WebM hoặc âm thanh M4A, MP3, WAV, OGG, AAC.';
            }
            if (file.size > MAX_SIZE_BYTES) {
                const maxMb = currentPermsState.max_file_mb || 50;
                return `Dung lượng tệp vượt giới hạn ${maxMb} MB của hạng ${(currentPermsState.tier || 'free').toUpperCase()}. Hãy nâng cấp Plus (120 MB) hoặc Pro (200 MB).`;
            }
            return '';
        }

        function validateUrlInput(rawUrl) {
            const trimmed = (rawUrl || '').trim();
            if (!trimmed) return 'Vui lòng dán liên kết YouTube hoặc TikTok.';
            try {
                const parsed = new URL(trimmed);
                if (parsed.protocol !== 'http:' && parsed.protocol !== 'https:') {
                    return 'Liên kết phải bắt đầu bằng http:// hoặc https://.';
                }
                const host = parsed.hostname.toLowerCase();
                if (!SUPPORTED_URL_HOSTS.has(host)) {
                    return 'Chỉ hỗ trợ liên kết từ YouTube (youtube.com, youtu.be) hoặc TikTok (tiktok.com, vm.tiktok.com).';
                }
                return '';
            } catch {
                return 'Liên kết không đúng định dạng URL hợp lệ.';
            }
        }

        function clearUrlPreview(clearInput = false) {
            if (clearInput) videoUrlInput.value = '';
            urlPreviewCard.classList.remove('visible');
            urlPreviewTitle.textContent = '';
            urlPreviewUploader.textContent = '';
            urlPreviewThumb.removeAttribute('src');
        }

        function updateSelectedFile(file) {
            if (!file) {
                fileChip.classList.remove('visible');
                fileChipText.textContent = '';
                return;
            }
            const err = validateFile(file);
            if (err) {
                fileChip.classList.remove('visible');
                showAlert(err);
                return;
            }
            clearAlert();
            clearUrlPreview(true);
            const mb = (file.size / (1024 * 1024)).toFixed(2);
            fileChipText.textContent = `Đã chọn: ${file.name} (${mb} MB)`;
            fileChip.classList.add('visible');
        }

        async function searchVideoByUrl() {
            if (!currentPermsState.authenticated) {
                showAlert('Vui lòng đăng nhập hoặc đăng ký tài khoản (hạng Free 0 đ) trước khi tìm kiếm video.');
                if (typeof window.openAuthModal === 'function') window.openAuthModal('login');
                return;
            }
            if (!currentPermsState.allow_url_import) {
                showAlert('Tìm kiếm & tải video từ YouTube / TikTok chỉ mở khóa ở hạng Plus (79.000 đ/tháng) hoặc Pro (199.000 đ/tháng).');
                if (typeof window.openCheckoutModal === 'function') window.openCheckoutModal('plus');
                return;
            }
            const rawUrl = videoUrlInput.value.trim();
            const err = validateUrlInput(rawUrl);
            if (err) {
                showAlert(err);
                videoUrlInput.focus();
                return;
            }
            clearAlert();
            videoInput.value = '';
            updateSelectedFile(null);

            searchUrlBtn.disabled = true;
            searchUrlBtnLabel.textContent = 'Đang tìm...';
            try {
                const resp = await fetch('inspect_url.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ video_url: rawUrl })
                });
                const data = await resp.json();
                if (!resp.ok || data.status !== 'success') {
                    clearUrlPreview(false);
                    showAlert(data.message || 'Không tìm thấy video từ liên kết đã nhập.');
                    if (data.error_type === 'auth_required' && typeof window.openAuthModal === 'function') {
                        window.openAuthModal('login');
                    } else if (data.error_type === 'upgrade_required' && typeof window.openCheckoutModal === 'function') {
                        window.openCheckoutModal('plus');
                    }
                    return;
                }
                urlPlatformBadge.textContent = data.platform === 'tiktok' ? 'TikTok' : 'YouTube';
                urlDurationBadge.textContent = data.duration_text || '--:--';
                urlPreviewTitle.textContent = data.title || 'Video đã tìm thấy';
                urlPreviewUploader.textContent = data.uploader ? `Kênh: ${data.uploader}` : rawUrl;
                if (data.thumbnail) {
                    urlPreviewThumb.src = data.thumbnail;
                    urlPreviewThumb.style.display = 'block';
                } else {
                    urlPreviewThumb.style.display = 'none';
                }
                urlPreviewCard.classList.add('visible');
            } catch {
                showAlert('Không thể kết nối tới dịch vụ kiểm tra liên kết video.');
            } finally {
                searchUrlBtn.disabled = false;
                searchUrlBtnLabel.textContent = 'Tìm video';
            }
        }

        searchUrlBtn.addEventListener('click', searchVideoByUrl);
        videoUrlInput.addEventListener('keydown', (e) => {
            if (e.key === 'Enter') {
                e.preventDefault();
                searchVideoByUrl();
            }
        });
        videoUrlInput.addEventListener('input', () => {
            if (videoUrlInput.value.trim() !== '') {
                videoInput.value = '';
                updateSelectedFile(null);
            } else {
                clearUrlPreview(false);
            }
        });
        clearUrlBtn.addEventListener('click', () => {
            clearUrlPreview(true);
            clearAlert();
            videoUrlInput.focus();
        });

        pickFileBtn.addEventListener('click', () => videoInput.click());

        dropzone.addEventListener('click', (e) => {
            if (e.target !== pickFileBtn && !pickFileBtn.contains(e.target)) {
                videoInput.click();
            }
        });

        videoInput.addEventListener('change', () => {
            const file = videoInput.files && videoInput.files[0];
            updateSelectedFile(file);
        });

        ['dragenter', 'dragover'].forEach(evt => {
            dropzone.addEventListener(evt, (e) => {
                e.preventDefault();
                dropzone.classList.add('dragover');
            });
        });
        ['dragleave', 'drop'].forEach(evt => {
            dropzone.addEventListener(evt, (e) => {
                e.preventDefault();
                dropzone.classList.remove('dragover');
            });
        });
        dropzone.addEventListener('drop', (e) => {
            const files = e.dataTransfer && e.dataTransfer.files;
            if (files && files.length > 0) {
                const dt = new DataTransfer();
                dt.items.add(files[0]);
                videoInput.files = dt.files;
                updateSelectedFile(files[0]);
            }
        });

        uploadForm.addEventListener('submit', (e) => {
            if (!currentPermsState.authenticated) {
                e.preventDefault();
                showAlert('Vui lòng đăng nhập hoặc đăng ký tài khoản (hạng Free 0 đ) trước khi dịch video.');
                if (typeof window.openAuthModal === 'function') window.openAuthModal('login');
                return;
            }
            if (currentPermsState.tier !== 'pro' && currentPermsState.remaining_this_month <= 0) {
                e.preventDefault();
                showAlert(`Hạng ${(currentPermsState.tier || 'free').toUpperCase()} đã dùng hết ${currentPermsState.monthly_limit} video trong tháng. Hãy nâng cấp Plus hoặc Pro!`);
                if (typeof window.openCheckoutModal === 'function') window.openCheckoutModal('plus');
                return;
            }

            const file = videoInput.files && videoInput.files[0];
            const urlVal = videoUrlInput.value.trim();

            if (file) {
                const err = validateFile(file);
                if (err) {
                    e.preventDefault();
                    showAlert(err);
                    pickFileBtn.focus();
                    return;
                }
            } else if (urlVal !== '') {
                if (!currentPermsState.allow_url_import) {
                    e.preventDefault();
                    showAlert('Tải & dịch video theo link YouTube / TikTok chỉ dành cho hạng Plus (79.000 đ/tháng) hoặc Pro (199.000 đ/tháng).');
                    if (typeof window.openCheckoutModal === 'function') window.openCheckoutModal('plus');
                    return;
                }
                const urlErr = validateUrlInput(urlVal);
                if (urlErr) {
                    e.preventDefault();
                    showAlert(urlErr);
                    videoUrlInput.focus();
                    return;
                }
            } else {
                e.preventDefault();
                showAlert('Vui lòng chọn tệp video/âm thanh, ghi âm hoặc dán liên kết YouTube / TikTok trước khi dịch.');
                pickFileBtn.focus();
                return;
            }

            clearAlert();
            const loadingText = loadingBox.querySelector('.spinner-row span');
            if (loadingText && !file && urlVal !== '') {
                loadingText.textContent = 'Đang tải video từ liên kết, lọc tạp âm và dịch phụ đề tiếng Việt...';
            }
            loadingBox.classList.add('visible');
            submitBtn.disabled = true;
            submitBtnLabel.textContent = 'Đang xử lý AI...';
        });

        // Live Microphone Recording (Up to 60s -> Auto attach into #videoInput, learned from Speech-To-Text)
        (function initMicRecorder() {
            const recordMicBtn = document.getElementById('recordMicBtn');
            const recordMicLabel = document.getElementById('recordMicLabel');
            const micTimerText = document.getElementById('micTimerText');
            const micProgressTrack = document.getElementById('micProgressTrack');
            const micProgressFill = document.getElementById('micProgressFill');
            const micPreviewAudio = document.getElementById('micPreviewAudio');
            if (!recordMicBtn || !micTimerText) return;

            let mediaRecorder = null;
            let activeStream = null;
            let recordedChunks = [];
            let timerInterval = null;
            let recSeconds = 0;
            const MAX_RECORD_SEC = 60;

            function formatMmSs(sec) {
                const m = String(Math.floor(sec / 60)).padStart(2, '0');
                const s = String(sec % 60).padStart(2, '0');
                return `${m}:${s}`;
            }

            function stopRecordingUI() {
                clearInterval(timerInterval);
                recordMicBtn.classList.remove('is-recording');
                recordMicBtn.setAttribute('aria-pressed', 'false');
                if (recordMicLabel) recordMicLabel.textContent = 'Ghi âm lại (Micro 60s)';
                if (activeStream) {
                    activeStream.getTracks().forEach(t => t.stop());
                    activeStream = null;
                }
            }

            recordMicBtn.addEventListener('click', async () => {
                if (mediaRecorder && mediaRecorder.state === 'recording') {
                    mediaRecorder.stop();
                    stopRecordingUI();
                    return;
                }
                if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia || typeof MediaRecorder === 'undefined') {
                    showAlert('Trình duyệt hiện tại không hỗ trợ ghi âm micro trực tiếp.');
                    return;
                }

                clearAlert();
                try {
                    activeStream = await navigator.mediaDevices.getUserMedia({ audio: true });
                } catch (err) {
                    showAlert('Không thể truy cập micro. Hãy cấp quyền Micro cho trình duyệt rồi thử lại.');
                    return;
                }

                const preferredMime = ['audio/webm;codecs=opus', 'audio/webm', 'audio/mp4']
                    .find(m => typeof MediaRecorder.isTypeSupported === 'function' && MediaRecorder.isTypeSupported(m)) || '';
                mediaRecorder = preferredMime
                    ? new MediaRecorder(activeStream, { mimeType: preferredMime })
                    : new MediaRecorder(activeStream);
                recordedChunks = [];
                recSeconds = 0;

                mediaRecorder.ondataavailable = (ev) => {
                    if (ev.data && ev.data.size > 0) recordedChunks.push(ev.data);
                };
                mediaRecorder.onstop = () => {
                    const mimeType = mediaRecorder.mimeType || 'audio/webm';
                    const recExt = mimeType.includes('mp4') ? 'm4a' : 'webm';
                    const blob = new Blob(recordedChunks, { type: mimeType });
                    const file = new File([blob], `mic_recording_${Date.now()}.${recExt}`, { type: mimeType });

                    const dt = new DataTransfer();
                    dt.items.add(file);
                    videoInput.files = dt.files;
                    updateSelectedFile(file);

                    if (micPreviewAudio) {
                        micPreviewAudio.src = URL.createObjectURL(blob);
                        micPreviewAudio.classList.add('visible');
                    }
                    micTimerText.textContent = `Đã thu ${formatMmSs(Math.max(1, recSeconds))} • Sẵn sàng dịch`;
                    stopRecordingUI();
                };

                mediaRecorder.start(250);
                recordMicBtn.classList.add('is-recording');
                recordMicBtn.setAttribute('aria-pressed', 'true');
                if (recordMicLabel) recordMicLabel.textContent = 'Dừng ghi âm';
                if (micProgressTrack) micProgressTrack.classList.add('visible');
                if (micProgressFill) micProgressFill.style.width = '0%';
                micTimerText.textContent = 'Đang thu • 00:00 / 01:00';

                timerInterval = setInterval(() => {
                    recSeconds += 1;
                    micTimerText.textContent = `Đang thu • ${formatMmSs(recSeconds)} / 01:00`;
                    if (micProgressFill) {
                        micProgressFill.style.width = `${Math.min(100, (recSeconds / MAX_RECORD_SEC) * 100)}%`;
                    }
                    if (recSeconds >= MAX_RECORD_SEC && mediaRecorder && mediaRecorder.state === 'recording') {
                        mediaRecorder.stop();
                    }
                }, 1000);
            });
        })();

        // Trio Demo Video Play/Pause buttons
        document.querySelectorAll('.play-pill-btn[data-video-target]').forEach(btn => {
            btn.addEventListener('click', () => {
                const targetId = btn.getAttribute('data-video-target');
                const vid = document.getElementById(targetId);
                if (!vid) return;
                document.querySelectorAll('.demo-video-frame video').forEach(other => {
                    if (other !== vid && !other.paused) {
                        other.pause();
                    }
                });
                if (vid.paused) {
                    vid.play().catch(() => {});
                } else {
                    vid.pause();
                }
            });
        });

        ['demoVid1', 'demoVid2', 'demoVid3'].forEach(id => {
            const vid = document.getElementById(id);
            const btn = document.querySelector(`.play-pill-btn[data-video-target="${id}"]`);
            if (!vid || !btn) return;
            const syncLabel = () => {
                const labelSpan = btn.querySelector('span');
                if (labelSpan) labelSpan.textContent = vid.paused ? 'Phát' : 'Dừng';
            };
            vid.addEventListener('play', syncLabel);
            vid.addEventListener('pause', syncLabel);
            vid.addEventListener('ended', syncLabel);
        });

        // Bento Multilingual Code-Switching Interactive Preview
        const LANG_SAMPLES = {
            en: '<code>[en → vi]</code> "Welcome to Group 11 Studio" → <strong>"Chào mừng đến với Group 11 Studio"</strong>',
            fr: '<code>[fr → vi]</code> "Bonjour, merci et bienvenue dans notre projet" → <strong>"Xin chào, cảm ơn và chào mừng bạn đến với dự án của chúng tôi"</strong>',
            vi: '<code>[vi (giữ nguyên)]</code> "Xin chào các bạn trong dự án phụ đề" → <strong>Giữ nguyên 100% tiếng Việt gốc, không dịch lại</strong>',
            de: '<code>[de → vi]</code> "Willkommen bei unserem Untertitel-Studio" → <strong>"Chào mừng đến với studio phụ đề của chúng tôi"</strong>',
            ja: '<code>[ja → vi]</code> "グループ11の字幕スタジオへようこそ" → <strong>"Chào mừng đến với studio phụ đề của Nhóm 11"</strong>'
        };
        const bentoPreview = document.getElementById('bentoLangPreview');
        document.querySelectorAll('.bento-lang-btn[data-lang-sample]').forEach(btn => {
            btn.addEventListener('click', () => {
                const key = btn.getAttribute('data-lang-sample');
                document.querySelectorAll('.bento-lang-btn').forEach(b => b.classList.remove('active'));
                btn.classList.add('active');
                if (bentoPreview && LANG_SAMPLES[key]) {
                    bentoPreview.innerHTML = LANG_SAMPLES[key];
                }
            });
        });

        // Section 5: Interactive Switcher Player
        const SWITCHER_MODES = {
            hardsub64: {
                src: 'demo_asset.php?asset=demo_64s_hardsub',
                track: '',
                desc: 'Đang phát video thành phẩm 64 giây đã được FFmpeg gắn cứng phụ đề tiếng Việt chuẩn UTF-8 không vỡ dấu.'
            },
            vtt64: {
                src: 'demo_asset.php?asset=demo_64s_input',
                track: 'demo_asset.php?asset=demo_64s_vtt',
                desc: 'Đang phát video gốc 64 giây kết hợp thẻ <track> WebVTT tiếng Việt (bao gồm nhãn ♪ [Âm nhạc] ♪ và [Tiếng động vật]).'
            },
            short_hardsub: {
                src: 'demo_asset.php?asset=demo_short_hardsub',
                track: '',
                desc: 'Đang phát video mẫu tiếng Anh đã xuất Hardsub tiếng Việt bằng FFmpeg libass.'
            },
            short_vtt: {
                src: 'demo_asset.php?asset=demo_short_input',
                track: 'demo_asset.php?asset=demo_short_vtt',
                desc: 'Đang phát video mẫu tiếng Anh gốc kết hợp phụ đề WebVTT tiếng Việt trực tiếp trên trình duyệt.'
            }
        };
        const switcherPlayer = document.getElementById('switcherPlayer');
        const switcherSource = document.getElementById('switcherSource');
        const switcherTrack = document.getElementById('switcherTrack');
        const switcherDesc = document.getElementById('switcherDesc');

        document.querySelectorAll('.switcher-tab[data-mode]').forEach(tab => {
            tab.addEventListener('click', () => {
                const mode = tab.getAttribute('data-mode');
                const cfg = SWITCHER_MODES[mode];
                if (!cfg) return;

                document.querySelectorAll('.switcher-tab').forEach(t => t.setAttribute('aria-pressed', 'false'));
                tab.setAttribute('aria-pressed', 'true');

                const wasPlaying = !switcherPlayer.paused;
                switcherSource.src = cfg.src;
                if (cfg.track) {
                    switcherTrack.src = cfg.track;
                    switcherTrack.default = true;
                } else {
                    switcherTrack.removeAttribute('src');
                }
                switcherDesc.textContent = cfg.desc;
                switcherPlayer.load();
                if (switcherPlayer.textTracks && switcherPlayer.textTracks[0]) {
                    switcherPlayer.textTracks[0].mode = cfg.track ? 'showing' : 'disabled';
                }
                if (wasPlaying) {
                    switcherPlayer.play().catch(() => {});
                }
            });
        });

        // ================= CUTE INTERACTIVE ANIMATIONS & SCROLL ENGINE =================
        (function initCuteMotionAndScroll() {
            const prefersReduced = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
            const scrollProgressFill = document.getElementById('scrollProgressFill');
            const scrollTopBtn = document.getElementById('scrollTopBtn');
            const navLinks = Array.from(document.querySelectorAll('.nav-links .nav-link[href^="#"]'));
            const sectionTargets = navLinks
                .map(link => {
                    const id = link.getAttribute('href').slice(1);
                    const el = document.getElementById(id);
                    return el ? { link, el } : null;
                })
                .filter(Boolean);

            const revealSelectors = [
                '.mist-band',
                '.dark-counter-card',
                '.demo-video-card',
                '.bento-card',
                '.switcher-video-wrap',
                '.switcher-controls',
                '.sub-feature-box',
                '.step-card',
                '.stat-col-card',
                '.seo-pill',
                '.faq-card',
                '.bottom-cta-band'
            ];
            const revealEls = Array.from(document.querySelectorAll(revealSelectors.join(', ')));

            function sweepVisibleReveals() {
                const cutoff = window.innerHeight * 0.96;
                for (const el of revealEls) {
                    if (el.classList.contains('is-revealed')) continue;
                    const rect = el.getBoundingClientRect();
                    if (rect.top <= cutoff) {
                        el.classList.add('is-revealed');
                    }
                }
            }

            if (!prefersReduced && revealEls.length > 0) {
                revealEls.forEach((el, idx) => {
                    const delay = (idx % 4) * 55;
                    el.style.setProperty('--reveal-delay', `${delay}ms`);
                    el.classList.add('reveal-ready');
                });
                if ('IntersectionObserver' in window) {
                    const observer = new IntersectionObserver((entries) => {
                        entries.forEach(entry => {
                            if (entry.isIntersecting) {
                                entry.target.classList.add('is-revealed');
                                observer.unobserve(entry.target);
                            }
                        });
                    }, { threshold: 0.05, rootMargin: '0px 0px -24px 0px' });
                    revealEls.forEach(el => observer.observe(el));
                }
                sweepVisibleReveals();
            }

            // Cursor Radial Liquid Spotlight on Glass Cards
            const spotlightTargets = document.querySelectorAll(
                '.translator-card, .bento-card, .step-card, .stat-col-card, .demo-video-card, .faq-card, .dark-counter-card, .sub-feature-box'
            );
            spotlightTargets.forEach(card => {
                card.classList.add('glass-spotlight');
                if (!prefersReduced) {
                    card.addEventListener('pointermove', (e) => {
                        const rect = card.getBoundingClientRect();
                        card.style.setProperty('--mx', `${e.clientX - rect.left}px`);
                        card.style.setProperty('--my', `${e.clientY - rect.top}px`);
                    }, { passive: true });
                }
            });

            // Unified Scroll Progress + Scrollspy + Scroll-to-Top Bubble
            let scrollTicking = false;
            function updateOnScroll() {
                scrollTicking = false;
                const scrollY = window.scrollY || window.pageYOffset || 0;
                const docHeight = document.documentElement.scrollHeight - window.innerHeight;
                const progress = docHeight > 0 ? Math.min(1, Math.max(0, scrollY / docHeight)) : 0;

                if (scrollProgressFill) {
                    scrollProgressFill.style.transform = `scaleX(${progress.toFixed(4)})`;
                }
                if (scrollTopBtn) {
                    scrollTopBtn.classList.toggle('visible', scrollY > 360);
                }

                let currentId = '';
                const probeY = scrollY + 180;
                for (const item of sectionTargets) {
                    if (item.el.offsetTop <= probeY) {
                        currentId = item.el.id;
                    }
                }
                navLinks.forEach(link => {
                    const active = link.getAttribute('href') === `#${currentId}`;
                    link.classList.toggle('is-active', active);
                });

                sweepVisibleReveals();
            }

            window.addEventListener('scroll', () => {
                if (!scrollTicking) {
                    scrollTicking = true;
                    requestAnimationFrame(updateOnScroll);
                }
            }, { passive: true });
            updateOnScroll();

            if (scrollTopBtn) {
                scrollTopBtn.addEventListener('click', () => {
                    window.scrollTo({ top: 0, behavior: prefersReduced ? 'auto' : 'smooth' });
                });
            }

            // Cute Liquid Sparkle Pop on Button Click
            const SPARKLE_COLORS = ['#38E4FF', '#6EE7B7', '#F472B6', '#FDE68A', '#FFFFFF'];
            function spawnTapSparkles(x, y) {
                if (prefersReduced) return;
                const count = 6;
                for (let i = 0; i < count; i++) {
                    const dot = document.createElement('span');
                    dot.className = 'tap-sparkle';
                    const angle = (Math.PI * 2 * i) / count + (Math.random() * 0.4 - 0.2);
                    const dist = 20 + Math.random() * 22;
                    dot.style.left = `${x}px`;
                    dot.style.top = `${y}px`;
                    dot.style.setProperty('--tx', `${Math.cos(angle) * dist}px`);
                    dot.style.setProperty('--ty', `${Math.sin(angle) * dist}px`);
                    dot.style.setProperty('--rot', `${Math.round(Math.random() * 140 - 70)}deg`);
                    dot.style.setProperty('--sz', `${(5 + Math.random() * 3).toFixed(1)}px`);
                    dot.style.setProperty('--sp-color', SPARKLE_COLORS[i % SPARKLE_COLORS.length]);
                    document.body.appendChild(dot);
                    setTimeout(() => dot.remove(), 580);
                }
            }

            document.addEventListener('click', (e) => {
                const trigger = e.target.closest(
                    '.btn, .drop-pick-btn, .mic-record-btn, .url-search-btn, .url-clear-btn, .bg-toggle-btn, .target-combobox, .play-pill-btn, .bento-lang-btn, .switcher-tab, .seo-pill, .mobile-menu-btn, .nav-link, .scroll-top-bubble, .billing-cycle-btn, .quota-action-link'
                );
                if (!trigger || trigger.disabled) return;
                let x = e.clientX;
                let y = e.clientY;
                if (!x && !y) {
                    const r = trigger.getBoundingClientRect();
                    x = r.left + r.width / 2;
                    y = r.top + r.height / 2;
                }
                spawnTapSparkles(x, y);
            });
        })();

        // ================= AUTH, TIERS (FREE/PLUS/PRO) & VNĐ BILLING CONTROLLER =================
        (function initAuthAndBilling() {
            const authModal = document.getElementById('authModal');
            const checkoutModal = document.getElementById('checkoutModal');
            const closeAuthModalBtn = document.getElementById('closeAuthModalBtn');
            const closeCheckoutModalBtn = document.getElementById('closeCheckoutModalBtn');
            const tabLoginBtn = document.getElementById('tabLoginBtn');
            const tabRegisterBtn = document.getElementById('tabRegisterBtn');
            const loginForm = document.getElementById('loginForm');
            const registerForm = document.getElementById('registerForm');
            const authAlert = document.getElementById('authAlert');
            const checkoutAlert = document.getElementById('checkoutAlert');
            const checkoutForm = document.getElementById('checkoutForm');
            const checkoutTierInput = document.getElementById('checkoutTierInput');
            const checkoutMonthlyBtn = document.getElementById('checkoutMonthlyBtn');
            const checkoutYearlyBtn = document.getElementById('checkoutYearlyBtn');
            const checkoutTierLabel = document.getElementById('checkoutTierLabel');
            const checkoutCycleLabel = document.getElementById('checkoutCycleLabel');
            const checkoutTotalVnd = document.getElementById('checkoutTotalVnd');
            const confirmCheckoutBtn = document.getElementById('confirmCheckoutBtn');
            const navAuthArea = document.getElementById('navAuthArea');
            const quotaBannerText = document.getElementById('quotaBannerText');
            const quotaBannerActionBtn = document.getElementById('quotaBannerActionBtn');
            const uploadHint = document.getElementById('uploadHint');
            const urlAccessHint = document.getElementById('urlAccessHint');
            const pipelineLegend = document.getElementById('pipelineLegend');
            const aiCheckboxes = ['optDenoise', 'optEvents', 'optFast'].map(id => document.getElementById(id)).filter(Boolean);

            let selectedBillingCycle = 'monthly';
            let checkoutCycle = 'monthly';
            let pendingPlanAfterAuth = null;

            function formatVnd(amount) {
                return Number(amount || 0).toLocaleString('vi-VN') + ' đ';
            }

            function escapeHtml(str) {
                return String(str || '').replace(/[&<>"']/g, (ch) => ({
                    '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
                }[ch]));
            }

            function setAuthTab(mode) {
                const isReg = mode === 'register';
                tabLoginBtn.setAttribute('aria-selected', String(!isReg));
                tabRegisterBtn.setAttribute('aria-selected', String(isReg));
                loginForm.style.display = isReg ? 'none' : 'block';
                registerForm.style.display = isReg ? 'block' : 'none';
                authAlert.className = 'auth-alert';
                authAlert.textContent = '';
            }

            function showBoxAlert(el, msg, isSuccess = false) {
                el.textContent = msg;
                el.className = 'auth-alert ' + (isSuccess ? 'is-success' : 'is-error');
            }

            function openAuthModal(mode = 'login') {
                setAuthTab(mode);
                authModal.classList.add('open');
                setTimeout(() => {
                    const targetInput = mode === 'register'
                        ? document.getElementById('regName')
                        : document.getElementById('loginEmail');
                    if (targetInput) targetInput.focus();
                }, 40);
            }
            window.openAuthModal = openAuthModal;

            function closeAuthModal() {
                authModal.classList.remove('open');
            }

            function syncCheckoutSummary() {
                const tier = checkoutTierInput.value === 'pro' ? 'pro' : 'plus';
                const plan = PLAN_CATALOG[tier] || PLAN_CATALOG.plus;
                const amount = checkoutCycle === 'yearly' ? plan.yearly_vnd : plan.monthly_vnd;
                checkoutMonthlyBtn.setAttribute('aria-selected', String(checkoutCycle === 'monthly'));
                checkoutYearlyBtn.setAttribute('aria-selected', String(checkoutCycle === 'yearly'));
                checkoutTierLabel.textContent = plan.name.toUpperCase();
                checkoutCycleLabel.textContent = checkoutCycle === 'yearly' ? 'Theo năm (365 ngày)' : 'Theo tháng (30 ngày)';
                checkoutTotalVnd.textContent = formatVnd(amount);
            }

            function openCheckoutModal(tier = 'plus') {
                if (!currentUserState) {
                    pendingPlanAfterAuth = tier;
                    openAuthModal('login');
                    showBoxAlert(authAlert, 'Vui lòng đăng nhập hoặc đăng ký tài khoản Free trước khi nâng cấp gói ' + tier.toUpperCase() + '.');
                    return;
                }
                checkoutTierInput.value = tier === 'pro' ? 'pro' : 'plus';
                checkoutCycle = selectedBillingCycle;
                checkoutAlert.className = 'auth-alert';
                checkoutAlert.textContent = '';
                syncCheckoutSummary();
                checkoutModal.classList.add('open');
            }
            window.openCheckoutModal = openCheckoutModal;

            function closeCheckoutModal() {
                checkoutModal.classList.remove('open');
            }

            function updatePricingDisplay() {
                document.querySelectorAll('.billing-cycle-btn[data-cycle]').forEach(btn => {
                    btn.setAttribute('aria-pressed', String(btn.getAttribute('data-cycle') === selectedBillingCycle));
                });

                ['plus', 'pro'].forEach(tier => {
                    const plan = PLAN_CATALOG[tier];
                    const isYearly = selectedBillingCycle === 'yearly';
                    const price = isYearly ? plan.yearly_vnd : plan.monthly_vnd;
                    const priceEl = document.querySelector(`[data-price-plan="${tier}"]`);
                    const periodEl = document.querySelector(`[data-period-plan="${tier}"]`);
                    const subnoteEl = document.querySelector(`[data-subnote-plan="${tier}"]`);
                    const btnEl = document.querySelector(`[data-select-plan="${tier}"]`);
                    if (priceEl) priceEl.textContent = formatVnd(price);
                    if (periodEl) periodEl.textContent = isYearly ? '/ năm' : '/ tháng';
                    if (subnoteEl) {
                        subnoteEl.textContent = isYearly
                            ? `Tương đương ${formatVnd(Math.round(price / 12))} / tháng (tiết kiệm ~17%)`
                            : `Hoặc ${formatVnd(plan.yearly_vnd)} / năm (tặng ~2 tháng)`;
                    }
                    if (btnEl) {
                        if (currentPermsState.authenticated && currentPermsState.tier === tier) {
                            btnEl.textContent = `Gia hạn / Đổi chu kỳ ${plan.name}`;
                        } else {
                            btnEl.textContent = `Mua gói ${plan.name} (${formatVnd(price)})`;
                        }
                    }
                });

                const freeBtn = document.getElementById('planBtnFree');
                if (freeBtn) {
                    if (!currentPermsState.authenticated) {
                        freeBtn.textContent = 'Tạo tài khoản Free (0 đ)';
                    } else if (currentPermsState.tier === 'free') {
                        freeBtn.textContent = 'Đang sử dụng hạng Free';
                    } else {
                        freeBtn.textContent = 'Hạng cơ bản (0 đ)';
                    }
                }
            }

            function bindNavAuthClicks() {
                const loginBtn = document.getElementById('openLoginBtn');
                const regBtn = document.getElementById('openRegisterBtn');
                const outBtn = document.getElementById('logoutBtn');
                if (loginBtn) loginBtn.addEventListener('click', () => openAuthModal('login'));
                if (regBtn) regBtn.addEventListener('click', () => openAuthModal('register'));
                if (outBtn) outBtn.addEventListener('click', handleLogout);
            }

            function applyUserStateToUI(user, perms, csrf) {
                currentUserState = user || null;
                currentPermsState = perms;
                if (csrf) currentCsrfToken = csrf;
                MAX_SIZE_BYTES = (perms.max_file_mb || 50) * 1024 * 1024;

                if (navAuthArea) {
                    if (currentUserState) {
                        const t = escapeHtml(perms.tier);
                        const initial = escapeHtml((currentUserState.name || 'U').trim().charAt(0).toUpperCase());
                        navAuthArea.innerHTML = `
                            <div class="account-pill" id="navAccountPill">
                                <span class="account-avatar" aria-hidden="true">${initial}</span>
                                <span class="account-name">${escapeHtml(currentUserState.name)}</span>
                                <span class="tier-badge tier-badge-${t}">${escapeHtml(t.toUpperCase())}</span>
                            </div>
                            ${perms.tier !== 'pro' ? '<a href="#pricing" class="btn btn-cyan btn-nav-compact">Nâng cấp</a>' : ''}
                            <button type="button" class="btn btn-logout-mini" id="logoutBtn">Đăng xuất</button>
                        `;
                    } else {
                        navAuthArea.innerHTML = `
                            <button type="button" class="btn btn-gray btn-nav-compact" id="openLoginBtn">Đăng nhập</button>
                            <button type="button" class="btn btn-cyan btn-nav-compact" id="openRegisterBtn">Đăng ký</button>
                        `;
                    }
                    bindNavAuthClicks();
                }

                if (quotaBannerText && quotaBannerActionBtn) {
                    if (currentUserState) {
                        const t = escapeHtml(perms.tier);
                        const qText = perms.tier === 'pro'
                            ? `Đã dùng ${perms.used_this_month} video (Không giới hạn)`
                            : `Còn ${perms.remaining_this_month}/${perms.monthly_limit} video tháng này`;
                        quotaBannerText.innerHTML = `
                            <span class="tier-badge tier-badge-${t}">${escapeHtml(t.toUpperCase())}</span>
                            <span>${escapeHtml(qText)} • Tối đa ${perms.max_file_mb} MB</span>
                        `;
                        quotaBannerActionBtn.textContent = perms.tier === 'pro' ? 'Gói Pro đã kích hoạt' : 'Nâng cấp Plus / Pro';
                    } else {
                        quotaBannerText.innerHTML = `
                            <span class="tier-badge tier-badge-guest">KHÁCH</span>
                            <span>Đăng nhập hoặc đăng ký tài khoản Free (0 đ) để dịch video của bạn</span>
                        `;
                        quotaBannerActionBtn.textContent = 'Đăng nhập / Đăng ký';
                    }
                }

                if (uploadHint) {
                    uploadHint.textContent = `Kéo thả hoặc chọn MP4, MKV, AVI, MOV, WebM (Tối đa ${perms.max_file_mb} MB theo hạng)`;
                }

                if (urlAccessHint) {
                    urlAccessHint.innerHTML = perms.allow_url_import
                        ? 'YouTube • TikTok <span class="tier-badge tier-badge-plus" style="font-size:10px;padding:1px 7px;">Đã mở khóa</span>'
                        : 'YouTube • TikTok <span class="lock-pill">Plus / Pro</span>';
                }

                if (pipelineLegend) {
                    pipelineLegend.innerHTML = perms.allow_advanced_ai
                        ? 'Tùy chọn AI Pipeline (Đã mở khóa đầy đủ)'
                        : 'Tùy chọn AI Pipeline <span class="lock-pill" style="margin-left:6px;">Mở khóa ở Plus / Pro</span>';
                }

                aiCheckboxes.forEach(cb => {
                    const row = cb.closest('.opt-row');
                    cb.checked = Boolean(perms.allow_advanced_ai);
                    if (row) row.classList.toggle('is-locked-opt', !perms.allow_advanced_ai);
                });

                updatePricingDisplay();
            }

            async function handleLogout() {
                try {
                    const resp = await fetch('auth_action.php', {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json' },
                        body: JSON.stringify({ action: 'logout', csrf_token: currentCsrfToken })
                    });
                    const data = await resp.json();
                    if (resp.ok && data.status === 'success') {
                        applyUserStateToUI(data.user, data.permissions, data.csrf_token);
                        clearAlert();
                    }
                } catch {}
            }

            bindNavAuthClicks();
            const mobileLoginBtn = document.getElementById('mobileLoginBtn');
            if (mobileLoginBtn) mobileLoginBtn.addEventListener('click', () => openAuthModal('login'));

            if (quotaBannerActionBtn) {
                quotaBannerActionBtn.addEventListener('click', () => {
                    if (!currentUserState) {
                        openAuthModal('login');
                    } else if (currentPermsState.tier !== 'pro') {
                        const pricingEl = document.getElementById('pricing');
                        if (pricingEl) pricingEl.scrollIntoView({ behavior: 'smooth' });
                    }
                });
            }

            aiCheckboxes.forEach(cb => {
                cb.addEventListener('click', (e) => {
                    if (!currentPermsState.allow_advanced_ai) {
                        e.preventDefault();
                        cb.checked = false;
                        showAlert('Lọc tạp âm FFT, nhận diện ♪ [Âm nhạc] ♪ / [Động vật] và tăng tốc CPU chỉ mở khóa cho hạng Plus hoặc Pro.');
                        openCheckoutModal('plus');
                    }
                });
            });

            tabLoginBtn.addEventListener('click', () => setAuthTab('login'));
            tabRegisterBtn.addEventListener('click', () => setAuthTab('register'));
            closeAuthModalBtn.addEventListener('click', closeAuthModal);
            authModal.addEventListener('click', (e) => { if (e.target === authModal) closeAuthModal(); });

            closeCheckoutModalBtn.addEventListener('click', closeCheckoutModal);
            checkoutModal.addEventListener('click', (e) => { if (e.target === checkoutModal) closeCheckoutModal(); });

            document.addEventListener('keydown', (e) => {
                if (e.key === 'Escape') {
                    closeAuthModal();
                    closeCheckoutModal();
                }
            });

            loginForm.addEventListener('submit', async (e) => {
                e.preventDefault();
                const email = document.getElementById('loginEmail').value.trim();
                const password = document.getElementById('loginPassword').value;
                const btn = document.getElementById('loginSubmitBtn');
                btn.disabled = true;
                try {
                    const resp = await fetch('auth_action.php', {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json' },
                        body: JSON.stringify({ action: 'login', email, password, csrf_token: currentCsrfToken })
                    });
                    const data = await resp.json();
                    if (!resp.ok || data.status !== 'success') {
                        showBoxAlert(authAlert, data.message || 'Đăng nhập thất bại.');
                        return;
                    }
                    applyUserStateToUI(data.user, data.permissions, data.csrf_token);
                    clearAlert();
                    closeAuthModal();
                    if (pendingPlanAfterAuth) {
                        const targetTier = pendingPlanAfterAuth;
                        pendingPlanAfterAuth = null;
                        openCheckoutModal(targetTier);
                    }
                } catch {
                    showBoxAlert(authAlert, 'Không thể kết nối máy chủ xác thực.');
                } finally {
                    btn.disabled = false;
                }
            });

            registerForm.addEventListener('submit', async (e) => {
                e.preventDefault();
                const name = document.getElementById('regName').value.trim();
                const email = document.getElementById('regEmail').value.trim();
                const password = document.getElementById('regPassword').value;
                const btn = document.getElementById('registerSubmitBtn');
                btn.disabled = true;
                try {
                    const resp = await fetch('auth_action.php', {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json' },
                        body: JSON.stringify({ action: 'register', name, email, password, csrf_token: currentCsrfToken })
                    });
                    const data = await resp.json();
                    if (!resp.ok || data.status !== 'success') {
                        showBoxAlert(authAlert, data.message || 'Đăng ký thất bại.');
                        return;
                    }
                    applyUserStateToUI(data.user, data.permissions, data.csrf_token);
                    clearAlert();
                    closeAuthModal();
                    if (pendingPlanAfterAuth) {
                        const targetTier = pendingPlanAfterAuth;
                        pendingPlanAfterAuth = null;
                        openCheckoutModal(targetTier);
                    }
                } catch {
                    showBoxAlert(authAlert, 'Không thể kết nối máy chủ đăng ký.');
                } finally {
                    btn.disabled = false;
                }
            });

            document.querySelectorAll('.billing-cycle-btn[data-cycle]').forEach(btn => {
                btn.addEventListener('click', () => {
                    selectedBillingCycle = btn.getAttribute('data-cycle') === 'yearly' ? 'yearly' : 'monthly';
                    updatePricingDisplay();
                });
            });

            document.querySelectorAll('[data-select-plan]').forEach(btn => {
                btn.addEventListener('click', () => {
                    const tier = btn.getAttribute('data-select-plan');
                    if (tier === 'free') {
                        if (!currentUserState) {
                            openAuthModal('register');
                        } else {
                            document.getElementById('translator-widget').scrollIntoView({ behavior: 'smooth', block: 'center' });
                        }
                        return;
                    }
                    openCheckoutModal(tier);
                });
            });

            checkoutMonthlyBtn.addEventListener('click', () => { checkoutCycle = 'monthly'; syncCheckoutSummary(); });
            checkoutYearlyBtn.addEventListener('click', () => { checkoutCycle = 'yearly'; syncCheckoutSummary(); });

            checkoutForm.addEventListener('submit', async (e) => {
                e.preventDefault();
                const tier = checkoutTierInput.value;
                const methodInput = checkoutForm.querySelector('input[name="payment_method"]:checked');
                const paymentMethod = methodInput ? methodInput.value : 'vietqr';
                confirmCheckoutBtn.disabled = true;
                confirmCheckoutBtn.textContent = 'Đang xác thực thanh toán VNĐ...';
                try {
                    const resp = await fetch('billing_action.php', {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json' },
                        body: JSON.stringify({
                            tier,
                            cycle: checkoutCycle,
                            payment_method: paymentMethod,
                            csrf_token: currentCsrfToken
                        })
                    });
                    const data = await resp.json();
                    if (!resp.ok || data.status !== 'success') {
                        showBoxAlert(checkoutAlert, data.message || 'Thanh toán thất bại.');
                        return;
                    }
                    applyUserStateToUI(data.user, data.permissions, data.csrf_token);
                    showBoxAlert(checkoutAlert, data.message, true);
                    setTimeout(() => closeCheckoutModal(), 1100);
                } catch {
                    showBoxAlert(checkoutAlert, 'Không thể kết nối cổng thanh toán VNĐ.');
                } finally {
                    confirmCheckoutBtn.disabled = false;
                    confirmCheckoutBtn.textContent = 'Xác nhận thanh toán & Kích hoạt ngay';
                }
            });

            updatePricingDisplay();
            const urlParams = new URLSearchParams(window.location.search);
            const authQuery = urlParams.get('auth');
            if ((authQuery === 'login' || authQuery === 'register') && !currentUserState) {
                openAuthModal(authQuery);
            }

            async function syncAuthStateFromServer() {
                try {
                    const resp = await fetch(`auth_action.php?_=${Date.now()}`, {
                        method: 'GET',
                        credentials: 'same-origin',
                        cache: 'no-store'
                    });
                    if (!resp.ok) return;
                    const data = await resp.json();
                    if (data && data.status === 'success' && data.permissions) {
                        applyUserStateToUI(data.user || null, data.permissions, data.csrf_token);
                    }
                } catch {}
            }

            // Giu nguyen trang thai tai khoan khi bam Back / Forward (BFCache) hoac mo lai app
            window.addEventListener('pageshow', (e) => {
                if (e.persisted) {
                    syncAuthStateFromServer();
                }
            });
            document.addEventListener('visibilitychange', () => {
                if (document.visibilityState === 'visible') {
                    syncAuthStateFromServer();
                }
            });
        })();
    </script>
</body>
</html>
