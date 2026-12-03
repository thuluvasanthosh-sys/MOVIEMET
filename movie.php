<?php
// ============================================================
// movie.php — Movie Detail & Video Player Page
// ============================================================
require_once 'config.php';

$id = (int)($_GET['id'] ?? 0);
if (!$id) redirect(SITE_URL . '/movies.php');

// ── Fetch movie ───────────────────────────────────────────────
$stmt = $conn->prepare("SELECT * FROM movies WHERE id = ? LIMIT 1");
$stmt->bind_param('i', $id);
$stmt->execute();
$movie = $stmt->get_result()->fetch_assoc();

if (!$movie) {
    redirect(SITE_URL . '/movies.php');
}

// ── Increment view count ──────────────────────────────────────
$conn->query("UPDATE movies SET views = views + 1 WHERE id = $id");

// ── Watchlist status ──────────────────────────────────────────
$inWatchlist = false;
if (isLoggedIn()) {
    $wl = $conn->prepare("SELECT id FROM watchlist WHERE user_id = ? AND movie_id = ?");
    $wl->bind_param('ii', $_SESSION['user_id'], $id);
    $wl->execute();
    $inWatchlist = $wl->get_result()->num_rows > 0;
}

// ── User rating ───────────────────────────────────────────────
$userRating = 0;
if (isLoggedIn()) {
    $rq = $conn->prepare("SELECT score FROM ratings WHERE user_id = ? AND movie_id = ?");
    $rq->bind_param('ii', $_SESSION['user_id'], $id);
    $rq->execute();
    $rr = $rq->get_result()->fetch_assoc();
    if ($rr) $userRating = (int)$rr['score'];
}

// ── Related Movies ────────────────────────────────────────────
$rel = $conn->prepare("SELECT * FROM movies WHERE category = ? AND id != ? ORDER BY rating DESC LIMIT 6");
$rel->bind_param('si', $movie['category'], $id);
$rel->execute();
$related = $rel->get_result();

$thumb     = $movie['thumbnail'] ? SITE_URL . '/uploads/images/' . htmlspecialchars($movie['thumbnail']) : '';
$videoPath = $movie['video_path'] ? SITE_URL . '/uploads/videos/' . htmlspecialchars($movie['video_path']) : '';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($movie['title']) ?> — Moviemate</title>
    <link rel="stylesheet" href="<?= SITE_URL ?>/css/style.css">
    <style>
        body { padding-top: 0; }
        .related-section { padding: 40px 5% 60px; }
        .related-grid { display:grid; grid-template-columns: repeat(auto-fill, minmax(160px,1fr)); gap:14px; }
        .rating-stars { display:flex; gap:4px; margin-top:8px; }
        .star-btn {
            background:none; border:none; cursor:pointer;
            font-size:24px; color:var(--border); transition:color 0.2s;
            padding: 2px;
        }
        .star-btn.active, .star-btn.hovered { color: var(--gold); }
    </style>
</head>
<body>
<?php require_once 'includes/navbar.php'; ?>

