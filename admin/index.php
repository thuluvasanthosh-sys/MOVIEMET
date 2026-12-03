<?php
// ============================================================
// admin/index.php — Admin Dashboard
// ============================================================
require_once '../config.php';
requireAdmin();

// ── Statistics ────────────────────────────────────────────────
$totalUsers    = $conn->query("SELECT COUNT(*) as c FROM users WHERE role = 'user'")->fetch_assoc()['c'];
$totalAdmins   = $conn->query("SELECT COUNT(*) as c FROM users WHERE role = 'admin'")->fetch_assoc()['c'];
$totalMovies   = $conn->query("SELECT COUNT(*) as c FROM movies")->fetch_assoc()['c'];
$totalViews    = $conn->query("SELECT SUM(views) as c FROM movies")->fetch_assoc()['c'] ?? 0;
$totalWl       = $conn->query("SELECT COUNT(*) as c FROM watchlist")->fetch_assoc()['c'];
$totalRatings  = $conn->query("SELECT COUNT(*) as c FROM ratings")->fetch_assoc()['c'];
$featuredCount = $conn->query("SELECT COUNT(*) as c FROM movies WHERE featured = 1")->fetch_assoc()['c'];

// ── Category breakdown ────────────────────────────────────────
$catStats = $conn->query("SELECT category, COUNT(*) as count FROM movies GROUP BY category ORDER BY count DESC");

// ── Latest movies ─────────────────────────────────────────────
$latestMovies = $conn->query("SELECT * FROM movies ORDER BY created_at DESC LIMIT 5");

// ── Latest users ─────────────────────────────────────────────
$latestUsers = $conn->query("SELECT * FROM users ORDER BY created_at DESC LIMIT 5");

// ── Top rated ─────────────────────────────────────────────────
$topRated = $conn->query("SELECT * FROM movies ORDER BY rating DESC LIMIT 5");
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Dashboard — Moviemate</title>
    <link rel="stylesheet" href="<?= SITE_URL ?>/css/style.css">
</head>
<body>
<div class="admin-layout">

    <!-- Sidebar -->
    <?php require_once 'includes/sidebar.php'; ?>

    <!-- Main Content -->
    <div class="admin-main">
        <div class="admin-topbar">
            <h1 class="admin-page-title">Dashboard</h1>
            <div style="display:flex;gap:10px;align-items:center;">
                <span style="font-size:13px;color:var(--text-muted);">&#128100; <?= htmlspecialchars($_SESSION['username']) ?></span>
                <a href="<?= SITE_URL ?>/logout.php" class="btn btn-sm btn-outline">Logout</a>
            </div>
        </div>

        <!-- Stats Grid -->
        <div class="stats-grid fade-in">
            <div class="stat-card">
                <div class="stat-icon">&#128100;</div>
                <div class="stat-value"><?= $totalUsers ?></div>
                <div class="stat-label">Total Users</div>
            </div>
            <div class="stat-card">
                <div class="stat-icon">&#127916;</div>
                <div class="stat-value"><?= $totalMovies ?></div>
                <div class="stat-label">Total Movies</div>
            </div>
            <div class="stat-card">
                <div class="stat-icon">&#128065;</div>
                <div class="stat-value"><?= number_format($totalViews) ?></div>
                <div class="stat-label">Total Views</div>
            </div>
            <div class="stat-card">
                <div class="stat-icon">&#9776;</div>
                <div class="stat-value"><?= $totalWl ?></div>
                <div class="stat-label">Watchlist Saves</div>
            </div>
            <div class="stat-card">
                <div class="stat-icon">&#11088;</div>
                <div class="stat-value"><?= $totalRatings ?></div>
                <div class="stat-label">Ratings Given</div>
            </div>
            <div class="stat-card">
                <div class="stat-icon">&#127381;</div>
                <div class="stat-value"><?= $featuredCount ?></div>
                <div class="stat-label">Featured Movies</div>
            </div>
        </div>

        <div style="display:grid;grid-template-columns:1fr 1fr;gap:24px;margin-bottom:24px;">
            <!-- Latest Movies -->
            <div class="data-table-wrap">
                <div class="data-table-header">
                    <span class="data-table-title">&#127916; Recent Movies</span>
                    <a href="movies.php" class="btn btn-sm btn-outline">View All</a>
                </div>
                <table class="data-table">
                    <thead><tr><th>Title</th><th>Category</th><th>Rating</th></tr></thead>
                    <tbody>
                    <?php while ($m = $latestMovies->fetch_assoc()): ?>
                    <tr>
                        <td><a href="movies.php?edit=<?= $m['id'] ?>" style="color:var(--text-light);"><?= htmlspecialchars($m['title']) ?></a></td>
                        <td><span class="badge badge-user"><?= htmlspecialchars($m['category']) ?></span></td>
                        <td style="color:var(--gold);">&#11088; <?= number_format($m['rating'],1) ?></td>
                    </tr>
                    <?php endwhile; ?>
                    </tbody>
                </table>
            </div>

            <!-- Latest Users -->
            <div class="data-table-wrap">
                <div class="data-table-header">
                    <span class="data-table-title">&#128100; Recent Users</span>
                    <a href="users.php" class="btn btn-sm btn-outline">View All</a>
                </div>
                <table class="data-table">
                    <thead><tr><th>Username</th><th>Role</th><th>Joined</th></tr></thead>
                    <tbody>
                    <?php while ($u = $latestUsers->fetch_assoc()): ?>
                    <tr>
                        <td style="color:var(--text-light);"><?= htmlspecialchars($u['username']) ?></td>
                        <td><span class="badge badge-<?= $u['role'] ?>"><?= $u['role'] ?></span></td>
                        <td><?= date('M j', strtotime($u['created_at'])) ?></td>
                    </tr>
                    <?php endwhile; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Category Breakdown -->
        <div class="data-table-wrap">
            <div class="data-table-header">
                <span class="data-table-title">&#127916; Movies by Category</span>
            </div>
            <div style="padding:20px;display:flex;flex-wrap:wrap;gap:10px;">
                <?php while ($cs = $catStats->fetch_assoc()): ?>
                <div style="background:var(--bg-dark);border:1px solid var(--border);border-radius:8px;padding:12px 20px;min-width:120px;text-align:center;">
                    <div style="font-size:20px;font-weight:700;color:var(--accent);"><?= $cs['count'] ?></div>
                    <div style="font-size:12px;color:var(--text-muted);margin-top:2px;"><?= htmlspecialchars($cs['category']) ?></div>
                </div>
                <?php endwhile; ?>
            </div>
        </div>
    </div>
</div>
</body>
</html>
