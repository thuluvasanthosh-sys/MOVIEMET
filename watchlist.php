<?php
// ============================================================
// watchlist.php — User Watchlist / My List
// ============================================================
require_once 'config.php';
requireLogin();

$userId = $_SESSION['user_id'];

// ── Fetch watchlist with movie details ────────────────────────
$stmt = $conn->prepare("
    SELECT m.*, w.added_at, w.id as wl_id
    FROM movies m
    JOIN watchlist w ON m.id = w.movie_id
    WHERE w.user_id = ?
    ORDER BY w.added_at DESC
");
$stmt->bind_param('i', $userId);
$stmt->execute();
$movies = $stmt->get_result();
$count = $movies->num_rows;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Watchlist — Moviemate</title>
    <link rel="stylesheet" href="<?= SITE_URL ?>/css/style.css">
</head>
<body>
<?php require_once 'includes/navbar.php'; ?>
<div style="height: 50px;"></div>
<div class="movies-header fade-in" style="padding:calc(var(--nav-height)+32px) 5% 24px;">
    <h1 style="font-family:var(--font-display);font-size:38px;letter-spacing:2px;">
        My <span style="color:var(--accent)">Watchlist</span>
    </h1>
    <p style="color:var(--text-muted);font-size:14px;margin-top:8px;">
        <?= $count ?> movie<?= $count !== 1 ? 's' : '' ?> saved
    </p>
</div>

<section class="section" style="padding-top:0;">
    <?php if ($count > 0): ?>
    <div class="movie-grid large">
        <?php while ($m = $movies->fetch_assoc()):
            $thumb = $m['thumbnail'] ? SITE_URL . '/uploads/images/' . htmlspecialchars($m['thumbnail']) : '';
        ?>
        <div class="movie-card fade-in" id="movie-<?= $m['id'] ?>" onclick="window.location='movie.php?id=<?= $m['id'] ?>'">
            <div class="movie-card-thumb">
                <?php if ($thumb): ?>
                    <img src="<?= $thumb ?>" alt="<?= htmlspecialchars($m['title']) ?>" loading="lazy">
                <?php else: ?>
                    <div class="no-thumb"><span class="thumb-icon">&#127909;</span><span><?= htmlspecialchars($m['title']) ?></span></div>
                <?php endif; ?>
                <div class="movie-card-rating">&#11088; <?= number_format($m['rating'], 1) ?></div>
                <div class="movie-card-overlay">
                    <div class="overlay-actions">
                        <a href="movie.php?id=<?= $m['id'] ?>" class="btn btn-primary btn-sm" onclick="event.stopPropagation()">&#9654; Play</a>
                        <button class="btn btn-secondary btn-sm added"
                                onclick="event.stopPropagation(); removeFromWatchlist(<?= $m['id'] ?>)">
                            &#10007; Remove
                        </button>
                    </div>
                </div>
            </div>
            <div class="movie-card-body">
                <div class="movie-card-title"><?= htmlspecialchars($m['title']) ?></div>
                <div class="movie-card-meta">
                    <span class="movie-card-cat"><?= htmlspecialchars($m['category']) ?></span>
                    <?php if ($m['year']): ?><span><?= $m['year'] ?></span><?php endif; ?>
                </div>
                <div style="font-size:11px;color:var(--text-dim);margin-top:4px;">
                    Added <?= date('M j, Y', strtotime($m['added_at'])) ?>
                </div>
            </div>
        </div>
        <?php endwhile; ?>
    </div>
    <?php else: ?>
    <div class="empty-state">
        <div class="empty-icon">&#9776;</div>
        <h3>Your watchlist is empty</h3>
        <p>Browse movies and add them to your list to watch later.</p>
        <a href="<?= SITE_URL ?>/movies.php" class="btn btn-primary" style="margin-top:20px;">&#127916; Browse Movies</a>
    </div>
    <?php endif; ?>
</section>

<?php require_once 'includes/footer.php'; ?>

<script>
function removeFromWatchlist(movieId) {
    if (!confirm('Remove this movie from your watchlist?')) return;
    var xhr = new XMLHttpRequest();
    xhr.open('POST', '<?= SITE_URL ?>/ajax/watchlist.php', true);
    xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
    xhr.onload = function() {
        if (xhr.status === 200) {
            var res = JSON.parse(xhr.responseText);
            if (res.success && !res.added) {
                var el = document.getElementById('movie-' + movieId);
                if (el) {
                    el.style.transition = 'opacity 0.3s, transform 0.3s';
                    el.style.opacity = '0';
                    el.style.transform = 'scale(0.9)';
                    setTimeout(function() { el.remove(); }, 300);
                }
                showToast('Removed from watchlist', 'info');
            }
        }
    };
    xhr.send('movie_id=' + movieId);
}
</script>
</body>
</html>
