<?php
declare(strict_types=1);

$flashMessage = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete') {
    $delCode = preg_replace('/[^a-zA-Z0-9_]/', '', $_POST['video_code'] ?? '');
    if ($delCode !== '') {
        $delCtx = stream_context_create([
            'http' => [
                'method' => 'DELETE',
                'timeout' => 5,
                'ignore_errors' => true,
            ],
        ]);
        @file_get_contents('http://127.0.0.1:8000/projects/' . rawurlencode($delCode), false, $delCtx);
        header('Location: history.php?deleted=1');
        exit;
    }
}

if (isset($_GET['deleted']) && $_GET['deleted'] === '1') {
    $flashMessage = 'Đã xóa dự án và các bản ghi liên quan khỏi Cơ sở Dữ liệu SQLite.';
}

$ctx = stream_context_create([
    'http' => [
        'method' => 'GET',
        'timeout' => 4,
        'ignore_errors' => true,
    ],
]);

$rawProjects = @file_get_contents('http://127.0.0.1:8000/projects?limit=50', false, $ctx);
$data = json_decode($rawProjects ?: '', true);
$apiOnline = is_array($data) && ($data['status'] ?? '') === 'ok';
$stats = $apiOnline ? ($data['stats'] ?? []) : [];
$projects = $apiOnline ? ($data['projects'] ?? []) : [];

