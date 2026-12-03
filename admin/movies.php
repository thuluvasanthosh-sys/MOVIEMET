<?php
// ============================================================
// admin/movies.php — Manage Movies (List + Delete)
// ============================================================
require_once '../config.php';
requireAdmin();

$msg   = '';
$error = '';

// ── Handle Delete ─────────────────────────────────────────────
if (isset($_GET['delete']) && is_numeric($_GET['delete'])) {
    $delId = (int)$_GET['delete'];
    // Get file paths for cleanup
    $fq = $conn->prepare("SELECT video_path, thumbnail FROM movies WHERE id = ?");
    $fq->bind_param('i', $delId);
    $fq->execute();
    $files = $fq->get_result()->fetch_assoc();

    $del = $conn->prepare("DELETE FROM movies WHERE id = ?");
    $del->bind_param('i', $delId);
    if ($del->execute()) {
        // Clean up files
        if ($files['thumbnail'] && file_exists(IMAGE_PATH . $files['thumbnail'])) {
            @unlink(IMAGE_PATH . $files['thumbnail']);
        }
        if ($files['video_path'] && file_exists(VIDEO_PATH . $files['video_path'])) {
            @unlink(VIDEO_PATH . $files['video_path']);
        }
        $msg = 'Movie deleted successfully.';
    } else {
        $error = 'Failed to delete movie.';
    }
}

// ── Toggle Featured ───────────────────────────────────────────
if (isset($_GET['toggle_featured']) && is_numeric($_GET['toggle_featured'])) {
    $fid = (int)$_GET['toggle_featured'];
    $conn->query("UPDATE movies SET featured = NOT featured WHERE id = $fid");
    $msg = 'Featured status updated.';
}

// ── Pagination + Search ───────────────────────────────────────
$search  = sanitize($_GET['q'] ?? '');
$page    = max(1, (int)($_GET['page'] ?? 1));
$perPage = 15;
$offset  = ($page - 1) * $perPage;

$where = $search ? "WHERE title LIKE '%" . $conn->real_escape_string($search) . "%' OR category LIKE '%" . $conn->real_escape_string($search) . "%'" : '';
$total = $conn->query("SELECT COUNT(*) as c FROM movies $where")->fetch_assoc()['c'];
$totalPages = ceil($total / $perPage);

$movies = $conn->query("SELECT * FROM movies $where ORDER BY created_at DESC LIMIT $perPage OFFSET $offset");
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Movies — Moviemate Admin</title>
    <link rel="stylesheet" href="<?= SITE_URL ?>/css/style.css">
</head>
<body>
<div class="admin-layout">
    <?php require_once 'includes/sidebar.php'; ?>

    <div class="admin-main">
        <div class="admin-topbar">
            <h1 class="admin-page-title">Movies</h1>
            <a href="add_movie.php" class="btn btn-primary">&#43; Add Movie</a>
        </div>

        <?php if ($msg):  ?><div class="alert alert-success">&#10004; <?= $msg ?></div><?php endif; ?>
        <?php if ($error): ?><div class="alert alert-error">&#10060; <?= $error ?></div><?php endif; ?>

        <!-- Search -->
        <form method="GET" style="margin-bottom:20px;display:flex;gap:10px;align-items:center;">
            <input type="text" name="q" class="form-control" placeholder="Search movies..."
                   value="<?= htmlspecialchars($search) ?>" style="max-width:300px;">
            <button type="submit" class="btn btn-secondary">&#128269; Search</button>
            <?php if ($search): ?><a href="movies.php" class="btn btn-secondary">Clear</a><?php endif; ?>
        </form>

        <div class="data-table-wrap">
            <div class="data-table-header">
                <span class="data-table-title">All Movies (<?= $total ?>)</span>
            </div>
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Thumb</th>
                        <th>Title</th>
                        <th>Category</th>
                        <th>Year</th>
                        <th>Rating</th>
                        <th>Views</th>
                        <th>Featured</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                <?php if ($movies && $movies->num_rows > 0): ?>
                    <?php while ($m = $movies->fetch_assoc()): ?>
                    <tr>
                        <td>
                            <?php if ($m['thumbnail']): ?>
                                <img src="<?= SITE_URL ?>/uploads/images/<?= htmlspecialchars($m['thumbnail']) ?>"
                                     alt="<?= htmlspecialchars($m['title']) ?>">
                            <?php else: ?>
                                <div style="width:44px;height:60px;background:var(--bg-dark);border-radius:4px;display:flex;align-items:center;justify-content:center;font-size:18px;color:var(--text-dim);">&#127909;</div>
                            <?php endif; ?>
                        </td>
                        <td style="color:var(--text-white);font-weight:500;max-width:200px;">
                            <?= htmlspecialchars($m['title']) ?>
                        </td>
                        <td><span class="badge badge-user"><?= htmlspecialchars($m['category']) ?></span></td>
                        <td><?= $m['year'] ?: '—' ?></td>
                        <td style="color:var(--gold);">&#11088; <?= number_format($m['rating'], 1) ?></td>
                        <td><?= number_format($m['views']) ?></td>
                        <td>
                            <a href="?toggle_featured=<?= $m['id'] ?>"
                               style="text-decoration:none;font-size:18px;"
                               title="Toggle featured">
                                <?= $m['featured'] ? '&#11088;' : '&#10025;' ?>
                            </a>
                        </td>
                        <td>
                            <div style="display:flex;gap:6px;">
                                <a href="add_movie.php?edit=<?= $m['id'] ?>" class="btn btn-sm btn-outline">&#9998; Edit</a>
                                <button class="btn btn-sm" style="background:rgba(229,9,20,0.15);color:var(--accent);border:1px solid var(--border-accent);"
                                        onclick="confirmDelete(<?= $m['id'] ?>, '<?= addslashes($m['title']) ?>')">
                                    &#128465; Delete
                                </button>
                            </div>
                        </td>
                    </tr>
                    <?php endwhile; ?>
                <?php else: ?>
                    <tr><td colspan="8" style="text-align:center;padding:40px;color:var(--text-dim);">No movies found.</td></tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>

        <!-- Pagination -->
        <?php if ($totalPages > 1): ?>
        <div class="pagination">
            <?php for ($i = 1; $i <= $totalPages; $i++): ?>
            <a href="?page=<?= $i ?><?= $search ? '&q=' . urlencode($search) : '' ?>"
               class="page-btn <?= $i === $page ? 'active' : '' ?>"><?= $i ?></a>
            <?php endfor; ?>
        </div>
        <?php endif; ?>
    </div>
</div>

<script>
function confirmDelete(id, title) {
    if (confirm('Delete "' + title + '"?\nThis action cannot be undone and will remove the movie and its files.')) {
        window.location.href = 'movies.php?delete=' + id;
    }
}
</script>
</body>
</html>
