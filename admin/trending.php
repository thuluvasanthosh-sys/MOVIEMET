<?php
// ============================================================
// admin/trending.php — View Count & Trending (ADMIN)
// ============================================================
require_once '../config.php';
requireAdmin();

// ── Period filter ─────────────────────────────────────────────
$period = $_GET['period'] ?? '7'; // days: 7, 30, 90, all
$periodLabel = ['7'=>'Last 7 Days','30'=>'Last 30 Days','90'=>'Last 3 Months','all'=>'All Time'];

// ── Top movies by views ───────────────────────────────────────
$trendingMovies = $conn->query("
    SELECT m.*,
           (SELECT COUNT(*) FROM watchlist WHERE movie_id = m.id) AS wl_count,
           (SELECT COUNT(*) FROM ratings  WHERE movie_id = m.id) AS rating_count,
           (SELECT COUNT(*) FROM reviews  r WHERE r.movie_id = m.id) AS review_count
    FROM movies m
    ORDER BY m.views DESC
    LIMIT 15
");

// ── Category view totals ──────────────────────────────────────
$catViews = $conn->query("
    SELECT category, SUM(views) as total_views, COUNT(*) as movie_count, AVG(rating) as avg_rating
    FROM movies
    GROUP BY category
    ORDER BY total_views DESC
");

// ── Overall stats ─────────────────────────────────────────────
$totalViews    = $conn->query("SELECT SUM(views) as c FROM movies")->fetch_assoc()['c'] ?? 0;
$totalMovies   = $conn->query("SELECT COUNT(*) as c FROM movies")->fetch_assoc()['c'];
$avgViews      = $totalMovies > 0 ? round($totalViews / $totalMovies) : 0;
$topMovie      = $conn->query("SELECT title, views FROM movies ORDER BY views DESC LIMIT 1")->fetch_assoc();
$totalWatchlist= $conn->query("SELECT COUNT(*) as c FROM watchlist")->fetch_assoc()['c'];
$totalRatings  = $conn->query("SELECT COUNT(*) as c FROM ratings")->fetch_assoc()['c'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>View Count & Trending — Admin</title>
    <link rel="stylesheet" href="<?= SITE_URL ?>/css/style.css">
    <style>
        .trend-bar-wrap { display:flex; align-items:center; gap:10px; }
        .trend-bar-outer { flex:1; height:6px; background:var(--border); border-radius:3px; overflow:hidden; }
        .trend-bar-inner { height:100%; border-radius:3px; background:linear-gradient(to right,var(--accent),var(--gold)); }
        .rank-badge { width:28px; height:28px; border-radius:6px; display:flex; align-items:center; justify-content:center; font-weight:700; font-size:12px; flex-shrink:0; }
        .rank-1  { background:rgba(245,158,11,0.2); color:var(--gold); }
        .rank-2  { background:rgba(148,163,184,0.2); color:#94a3b8; }
        .rank-3  { background:rgba(205,127,50,0.2); color:#cd7f32; }
        .rank-n  { background:var(--bg-dark); color:var(--text-dim); }
        .cat-chip { display:inline-flex; align-items:center; gap:6px; background:var(--bg-dark); border:1px solid var(--border); border-radius:8px; padding:10px 16px; min-width:150px; }
        .sparkline { display:flex; align-items:flex-end; gap:2px; height:32px; }
        .spark-bar { width:8px; background:var(--accent); border-radius:2px 2px 0 0; opacity:0.7; }
        .trend-up   { color:#4ade80; font-size:12px; }
        .trend-down { color:var(--accent); font-size:12px; }
    </style>
</head>
<body>
<div class="admin-layout">
    <?php require_once 'includes/sidebar.php'; ?>

    <div class="admin-main">
        <div class="admin-topbar">
            <h1 class="admin-page-title">📈 View Count & Trending</h1>
            <div style="display:flex;gap:8px;align-items:center;">
                <?php foreach (['7'=>'7D','30'=>'30D','90'=>'3M','all'=>'All'] as $v=>$l): ?>
                <a href="?period=<?= $v ?>" class="btn btn-sm <?= $period===$v ? 'btn-primary' : 'btn-outline' ?>"><?= $l ?></a>
                <?php endforeach; ?>
            </div>
        </div>

        <!-- Summary Stats -->
        <div class="stats-grid fade-in">
            <div class="stat-card">
                <div class="stat-icon">👁</div>
                <div class="stat-value"><?= number_format($totalViews) ?></div>
                <div class="stat-label">Total Views</div>
            </div>
            <div class="stat-card">
                <div class="stat-icon">📊</div>
                <div class="stat-value"><?= number_format($avgViews) ?></div>
                <div class="stat-label">Avg Views/Movie</div>
            </div>
            <div class="stat-card">
                <div class="stat-icon">🔥</div>
                <div class="stat-value" style="font-size:14px;line-height:1.3;"><?= $topMovie ? htmlspecialchars(substr($topMovie['title'],0,18)) : '—' ?></div>
                <div class="stat-label">Most Viewed (<?= number_format($topMovie['views'] ?? 0) ?>)</div>
            </div>
            <div class="stat-card">
                <div class="stat-icon">📋</div>
                <div class="stat-value"><?= number_format($totalWatchlist) ?></div>
                <div class="stat-label">Total Watchlist Saves</div>
            </div>
            <div class="stat-card">
                <div class="stat-icon">⭐</div>
                <div class="stat-value"><?= number_format($totalRatings) ?></div>
                <div class="stat-label">Ratings Submitted</div>
            </div>
            <div class="stat-card">
                <div class="stat-icon">🎬</div>
                <div class="stat-value"><?= $totalMovies ?></div>
                <div class="stat-label">Total Movies</div>
            </div>
        </div>

        <!-- Top Movies by Views -->
        <div class="data-table-wrap" style="margin-bottom:24px;">
            <div class="data-table-header">
                <span class="data-table-title">🔥 Top Movies by Views</span>
                <a href="movies.php" class="btn btn-sm btn-outline">Manage Movies</a>
            </div>
            <?php
            $maxViews = null;
            $rows = [];
            while ($m = $trendingMovies->fetch_assoc()) $rows[] = $m;
            $maxViews = $rows[0]['views'] ?? 1;
            ?>
            <table class="data-table">
                <thead>
                    <tr>
                        <th style="width:40px">#</th>
                        <th>Movie</th>
                        <th>Category</th>
                        <th>Views</th>
                        <th>View Bar</th>
                        <th>Rating</th>
                        <th>Saves</th>
                        <th>Reviews</th>
                        <th>Action</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($rows as $i => $m): $rank = $i + 1; ?>
                <tr>
                    <td>
                        <div class="rank-badge <?= $rank<=3 ? 'rank-'.$rank : 'rank-n' ?>">
                            <?= $rank === 1 ? '🥇' : ($rank === 2 ? '🥈' : ($rank === 3 ? '🥉' : $rank)) ?>
                        </div>
                    </td>
                    <td>
                        <div style="display:flex;align-items:center;gap:8px;">
                            <?php if ($m['thumbnail']): ?>
                            <img src="<?= SITE_URL ?>/uploads/images/<?= htmlspecialchars($m['thumbnail']) ?>"
                                 style="width:36px;height:50px;border-radius:4px;object-fit:cover;" alt="">
                            <?php endif; ?>
                            <span style="color:var(--text-white);font-weight:500;"><?= htmlspecialchars($m['title']) ?></span>
                        </div>
                    </td>
                    <td><span class="badge badge-user"><?= htmlspecialchars($m['category']) ?></span></td>
                    <td style="font-weight:700;color:var(--text-white);"><?= number_format($m['views']) ?></td>
                    <td style="min-width:120px;">
                        <div class="trend-bar-wrap">
                            <div class="trend-bar-outer">
                                <div class="trend-bar-inner" style="width:<?= round(($m['views']/$maxViews)*100) ?>%"></div>
                            </div>
                            <span style="font-size:11px;color:var(--text-dim);min-width:36px;text-align:right;">
                                <?= round(($m['views']/$maxViews)*100) ?>%
                            </span>
                        </div>
                    </td>
                    <td style="color:var(--gold);">⭐ <?= number_format($m['rating'],1) ?></td>
                    <td>📋 <?= $m['wl_count'] ?></td>
                    <td>💬 <?= $m['review_count'] ?></td>
                    <td>
                        <a href="<?= SITE_URL ?>/movie.php?id=<?= $m['id'] ?>" target="_blank" class="btn btn-sm btn-outline">View</a>
                    </td>
                </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <!-- Category Breakdown -->
        <div class="data-table-wrap">
            <div class="data-table-header">
                <span class="data-table-title">📂 Views by Category</span>
            </div>
            <?php $maxCatViews = null; $catRows = []; while ($c = $catViews->fetch_assoc()) $catRows[] = $c; $maxCatViews = $catRows[0]['total_views'] ?? 1; ?>
            <div style="padding:20px;display:grid;grid-template-columns:repeat(auto-fill,minmax(280px,1fr));gap:14px;">
                <?php foreach ($catRows as $c): ?>
                <div class="cat-chip">
                    <div style="flex:1;min-width:0;">
                        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:6px;">
                            <span style="font-size:14px;font-weight:600;color:var(--text-white);"><?= htmlspecialchars($c['category']) ?></span>
                            <span style="font-size:13px;color:var(--gold);">⭐ <?= number_format($c['avg_rating'],1) ?></span>
                        </div>
                        <div class="trend-bar-outer" style="margin-bottom:6px;">
                            <div class="trend-bar-inner" style="width:<?= round(($c['total_views']/$maxCatViews)*100) ?>%"></div>
                        </div>
                        <div style="display:flex;justify-content:space-between;font-size:11px;color:var(--text-dim);">
                            <span>👁 <?= number_format($c['total_views']) ?> views</span>
                            <span>🎬 <?= $c['movie_count'] ?> movies</span>
                        </div>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
</div>
</body>
</html>
