<?php
// ============================================================
// movies.php — Browse / Search / Filter Movies
// ============================================================
require_once 'config.php';

// ── Params ────────────────────────────────────────────────────
$search   = sanitize($_GET['search']   ?? '');
$category = sanitize($_GET['category'] ?? '');
$sort     = sanitize($_GET['sort']     ?? 'latest');
$page     = max(1, (int)($_GET['page'] ?? 1));
$perPage  = 16;
$offset   = ($page - 1) * $perPage;

// ── Build WHERE clause ────────────────────────────────────────
$whereParts = [];
$params     = [];
$types      = '';

if ($search !== '') {
    $whereParts[] = "(title LIKE ? OR description LIKE ? OR category LIKE ?)";
    $like = "%$search%";
    $params = array_merge($params, [$like, $like, $like]);
    $types .= 'sss';
}
if ($category !== '') {
    $whereParts[] = "category = ?";
    $params[] = $category;
    $types .= 's';
}

$where = $whereParts ? 'WHERE ' . implode(' AND ', $whereParts) : '';

// ── Sort ──────────────────────────────────────────────────────
$orderBy = match($sort) {
    'rating'  => 'ORDER BY rating DESC',
    'title'   => 'ORDER BY title ASC',
    'year'    => 'ORDER BY year DESC',
    default   => 'ORDER BY created_at DESC',
};

// ── Count total ───────────────────────────────────────────────
$countSql = "SELECT COUNT(*) as total FROM movies $where";
$countStmt = $conn->prepare($countSql);
if ($params) { $countStmt->bind_param($types, ...$params); }
$countStmt->execute();
$total = $countStmt->get_result()->fetch_assoc()['total'];
$totalPages = ceil($total / $perPage);

// ── Fetch movies ──────────────────────────────────────────────
$sql = "SELECT * FROM movies $where $orderBy LIMIT ? OFFSET ?";
$allParams = array_merge($params, [$perPage, $offset]);
$allTypes  = $types . 'ii';
$stmt = $conn->prepare($sql);
$stmt->bind_param($allTypes, ...$allParams);
$stmt->execute();
$movies = $stmt->get_result();

// ── Watchlist IDs ─────────────────────────────────────────────
$watchlistIds = [];
if (isLoggedIn()) {
    $wlq = $conn->prepare("SELECT movie_id FROM watchlist WHERE user_id = ?");
    $wlq->bind_param('i', $_SESSION['user_id']);
    $wlq->execute();
    $wlr = $wlq->get_result();
    while ($row = $wlr->fetch_assoc()) $watchlistIds[] = $row['movie_id'];
}

$categories = getCategories();

