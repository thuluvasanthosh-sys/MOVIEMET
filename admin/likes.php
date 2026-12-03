<?php
// ============================================================
// admin/likes.php — Likes & Dislikes Monitoring (ADMIN)
// ============================================================
require_once '../config.php';
requireAdmin();

// Create likes/dislikes table if not exists
$conn->query("CREATE TABLE IF NOT EXISTS movie_likes (
    id         INT AUTO_INCREMENT PRIMARY KEY,
    user_id    INT NOT NULL,
    movie_id   INT NOT NULL,
    type       ENUM('like','dislike') NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY unique_reaction (user_id, movie_id),
    FOREIGN KEY (user_id)  REFERENCES users(id)  ON DELETE CASCADE,
    FOREIGN KEY (movie_id) REFERENCES movies(id) ON DELETE CASCADE
) ENGINE=InnoDB");

// Seed demo data if empty
$cnt = $conn->query("SELECT COUNT(*) as c FROM movie_likes")->fetch_assoc()['c'];
if ($cnt == 0) {
    $movies = $conn->query("SELECT id FROM movies LIMIT 10");
    $users  = $conn->query("SELECT id FROM users LIMIT 20");
    $uids = [];
    while ($u = $users->fetch_assoc()) $uids[] = $u['id'];
    while ($m = $movies->fetch_assoc()) {
        foreach ($uids as $uid) {
            $type = rand(0,4) > 0 ? 'like' : 'dislike'; // 80% likes
            $conn->query("INSERT IGNORE INTO movie_likes (user_id,movie_id,type) VALUES ($uid,{$m['id']},'$type')");
        }
    }
}

// ── Filters ───────────────────────────────────────────────────
$sortBy  = sanitize($_GET['sort'] ?? 'likes');
$period  = sanitize($_GET['period'] ?? 'all');
$search  = sanitize($_GET['q'] ?? '');
$page    = max(1,(int)($_GET['page'] ?? 1));
$perPage = 15;
$offset  = ($page-1)*$perPage;

$dateFilter = '';
if ($period === '7')  $dateFilter = "AND ml.created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)";
if ($period === '30') $dateFilter = "AND ml.created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)";

$searchFilter = '';
if ($search) {
    $s = $conn->real_escape_string($search);
    $searchFilter = "AND m.title LIKE '%$s%'";
}

$orderBy = match($sortBy) {
    'dislikes'  => 'dislikes DESC',
    'ratio'     => '(likes / GREATEST(likes+dislikes,1)) DESC',
    'total'     => '(likes+dislikes) DESC',
    default     => 'likes DESC',
};

