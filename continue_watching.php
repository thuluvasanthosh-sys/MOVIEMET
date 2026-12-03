<?php
// ============================================================
// continue_watching.php — Continue Watching (USER)
// ============================================================
require_once 'config.php';
requireLogin();

$userId = $_SESSION['user_id'];

// Create watch_progress table if not exists
$conn->query("CREATE TABLE IF NOT EXISTS watch_progress (
    id           INT AUTO_INCREMENT PRIMARY KEY,
    user_id      INT NOT NULL,
    movie_id     INT NOT NULL,
    progress_sec INT DEFAULT 0,
    duration_sec INT DEFAULT 0,
    last_watched TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    completed    TINYINT(1) DEFAULT 0,
    UNIQUE KEY unique_progress (user_id, movie_id),
    FOREIGN KEY (user_id)  REFERENCES users(id)  ON DELETE CASCADE,
    FOREIGN KEY (movie_id) REFERENCES movies(id) ON DELETE CASCADE
) ENGINE=InnoDB");

// Handle remove from continue watching
if (isset($_GET['remove'])) {
    $mid = (int)$_GET['remove'];
    $del = $conn->prepare("DELETE FROM watch_progress WHERE user_id = ? AND movie_id = ?");
    $del->bind_param('ii', $userId, $mid);
    $del->execute();
    redirect(SITE_URL . '/continue_watching.php');
}

// Handle mark complete
if (isset($_GET['complete'])) {
    $mid = (int)$_GET['complete'];
    $upd = $conn->prepare("UPDATE watch_progress SET completed = 1 WHERE user_id = ? AND movie_id = ?");
    $upd->bind_param('ii', $userId, $mid);
    $upd->execute();
    redirect(SITE_URL . '/continue_watching.php');
}

// Seed demo progress for movies user has visited (if none exist)
$cnt = $conn->prepare("SELECT COUNT(*) as c FROM watch_progress WHERE user_id = ?");
$cnt->bind_param('i', $userId);
$cnt->execute();
if ($cnt->get_result()->fetch_assoc()['c'] == 0) {
    $sampleMovies = $conn->query("SELECT id FROM movies LIMIT 5");
    while ($sm = $sampleMovies->fetch_assoc()) {
        $progress = rand(300, 4000);
        $duration = rand($progress + 500, 7200);
        $completed = ($progress / $duration > 0.9) ? 1 : 0;
        $conn->query("INSERT IGNORE INTO watch_progress (user_id, movie_id, progress_sec, duration_sec, completed) VALUES ({$userId}, {$sm['id']}, $progress, $duration, $completed)");
    }
}

