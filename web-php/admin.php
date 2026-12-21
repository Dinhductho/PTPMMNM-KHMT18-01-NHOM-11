<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

auth_send_nocache_headers();
auth_ensure_default_admin();

$errorMsg = '';
$currentUser = auth_current_user();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf = (string) ($_POST['csrf_token'] ?? '');
    if (!auth_verify_csrf($csrf)) {
        $errorMsg = 'Phiên làm việc hết hạn (CSRF). Vui lòng tải lại trang.';
    } else {
        $action = (string) ($_POST['action'] ?? 'login');
        if ($action === 'logout') {
            auth_logout();
            header('Location: admin.php');
            exit;
        }
        $email = (string) ($_POST['email'] ?? '');
        $password = (string) ($_POST['password'] ?? '');
        $res = auth_login($email, $password);
        if (!$res['ok']) {
            $errorMsg = (string) $res['message'];
        } elseif (!auth_is_admin($res['user'])) {
            $errorMsg = 'Tài khoản này không có quyền Quản trị viên (Admin).';
        } else {
            header('Location: admin.php');
            exit;
        }
    }
    $currentUser = auth_current_user();
}

$isAdmin = auth_is_admin($currentUser);
$csrfToken = auth_csrf_token();
$stats = $isAdmin ? analytics_get_admin_stats() : null;

function fmt_duration_vi(float $seconds): string
{
    if ($seconds <= 0) {
        return '—';
    }
    $total = (int) round($seconds);
    $h = intdiv($total, 3600);
    $m = intdiv($total % 3600, 60);
    $s = $total % 60;
    if ($h > 0) {
        return sprintf('%dg %02dp %02ds', $h, $m, $s);
    }
    if ($m > 0) {
        return sprintf('%dp %02ds', $m, $s);
    }
    return sprintf('%ds', $s);
}