<!-- ── Movie Hero ─────────────────────────────────────────── -->
<div class="movie-detail-hero">
    <?php if ($thumb): ?>
    <div style="position:absolute;inset:0;background:url('<?= $thumb ?>') center top/cover no-repeat;opacity:0.12;"></div>
    <div style="position:absolute;inset:0;background:linear-gradient(to top,var(--bg-dark) 0%,rgba(20,20,20,0.8) 40%,transparent 100%);"></div>
    <?php endif; ?>

    <!-- Poster -->
    <div class="movie-poster fade-in">
        <?php if ($thumb): ?>
            <img src="<?= $thumb ?>" alt="<?= htmlspecialchars($movie['title']) ?>">
        <?php else: ?>
            <div style="aspect-ratio:2/3;background:var(--bg-card);display:flex;align-items:center;justify-content:center;font-size:48px;color:var(--text-dim);">&#127909;</div>
        <?php endif; ?>
    </div>

    <!-- Info -->
    <div class="movie-info fade-in-d1">
        <div style="display:flex;align-items:center;gap:8px;margin-bottom:12px;">
            <span class="hero-badge">&#127909; Movie</span>
            <?php if ($movie['featured']): ?><span class="hero-badge">&#11088; Featured</span><?php endif; ?>
        </div>
        <h1 class="movie-detail-title"><?= htmlspecialchars($movie['title']) ?></h1>

        <div class="movie-detail-meta">
            <span class="meta-tag cat">&#127916; <?= htmlspecialchars($movie['category']) ?></span>
            <?php if ($movie['rating']): ?>
            <span class="meta-tag rating">&#11088; <?= number_format($movie['rating'], 1) ?>/10</span>
            <?php endif; ?>
            <?php if ($movie['year']):   ?><span class="meta-tag">&#128197; <?= $movie['year'] ?></span><?php endif; ?>
            <?php if ($movie['duration']): ?><span class="meta-tag">&#9203; <?= htmlspecialchars($movie['duration']) ?></span><?php endif; ?>
            <?php if ($movie['views']): ?><span class="meta-tag">&#128065; <?= number_format($movie['views']) ?> views</span><?php endif; ?>
        </div>

        <p class="movie-desc"><?= nl2br(htmlspecialchars($movie['description'])) ?></p>

        <!-- Actions -->
        <div class="movie-actions">
            <?php if (isLoggedIn()): ?>
                <?php if ($videoPath): ?>
                <a href="#player" class="btn btn-primary btn-lg" onclick="scrollToPlayer()">
                    &#9654; Watch Now
                </a>
                <?php else: ?>
                <button class="btn btn-primary btn-lg" onclick="showToast('No video file uploaded yet.','error')">
                    &#9654; Watch Now
                </button>
                <?php endif; ?>
                <button id="wlBtn"
                        class="btn btn-secondary <?= $inWatchlist ? 'watchlist-btn added' : '' ?>"
                        onclick="toggleWatchlist(<?= $id ?>, this)">
                    <?= $inWatchlist ? '&#10004; In My List' : '+ My List' ?>
                </button>
            <?php else: ?>
                <a href="<?= SITE_URL ?>/login.php" class="btn btn-primary btn-lg">
                    &#9654; Sign In to Watch
                </a>
                <a href="<?= SITE_URL ?>/register.php" class="btn btn-secondary">
                    Create Account
                </a>
            <?php endif; ?>
        </div>

        <!-- Star Rating (logged-in users) -->
        <?php if (isLoggedIn()): ?>
        <div style="margin-top:24px;">
            <div style="font-size:12px;color:var(--text-muted);margin-bottom:6px;letter-spacing:0.5px;text-transform:uppercase;font-weight:600;">Rate this movie</div>
            <div class="rating-stars" id="starRow">
                <?php for ($s = 1; $s <= 5; $s++): ?>
                <button class="star-btn <?= $userRating >= $s ? 'active' : '' ?>"
                        data-score="<?= $s ?>"
                        onmouseover="hoverStar(<?= $s ?>)"
                        onmouseout="resetStars()"
                        onclick="rateMovie(<?= $s ?>)">&#11088;</button>
                <?php endfor; ?>
            </div>
            <div id="ratingMsg" style="font-size:12px;color:var(--text-muted);margin-top:6px;">
                <?= $userRating ? "Your rating: $userRating/5" : 'Click to rate' ?>
            </div>
        </div>
        <?php endif; ?>
    </div>
</div>

<!-- ── Video Player ────────────────────────────────────────── -->
<div class="video-section" id="player">
    <?php if (isLoggedIn()): ?>
        <?php if ($videoPath): ?>
        <div class="video-container">
            <video controls controlsList="nodownload" preload="metadata" poster="<?= $thumb ?>">
                <source src="<?= $videoPath ?>" type="video/mp4">
                <source src="<?= $videoPath ?>" type="video/webm">
                <source src="<?= $videoPath ?>" type="video/ogg">
                Your browser does not support the HTML5 video player.
            </video>
        </div>
        <?php else: ?>
        <div class="video-container">
            <div class="video-placeholder">
                <div class="play-icon">&#9654;</div>
                <h3 style="color:var(--text-muted);font-size:16px;margin-top:8px;">Video Coming Soon</h3>
                <p style="font-size:13px;">The video file hasn't been uploaded yet. Check back later!</p>
            </div>
        </div>
        <?php endif; ?>
    <?php else: ?>
    <div class="video-container">
        <div class="video-placeholder">
            <div class="play-icon">&#128274;</div>
            <h3 style="margin-top:14px;color:var(--text-light);">Sign in to Watch</h3>
            <p style="font-size:13px;max-width:320px;">Create a free account or sign in to stream this movie.</p>
            <div style="display:flex;gap:12px;margin-top:20px;">
                <a href="<?= SITE_URL ?>/login.php" class="btn btn-primary">Sign In</a>
                <a href="<?= SITE_URL ?>/register.php" class="btn btn-secondary">Register Free</a>
            </div>
        </div>
    </div>
    <?php endif; ?>
