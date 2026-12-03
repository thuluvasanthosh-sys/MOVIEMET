<?php
// ============================================================
// dashboard.php — User Dashboard
// ============================================================
require_once 'config.php';
requireLogin();

$userId = $_SESSION['user_id'];

// ── Fetch user info ───────────────────────────────────────────
$uStmt = $conn->prepare("SELECT * FROM users WHERE id = ? LIMIT 1");
$uStmt->bind_param('i', $userId);
$uStmt->execute();
$user = $uStmt->get_result()->fetch_assoc();

// ── Watchlist count ───────────────────────────────────────────
$wlCount = $conn->prepare("SELECT COUNT(*) as c FROM watchlist WHERE user_id = ?");
$wlCount->bind_param('i', $userId);
$wlCount->execute();
$watchlistCount = $wlCount->get_result()->fetch_assoc()['c'];

// ── Recent watchlist ──────────────────────────────────────────
$recentWl = $conn->prepare("
    SELECT m.*, w.added_at FROM movies m
    JOIN watchlist w ON m.id = w.movie_id
    WHERE w.user_id = ?
    ORDER BY w.added_at DESC LIMIT 6
");
$recentWl->bind_param('i', $userId);
$recentWl->execute();
$recentMovies = $recentWl->get_result();

// ── Rating count ──────────────────────────────────────────────
$rCount = $conn->prepare("SELECT COUNT(*) as c FROM ratings WHERE user_id = ?");
$rCount->bind_param('i', $userId);
$rCount->execute();
$ratingCount = $rCount->get_result()->fetch_assoc()['c'];

// ── Total movies available ────────────────────────────────────
$totalMovies = $conn->query("SELECT COUNT(*) as c FROM movies")->fetch_assoc()['c'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard — Moviemate</title>
    <link rel="stylesheet" href="<?= SITE_URL ?>/css/style.css">
</head>
<body>
<?php require_once 'includes/navbar.php'; ?>

<div class="dashboard-header">
    <div class="dash-welcome">Welcome back,</div>
    <div class="dash-title"><?= htmlspecialchars($user['username']) ?> <span>&#128075;</span></div>

    <!-- Stats Row -->
    <div class="stats-grid fade-in" style="max-width:700px;">
        <div class="stat-card">
            <div class="stat-icon">&#127916;</div>
            <div class="stat-value"><?= $totalMovies ?></div>
            <div class="stat-label">Movies Available</div>
        </div>
        <div class="stat-card">
            <div class="stat-icon">&#9776;</div>
            <div class="stat-value"><?= $watchlistCount ?></div>
            <div class="stat-label">In Watchlist</div>
        </div>
        <div class="stat-card">
            <div class="stat-icon">&#11088;</div>
            <div class="stat-value"><?= $ratingCount ?></div>
            <div class="stat-label">Movies Rated</div>
        </div>
        <div class="stat-card">
            <div class="stat-icon">&#128100;</div>
            <div class="stat-value"><?= strtoupper($user['role']) ?></div>
            <div class="stat-label">Account Type</div>
        </div>
    </div>
</div>

<!-- Account Info -->
<section class="section" style="padding-top:32px;">
    <div style="display:grid;grid-template-columns:1fr 1fr;gap:24px;max-width:800px;">
        <div style="background:var(--bg-card);border:1px solid var(--border);border-radius:var(--radius-lg);padding:24px;">
            <h3 style="font-size:16px;font-weight:600;color:var(--text-white);margin-bottom:16px;">Account Details</h3>
            <div style="display:flex;flex-direction:column;gap:12px;">
                <div>
                    <div style="font-size:11px;color:var(--text-dim);text-transform:uppercase;letter-spacing:0.5px;margin-bottom:3px;">Username</div>
                    <div style="font-size:14px;color:var(--text-light);"><?= htmlspecialchars($user['username']) ?></div>
                </div>
                <div>
                    <div style="font-size:11px;color:var(--text-dim);text-transform:uppercase;letter-spacing:0.5px;margin-bottom:3px;">Email</div>
                    <div style="font-size:14px;color:var(--text-light);"><?= htmlspecialchars($user['email']) ?></div>
                </div>
                <div>
                    <div style="font-size:11px;color:var(--text-dim);text-transform:uppercase;letter-spacing:0.5px;margin-bottom:3px;">Member Since</div>
                    <div style="font-size:14px;color:var(--text-light);"><?= date('F j, Y', strtotime($user['created_at'])) ?></div>
                </div>
                <div>
                    <div style="font-size:11px;color:var(--text-dim);text-transform:uppercase;letter-spacing:0.5px;margin-bottom:3px;">Role</div>
                    <span class="badge badge-<?= $user['role'] ?>"><?= $user['role'] ?></span>
                </div>
            </div>
        </div>

        <div style="background:var(--bg-card);border:1px solid var(--border);border-radius:var(--radius-lg);padding:24px;">
            <h3 style="font-size:16px;font-weight:600;color:var(--text-white);margin-bottom:16px;">Quick Actions</h3>
            <div style="display:flex;flex-direction:column;gap:10px;">
                <a href="<?= SITE_URL ?>/movies.php" class="btn btn-primary">&#127916; Browse Movies</a>
                <a href="<?= SITE_URL ?>/watchlist.php" class="btn btn-secondary">&#9776; My Watchlist</a>
                <?php if (isAdmin()): ?>
                <a href="<?= SITE_URL ?>/admin/index.php" class="btn btn-outline">&#9881; Admin Panel</a>
                <?php endif; ?>
                <a href="<?= SITE_URL ?>/logout.php" class="btn btn-secondary" style="color:#f87171;">&#10004; Logout</a>
            </div>
        </div>
    </div>
</section>

<!-- Recent Watchlist -->
<?php if ($recentMovies && $recentMovies->num_rows > 0): ?>
<section class="section" style="padding-top:0;">
    <div class="section-header">
        <h2 class="section-title">&#9776; Recent <span>Watchlist</span></h2>
        <a href="<?= SITE_URL ?>/watchlist.php" class="section-link">View All &#8594;</a>
    </div>
    <div class="movie-grid">
        <?php while ($m = $recentMovies->fetch_assoc()):
            $thumb = $m['thumbnail'] ? SITE_URL . '/uploads/images/' . htmlspecialchars($m['thumbnail']) : '';
        ?>
        <div class="movie-card" onclick="window.location='movie.php?id=<?= $m['id'] ?>'">
            <div class="movie-card-thumb">
                <?php if ($thumb): ?>
                    <img src="<?= $thumb ?>" alt="<?= htmlspecialchars($m['title']) ?>" loading="lazy">
                <?php else: ?>
                    <div class="no-thumb"><span class="thumb-icon">&#127909;</span><span><?= htmlspecialchars($m['title']) ?></span></div>
                <?php endif; ?>
                <div class="movie-card-rating">&#11088; <?= number_format($m['rating'],1) ?></div>
            </div>
            <div class="movie-card-body">
                <div class="movie-card-title"><?= htmlspecialchars($m['title']) ?></div>
                <div class="movie-card-meta">
                    <span class="movie-card-cat"><?= htmlspecialchars($m['category']) ?></span>
                </div>
            </div>
        </div>
        <?php endwhile; ?>
    </div>
</section>
<?php endif; ?>

<?php require_once 'includes/footer.php'; ?>
</body>
</html>