function fmt_datetime_vi(?string $iso): string
{
    if (!$iso) {
        return 'Chưa có';
    }
    $ts = strtotime($iso);
    if ($ts === false) {
        return $iso;
    }
    return date('d/m/Y H:i', $ts);
}
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Quản trị Admin — Thống kê Subtitle Studio AI</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=JetBrains+Mono:wght@400;500;600&family=Space+Grotesk:wght@600;700&display=swap" rel="stylesheet">
    <style>
        :root {
            --bg: #071429;
            --card: linear-gradient(145deg, rgba(255, 255, 255, 0.14) 0%, rgba(10, 22, 42, 0.56) 100%);
            --border: rgba(255, 255, 255, 0.22);
            --ink: #F8FAFC;
            --muted: rgba(203, 213, 225, 0.85);
            --cyan: #00C3FF;
            --teal-dark: #002B36;
            --green: #6EE7B7;
            --purple: #E9D5FF;
            --amber: #FDE68A;
            --red: #FCA5A5;
            --font-display: 'Space Grotesk', 'Inter', system-ui, sans-serif;
            --font-sans: 'Inter', 'Segoe UI', system-ui, sans-serif;
            --font-mono: 'JetBrains Mono', Consolas, monospace;
        }
        *, *::before, *::after { box-sizing: border-box; }
        body {
            margin: 0;
            min-height: 100dvh;
            font-family: var(--font-sans);
            background: radial-gradient(circle at top right, #0e2d52 0%, #071429 55%, #040b18 100%);
            color: var(--ink);
            line-height: 1.5;
            padding: 20px 20px 44px;
        }
        .shell { max-width: 1200px; margin: 0 auto; }
        .topbar {
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 12px;
            padding: 12px 18px;
            margin-bottom: 22px;
            border-radius: 18px;
            background: var(--card);
            border: 1px solid var(--border);
            backdrop-filter: blur(18px);
        }
        .brand { display: flex; align-items: center; gap: 12px; flex-wrap: wrap; }
        .brand h1 { margin: 0; font-family: var(--font-display); font-size: 20px; }
        .actions { display: flex; align-items: center; gap: 8px; flex-wrap: wrap; }
        .btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 6px;
            min-height: 38px;
            padding: 7px 14px;
            border-radius: 10px;
            border: 1px solid var(--border);
            background: rgba(255, 255, 255, 0.12);
            color: #FFFFFF;
            font-family: inherit;
            font-size: 13.5px;
            font-weight: 700;
            text-decoration: none;
            cursor: pointer;
        }
        .btn:hover { background: rgba(255, 255, 255, 0.22); }
        .btn-cyan { background: var(--cyan); color: var(--teal-dark); border-color: transparent; }
        .btn-cyan:hover { background: #5AE0FF; }

        /* Login box */
        .login-wrap {
            max-width: 440px;
            margin: 56px auto;
            padding: 28px;
            border-radius: 24px;
            background: var(--card);
            border: 1px solid var(--border);
            box-shadow: 0 24px 60px rgba(0, 0, 0, 0.45);
        }
        .login-wrap h2 { margin: 0 0 8px; font-family: var(--font-display); font-size: 22px; }
        .login-sub { margin: 0 0 18px; color: var(--muted); font-size: 13.5px; }
        .field { margin-bottom: 14px; }
        .field label { display: block; font-size: 13px; font-weight: 600; margin-bottom: 6px; }
        .input {
            width: 100%;
            min-height: 42px;
            padding: 9px 12px;
            border-radius: 10px;
            border: 1px solid var(--border);
            background: rgba(4, 12, 26, 0.7);
            color: #FFFFFF;
            font-family: inherit;
            font-size: 14px;
        }
        .input:focus { outline: 2px solid var(--cyan); border-color: var(--cyan); }
        .alert-err {
            padding: 10px 12px;
            border-radius: 10px;
            margin-bottom: 14px;
            font-size: 13.5px;
            background: rgba(185, 28, 28, 0.35);
            border: 1px solid rgba(252, 165, 165, 0.45);
            color: #FEE2E2;
        }
        .hint-box {
            margin-top: 16px;
            padding: 12px;
            border-radius: 12px;
            background: rgba(0, 195, 255, 0.12);
            border: 1px solid rgba(56, 228, 255, 0.28);
            font-size: 12.5px;
            color: var(--muted);
        }
        .hint-box code { color: #A5F3FC; font-family: var(--font-mono); }

        /* Dashboard */
        .kpi-grid {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 14px;
            margin-bottom: 20px;
        }
        .card {
            background: var(--card);
            border: 1px solid var(--border);
            border-radius: 20px;
            padding: 18px 20px;
            backdrop-filter: blur(18px);
        }
        .kpi-label { font-size: 12.5px; color: var(--muted); font-weight: 600; margin-bottom: 6px; }
        .kpi-value { font-family: var(--font-display); font-size: 28px; font-weight: 700; line-height: 1.1; }
        .kpi-sub { font-size: 12px; color: var(--muted); margin-top: 6px; }

        .two-col {
            display: grid;
            grid-template-columns: 1.1fr 0.9fr;
            gap: 16px;
            margin-bottom: 20px;
        }
        .section-title { margin: 0 0 14px; font-family: var(--font-display); font-size: 17px; }

        /* Duration Bars */
        .bar-row { margin-bottom: 12px; }
        .bar-meta {
            display: flex;
            justify-content: space-between;
            font-size: 13px;
            margin-bottom: 5px;
        }
        .bar-track {
            width: 100%;
            height: 12px;
            border-radius: 9999px;
            background: rgba(255, 255, 255, 0.1);
            overflow: hidden;
        }
        .bar-fill {
            height: 100%;
            border-radius: 9999px;
            background: linear-gradient(90deg, #00C3FF 0%, #6EE7B7 100%);
        }

        /* Tables */
        .table-wrap { overflow-x: auto; }
        table { width: 100%; border-collapse: collapse; font-size: 13.5px; }
        th, td {
            padding: 10px 12px;
            text-align: left;
            border-bottom: 1px solid rgba(255, 255, 255, 0.12);
            white-space: nowrap;
        }
        th { color: var(--muted); font-weight: 600; font-size: 12.5px; }
        .badge {
            display: inline-block;
            padding: 2px 9px;
            border-radius: 9999px;
            font-size: 11.5px;
            font-weight: 700;
        }
        .badge-frequent { background: rgba(16, 185, 129, 0.25); color: #A7F3D0; border: 1px solid rgba(110, 231, 183, 0.45); }
        .badge-returning { background: rgba(0, 195, 255, 0.22); color: #BAE6FD; border: 1px solid rgba(56, 228, 255, 0.4); }
        .badge-new { background: rgba(245, 158, 11, 0.2); color: #FDE68A; border: 1px solid rgba(252, 211, 77, 0.35); }
        .badge-admin { background: rgba(168, 85, 247, 0.28); color: #E9D5FF; border: 1px solid rgba(216, 180, 254, 0.45); }
        .badge-idle { background: rgba(148, 163, 184, 0.2); color: #CBD5E1; }

        .mono { font-family: var(--font-mono); }
        .empty { color: var(--muted); font-size: 13.5px; padding: 12px 0; }

        @media (max-width: 960px) {
            .kpi-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
            .two-col { grid-template-columns: 1fr; }
        }
        @media (max-width: 520px) {
            .kpi-grid { grid-template-columns: 1fr; }
        }
    </style>
</head>
<body>
    <div class="shell">
        <header class="topbar">
            <div class="brand">
                <a href="index.php" class="btn">← Trang chủ</a>
                <h1>Bảng Quản Trị &amp; Thống Kê Admin</h1>
            </div>
            <div class="actions">
                <?php if ($currentUser !== null): ?>
                    <span style="font-size:13px;color:var(--muted);">
                        <?= htmlspecialchars((string) $currentUser['name'], ENT_QUOTES, 'UTF-8') ?>
                        (<?= $isAdmin ? 'Admin' : 'Thành viên' ?>)
                    </span>
                    <form method="POST" style="margin:0;">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
                        <input type="hidden" name="action" value="logout">
                        <button type="submit" class="btn">Đăng xuất</button>
                    </form>
                <?php endif; ?>
            </div>
        </header>

        <?php if (!$isAdmin): ?>
            <section class="login-wrap">
                <h2>Đăng nhập Quản trị viên</h2>
                <p class="login-sub">Xem số lượng người truy cập, phân bổ độ dài video yêu cầu và mức độ quay lại của người dùng qua số lượt đăng nhập.</p>

                <?php if ($errorMsg !== ''): ?>
                    <div class="alert-err" role="alert"><?= htmlspecialchars($errorMsg, ENT_QUOTES, 'UTF-8') ?></div>
                <?php endif; ?>

                <form method="POST" novalidate>
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
                    <input type="hidden" name="action" value="login">
                    <div class="field">
                        <label for="adminEmail">Email Admin</label>
                        <input type="email" id="adminEmail" name="email" class="input" placeholder="admin@subtitlestudio.local" required autocomplete="email">
                    </div>
                    <div class="field">
                        <label for="adminPassword">Mật khẩu</label>
                        <input type="password" id="adminPassword" name="password" class="input" placeholder="Nhập mật khẩu admin" required autocomplete="current-password">
                    </div>
                    <button type="submit" class="btn btn-cyan" style="width:100%;">Đăng nhập Admin</button>
                </form>

                <div class="hint-box">
                    Môi trường cục bộ có thể cấu hình qua biến môi trường <code>SUBTITLE_ADMIN_EMAIL</code> và <code>SUBTITLE_ADMIN_PASSWORD</code>.
                </div>
            </section>
        <?php else: ?>
            <?php
                $visits = $stats['visits'];
                $videos = $stats['videos'];
                $users = $stats['users'];
                $maxBucketCount = 1;
                foreach ($videos['duration_buckets'] as $b) {
                    if ((int) $b['count'] > $maxBucketCount) {
                        $maxBucketCount = (int) $b['count'];
                    }
                }
            ?>

            <section class="kpi-grid" aria-label="Chỉ số tổng quan">
                <div class="card">
                    <div class="kpi-label">Người truy cập (duy nhất)</div>
                    <div class="kpi-value" style="color:var(--cyan);"><?= (int) $visits['unique_visitors'] ?></div>
                    <div class="kpi-sub">Tổng lượt truy cập: <strong><?= (int) $visits['total_visits'] ?></strong> (Hôm nay: <?= (int) $visits['today_visits'] ?>)</div>
                </div>
                <div class="card">
                    <div class="kpi-label">Độ dài video trung bình</div>
                    <div class="kpi-value" style="color:var(--green);"><?= htmlspecialchars(fmt_duration_vi((float) $videos['avg_duration_sec']), ENT_QUOTES, 'UTF-8') ?></div>
                    <div class="kpi-sub">Phổ biến nhất: <strong><?= htmlspecialchars((string) $videos['most_common_bucket'], ENT_QUOTES, 'UTF-8') ?></strong></div>
                </div>
                <div class="card">
                    <div class="kpi-label">Người dùng quay lại (≥ 2 lần đăng nhập)</div>
                    <div class="kpi-value" style="color:var(--purple);"><?= (int) $users['returning_users'] ?> / <?= (int) $users['total_users'] ?></div>
                    <div class="kpi-sub">Tỷ lệ quay lại: <strong><?= number_format((float) $users['return_rate_percent'], 1) ?>%</strong> • Thường xuyên (≥5): <?= (int) $users['frequent_users'] ?></div>
                </div>
                <div class="card">
                    <div class="kpi-label">Video đã xử lý</div>
                    <div class="kpi-value" style="color:var(--amber);"><?= (int) $videos['total_videos'] ?></div>
                    <div class="kpi-sub">Tổng lượt đăng nhập: <strong><?= (int) $users['total_logins'] ?></strong> • Hardsub: <?= (int) $videos['total_exports'] ?></div>
                </div>
            </section>

            <section class="two-col">
                <div class="card">
                    <h2 class="section-title">Phân bổ độ dài video người dùng thường yêu cầu</h2>
                    <?php if ((int) $videos['with_duration'] === 0): ?>
                        <div class="empty">Chưa có video nào được ghi nhận thời lượng. Khi người dùng tải video lên, hệ thống sẽ tự thống kê tại đây.</div>
                    <?php else: ?>
                        <?php foreach ($videos['duration_buckets'] as $bucket): ?>
                            <?php
                                $cnt = (int) $bucket['count'];
                                $pct = round(($cnt / $maxBucketCount) * 100);
                            ?>
                            <div class="bar-row">
                                <div class="bar-meta">
                                    <span><?= htmlspecialchars((string) $bucket['label'], ENT_QUOTES, 'UTF-8') ?></span>
                                    <strong class="mono"><?= $cnt ?> video</strong>
                                </div>
                                <div class="bar-track">
                                    <div class="bar-fill" style="width: <?= $pct ?>%;"></div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                        <div style="font-size:12.5px;color:var(--muted);margin-top:10px;">
                            Ngắn nhất: <strong><?= htmlspecialchars(fmt_duration_vi((float) $videos['min_duration_sec']), ENT_QUOTES, 'UTF-8') ?></strong>
                            • Dài nhất: <strong><?= htmlspecialchars(fmt_duration_vi((float) $videos['max_duration_sec']), ENT_QUOTES, 'UTF-8') ?></strong>
                            • Mẫu có thời lượng: <strong><?= (int) $videos['with_duration'] ?></strong> video
                        </div>
                    <?php endif; ?>
                </div>

                <div class="card">
                    <h2 class="section-title">Lượt truy cập theo ngày (14 ngày gần nhất)</h2>
                    <?php if (empty($visits['daily'])): ?>
                        <div class="empty">Chưa có dữ liệu truy cập theo ngày.</div>
                    <?php else: ?>
                        <div class="table-wrap">
                            <table>
                                <thead>
                                    <tr>
                                        <th>Ngày</th>
                                        <th>Lượt truy cập</th>
                                        <th>Khách duy nhất</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($visits['daily'] as $dayRow): ?>
                                        <tr>
                                            <td class="mono"><?= htmlspecialchars((string) $dayRow['day'], ENT_QUOTES, 'UTF-8') ?></td>
                                            <td class="mono"><?= (int) $dayRow['visits'] ?></td>
                                            <td class="mono"><?= (int) $dayRow['unique_visitors'] ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>
            </section>

            <section class="card" style="margin-bottom:20px;">
                <h2 class="section-title">Mức độ quay lại của người dùng (theo số lượt đăng nhập)</h2>
                <?php if (empty($users['list'])): ?>
                    <div class="empty">Chưa có tài khoản người dùng nào.</div>
                <?php else: ?>
                    <div class="table-wrap">
                        <table>
                            <thead>
                                <tr>
                                    <th>Họ tên</th>
                                    <th>Email</th>
                                    <th>Vai trò</th>
                                    <th>Số lượt đăng nhập</th>
                                    <th>Video đã tạo</th>
                                    <th>Đánh giá quay lại</th>
                                    <th>Đăng nhập gần nhất</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($users['list'] as $u): ?>
                                    <?php
                                        $lc = (int) $u['login_count'];
                                        $retLabel = (string) $u['retention_label'];
                                        $badgeClass = $lc >= 5 ? 'badge-frequent' : ($lc >= 2 ? 'badge-returning' : ($lc === 1 ? 'badge-new' : 'badge-idle'));
                                    ?>
                                    <tr>
                                        <td><?= htmlspecialchars((string) $u['name'], ENT_QUOTES, 'UTF-8') ?></td>
                                        <td class="mono"><?= htmlspecialchars((string) $u['email'], ENT_QUOTES, 'UTF-8') ?></td>
                                        <td>
                                            <?php if (($u['role'] ?? 'user') === 'admin'): ?>
                                                <span class="badge badge-admin">Admin</span>
                                            <?php else: ?>
                                                Thành viên
                                            <?php endif; ?>
                                        </td>
                                        <td class="mono"><strong><?= $lc ?></strong></td>
                                        <td class="mono"><?= (int) $u['videos_processed'] ?></td>
                                        <td><span class="badge <?= $badgeClass ?>"><?= htmlspecialchars($retLabel, ENT_QUOTES, 'UTF-8') ?></span></td>
                                        <td class="mono"><?= htmlspecialchars(fmt_datetime_vi($u['last_login_at'] ?? null), ENT_QUOTES, 'UTF-8') ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </section>

            <section class="card">
                <h2 class="section-title">Video đã xử lý gần đây</h2>
                <?php if (empty($videos['recent'])): ?>
                    <div class="empty">Chưa có video nào được xử lý.</div>
                <?php else: ?>
                    <div class="table-wrap">
                        <table>
                            <thead>
                                <tr>
                                    <th>Tên tệp</th>
                                    <th>Độ dài</th>
                                    <th>Ngôn ngữ</th>
                                    <th>Số dòng</th>
                                    <th>♪ Nhạc</th>
                                    <th>Động vật</th>
                                    <th>Xử lý (giây)</th>
                                    <th>Thời gian</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($videos['recent'] as $v): ?>
                                    <tr>
                                        <td><?= htmlspecialchars((string) $v['original_filename'], ENT_QUOTES, 'UTF-8') ?></td>
                                        <td class="mono"><?= htmlspecialchars(fmt_duration_vi((float) ($v['duration_sec'] ?? 0)), ENT_QUOTES, 'UTF-8') ?></td>
                                        <td class="mono"><?= htmlspecialchars((string) $v['detected_languages'], ENT_QUOTES, 'UTF-8') ?></td>
                                        <td class="mono"><?= (int) $v['cue_count'] ?></td>
                                        <td class="mono"><?= (int) $v['music_event_count'] ?></td>
                                        <td class="mono"><?= (int) $v['animal_event_count'] ?></td>
                                        <td class="mono"><?= number_format((float) $v['processing_time_sec'], 2) ?>s</td>
                                        <td class="mono"><?= htmlspecialchars(fmt_datetime_vi((string) ($v['created_at'] ?? '')), ENT_QUOTES, 'UTF-8') ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </section>
        <?php endif; ?>
    </div>
</body>
</html>
