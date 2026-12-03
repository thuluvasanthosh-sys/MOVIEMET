<?php
// ============================================================
// index.php — Moviemate Homepage
// ============================================================
require_once 'config.php';

// ── Fetch Featured Movie for Hero ─────────────────────────────
$heroQuery = "SELECT * FROM movies WHERE featured = 1 ORDER BY RAND() LIMIT 1";
$heroResult = $conn->query($heroQuery);
$heroMovie = $heroResult ? $heroResult->fetch_assoc() : null;

// ── Fetch Featured Movies Row ─────────────────────────────────
$featuredQuery = "SELECT * FROM movies WHERE featured = 1 ORDER BY rating DESC LIMIT 8";
$featuredResult = $conn->query($featuredQuery);

// ── Fetch Latest Movies ───────────────────────────────────────
$latestQuery = "SELECT * FROM movies ORDER BY created_at DESC LIMIT 12";
$latestResult = $conn->query($latestQuery);

// ── Fetch Top Rated ───────────────────────────────────────────
$topQuery = "SELECT * FROM movies ORDER BY rating DESC LIMIT 8";
$topResult = $conn->query($topQuery);

// ── Get watchlist IDs for logged-in user ──────────────────────
$watchlistIds = [];
if (isLoggedIn()) {
    $wlq = $conn->prepare("SELECT movie_id FROM watchlist WHERE user_id = ?");
    $wlq->bind_param('i', $_SESSION['user_id']);
    $wlq->execute();
    $wlr = $wlq->get_result();
    while ($row = $wlr->fetch_assoc()) {
        $watchlistIds[] = $row['movie_id'];
    }
}