// ── Build URL helper ──────────────────────────────────────────
function buildUrl($params_override = []) {
    $params = [
        'search'   => $_GET['search']   ?? '',
        'category' => $_GET['category'] ?? '',
        'sort'     => $_GET['sort']     ?? 'latest',
        'page'     => $_GET['page']     ?? 1,
    ];
    $params = array_merge($params, $params_override);
    $params = array_filter($params, fn($v) => $v !== '' && $v !== null);
    return 'movies.php?' . http_build_query($params);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $search ? "Search: $search" : ($category ? "$category Movies" : 'All Movies') ?> — Moviemate</title>
    <link rel="stylesheet" href="<?= SITE_URL ?>/css/style.css">
    <style>
        .movies-header { padding: calc(var(--nav-height) + 32px) 5% 24px; }
        .movies-header h1 { font-family: var(--font-display); font-size: 38px; letter-spacing: 2px; }
        .movies-controls {
            display: flex; align-items: center; justify-content: space-between;
            flex-wrap: wrap; gap: 12px;
            padding: 0 5% 20px;
        }
        .sort-select {
            background: var(--bg-card); border: 1px solid var(--border);
            color: var(--text-light); padding: 8px 14px; border-radius: 6px;
            font-size: 13px; cursor: pointer; outline: none;
        }
        .result-count { font-size: 13px; color: var(--text-muted); }
    </style>
</head>
<body>
<?php require_once 'includes/navbar.php'; ?>

<div class="movies-header fade-in">
    <?php if ($search): ?>
        <h1>Search: <span style="color:var(--accent)"><?= $search ?></span></h1>
        <p style="color:var(--text-muted);font-size:14px;margin-top:8px;">
            <?= $total ?> result<?= $total !== 1 ? 's' : '' ?> found
        </p>
    <?php elseif ($category): ?>
        <h1><?= $category ?> <span style="color:var(--accent)">Movies</span></h1>
    <?php else: ?>
        <h1>All <span style="color:var(--accent)">Movies</span></h1>
    <?php endif; ?>
</div>

<!-- Category Filter Tabs -->
<div class="cat-filter">
    <button class="cat-btn <?= $category === '' ? 'active' : '' ?>"
            onclick="filterCat('')">All</button>
    <?php foreach ($categories as $cat): ?>
    <button class="cat-btn <?= $category === $cat ? 'active' : '' ?>"
            onclick="filterCat('<?= $cat ?>')"><?= $cat ?></button>
    <?php endforeach; ?>
</div>

<!-- Controls Bar -->
<div class="movies-controls">
    <span class="result-count"><?= $total ?> movie<?= $total !== 1 ? 's' : '' ?></span>
    <div style="display:flex;gap:10px;align-items:center;">
        <span style="font-size:12px;color:var(--text-dim)">Sort by:</span>
        <select class="sort-select" onchange="sortMovies(this.value)">
            <option value="latest"  <?= $sort === 'latest'  ? 'selected' : '' ?>>Latest</option>
            <option value="rating"  <?= $sort === 'rating'  ? 'selected' : '' ?>>Top Rated</option>
            <option value="title"   <?= $sort === 'title'   ? 'selected' : '' ?>>A–Z</option>
            <option value="year"    <?= $sort === 'year'    ? 'selected' : '' ?>>Year</option>
        </select>
    </div>
</div>

<!-- Movie Grid -->
<div class="section" style="padding-top:0;">
    <?php if ($movies && $movies->num_rows > 0): ?>
    <div class="movie-grid large">
        <?php while ($m = $movies->fetch_assoc()):
            $inWl = in_array($m['id'], $watchlistIds);
            $thumb = $m['thumbnail'] ? SITE_URL . '/uploads/images/' . htmlspecialchars($m['thumbnail']) : '';
        ?>
        <div class="movie-card fade-in" onclick="window.location='movie.php?id=<?= $m['id'] ?>'">
            <div class="movie-card-thumb">
                <?php if ($thumb): ?>
                    <img src="<?= $thumb ?>" alt="<?= htmlspecialchars($m['title']) ?>" loading="lazy">
                <?php else: ?>
                    <div class="no-thumb">
                        <span class="thumb-icon">&#127909;</span>
                        <span><?= htmlspecialchars($m['title']) ?></span>
                    </div>
                <?php endif; ?>
                <div class="movie-card-rating">&#11088; <?= number_format($m['rating'], 1) ?></div>
                <div class="movie-card-overlay">
                    <div class="overlay-actions">
                        <a href="movie.php?id=<?= $m['id'] ?>" class="btn btn-primary btn-sm" onclick="event.stopPropagation()">&#9654; Play</a>
                        <?php if (isLoggedIn()): ?>
                        <button class="btn btn-secondary btn-sm watchlist-toggle <?= $inWl ? 'added' : '' ?>"
                                data-id="<?= $m['id'] ?>"
                                onclick="event.stopPropagation(); toggleWatchlist(<?= $m['id'] ?>, this)">
                            <?= $inWl ? '&#10004; Saved' : '+ List' ?>
                        </button>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
            <div class="movie-card-body">
                <div class="movie-card-title"><?= htmlspecialchars($m['title']) ?></div>
                <div class="movie-card-meta">
                    <span class="movie-card-cat"><?= htmlspecialchars($m['category']) ?></span>
                    <?php if ($m['year']): ?><span><?= $m['year'] ?></span><?php endif; ?>
                    <?php if ($m['duration']): ?><span><?= htmlspecialchars($m['duration']) ?></span><?php endif; ?>
                </div>
            </div>
        </div>
        <?php endwhile; ?>
    </div>

    <!-- Pagination -->
    <?php if ($totalPages > 1): ?>
    <div class="pagination">
        <a href="<?= buildUrl(['page' => $page - 1]) ?>"
           class="page-btn <?= $page <= 1 ? 'disabled' : '' ?>">&#8592;</a>

        <?php
        $start = max(1, $page - 2);
        $end   = min($totalPages, $page + 2);
        if ($start > 1) { echo '<a href="' . buildUrl(['page'=>1]) . '" class="page-btn">1</a>'; if ($start > 2) echo '<span class="page-btn" style="pointer-events:none">…</span>'; }
        for ($i = $start; $i <= $end; $i++): ?>
            <a href="<?= buildUrl(['page' => $i]) ?>"
               class="page-btn <?= $i === $page ? 'active' : '' ?>"><?= $i ?></a>
        <?php endfor;
        if ($end < $totalPages) { if ($end < $totalPages - 1) echo '<span class="page-btn" style="pointer-events:none">…</span>'; echo '<a href="' . buildUrl(['page'=>$totalPages]) . '" class="page-btn">' . $totalPages . '</a>'; }
        ?>
        <a href="<?= buildUrl(['page' => $page + 1]) ?>"
           class="page-btn <?= $page >= $totalPages ? 'disabled' : '' ?>">&#8594;</a>
    </div>
    <?php endif; ?>

    <?php else: ?>
    <div class="empty-state">
        <div class="empty-icon">&#127909;</div>
        <h3>No movies found</h3>
        <p><?= $search ? "Try a different search term." : "No movies in this category yet." ?></p>
        <a href="movies.php" class="btn btn-outline" style="margin-top:20px;">Browse All Movies</a>
    </div>
    <?php endif; ?>
</div>

<?php require_once 'includes/footer.php'; ?>

<script>
function filterCat(cat) {
    var url = new URL(window.location.href);
    if (cat === '') { url.searchParams.delete('category'); }
    else { url.searchParams.set('category', cat); }
    url.searchParams.delete('page');
    window.location.href = url.toString();
}
function sortMovies(val) {
    var url = new URL(window.location.href);
    url.searchParams.set('sort', val);
    url.searchParams.delete('page');
    window.location.href = url.toString();
}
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
                btn.innerHTML = res.added ? '&#10004; Saved' : '+ List';
                showToast(res.added ? 'Added to watchlist!' : 'Removed from watchlist', res.added ? 'success' : 'info');
            }
        }
    };
    xhr.send('movie_id=' + movieId);
}
</script>
</body>
</html>