</div>

<!-- ── Related Movies ─────────────────────────────────────── -->
<?php if ($related && $related->num_rows > 0): ?>
<section class="related-section">
    <div class="section-header">
        <h2 class="section-title">More <span><?= htmlspecialchars($movie['category']) ?></span> Movies</h2>
    </div>
    <div class="related-grid">
        <?php while ($rm = $related->fetch_assoc()):
            $rThumb = $rm['thumbnail'] ? SITE_URL . '/uploads/images/' . htmlspecialchars($rm['thumbnail']) : '';
        ?>
        <div class="movie-card" onclick="window.location='movie.php?id=<?= $rm['id'] ?>'">
            <div class="movie-card-thumb">
                <?php if ($rThumb): ?>
                    <img src="<?= $rThumb ?>" alt="<?= htmlspecialchars($rm['title']) ?>" loading="lazy">
                <?php else: ?>
                    <div class="no-thumb"><span class="thumb-icon">&#127909;</span><span><?= htmlspecialchars($rm['title']) ?></span></div>
                <?php endif; ?>
                <div class="movie-card-rating">&#11088; <?= number_format($rm['rating'], 1) ?></div>
            </div>
            <div class="movie-card-body">
                <div class="movie-card-title"><?= htmlspecialchars($rm['title']) ?></div>
                <div class="movie-card-meta">
                    <span class="movie-card-cat"><?= htmlspecialchars($rm['category']) ?></span>
                    <?php if ($rm['year']): ?><span><?= $rm['year'] ?></span><?php endif; ?>
                </div>
            </div>
        </div>
        <?php endwhile; ?>
    </div>
</section>
<?php endif; ?>

<?php require_once 'includes/footer.php'; ?>

<script>
function scrollToPlayer() {
    document.getElementById('player').scrollIntoView({ behavior: 'smooth', block: 'start' });
}

// Watchlist toggle
function toggleWatchlist(movieId, btn) {
    <?php if (!isLoggedIn()): ?>
    window.location.href = '<?= SITE_URL ?>/login.php'; return;
    <?php endif; ?>
    var xhr = new XMLHttpRequest();
    xhr.open('POST', '<?= SITE_URL ?>/ajax/watchlist.php', true);
    xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
    xhr.onload = function() {
        if (xhr.status === 200) {
            var res = JSON.parse(xhr.responseText);
            if (res.success) {
                btn.classList.toggle('added', res.added);
                btn.innerHTML = res.added ? '&#10004; In My List' : '+ My List';
                showToast(res.added ? 'Added to watchlist!' : 'Removed from watchlist', res.added ? 'success' : 'info');
            }
        }
    };
    xhr.send('movie_id=' + movieId);
}

// Star rating
var currentRating = <?= $userRating ?>;
function hoverStar(score) {
    document.querySelectorAll('.star-btn').forEach(function(s) {
        s.classList.toggle('hovered', parseInt(s.dataset.score) <= score);
    });
}
function resetStars() {
    document.querySelectorAll('.star-btn').forEach(function(s) {
        s.classList.remove('hovered');
    });
}
function rateMovie(score) {
    var xhr = new XMLHttpRequest();
    xhr.open('POST', '<?= SITE_URL ?>/ajax/rate.php', true);
    xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
    xhr.onload = function() {
        if (xhr.status === 200) {
            var res = JSON.parse(xhr.responseText);
            if (res.success) {
                currentRating = score;
                document.querySelectorAll('.star-btn').forEach(function(s) {
                    s.classList.toggle('active', parseInt(s.dataset.score) <= score);
                });
                document.getElementById('ratingMsg').textContent = 'Your rating: ' + score + '/5';
                showToast('Rating saved!', 'success');
            }
        }
    };
    xhr.send('movie_id=<?= $id ?>&score=' + score);
}
</script>
</body>
</html>