// ── Helper: render a movie card ───────────────────────────────
function renderMovieCard($movie, $watchlistIds = [], $badge = '') {
    $inWl = in_array($movie['id'], $watchlistIds);
    $thumb = $movie['thumbnail'] ? SITE_URL . '/uploads/images/' . htmlspecialchars($movie['thumbnail']) : '';
    $title = htmlspecialchars($movie['title']);
    $cat   = htmlspecialchars($movie['category']);
    $year  = $movie['year'] ? htmlspecialchars($movie['year']) : '';
    $rating = $movie['rating'] ? number_format($movie['rating'], 1) : 'N/A';
    $id = (int)$movie['id'];
    ?>
    <div class="movie-card fade-in" onclick="window.location='<?= SITE_URL ?>/movie.php?id=<?= $id ?>'">
        <div class="movie-card-thumb">
            <?php if ($thumb): ?>
                <img src="<?= $thumb ?>" alt="<?= $title ?>" loading="lazy">
            <?php else: ?>
                <div class="no-thumb">
                    <span class="thumb-icon">&#127909;</span>
                    <span><?= $title ?></span>
                </div>
            <?php endif; ?>
            <?php if ($badge): ?>
                <div class="movie-card-badge"><?= $badge ?></div>
            <?php endif; ?>
            <div class="movie-card-rating">&#11088; <?= $rating ?></div>
            <div class="movie-card-overlay">
                <div class="overlay-actions">
                    <a href="<?= SITE_URL ?>/movie.php?id=<?= $id ?>" class="btn btn-primary btn-sm" onclick="event.stopPropagation()">
                        &#9654; Play
                    </a>
                    <?php if (isLoggedIn()): ?>
                    <button class="btn btn-secondary btn-sm watchlist-toggle <?= $inWl ? 'added' : '' ?>"
                            data-id="<?= $id ?>"
                            onclick="event.stopPropagation(); toggleWatchlist(<?= $id ?>, this)">
                        <?= $inWl ? '&#10004; Saved' : '+ List' ?>
                    </button>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        <div class="movie-card-body">
            <div class="movie-card-title" title="<?= $title ?>"><?= $title ?></div>
            <div class="movie-card-meta">
                <span class="movie-card-cat"><?= $cat ?></span>
                <?php if ($year): ?><span><?= $year ?></span><?php endif; ?>
            </div>
        </div>
    </div>
    <?php
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Moviemate — Stream Movies Online</title>
    <link rel="stylesheet" href="<?= SITE_URL ?>/css/style.css">
</head>
<body>

<!-- Loading Screen -->
<div class="loading-screen">
    <div class="loading-logo">MOVIEMATE</div>
</div>

<?php require_once 'includes/navbar.php'; ?>

<!-- ── HERO SECTION ─────────────────────────────────────── -->
<?php if ($heroMovie): ?>
<section class="hero">
    <div class="hero-bg">
        <?php if ($heroMovie['thumbnail']): ?>
        <div class="hero-bg-image" style="background-image:url('<?= SITE_URL ?>/uploads/images/<?= htmlspecialchars($heroMovie['thumbnail']) ?>')"></div>
        <?php endif; ?>
        <div class="hero-gradient"></div>
        <div class="hero-gradient-left"></div>
    </div>
    <div class="hero-content fade-in">
        <div class="hero-badge">&#11088; Featured</div>
        <h1 class="hero-title"><?= htmlspecialchars($heroMovie['title']) ?></h1>
        <div class="hero-meta">
            <span class="rating">&#11088; <?= number_format($heroMovie['rating'], 1) ?></span>
            <?php if ($heroMovie['year']): ?><span><?= $heroMovie['year'] ?></span><?php endif; ?>
            <?php if ($heroMovie['duration']): ?><span><?= htmlspecialchars($heroMovie['duration']) ?></span><?php endif; ?>
            <span class="movie-card-cat"><?= htmlspecialchars($heroMovie['category']) ?></span>
        </div>
        <p class="hero-desc">
            <?= htmlspecialchars(substr($heroMovie['description'], 0, 200)) ?>
            <?= strlen($heroMovie['description']) > 200 ? '...' : '' ?>
        </p>
        <div class="hero-actions">
            <a href="<?= SITE_URL ?>/movie.php?id=<?= $heroMovie['id'] ?>" class="btn btn-primary btn-lg">
                &#9654; Play Now
            </a>
            <a href="<?= SITE_URL ?>/movie.php?id=<?= $heroMovie['id'] ?>" class="btn btn-secondary btn-lg">
                &#8505; More Info
            </a>
            <?php if (isLoggedIn()): ?>
            <button class="btn btn-outline watchlist-toggle <?= in_array($heroMovie['id'], $watchlistIds) ? 'added' : '' ?>"
                    data-id="<?= $heroMovie['id'] ?>"
                    onclick="toggleWatchlist(<?= $heroMovie['id'] ?>, this)">
                <?= in_array($heroMovie['id'], $watchlistIds) ? '&#10004; In List' : '+ My List' ?>
            </button>
            <?php endif; ?>
        </div>
    </div>
</section>
<?php endif; ?>

<!-- ── FEATURED MOVIES ──────────────────────────────────── -->
<?php if ($featuredResult && $featuredResult->num_rows > 0): ?>
<section class="section" style="padding-top: 32px;">
    <div class="section-header">
        <h2 class="section-title">&#127381; <span>Featured</span> Movies</h2>
        <a href="<?= SITE_URL ?>/movies.php" class="section-link">View All &#8594;</a>
    </div>
    <div class="movie-grid">
        <?php while ($m = $featuredResult->fetch_assoc()): renderMovieCard($m, $watchlistIds, 'Featured'); endwhile; ?>
    </div>
</section>
<?php endif; ?>

<!-- ── TOP RATED ─────────────────────────────────────────── -->
<?php if ($topResult && $topResult->num_rows > 0): ?>
<section class="section">
    <div class="section-header">
        <h2 class="section-title">&#11088; Top <span>Rated</span></h2>
        <a href="<?= SITE_URL ?>/movies.php?sort=rating" class="section-link">See More &#8594;</a>
    </div>
    <div class="movie-grid">
        <?php while ($m = $topResult->fetch_assoc()): renderMovieCard($m, $watchlistIds); endwhile; ?>
    </div>
</section>
<?php endif; ?>

<!-- ── LATEST MOVIES ─────────────────────────────────────── -->
<?php if ($latestResult && $latestResult->num_rows > 0): ?>
<section class="section">
    <div class="section-header">
        <h2 class="section-title">&#127381; <span>Latest</span> Arrivals</h2>
        <a href="<?= SITE_URL ?>/movies.php?sort=latest" class="section-link">Browse All &#8594;</a>
    </div>
    <div class="movie-grid">
        <?php while ($m = $latestResult->fetch_assoc()): renderMovieCard($m, $watchlistIds, 'New'); endwhile; ?>
    </div>
</section>
<?php endif; ?>

<?php require_once 'includes/footer.php'; ?>

<script>
// Watchlist toggle — AJAX
function toggleWatchlist(movieId, btn) {
    <?php if (!isLoggedIn()): ?>
        window.location.href = '<?= SITE_URL ?>/login.php';
        return;
    <?php endif; ?>

    var xhr = new XMLHttpRequest();
    xhr.open('POST', '<?= SITE_URL ?>/ajax/watchlist.php', true);
    xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
    xhr.onload = function() {
        if (xhr.status === 200) {
            var res = JSON.parse(xhr.responseText);
            if (res.success) {
                btn.classList.toggle('added', res.added);
                if (res.added) {
                    btn.innerHTML = btn.tagName === 'BUTTON' && btn.classList.contains('btn-outline') ? '&#10004; In List' : '&#10004; Saved';
                    showToast('Added to your watchlist!', 'success');
                } else {
                    btn.innerHTML = btn.tagName === 'BUTTON' && btn.classList.contains('btn-outline') ? '+ My List' : '+ List';
                    showToast('Removed from watchlist', 'info');
                }
            }
        }
    };
    xhr.send('movie_id=' + movieId);
}
</script>
</body>
</html>