// Movies with likes/dislikes
$moviesQ = $conn->query("
    SELECT m.id, m.title, m.thumbnail, m.category, m.rating,
           SUM(CASE WHEN ml.type='like' THEN 1 ELSE 0 END) as likes,
           SUM(CASE WHEN ml.type='dislike' THEN 1 ELSE 0 END) as dislikes,
           COUNT(ml.id) as total_reactions
    FROM movies m
    LEFT JOIN movie_likes ml ON ml.movie_id = m.id $dateFilter
    WHERE 1=1 $searchFilter
    GROUP BY m.id
    HAVING (likes > 0 OR dislikes > 0)
    ORDER BY $orderBy
    LIMIT $perPage OFFSET $offset
");

$totalMovies = $conn->query("
    SELECT COUNT(DISTINCT m.id) as c
    FROM movies m
    LEFT JOIN movie_likes ml ON ml.movie_id=m.id $dateFilter
    WHERE 1=1 $searchFilter
")->fetch_assoc()['c'];
$totalPages = ceil($totalMovies/$perPage);

// Overall stats
$overallLikes    = $conn->query("SELECT COUNT(*) as c FROM movie_likes WHERE type='like'")->fetch_assoc()['c'];
$overallDislikes = $conn->query("SELECT COUNT(*) as c FROM movie_likes WHERE type='dislike'")->fetch_assoc()['c'];
$totalReactions  = $overallLikes + $overallDislikes;
$likeRatio       = $totalReactions > 0 ? round(($overallLikes/$totalReactions)*100) : 0;
$topLiked        = $conn->query("SELECT m.title, COUNT(*) as c FROM movie_likes ml JOIN movies m ON ml.movie_id=m.id WHERE ml.type='like' GROUP BY ml.movie_id ORDER BY c DESC LIMIT 1")->fetch_assoc();
$topDisliked     = $conn->query("SELECT m.title, COUNT(*) as c FROM movie_likes ml JOIN movies m ON ml.movie_id=m.id WHERE ml.type='dislike' GROUP BY ml.movie_id ORDER BY c DESC LIMIT 1")->fetch_assoc();

// Recent activity feed
$recentActivity = $conn->query("
    SELECT ml.*, u.username, m.title as movie_title
    FROM movie_likes ml
    JOIN users u ON ml.user_id=u.id
    JOIN movies m ON ml.movie_id=m.id
    ORDER BY ml.created_at DESC LIMIT 15
");
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Likes & Dislikes — Admin</title>
    <link rel="stylesheet" href="<?= SITE_URL ?>/css/style.css">
    <style>
        .ratio-bar { display:flex; height:8px; border-radius:4px; overflow:hidden; background:var(--border); }
        .like-fill { background:#4ade80; }
        .dislike-fill { background:var(--accent); }
        .reaction-pill { display:inline-flex; align-items:center; gap:4px; padding:3px 10px; border-radius:20px; font-size:12px; font-weight:600; }
        .pill-like    { background:rgba(74,222,128,.15); color:#4ade80; border:1px solid rgba(74,222,128,.3); }
        .pill-dislike { background:rgba(229,9,20,.15);   color:var(--accent); border:1px solid var(--border-accent); }
        .activity-item { display:flex; align-items:center; gap:10px; padding:10px 0; border-bottom:1px solid var(--border); }
        .activity-item:last-child { border-bottom:none; }
        .sort-link { color:var(--text-muted); font-size:12px; text-decoration:none; padding:3px 8px; border-radius:4px; }
        .sort-link.active { color:var(--accent); background:rgba(229,9,20,.08); font-weight:600; }
        .search-box { background:var(--bg-dark); border:1px solid var(--border); border-radius:8px; padding:7px 12px; color:var(--text-white); font-size:13px; outline:none; }
        .search-box:focus { border-color:var(--accent); }
    </style>
</head>
<body>
<div class="admin-layout">
    <?php require_once 'includes/sidebar.php'; ?>
    <div class="admin-main">
        <div class="admin-topbar">
            <h1 class="admin-page-title">👍 Likes &amp; Dislikes Monitoring</h1>
            <div style="display:flex;gap:6px;">
                <?php foreach (['all'=>'All Time','7'=>'7 Days','30'=>'30 Days'] as $v=>$l): ?>
                <a href="?period=<?=$v?>&sort=<?=$sortBy?>" class="btn btn-sm <?= $period===$v?'btn-primary':'btn-outline' ?>"><?=$l?></a>
                <?php endforeach; ?>
            </div>
        </div>

        <!-- Stats -->
        <div class="stats-grid fade-in" style="margin-bottom:24px;">
            <div class="stat-card">
                <div class="stat-icon">👍</div>
                <div class="stat-value" style="color:#4ade80"><?= number_format($overallLikes) ?></div>
                <div class="stat-label">Total Likes</div>
            </div>
            <div class="stat-card">
                <div class="stat-icon">👎</div>
                <div class="stat-value" style="color:var(--accent)"><?= number_format($overallDislikes) ?></div>
                <div class="stat-label">Total Dislikes</div>
            </div>
            <div class="stat-card">
                <div class="stat-icon">📊</div>
                <div class="stat-value"><?= $likeRatio ?>%</div>
                <div class="stat-label">Like Ratio</div>
            </div>
            <div class="stat-card">
                <div class="stat-icon">🔥</div>
                <div class="stat-value" style="font-size:13px;line-height:1.3;"><?= $topLiked ? htmlspecialchars(substr($topLiked['title'],0,16)) : '—' ?></div>
                <div class="stat-label">Most Liked (<?= $topLiked['c'] ?? 0 ?>)</div>
            </div>
            <div class="stat-card">
                <div class="stat-icon">📉</div>
                <div class="stat-value" style="font-size:13px;line-height:1.3;"><?= $topDisliked ? htmlspecialchars(substr($topDisliked['title'],0,16)) : '—' ?></div>
                <div class="stat-label">Most Disliked (<?= $topDisliked['c'] ?? 0 ?>)</div>
            </div>
            <div class="stat-card">
                <div class="stat-icon">💬</div>
                <div class="stat-value"><?= number_format($totalReactions) ?></div>
                <div class="stat-label">Total Reactions</div>
            </div>
        </div>

        <!-- Overall Ratio Bar -->
        <div class="data-table-wrap" style="margin-bottom:24px; padding:20px;">
            <div style="font-size:14px;font-weight:600;color:var(--text-white);margin-bottom:10px;">Overall Like / Dislike Ratio</div>
            <div class="ratio-bar" style="height:14px;border-radius:7px;">
                <div class="like-fill" style="width:<?= $likeRatio ?>%;transition:width 1s;"></div>
                <div class="dislike-fill" style="width:<?= 100-$likeRatio ?>%;"></div>
            </div>
            <div style="display:flex;justify-content:space-between;margin-top:6px;font-size:12px;">
                <span style="color:#4ade80;">👍 <?= $likeRatio ?>% Likes (<?= number_format($overallLikes) ?>)</span>
                <span style="color:var(--accent);">👎 <?= 100-$likeRatio ?>% Dislikes (<?= number_format($overallDislikes) ?>)</span>
            </div>
        </div>

        <div style="display:grid;grid-template-columns:1fr 340px;gap:20px;align-items:start;">
            <!-- Main Table -->
            <div class="data-table-wrap">
                <div class="data-table-header" style="flex-wrap:wrap;gap:10px;">
                    <span class="data-table-title">Movies Breakdown</span>
                    <form method="GET" style="display:flex;gap:8px;align-items:center;">
                        <input type="hidden" name="period" value="<?= $period ?>">
                        <input type="text" name="q" class="search-box" placeholder="Search movie..." value="<?= htmlspecialchars($search) ?>">
                        <button type="submit" class="btn btn-sm btn-primary">🔍</button>
                    </form>
                </div>
                <!-- Sort Links -->
                <div style="padding:10px 20px;display:flex;gap:4px;border-bottom:1px solid var(--border);">
                    <span style="font-size:12px;color:var(--text-dim);margin-right:6px;">Sort:</span>
                    <a href="?sort=likes&period=<?=$period?>&q=<?=urlencode($search)?>" class="sort-link <?= $sortBy==='likes'?'active':'' ?>">👍 Likes</a>
                    <a href="?sort=dislikes&period=<?=$period?>&q=<?=urlencode($search)?>" class="sort-link <?= $sortBy==='dislikes'?'active':'' ?>">👎 Dislikes</a>
                    <a href="?sort=total&period=<?=$period?>&q=<?=urlencode($search)?>" class="sort-link <?= $sortBy==='total'?'active':'' ?>">📊 Total</a>
                    <a href="?sort=ratio&period=<?=$period?>&q=<?=urlencode($search)?>" class="sort-link <?= $sortBy==='ratio'?'active':'' ?>">📈 Ratio</a>
                </div>
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>Movie</th>
                            <th>👍 Likes</th>
                            <th>👎 Dislikes</th>
                            <th>Ratio Bar</th>
                            <th>%</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php if ($moviesQ && $moviesQ->num_rows > 0):
                        $i = $offset;
                        while ($m = $moviesQ->fetch_assoc()):
                            $i++;
                            $total = max(1, $m['likes'] + $m['dislikes']);
                            $likePct = round(($m['likes']/$total)*100);
                    ?>
                    <tr>
                        <td style="color:var(--text-dim);font-size:12px;"><?= $i ?></td>
                        <td>
                            <div style="display:flex;align-items:center;gap:8px;">
                                <?php if ($m['thumbnail']): ?>
                                <img src="<?=SITE_URL?>/uploads/images/<?=htmlspecialchars($m['thumbnail'])?>" style="width:32px;height:44px;object-fit:cover;border-radius:4px;" alt="">
                                <?php endif; ?>
                                <div>
                                    <div style="font-size:13px;color:var(--text-white);font-weight:500;"><?= htmlspecialchars($m['title']) ?></div>
                                    <div style="font-size:11px;color:var(--text-dim);"><?= htmlspecialchars($m['category']) ?></div>
                                </div>
                            </div>
                        </td>
                        <td style="color:#4ade80;font-weight:700;"><?= number_format($m['likes']) ?></td>
                        <td style="color:var(--accent);font-weight:700;"><?= number_format($m['dislikes']) ?></td>
                        <td style="min-width:100px;">
                            <div class="ratio-bar" style="height:6px;">
                                <div class="like-fill" style="width:<?=$likePct?>%"></div>
                                <div class="dislike-fill" style="width:<?=100-$likePct?>%"></div>
                            </div>
                        </td>
                        <td style="font-size:12px;color:var(--text-muted);"><?=$likePct?>%</td>
                    </tr>
                    <?php endwhile; else: ?>
                        <tr><td colspan="6" style="text-align:center;padding:40px;color:var(--text-dim);">No reaction data found.</td></tr>
                    <?php endif; ?>
                    </tbody>
                </table>
                <!-- Pagination -->
                <?php if ($totalPages > 1): ?>
                <div style="padding:14px 20px;display:flex;gap:6px;justify-content:center;">
                    <?php for($p=1;$p<=$totalPages;$p++): ?>
                    <a href="?page=<?=$p?>&sort=<?=$sortBy?>&period=<?=$period?>&q=<?=urlencode($search)?>" class="btn btn-sm <?=$p===$page?'btn-primary':'btn-outline'?>"><?=$p?></a>
                    <?php endfor; ?>
                </div>
                <?php endif; ?>
            </div>

            <!-- Activity Feed -->
            <div class="data-table-wrap" style="padding:0;">
                <div class="data-table-header" style="border-radius:14px 14px 0 0;">
                    <span class="data-table-title">⚡ Recent Activity</span>
                </div>
                <div style="padding:0 16px 16px;">
                    <?php if ($recentActivity && $recentActivity->num_rows > 0):
                        while ($a = $recentActivity->fetch_assoc()):
                    ?>
                    <div class="activity-item">
                        <div style="width:30px;height:30px;background:var(--accent);border-radius:6px;display:flex;align-items:center;justify-content:center;font-size:12px;font-weight:700;flex-shrink:0;"><?= strtoupper(substr($a['username'],0,1)) ?></div>
                        <div style="flex:1;min-width:0;">
                            <div style="font-size:12px;color:var(--text-white);">
                                <strong><?= htmlspecialchars($a['username']) ?></strong>
                                <span class="reaction-pill <?= $a['type']==='like'?'pill-like':'pill-dislike' ?>" style="margin:0 4px;">
                                    <?= $a['type']==='like'?'👍':'👎' ?> <?= $a['type'] ?>d
                                </span>
                            </div>
                            <div style="font-size:11px;color:var(--text-muted);white-space:nowrap;overflow:hidden;text-overflow:ellipsis;"><?= htmlspecialchars($a['movie_title']) ?></div>
                        </div>
                        <div style="font-size:10px;color:var(--text-dim);flex-shrink:0;"><?= date('d M', strtotime($a['created_at'])) ?></div>
                    </div>
                    <?php endwhile; else: ?>
                    <div style="padding:30px;text-align:center;color:var(--text-dim);font-size:13px;">No recent activity.</div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>
</body>
</html>