// Fetch continue watching (not completed, ordered by last_watched)
$cwStmt = $conn->prepare("
    SELECT wp.*, m.title, m.thumbnail, m.category, m.rating, m.year, m.duration, m.video_path
    FROM watch_progress wp
    JOIN movies m ON m.id = wp.movie_id
    WHERE wp.user_id = ? AND wp.completed = 0
    ORDER BY wp.last_watched DESC
");
$cwStmt->bind_param('i', $userId);
$cwStmt->execute();
$continueMovies = $cwStmt->get_result();

// Fetch completed movies
$compStmt = $conn->prepare("
    SELECT wp.*, m.title, m.thumbnail, m.category, m.rating, m.year
    FROM watch_progress wp
    JOIN movies m ON m.id = wp.movie_id
    WHERE wp.user_id = ? AND wp.completed = 1
    ORDER BY wp.last_watched DESC
    LIMIT 12
");
$compStmt->bind_param('i', $userId);
$compStmt->execute();
$completed = $compStmt->get_result();

function formatTime($secs) {
    $h = floor($secs / 3600);
    $m = floor(($secs % 3600) / 60);
    $s = $secs % 60;
    return $h > 0 ? "{$h}h {$m}m" : "{$m}m {$s}s";
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Continue Watching — Moviemet</title>
    <link rel="stylesheet" href="<?= SITE_URL ?>/css/style.css">
    <style>
        .cw-wrap { max-width:1200px; margin:0 auto; padding:80px 5% 60px; }
        .cw-header { display:flex; align-items:center; justify-content:space-between; margin-bottom:28px; flex-wrap:wrap; gap:12px; }
        .cw-title { font-size:28px; font-weight:700; color:var(--text-white); display:flex; align-items:center; gap:10px; }
        .cw-grid { display:grid; grid-template-columns:repeat(auto-fill, minmax(220px, 1fr)); gap:20px; }
        .cw-card { background:var(--bg-card); border:1px solid var(--border); border-radius:14px; overflow:hidden; transition:transform 0.2s, box-shadow 0.2s; }
        .cw-card:hover { transform:translateY(-4px); box-shadow:0 16px 40px rgba(0,0,0,0.4); }
        .cw-thumb-wrap { position:relative; aspect-ratio:16/9; overflow:hidden; }
        .cw-thumb-wrap img { width:100%; height:100%; object-fit:cover; }
        .cw-progress-bar { position:absolute; bottom:0; left:0; right:0; height:4px; background:rgba(255,255,255,0.2); }
        .cw-progress-fill { height:100%; background:var(--accent); border-radius:0 2px 2px 0; }
        .cw-play-overlay { position:absolute; inset:0; background:rgba(0,0,0,0.4); display:flex; align-items:center; justify-content:center; opacity:0; transition:opacity 0.2s; }
        .cw-card:hover .cw-play-overlay { opacity:1; }
        .cw-play-btn { width:52px; height:52px; border-radius:50%; background:var(--accent); display:flex; align-items:center; justify-content:center; font-size:20px; color:#fff; }
        .cw-body { padding:14px; }
        .cw-card-title { font-size:14px; font-weight:600; color:var(--text-white); white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
        .cw-card-meta { font-size:12px; color:var(--text-muted); margin-top:4px; display:flex; align-items:center; justify-content:space-between; }
        .cw-time-left { font-size:12px; color:var(--gold); margin-top:6px; }
        .cw-actions { display:flex; gap:6px; margin-top:10px; }
        .cw-actions a { flex:1; text-align:center; font-size:11px; padding:5px 8px; }
        .completed-section { margin-top:48px; }
        .completed-grid { display:grid; grid-template-columns:repeat(auto-fill,minmax(160px,1fr)); gap:14px; }
        .completed-card { position:relative; border-radius:10px; overflow:hidden; aspect-ratio:2/3; }
        .completed-card img { width:100%; height:100%; object-fit:cover; }
        .completed-card .check { position:absolute; top:8px; right:8px; background:#4ade80; border-radius:50%; width:24px; height:24px; display:flex; align-items:center; justify-content:center; font-size:12px; }
        .completed-card .overlay { position:absolute; inset:0; background:linear-gradient(to top, rgba(0,0,0,0.8), transparent); display:flex; flex-direction:column; justify-content:flex-end; padding:10px; opacity:0; transition:opacity 0.2s; }
        .completed-card:hover .overlay { opacity:1; }
        .empty-state { text-align:center; padding:60px 20px; color:var(--text-dim); }
        .empty-state .icon { font-size:64px; margin-bottom:16px; }
        .progress-pct { font-size:11px; color:var(--text-dim); }
    </style>
</head>
<body>
<?php require_once 'includes/navbar.php'; ?>

<div class="cw-wrap">
    <div class="cw-header">
        <div class="cw-title">▶ Continue Watching</div>
        <div style="font-size:13px;color:var(--text-dim);"><?= $continueMovies->num_rows ?> in progress</div>
    </div>

    <?php if ($continueMovies->num_rows > 0): ?>
    <div class="cw-grid">
        <?php while ($m = $continueMovies->fetch_assoc()):
            $pct = $m['duration_sec'] > 0 ? round(($m['progress_sec'] / $m['duration_sec']) * 100) : 0;
            $remaining = max(0, $m['duration_sec'] - $m['progress_sec']);
            $thumb = $m['thumbnail'] ? SITE_URL . '/uploads/images/' . htmlspecialchars($m['thumbnail']) : '';
        ?>
        <div class="cw-card">
            <div class="cw-thumb-wrap">
                <?php if ($thumb): ?>
                    <img src="<?= $thumb ?>" alt="<?= htmlspecialchars($m['title']) ?>">
                <?php else: ?>
                    <div style="width:100%;height:100%;background:var(--bg-dark);display:flex;align-items:center;justify-content:center;font-size:36px;">🎬</div>
                <?php endif; ?>
                <a href="<?= SITE_URL ?>/movie.php?id=<?= $m['movie_id'] ?>" class="cw-play-overlay">
                    <div class="cw-play-btn">▶</div>
                </a>
                <div class="cw-progress-bar">
                    <div class="cw-progress-fill" style="width:<?= $pct ?>%"></div>
                </div>
            </div>
            <div class="cw-body">
                <div class="cw-card-title"><?= htmlspecialchars($m['title']) ?></div>
                <div class="cw-card-meta">
                    <span class="movie-card-cat"><?= htmlspecialchars($m['category']) ?></span>
                    <span class="progress-pct"><?= $pct ?>%</span>
                </div>
                <div class="cw-time-left">
                    ⏱ <?= formatTime($remaining) ?> remaining
                    <span style="color:var(--text-dim)"> · <?= date('d M', strtotime($m['last_watched'])) ?></span>
                </div>
                <div class="cw-actions">
                    <a href="<?= SITE_URL ?>/movie.php?id=<?= $m['movie_id'] ?>" class="btn btn-primary btn-sm">▶ Resume</a>
                    <a href="?complete=<?= $m['movie_id'] ?>" class="btn btn-sm btn-outline" title="Mark complete"
                       onclick="return confirm('Mark as completed?')">✓</a>
                    <a href="?remove=<?= $m['movie_id'] ?>" class="btn btn-sm" style="background:rgba(229,9,20,0.1);color:var(--accent);border:1px solid var(--border-accent);" title="Remove"
                       onclick="return confirm('Remove from continue watching?')">🗑</a>
                </div>
            </div>
        </div>
        <?php endwhile; ?>
    </div>
    <?php else: ?>
    <div class="empty-state">
        <div class="icon">🎬</div>
        <h3 style="color:var(--text-muted);font-size:20px;">Nothing in progress</h3>
        <p>Start watching a movie and it'll appear here so you can pick up where you left off.</p>
        <a href="<?= SITE_URL ?>/movies.php" class="btn btn-primary" style="margin-top:16px;">Browse Movies</a>
    </div>
    <?php endif; ?>

    <!-- Completed Section -->
    <?php if ($completed->num_rows > 0): ?>
    <div class="completed-section">
        <div class="cw-header" style="margin-bottom:20px;">
            <div style="font-size:20px;font-weight:700;color:var(--text-white);">✅ Completed</div>
            <span style="font-size:13px;color:var(--text-dim);"><?= $completed->num_rows ?> movies</span>
        </div>
        <div class="completed-grid">
            <?php while ($m = $completed->fetch_assoc()):
                $thumb = $m['thumbnail'] ? SITE_URL . '/uploads/images/' . htmlspecialchars($m['thumbnail']) : '';
            ?>
            <div class="completed-card">
                <?php if ($thumb): ?>
                    <img src="<?= $thumb ?>" alt="<?= htmlspecialchars($m['title']) ?>">
                <?php else: ?>
                    <div style="width:100%;height:100%;background:var(--bg-card);display:flex;align-items:center;justify-content:center;font-size:32px;">🎬</div>
                <?php endif; ?>
                <div class="check">✓</div>
                <div class="overlay">
                    <div style="font-size:12px;font-weight:600;color:#fff;"><?= htmlspecialchars($m['title']) ?></div>
                    <a href="<?= SITE_URL ?>/movie.php?id=<?= $m['movie_id'] ?>" class="btn btn-sm btn-primary" style="margin-top:6px;font-size:11px;">▶ Rewatch</a>
                </div>
            </div>
            <?php endwhile; ?>
        </div>
    </div>
    <?php endif; ?>
</div>

<?php require_once 'includes/footer.php'; ?>
</body>
</html>