$detailCode = preg_replace('/[^a-zA-Z0-9_]/', '', $_GET['detail'] ?? '');
$projectDetail = null;
if ($apiOnline && $detailCode !== '') {
    $rawDetail = @file_get_contents('http://127.0.0.1:8000/projects/' . rawurlencode($detailCode), false, $ctx);
    $parsedDetail = json_decode($rawDetail ?: '', true);
    if (is_array($parsedDetail) && ($parsedDetail['status'] ?? '') === 'ok') {
        $projectDetail = $parsedDetail['project'] ?? null;
    }
}
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Quản Trị Cơ Sở Dữ Liệu Dự Án — Subtitle Studio AI</title>
    <style>
        :root {
            --bg: #0f172a;
            --panel: #1e293b;
            --border: #334155;
            --primary: #3b82f6;
            --success: #10b981;
            --warn: #f59e0b;
            --danger: #ef4444;
            --text: #f8fafc;
            --muted: #94a3b8;
        }
        * { box-sizing: border-box; }
        body {
            font-family: 'Segoe UI', system-ui, -apple-system, sans-serif;
            background: var(--bg);
            color: var(--text);
            margin: 0;
            padding: 22px 28px;
        }
        .container { max-width: 1220px; margin: 0 auto; }
        .topbar {
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 12px;
            background: var(--panel);
            border: 1px solid var(--border);
            border-radius: 14px;
            padding: 16px 22px;
            margin-bottom: 20px;
        }
        .topbar h1 { margin: 0; font-size: 20px; }
        .btn-back {
            background: var(--primary);
            color: #fff;
            text-decoration: none;
            padding: 9px 16px;
            border-radius: 9px;
            font-size: 13.5px;
            font-weight: 600;
        }
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(210px, 1fr));
            gap: 14px;
            margin-bottom: 22px;
        }
        .stat-card {
            background: var(--panel);
            border: 1px solid var(--border);
            border-radius: 12px;
            padding: 16px 18px;
        }
        .stat-label { color: var(--muted); font-size: 12.5px; margin-bottom: 6px; }
        .stat-val { font-size: 24px; font-weight: 700; color: #93c5fd; }
        .toast {
            background: rgba(16, 185, 129, 0.16);
            border: 1px solid rgba(16, 185, 129, 0.45);
            color: #6ee7b7;
            padding: 11px 16px;
            border-radius: 10px;
            margin-bottom: 18px;
            font-size: 14px;
        }
        .card {
            background: var(--panel);
            border: 1px solid var(--border);
            border-radius: 14px;
            padding: 18px 20px;
            margin-bottom: 20px;
            overflow-x: auto;
        }
        .card h2 { margin: 0 0 14px; font-size: 17px; }
        table {
            width: 100%;
            border-collapse: collapse;
            font-size: 13.5px;
        }
        th, td {
            text-align: left;
            padding: 11px 10px;
            border-bottom: 1px solid var(--border);
        }
        th { color: var(--muted); font-weight: 600; font-size: 12.5px; text-transform: uppercase; }
        .badge {
            display: inline-block;
            padding: 3px 9px;
            border-radius: 999px;
            font-size: 12px;
            font-weight: 600;
            background: rgba(59, 130, 246, 0.18);
            color: #93c5fd;
        }
        .btn-sm {
            display: inline-block;
            padding: 5px 10px;
            border-radius: 6px;
            text-decoration: none;
            font-size: 12.5px;
            font-weight: 600;
            border: none;
            cursor: pointer;
            margin-right: 4px;
        }
        .btn-edit { background: var(--success); color: #fff; }
        .btn-detail { background: rgba(59, 130, 246, 0.25); color: #bfdbfe; }
        .btn-del { background: rgba(239, 68, 68, 0.2); color: #fca5a5; }
        .empty { color: var(--muted); padding: 24px 0; text-align: center; }
    </style>
</head>
<body>
<div class="container">
    <div class="topbar">
        <div>
            <h1>🗄️ Cơ Sở Dữ Liệu Dự Án Phụ Đề (SQLite Relational DB)</h1>
            <span style="color:var(--muted);font-size:13px;">Quản lý đồng bộ 3 bảng quan hệ: videos • subtitle_cues • export_history</span>
        </div>
        <a href="index.php" class="btn-back">+ Tải lên Video mới</a>
    </div>

    <?php if ($flashMessage !== ''): ?>
        <div class="toast">✓ <?= htmlspecialchars($flashMessage, ENT_QUOTES, 'UTF-8') ?></div>
    <?php endif; ?>

    <div class="stats-grid">
        <div class="stat-card">
            <div class="stat-label">Tổng Video trong Database</div>
            <div class="stat-val"><?= (int) ($stats['total_videos'] ?? 0) ?></div>
        </div>
        <div class="stat-card">
            <div class="stat-label">Tổng Câu Phụ đề Đã Lưu</div>
            <div class="stat-val"><?= (int) ($stats['total_cues'] ?? 0) ?></div>
        </div>
        <div class="stat-card">
            <div class="stat-label">Nhãn Âm nhạc / Động vật</div>
            <div class="stat-val">
                ♪ <?= (int) ($stats['total_music_tags'] ?? 0) ?> &nbsp;•&nbsp; 🐾 <?= (int) ($stats['total_animal_tags'] ?? 0) ?>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-label">Lượt Xuất Hardsub / Tốc độ TB</div>
            <div class="stat-val">
                <?= (int) ($stats['total_exports'] ?? 0) ?> lượt • <?= htmlspecialchars((string) ($stats['avg_processing_sec'] ?? '0'), ENT_QUOTES, 'UTF-8') ?>s
            </div>
        </div>
    </div>

    <div class="card">
        <h2>Danh sách Dự án Video (`videos`)</h2>
        <?php if (!$apiOnline): ?>
            <div class="empty">Không kết nối được tới dịch vụ Python FastAPI Database ở cổng 8000.</div>
        <?php elseif (empty($projects)): ?>
            <div class="empty">Chưa có dự án nào trong Cơ sở Dữ liệu. Hãy tải video đầu tiên lên để trải nghiệm!</div>
        <?php else: ?>
            <table>
                <thead>
                    <tr>
                        <th>Mã Video</th>
                        <th>Tên tệp gốc</th>
                        <th>Ngôn ngữ</th>
                        <th>Số câu / Nhãn</th>
                        <th>Xử lý AI</th>
                        <th>Xuất Hardsub</th>
                        <th>Cập nhật lúc</th>
                        <th>Thao tác</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($projects as $p): ?>
                        <?php
                            $vCode = (string) ($p['video_code'] ?? '');
                            $vExt = (string) ($p['file_ext'] ?? 'mp4');
                        ?>
                        <tr>
                            <td><code><?= htmlspecialchars($vCode, ENT_QUOTES, 'UTF-8') ?></code></td>
                            <td><?= htmlspecialchars((string) ($p['original_filename'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                            <td><span class="badge"><?= htmlspecialchars((string) ($p['detected_languages'] ?? 'auto'), ENT_QUOTES, 'UTF-8') ?></span></td>
                            <td>
                                <?= (int) ($p['cue_count'] ?? 0) ?> câu
                                (♪<?= (int) ($p['music_event_count'] ?? 0) ?> / 🐾<?= (int) ($p['animal_event_count'] ?? 0) ?>)
                            </td>
                            <td><?= htmlspecialchars((string) ($p['processing_time_sec'] ?? '0'), ENT_QUOTES, 'UTF-8') ?>s</td>
                            <td><?= (int) ($p['hardsub_exports'] ?? 0) ?> lần</td>
                            <td><?= htmlspecialchars((string) ($p['updated_at'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                            <td>
                                <a class="btn-sm btn-edit"
                                   href="editor.php?id=<?= rawurlencode($vCode) ?>&amp;ext=<?= rawurlencode($vExt) ?>">Mở Editor</a>
                                <a class="btn-sm btn-detail"
                                   href="history.php?detail=<?= rawurlencode($vCode) ?>">Chi tiết CSDL</a>
                                <form method="POST" action="history.php" style="display:inline;"
                                      onsubmit="return confirm('Xóa dự án này khỏi Database và thư mục uploads?')">
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="video_code" value="<?= htmlspecialchars($vCode, ENT_QUOTES, 'UTF-8') ?>">
                                    <button type="submit" class="btn-sm btn-del">Xóa</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>

    <?php if (is_array($projectDetail)): ?>
        <div class="card">
            <h2>Chi tiết Bản ghi Bảng `subtitle_cues` &amp; `export_history` — <code><?= htmlspecialchars((string) ($projectDetail['video_code'] ?? ''), ENT_QUOTES, 'UTF-8') ?></code></h2>
            <p style="color:var(--muted);font-size:13px;margin-top:0;">
                Nhật ký xử lý gần nhất:
                <?php foreach (($projectDetail['history'] ?? []) as $h): ?>
                    <span class="badge" style="margin-right:6px;">
                        <?= htmlspecialchars((string) ($h['action_type'] ?? ''), ENT_QUOTES, 'UTF-8') ?> (<?= htmlspecialchars((string) ($h['created_at'] ?? ''), ENT_QUOTES, 'UTF-8') ?>)
                    </span>
                <?php endforeach; ?>
            </p>
            <table>
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Bắt đầu</th>
                        <th>Kết thúc</th>
                        <th>Ngôn ngữ gốc</th>
                        <th>Loại âm thanh</th>
                        <th>Nội dung phụ đề Tiếng Việt</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach (($projectDetail['cues'] ?? []) as $c): ?>
                        <tr>
                            <td><?= (int) ($c['cue_index'] ?? 0) ?></td>
                            <td><code><?= htmlspecialchars((string) ($c['start_time'] ?? ''), ENT_QUOTES, 'UTF-8') ?></code></td>
                            <td><code><?= htmlspecialchars((string) ($c['end_time'] ?? ''), ENT_QUOTES, 'UTF-8') ?></code></td>
                            <td><?= htmlspecialchars((string) ($c['source_lang'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                            <td><span class="badge"><?= htmlspecialchars((string) ($c['event_type'] ?? 'speech'), ENT_QUOTES, 'UTF-8') ?></span></td>
                            <td><?= htmlspecialchars((string) ($c['content_vi'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>
</body>
</html>
