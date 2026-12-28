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
    <title>SubtitleAI — Phụ Đề Tiếng Việt Tự Động | Flowstate UI</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Onest:wght@400;500&display=swap" rel="stylesheet">
    <script type="importmap">{ "imports": { "lenis": "https://unpkg.com/lenis@1.3.19/dist/lenis.mjs" } }</script>
    <style>
        :root {
            --hero-base:          #0a0a0a;
            --heading:            #eef0f6;
            --body-muted:         #b9becf;
            --on-media:           #ffffff;
            --action-inverse:     #ffffff;
            --action-inverse-fg:  #2f2f33;
            --glass-fill:         rgba(255, 255, 255, 0.08);
            --glass-fill-hover:   rgba(255, 255, 255, 0.13);
            --glass-border:       rgba(255, 255, 255, 0.16);
            --glass-border-hi:    rgba(255, 255, 255, 0.28);
            --scrim:              rgba(10, 10, 10, 0.22);
            --scrim-strong:       rgba(10, 10, 10, 0.42);
            --scrim-soft:         rgba(10, 10, 10, 0.04);
            --danger-bg:          rgba(185, 28, 28, 0.34);
            --danger-border:      rgba(252, 165, 165, 0.4);
            --danger-text:        #fee2e2;
            --success-bg:         rgba(6, 95, 70, 0.42);
            --success-border:     rgba(110, 231, 183, 0.4);
            --success-text:       #ecfdf5;
            --duration-fast:      150ms;
            --ease-entrance:      cubic-bezier(0.2, 0, 0, 1);
            --ease-out-cubic:     cubic-bezier(0.215, 0.61, 0.355, 1);
        }

        * { margin: 0; padding: 0; box-sizing: border-box; }
        a { color: inherit; text-decoration: none; }
        button, input { font-family: inherit; }
        button { background: none; border: 0; color: inherit; cursor: pointer; }

        html {
            font-size: 16px;
            background: var(--hero-base);
            scroll-behavior: smooth;
        }
        @media (max-width: 1920px) { html { font-size: clamp(14px, 0.833333vw, 16px); } }
        @media (max-width: 1440px) { html { font-size: clamp(14px, 1.111111vw, 16px); } }
        @media (max-width: 1024px) { html { font-size: clamp(14px, 1.5625vw, 16px); } }
        @media (max-width: 640px)  { html { font-size: clamp(14px, 4vw, 16px); } }

        body {
            font-family: "Onest", system-ui, -apple-system, "Segoe UI", sans-serif;
            background: var(--hero-base);
            color: var(--heading);
            overflow-x: hidden;
            min-height: 100lvh;
            -webkit-font-smoothing: antialiased;
        }

        /* Background WebGL Fluid Canvas & Radial Scrim (Fixed full viewport) */
        .fluid-canvas {
            position: fixed;
            inset: 0;
            width: 100%;
            height: 100%;
            z-index: 0;
            pointer-events: none;
            display: block;
        }
        .fluid-scrim {
            position: fixed;
            inset: 0;
            z-index: 1;
            pointer-events: none;
            background: radial-gradient(
                115% 95% at 50% 46%,
                var(--scrim-strong) 0%,
                var(--scrim-strong) 24%,
                var(--scrim) 52%,
                var(--scrim-soft) 100%
            );
        }

        /* Shared White Pill Button (Flowstate CTA) */
        .pill-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 0.45rem;
            height: 2.5rem;
            border-radius: 9999px;
            background: var(--action-inverse);
            padding: 0 1.125rem;
            font-size: 0.85rem;
            font-weight: 500;
            color: var(--action-inverse-fg);
            box-shadow: 0 1px 2px rgba(0, 0, 0, 0.05);
            white-space: nowrap;
            transition: background var(--duration-fast) var(--ease-entrance), transform var(--duration-fast) var(--ease-entrance), opacity var(--duration-fast) var(--ease-entrance);
        }
        .pill-btn:hover:not(:disabled) { background: rgba(255, 255, 255, 0.85); }
        .pill-btn:active:not(:disabled) { transform: scale(0.97); }
        .pill-btn:disabled { opacity: 0.6; cursor: not-allowed; }
        .pill-btn:focus-visible { outline: none; box-shadow: 0 0 0 2px rgba(255, 255, 255, 0.7); }
        .pill-btn svg { width: 1rem; height: 1rem; flex-shrink: 0; }

        .glass-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 0.45rem;
            height: 2.5rem;
            border-radius: 9999px;
            border: 1px solid var(--glass-border);
            background: var(--glass-fill);
            backdrop-filter: blur(12px);
            -webkit-backdrop-filter: blur(12px);
            padding: 0 1rem;
            font-size: 0.85rem;
            font-weight: 500;
            color: var(--heading);
            white-space: nowrap;
            transition: background var(--duration-fast) var(--ease-entrance), border-color var(--duration-fast) var(--ease-entrance);
        }
        .glass-btn:hover:not(:disabled) { background: var(--glass-fill-hover); border-color: var(--glass-border-hi); }
        .glass-btn:focus-visible { outline: none; box-shadow: 0 0 0 2px rgba(255, 255, 255, 0.55); }
        .glass-btn svg { width: 0.95rem; height: 0.95rem; flex-shrink: 0; }

        /* Hero Section (100lvh) */
        .hero-shell {
            position: relative;
            z-index: 2;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            min-height: 100lvh;
            width: 100%;
            overflow: hidden;
            text-align: center;
            padding: 5.5rem 1.25rem 4.75rem;
        }

        /* Top Nav */
        .top-nav {
            position: fixed;
            inset-inline: 0;
            top: 0;
            z-index: 20;
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 1.25rem;
            gap: 0.75rem;
        }
        .brand-link {
            display: inline-flex;
            align-items: center;
            gap: 0.6rem;
            font-weight: 500;
            font-size: 1.15rem;
            color: var(--on-media);
            letter-spacing: -0.01em;
            white-space: nowrap;
        }
        .brand-glyph {
            width: 1.35rem;
            height: 1.35rem;
            color: var(--on-media);
            flex-shrink: 0;
        }
        .nav-center-pill {
            display: none;
            position: absolute;
            left: 50%;
            transform: translateX(-50%);
            height: 3rem;
            align-items: center;
            gap: 2.25rem;
            border-radius: 9999px;
            border: 1px solid var(--glass-border);
            background: var(--glass-fill);
            padding: 0 1.75rem;
            backdrop-filter: blur(12px);
            -webkit-backdrop-filter: blur(12px);
        }
        .nav-center-pill a {
            font-size: 0.95rem;
            color: var(--body-muted);
            white-space: nowrap;
            transition: color var(--duration-fast) var(--ease-entrance);
        }
        .nav-center-pill a:hover { color: var(--heading); }
        .nav-right {
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            flex-wrap: nowrap;
        }
        .account-pill {
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            height: 2.5rem;
            padding: 0 0.85rem 0 0.35rem;
            border-radius: 9999px;
            border: 1px solid var(--glass-border);
            background: var(--glass-fill);
            backdrop-filter: blur(12px);
            -webkit-backdrop-filter: blur(12px);
            font-size: 0.82rem;
            font-weight: 500;
            color: var(--heading);
            max-width: 14rem;
        }
        .account-name {
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }
        .account-avatar {
            width: 1.85rem;
            height: 1.85rem;
            border-radius: 9999px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            background: var(--action-inverse);
            color: var(--action-inverse-fg);
            font-weight: 500;
            font-size: 0.78rem;
            flex-shrink: 0;
        }
        .role-tag {
            font-size: 0.68rem;
            padding: 0.1rem 0.45rem;
            border-radius: 9999px;
            background: rgba(255, 255, 255, 0.14);
            color: var(--body-muted);
            flex-shrink: 0;
        }

        /* Center Column */
        .hero-center {
            position: relative;
            z-index: 10;
            display: flex;
            flex-direction: column;
            align-items: center;
            width: 100%;
            max-width: 24rem;
        }
        .hero-badge {
            display: inline-flex;
            align-items: center;
            gap: 0.45rem;
            border-radius: 9999px;
            border: 1px solid var(--glass-border);
            background: var(--glass-fill);
            padding: 0.4rem 0.875rem;
            font-size: 0.75rem;
            font-weight: 500;
            color: var(--body-muted);
            backdrop-filter: blur(12px);
            -webkit-backdrop-filter: blur(12px);
        }
        .hero-badge-dot {
            width: 0.42rem;
            height: 0.42rem;
            border-radius: 9999px;
            background: #d4a574;
            box-shadow: 0 0 10px #e07850;
        }
        .hero-heading {
            margin-top: 1.25rem;
            max-width: 22rem;
            font-size: 2.15rem;
            font-weight: 500;
            line-height: 1.1;
            letter-spacing: -0.02em;
            color: var(--heading);
            text-align: center;
        }
        .hero-subline {
            margin-top: 1rem;
            max-width: 22rem;
            font-size: 0.98rem;
            font-weight: 400;
            line-height: 1.5;
            color: var(--body-muted);
            text-align: center;
        }

        /* Word-by-word reveal spans */
        .reveal-word {
            display: inline-block;
            opacity: 0;
            transform: translateY(var(--word-y, 26px));
            transition-property: opacity, transform;
            transition-timing-function: var(--ease-out-cubic);
            will-change: opacity, transform;
        }
        .reveal-word.is-in {
            opacity: 1;
            transform: translateY(0);
        }

        /* Block stagger reveals */
        .reveal-block {
            opacity: 0;
            transform: translateY(var(--block-y, 1.25rem));
            transition: opacity 700ms var(--ease-entrance), transform 700ms var(--ease-entrance);
            will-change: opacity, transform;
        }
        .reveal-block.is-in {
            opacity: 1;
            transform: translateY(0);
        }

        /* Flowstate Glass Upload Capsule Bar */
        .upload-wrap {
            margin-top: 1.75rem;
            width: 100%;
            display: flex;
            flex-direction: column;
            align-items: center;
        }
        .upload-form {
            width: 41rem;
            max-width: 100%;
            display: flex;
            flex-direction: column;
            align-items: center;
            gap: 0.85rem;
        }
        .dropzone-input { display: none; }

        .glass-bar {
            width: 100%;
            display: flex;
            align-items: center;
            gap: 0.6rem;
            min-height: 3.5rem;
            border-radius: 9999px;
            border: 1px solid var(--glass-border);
            background: var(--glass-fill);
            backdrop-filter: blur(12px);
            -webkit-backdrop-filter: blur(12px);
            box-shadow: 0 1px 2px rgba(0, 0, 0, 0.05);
            padding: 0.35rem 0.35rem 0.35rem 1.25rem;
            cursor: pointer;
            transition: border-color var(--duration-fast) var(--ease-entrance), background var(--duration-fast) var(--ease-entrance);
        }
        .glass-bar:hover, .glass-bar.dragover {
            background: var(--glass-fill-hover);
            border-color: var(--glass-border-hi);
        }
        .glass-bar.has-error {
            border-color: var(--danger-border);
        }
        .bar-file-trigger {
            flex: 1;
            min-width: 0;
            display: flex;
            align-items: center;
            gap: 0.65rem;
            text-align: left;
            color: var(--body-muted);
            font-size: 0.92rem;
            padding: 0.4rem 0;
        }
        .bar-file-trigger svg {
            width: 1.15rem;
            height: 1.15rem;
            color: var(--heading);
            flex-shrink: 0;
            opacity: 0.82;
        }
        .bar-file-label {
            min-width: 0;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }
        .bar-file-label.has-file {
            color: var(--heading);
            font-weight: 500;
        }
        .bar-submit-btn {
            flex-shrink: 0;
        }

        .bar-meta-row {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 0.65rem;
            flex-wrap: wrap;
            font-size: 0.78rem;
            color: var(--body-muted);
        }
        .options-toggle {
            display: inline-flex;
            align-items: center;
            gap: 0.35rem;
            padding: 0.3rem 0.75rem;
            border-radius: 9999px;
            border: 1px solid var(--glass-border);
            background: var(--glass-fill);
            backdrop-filter: blur(12px);
            -webkit-backdrop-filter: blur(12px);
            color: var(--body-muted);
            font-size: 0.76rem;
            font-weight: 500;
            transition: color var(--duration-fast) var(--ease-entrance), border-color var(--duration-fast) var(--ease-entrance), background var(--duration-fast) var(--ease-entrance);
        }
        .options-toggle:hover { color: var(--heading); border-color: var(--glass-border-hi); background: var(--glass-fill-hover); }
        .options-toggle svg { width: 0.85rem; height: 0.85rem; transition: transform 200ms var(--ease-entrance); }
        .options-toggle[aria-expanded="true"] svg { transform: rotate(180deg); }

        .file-chip {
            display: none;
            align-items: center;
            gap: 0.4rem;
            padding: 0.3rem 0.75rem;
            border-radius: 9999px;
            border: 1px solid var(--success-border);
            background: var(--success-bg);
            color: var(--success-text);
            font-size: 0.76rem;
            font-weight: 500;
            max-width: 100%;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }
        .file-chip.visible { display: inline-flex; }

        .form-alert {
            display: none;
            width: 41rem;
            max-width: 100%;
            margin-bottom: 0.75rem;
            padding: 0.65rem 1rem;
            border-radius: 1rem;
            border: 1px solid var(--danger-border);
            background: var(--danger-bg);
            backdrop-filter: blur(12px);
            color: var(--danger-text);
            font-size: 0.82rem;
            text-align: left;
        }
        .form-alert.visible { display: block; }

        /* Expandable Processing Options Drawer */
        .options-drawer {
            display: none;
            width: 100%;
            text-align: left;
            padding: 1rem 1.15rem;
            border-radius: 1.25rem;
            border: 1px solid var(--glass-border);
            background: rgba(8, 10, 22, 0.56);
            backdrop-filter: blur(16px);
            -webkit-backdrop-filter: blur(16px);
        }
        .options-drawer.open { display: block; }
        .options-drawer legend {
            font-size: 0.78rem;
            font-weight: 500;
            color: var(--body-muted);
            padding: 0 0.35rem;
            margin-bottom: 0.25rem;
        }
        .options-grid {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 0.65rem 1rem;
        }
        .processing-option {
            display: flex;
            align-items: flex-start;
            gap: 0.6rem;
            cursor: pointer;
            font-size: 0.8rem;
            color: var(--body-muted);
            padding: 0.25rem 0;
        }
        .processing-option input {
            width: 1rem;
            height: 1rem;
            margin-top: 0.15rem;
            accent-color: #ffffff;
            flex-shrink: 0;
        }
        .processing-option strong {
            display: block;
            font-weight: 500;
            color: var(--heading);
        }
        .processing-option small {
            display: block;
            margin-top: 0.1rem;
            font-size: 0.72rem;
            color: var(--body-muted);
            line-height: 1.35;
        }

        /* Progress Bar */
        #loading {
            display: none;
            width: 41rem;
            max-width: 100%;
            margin-top: 1rem;
            padding: 0.9rem 1.2rem;
            border-radius: 1.15rem;
            border: 1px solid var(--glass-border);
            background: rgba(8, 10, 22, 0.56);
            backdrop-filter: blur(14px);
            -webkit-backdrop-filter: blur(14px);
            text-align: left;
        }
        #loading.visible { display: block; }
        .progress-meta {
            display: flex;
            align-items: baseline;
            justify-content: space-between;
            gap: 0.75rem;
            margin-bottom: 0.25rem;
            font-size: 0.82rem;
            color: var(--body-muted);
        }
        .loader-text { color: var(--heading); font-weight: 500; }
        .progress-percent { color: var(--heading); font-weight: 500; font-variant-numeric: tabular-nums; }
        .progress-stage-wrap {
            position: relative;
            padding-top: 2.35rem;
        }
        .progress-cat-runner {
            --progress-pct: 0%;
            position: absolute;
            left: clamp(27px, var(--progress-pct), calc(100% - 27px));
            bottom: 0.36rem;
            transform: translateX(-50%);
            pointer-events: none;
            user-select: none;
            transition: left 320ms var(--ease-entrance);
            will-change: left;
            z-index: 2;
        }
        .progress-cat-gif {
            display: block;
            width: 54px;
            height: 36px;
            object-fit: contain;
            image-rendering: pixelated;
            image-rendering: crisp-edges;
            filter: drop-shadow(0 3px 8px rgba(103, 232, 249, 0.35));
        }
        .progress-track {
            height: 0.42rem;
            border-radius: 9999px;
            background: rgba(255, 255, 255, 0.12);
            overflow: hidden;
        }
        .progress-fill {
            width: 0;
            height: 100%;
            border-radius: inherit;
            background: linear-gradient(90deg, #67e8f9 0%, #818cf8 55%, #e879f9 100%);
            transition: width 320ms var(--ease-entrance);
        }

        /* Footer line inside Hero bottom */
        .hero-footer {
            position: absolute;
            inset-inline: 0;
            bottom: 0;
            z-index: 20;
            display: flex;
            justify-content: center;
            padding: 1.25rem;
            font-size: 0.75rem;
            color: var(--body-muted);
            text-align: center;
        }
        .hero-footer a {
            color: var(--heading);
            border-bottom: 1px solid rgba(255, 255, 255, 0.28);
            transition: border-color var(--duration-fast) var(--ease-entrance);
        }
        .hero-footer a:hover { border-color: var(--heading); }

        /* Secondary Minimal Feature Section below the 100lvh hero (smooth scrolled via Lenis) */
        .details-section {
            position: relative;
            z-index: 2;
            width: 100%;
            max-width: 68rem;
            margin: 0 auto;
            padding: 3rem 1.25rem 5rem;
        }
        .details-grid {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 1rem;
        }
        .feat-card {
            border-radius: 1.25rem;
            border: 1px solid var(--glass-border);
            background: var(--glass-fill);
            backdrop-filter: blur(12px);
            -webkit-backdrop-filter: blur(12px);
            padding: 1.4rem 1.45rem;
            text-align: left;
            transition: border-color var(--duration-fast) var(--ease-entrance), background var(--duration-fast) var(--ease-entrance);
        }
        .feat-card:hover {
            border-color: var(--glass-border-hi);
            background: var(--glass-fill-hover);
        }
        .feat-card h2 {
            font-size: 1.02rem;
            font-weight: 500;
            color: var(--heading);
            margin-bottom: 0.45rem;
            letter-spacing: -0.01em;
        }
        .feat-card p {
            font-size: 0.85rem;
            line-height: 1.55;
            color: var(--body-muted);
        }
        .feat-card strong {
            color: var(--heading);
            font-weight: 500;
        }

        /* Auth Modal (Flowstate Dark Glass) */
        .modal-backdrop {
            display: none;
            position: fixed;
            inset: 0;
            z-index: 500;
            background: rgba(4, 5, 12, 0.72);
            backdrop-filter: blur(10px);
            -webkit-backdrop-filter: blur(10px);
            align-items: center;
            justify-content: center;
            padding: 1.25rem;
        }
        .modal-backdrop.open { display: flex; }
        .modal-dialog {
            width: 100%;
            max-width: 26rem;
            border-radius: 1.5rem;
            border: 1px solid var(--glass-border-hi);
            background: rgba(10, 12, 24, 0.88);
            backdrop-filter: blur(22px);
            -webkit-backdrop-filter: blur(22px);
            padding: 1.5rem;
            box-shadow: 0 24px 64px rgba(0, 0, 0, 0.65);
        }
        .modal-head {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 1rem;
        }
        .modal-title { font-size: 1.2rem; font-weight: 500; color: var(--heading); }
        .modal-close {
            width: 2.15rem;
            height: 2.15rem;
            border-radius: 9999px;
            border: 1px solid var(--glass-border);
            background: var(--glass-fill);
            color: var(--heading);
            display: inline-flex;
            align-items: center;
            justify-content: center;
            transition: background var(--duration-fast) var(--ease-entrance);
        }
        .modal-close:hover { background: var(--glass-fill-hover); }
        .auth-tabs {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 0.35rem;
            padding: 0.25rem;
            border-radius: 9999px;
            border: 1px solid var(--glass-border);
            background: var(--glass-fill);
            margin-bottom: 1rem;
        }
        .auth-tab-btn {
            height: 2.2rem;
            border-radius: 9999px;
            font-size: 0.85rem;
            font-weight: 500;
            color: var(--body-muted);
            transition: background var(--duration-fast) var(--ease-entrance), color var(--duration-fast) var(--ease-entrance);
        }
        .auth-tab-btn[aria-selected="true"] {
            background: var(--action-inverse);
            color: var(--action-inverse-fg);
        }
        .form-field { margin-bottom: 0.8rem; text-align: left; }
        .form-field label {
            display: block;
            font-size: 0.8rem;
            color: var(--body-muted);
            margin-bottom: 0.35rem;
        }
        .glass-input {
            width: 100%;
            height: 2.65rem;
            padding: 0 1rem;
            border-radius: 9999px;
            border: 1px solid var(--glass-border);
            background: var(--glass-fill);
            color: var(--heading);
            font-size: 0.9rem;
            outline: none;
            transition: border-color var(--duration-fast) var(--ease-entrance), background var(--duration-fast) var(--ease-entrance);
        }
        .glass-input::placeholder { color: rgba(185, 190, 207, 0.65); }
        .glass-input:focus { border-color: rgba(255, 255, 255, 0.45); background: var(--glass-fill-hover); }
        .auth-alert {
            display: none;
            padding: 0.6rem 0.9rem;
            border-radius: 0.9rem;
            font-size: 0.8rem;
            margin-bottom: 0.8rem;
        }
        .auth-alert.is-error { display: block; border: 1px solid var(--danger-border); background: var(--danger-bg); color: var(--danger-text); }
        .auth-alert.is-success { display: block; border: 1px solid var(--success-border); background: var(--success-bg); color: var(--success-text); }

        /* >= 640px (sm) */
        @media (min-width: 640px) {
            .hero-shell { padding: 6.5rem 2.5rem 5rem; }
            .top-nav { padding: 1.75rem 2.5rem; }
            .brand-link { font-size: 1.375rem; }
            .brand-glyph { width: 1.5rem; height: 1.5rem; }
            .nav-center-pill { display: flex; }
            .pill-btn, .glass-btn, .account-pill { height: 2.75rem; font-size: 0.95rem; }
            .pill-btn { padding: 0 1.375rem; }
            .hero-center { max-width: 42rem; }
            .hero-badge { font-size: 0.82rem; }
            .hero-heading {
                margin-top: 1.75rem;
                max-width: 36rem;
                font-size: 3.35rem;
            }
            .hero-subline {
                margin-top: 1.25rem;
                max-width: 36rem;
                font-size: 1.1rem;
            }
            .upload-wrap { margin-top: 2.4rem; }
            .glass-bar {
                height: 4rem;
                padding: 0 0.4rem 0 1.5rem;
            }
            .bar-file-trigger { font-size: 1rem; }
            .hero-footer { padding: 1.5rem 2.5rem; font-size: 0.8rem; }
        }

        /* >= 1024px */
        @media (min-width: 1024px) {
            .hero-center { max-width: 54rem; }
            .hero-heading {
                max-width: 48rem;
                font-size: 4.55rem;
            }
            .hero-subline {
                max-width: 42rem;
                font-size: 1.18rem;
            }
        }

        @media (max-width: 780px) {
            .details-grid { grid-template-columns: 1fr; }
            .options-grid { grid-template-columns: 1fr; }
        }
        @media (max-width: 480px) {
            .glass-bar {
                flex-wrap: wrap;
                border-radius: 1.5rem;
                padding: 0.75rem;
                height: auto;
            }
            .bar-file-trigger { width: 100%; padding: 0.25rem 0.25rem 0.5rem; }
            .bar-submit-btn { width: 100%; }
            .nav-auth-hide-sm { display: none; }
        }
        @media (prefers-reduced-motion: reduce) {
            .reveal-word, .reveal-block { opacity: 1 !important; transform: none !important; transition: none !important; }
            .progress-fill, .progress-cat-runner { transition: none; }
        }
    </style>
    <link rel="stylesheet" href="assets/flowstate-buttons.css">
    <link rel="stylesheet" href="assets/liquid-glass.css">
</head>
<body>
    <!-- ThreeUI PortalFieldCollection: Flow Field (exact canonical source) -->
    <canvas class="fluid-canvas" id="flowFieldCanvas" aria-hidden="true"></canvas>
    <!-- Interactive mouse-only WebGL Fluid Ink overlay (transparent, screen-blended) -->
    <canvas class="fluid-ink-overlay" id="fluidInkCanvas" aria-hidden="true"></canvas>
    <div class="fluid-scrim" aria-hidden="true"></div>

    <!-- Top Navigation (stagger step 1: 150ms) -->
    <header class="top-nav reveal-block" data-reveal-delay="150" style="--block-y: -0.75rem;">
        <a href="index.php" class="brand-link" aria-label="Trang chủ SubtitleAI">
            <svg class="brand-glyph" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                <path d="M2.5 9c2.5 0 2.5 4.2 5 4.2S10 9 12 9s2.5 4.2 5 4.2S19.5 9 21.5 9" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/>
                <path d="M2.5 15c2.5 0 2.5 4.2 5 4.2S10 15 12 15s2.5 4.2 5 4.2S19.5 15 21.5 15" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" opacity="0.5"/>
            </svg>
            <span>SubtitleAI</span>
        </a>

        <nav class="nav-center-pill" aria-label="Điều hướng chính">
            <a href="#upload-bar">Tạo phụ đề</a>
            <a href="#features">Tính năng</a>
            <a href="admin.php">Quản trị</a>
        </nav>

        <div class="nav-right" id="navAuthArea">
            <?php if ($currentUser !== null): ?>
                <?php $uInitial = strtoupper((string) (iconv_substr((string) $currentUser['name'], 0, 1, 'UTF-8') ?: 'U')); ?>
                <div class="account-pill">
                    <span class="account-avatar" aria-hidden="true"><?= htmlspecialchars($uInitial, ENT_QUOTES, 'UTF-8') ?></span>
                    <span class="account-name"><?= htmlspecialchars((string) $currentUser['name'], ENT_QUOTES, 'UTF-8') ?></span>
                    <?php if ($isAdmin): ?>
                        <span class="role-tag">Admin</span>
                    <?php endif; ?>
                </div>
                <button type="button" class="pill-btn" id="logoutBtn">Đăng xuất</button>
            <?php else: ?>
                <button type="button" class="glass-btn nav-auth-hide-sm" id="openLoginBtn">Đăng nhập</button>
                <button type="button" class="pill-btn" id="openRegisterBtn">Bắt đầu</button>
            <?php endif; ?>
        </div>
    </header>

    <!-- Main Full-Viewport Hero -->
    <main>
        <section class="hero-shell" id="upload-bar">
            <div class="hero-center">
                <!-- Badge Pill (delay 320ms) -->
                <p class="hero-badge reveal-block" data-reveal-delay="320" style="--block-y: 1.25rem;">
                    <span class="hero-badge-dot" aria-hidden="true"></span>
                    Nhóm 11 • AI Phụ đề tiếng Việt tốc độ cao
                </p>

                <!-- Heading (word-by-word: delay 480ms, stagger 85ms, dur 720ms, y+26px) -->
                <h1 class="hero-heading" data-word-reveal data-base-delay="480" data-stagger="85" data-duration="720" data-offset="26">
                    Phụ đề Tiếng Việt trong Mọi Khung Hình
                </h1>

                <!-- Sub-line (word-by-word: delay 1150ms, stagger 22ms, dur 600ms, y+14px) -->
                <p class="hero-subline" data-word-reveal data-base-delay="1150" data-stagger="22" data-duration="600" data-offset="14">
                    Nhận diện giọng nói độ nhạy cao kể cả khi có nhạc nền, dịch đa ngôn ngữ sang tiếng Việt, tùy chỉnh giao diện phụ đề và xuất Hardsub MP4 tốc độ cao.
                </p>

                <!-- Glass Upload Capsule Form (delay 1450ms) -->
                <div class="upload-wrap reveal-block" data-reveal-delay="1450" style="--block-y: 1.25rem;">
                    <div id="formAlert" class="form-alert" role="alert" aria-live="polite">
                        <span id="formAlertText"></span>
                    </div>

                    <form id="uploadForm" class="upload-form" action="process.php" method="POST" enctype="multipart/form-data" novalidate>
                        <input
                            type="file"
                            id="videoInput"
                            class="dropzone-input"
                            name="video"
                            accept=".mp4,.mkv,.avi,.mov,.webm,.m4a,.mp3,.wav,.ogg,.aac"
                        >

                        <div class="glass-bar" id="dropzone" role="button" tabindex="0" aria-label="Kéo thả hoặc chọn tệp video / âm thanh">
                            <button type="button" class="bar-file-trigger" id="pickFileBtn">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                    <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/>
                                    <polyline points="17 8 12 3 7 8"/>
                                    <line x1="12" y1="3" x2="12" y2="15"/>
                                </svg>
                                <span class="bar-file-label" id="barFileLabel">Chọn hoặc kéo thả video / âm thanh (tối đa 200 MB)</span>
                            </button>

                            <button type="submit" class="pill-btn bar-submit-btn" id="submitBtn">
                                <span id="submitBtnLabel">Tạo phụ đề</span>
                            </button>
                        </div>

                        <div class="bar-meta-row">
                            <div class="file-chip" id="fileChip" aria-live="polite">
                                <span id="fileChipText"></span>
                            </div>
                            <span>MP4, MKV, AVI, MOV, WebM, M4A, MP3, WAV</span>
                            <button type="button" class="options-toggle" id="optionsToggleBtn" aria-expanded="false" aria-controls="processingOptionsDrawer">
                                Tùy chọn AI
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                    <polyline points="6 9 12 15 18 9"/>
                                </svg>
                            </button>
                        </div>

                        <fieldset class="options-drawer" id="processingOptionsDrawer">
                            <legend>Chọn các lớp xử lý AI (chỉ nhận diện tiếng người nói)</legend>
                            <div class="options-grid">
                                <label class="processing-option" for="denoiseOption">
                                    <input type="checkbox" id="denoiseOption" name="denoise" value="1" checked>
                                    <span><strong>Khử nhiễu &amp; nổi giọng nói</strong><small>Tăng rõ tiếng người nói, giảm tạp âm và nhạc nền.</small></span>
                                </label>
                                <label class="processing-option" for="translateOption">
                                    <input type="checkbox" id="translateOption" name="translate" value="1" checked>
                                    <span><strong>Dịch sang tiếng Việt</strong><small>Bỏ chọn để giữ nguyên ngôn ngữ gốc.</small></span>
                                </label>
                                <label class="processing-option" for="normalizeOption">
                                    <input type="checkbox" id="normalizeOption" name="normalize" value="1">
                                    <span><strong>Làm sạch nói nhanh / lặp từ</strong><small>Chuẩn hóa nhẹ văn bản trước khi xuất.</small></span>
                                </label>
                            </div>
                        </fieldset>
                    </form>

                    <div id="loading" role="status" aria-live="polite">
                        <div class="progress-meta">
                            <span class="loader-text" id="progressStage">Đang chờ xử lý</span>
                            <span class="progress-percent" id="progressPercent">0%</span>
                        </div>
                        <div class="progress-stage-wrap">
                            <div class="progress-cat-runner" id="progressCatRunner" aria-hidden="true">
                                <img src="assets/cat-walking.gif" alt="" class="progress-cat-gif" width="54" height="36">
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

            <!-- Footer line (delay 1650ms) -->
            <footer class="hero-footer reveal-block" data-reveal-delay="1650" style="--block-y: 1.25rem;">
                © 2026 Subtitle Studio AI — Nhóm 11 (PTPMMNM KHMT18-01). &nbsp;·&nbsp; <a href="admin.php">Quản trị hệ thống</a>
            </footer>
        </section>

        <!-- Minimal Glass Features Strip (scroll down with Lenis) -->
        <section class="details-section" id="features" aria-label="Các tính năng chính">
            <div class="details-grid">
                <article class="feat-card">
                    <h2>Nhận diện giọng nói siêu nhạy</h2>
                    <p>Tập trung 100% vào <strong>tiếng người nói</strong> với ngưỡng VAD độ nhạy cao, bắt trọn lời thoại nhỏ, nói nhanh hay lẫn nhạc nền mà không gắn nhầm nhãn âm nhạc.</p>
                </article>
                <article class="feat-card">
                    <h2>Đa ngôn ngữ tự động</h2>
                    <p>Tách và nhận diện ngôn ngữ từng câu, giữ nguyên lời tiếng Việt gốc và dịch gộp lô tốc độ cao các ngôn ngữ khác sang tiếng Việt.</p>
                </article>
                <article class="feat-card">
                    <h2>Tùy chỉnh giao diện &amp; Hardsub</h2>
                    <p>Điều chỉnh trực tiếp cỡ chữ, màu chữ, màu nền và độ trong nền phụ đề; lưu đồng bộ <strong>.SRT / .VTT / .TXT</strong> và xuất MP4 Hardsub bằng FFmpeg.</p>
                </article>
            </div>
        </section>
    </main>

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
                <button type="submit" class="pill-btn" id="loginSubmitBtn" style="width:100%; margin-top:0.35rem;">Đăng nhập</button>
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
                <button type="submit" class="pill-btn" id="registerSubmitBtn" style="width:100%; margin-top:0.35rem;">Tạo tài khoản</button>
            </form>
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
        // Mount ThreeUI PortalFieldCollection (variant: "flow-field")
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
        // Mount interactive mouse-only fluid ink trails over Flow Field
        const fluidInkCanvas = document.getElementById('fluidInkCanvas');
        if (fluidInkCanvas && typeof fluidSimulation === 'function') {
            fluidSimulation(fluidInkCanvas, { interactiveOnly: true, overlay: true });
        }

        // Flowstate Staggered Entrance & Word-by-Word Spring Reveals
        (function initFlowstateReveals() {
            const prefersReduced = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
            const wordContainers = Array.from(document.querySelectorAll('[data-word-reveal]'));
            const blocks = Array.from(document.querySelectorAll('.reveal-block'));

            wordContainers.forEach((el) => {
                const text = (el.textContent || '').trim().replace(/\s+/g, ' ');
                const baseDelay = Number(el.dataset.baseDelay || 480);
                const stagger = Number(el.dataset.stagger || 80);
                const duration = Number(el.dataset.duration || 700);
                const offset = Number(el.dataset.offset || 24);
                el.textContent = '';

                const words = text.split(' ');
                words.forEach((word, idx) => {
                    const span = document.createElement('span');
                    span.className = 'reveal-word' + (prefersReduced ? ' is-in' : '');
                    span.textContent = word;
                    span.style.setProperty('--word-y', `${offset}px`);
                    span.style.transitionDuration = `${duration}ms`;
                    span.style.transitionDelay = `${baseDelay + idx * stagger}ms`;
                    el.appendChild(span);
                    if (idx < words.length - 1) {
                        el.appendChild(document.createTextNode(' '));
                    }
                });
            });

            if (prefersReduced) {
                blocks.forEach((b) => b.classList.add('is-in'));
                return;
            }

            requestAnimationFrame(() => {
                requestAnimationFrame(() => {
                    blocks.forEach((b) => {
                        const delay = Number(b.dataset.revealDelay || 0);
                        b.style.transitionDelay = `${delay}ms`;
                        b.classList.add('is-in');
                    });
                    document.querySelectorAll('.reveal-word').forEach((w) => w.classList.add('is-in'));
                });
            });
        })();

        const ALLOWED_EXTS = ['mp4', 'mkv', 'avi', 'mov', 'webm', 'm4a', 'mp3', 'wav', 'ogg', 'aac'];
        const MAX_SIZE_BYTES = 200 * 1024 * 1024;
        let currentCsrfToken = <?= json_encode($csrfToken, JSON_UNESCAPED_SLASHES) ?>;

        // Upload & Drag-drop
        const dropzone = document.getElementById('dropzone');
        const videoInput = document.getElementById('videoInput');
        const pickFileBtn = document.getElementById('pickFileBtn');
        const barFileLabel = document.getElementById('barFileLabel');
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
        const progressCatRunner = document.getElementById('progressCatRunner');
        const progressPercent = document.getElementById('progressPercent');
        const progressStage = document.getElementById('progressStage');
        const optionsToggleBtn = document.getElementById('optionsToggleBtn');
        const optionsDrawer = document.getElementById('processingOptionsDrawer');

        if (optionsToggleBtn && optionsDrawer) {
            optionsToggleBtn.addEventListener('click', () => {
                const isOpen = optionsDrawer.classList.toggle('open');
                optionsToggleBtn.setAttribute('aria-expanded', String(isOpen));
            });
        }

        function setProgress(percent, stage) {
            const safePercent = Math.min(100, Math.max(0, Number(percent) || 0));
            progressTrack.setAttribute('aria-valuenow', String(safePercent));
            progressTrack.setAttribute('aria-valuetext', `${safePercent} phần trăm`);
            progressFill.style.width = `${safePercent}%`;
            if (progressCatRunner) {
                progressCatRunner.style.setProperty('--progress-pct', `${safePercent}%`);
            }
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
            if (!file) {
                fileChip.classList.remove('visible');
                fileChipText.textContent = '';
                barFileLabel.textContent = 'Chọn hoặc kéo thả video / âm thanh (tối đa 200 MB)';
                barFileLabel.classList.remove('has-file');
                return;
            }
            const err = validateFile(file);
            if (err) {
                fileChip.classList.remove('visible');
                showAlert(err);
                return;
            }
            clearAlert();
            const mb = (file.size / (1024 * 1024)).toFixed(2);
            barFileLabel.textContent = file.name;
            barFileLabel.classList.add('has-file');
            fileChipText.textContent = `Đã chọn • ${mb} MB`;
            fileChip.classList.add('visible');
        }

        pickFileBtn.addEventListener('click', (e) => {
            e.stopPropagation();
            videoInput.click();
        });
        dropzone.addEventListener('click', (e) => {
            if (e.target !== submitBtn && !submitBtn.contains(e.target)) {
                videoInput.click();
            }
        });
        dropzone.addEventListener('keydown', (e) => {
            if (e.key === 'Enter' || e.key === ' ') {
                if (document.activeElement === dropzone) {
                    e.preventDefault();
                    videoInput.click();
                }
            }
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
                submitBtnLabel.textContent = 'Tạo phụ đề';
                showAlert(error instanceof Error ? error.message : 'Đã xảy ra lỗi khi xử lý tệp.');
            }
        });
        window.addEventListener('pageshow', () => {
            loadingBox.classList.remove('visible');
            submitBtn.disabled = false;
            submitBtnLabel.textContent = 'Tạo phụ đề';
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
