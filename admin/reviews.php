<?php
// ============================================================
// admin/reviews.php — Manage Reviews & Comment Moderation (ADMIN)
// ============================================================
require_once '../config.php';
requireAdmin();

// Ensure tables exist
$conn->query("CREATE TABLE IF NOT EXISTS reviews (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    user_id     INT NOT NULL,
    movie_id    INT NOT NULL,
    review_text TEXT NOT NULL,
    score       TINYINT NOT NULL,
    likes       INT DEFAULT 0,
    status      ENUM('approved','pending','rejected') DEFAULT 'approved',
    flagged     TINYINT(1) DEFAULT 0,
    created_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id)  REFERENCES users(id)  ON DELETE CASCADE,
    FOREIGN KEY (movie_id) REFERENCES movies(id) ON DELETE CASCADE
) ENGINE=InnoDB");

// Add status/flagged columns if upgrading from older schema
// status column
$check = $conn->query("SHOW COLUMNS FROM reviews LIKE 'status'");
if ($check->num_rows == 0) {
    $conn->query("
        ALTER TABLE reviews 
        ADD COLUMN status ENUM('approved','pending','rejected') DEFAULT 'approved'
    ");
}

// flagged column
$check = $conn->query("SHOW COLUMNS FROM reviews LIKE 'flagged'");
if ($check->num_rows == 0) {
    $conn->query("
        ALTER TABLE reviews 
        ADD COLUMN flagged TINYINT(1) DEFAULT 0
    ");
}
$conn->query("CREATE TABLE IF NOT EXISTS review_likes (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL, review_id INT NOT NULL,
    UNIQUE KEY uk (user_id, review_id)
) ENGINE=InnoDB");

$msg = $error = '';

// ── Actions ───────────────────────────────────────────────────
$action = $_GET['action'] ?? '';
$rid    = (int)($_GET['id'] ?? 0);

if ($rid && $action) {
    switch ($action) {
        case 'approve':
            $conn->query("UPDATE reviews SET status='approved', flagged=0 WHERE id=$rid");
            $msg = 'Review approved.';
            break;
        case 'reject':
            $conn->query("UPDATE reviews SET status='rejected' WHERE id=$rid");
            $msg = 'Review rejected.';
            break;
        case 'delete':
            $conn->query("DELETE FROM reviews WHERE id=$rid");
            $msg = 'Review deleted.';
            break;
        case 'flag':
            $conn->query("UPDATE reviews SET flagged=1, status='pending' WHERE id=$rid");
            $msg = 'Review flagged for review.';
            break;
        case 'unflag':
            $conn->query("UPDATE reviews SET flagged=0, status='approved' WHERE id=$rid");
            $msg = 'Flag removed.';
            break;
    }
    redirect(SITE_URL . '/admin/reviews.php');
}

// ── Bulk delete ───────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['bulk_delete'])) {
    $ids = array_map('intval', $_POST['selected'] ?? []);
    if ($ids) {
        $in = implode(',', $ids);
        $conn->query("DELETE FROM reviews WHERE id IN ($in)");
        $msg = count($ids) . ' review(s) deleted.';
    }
}

// ── Filters ───────────────────────────────────────────────────
$statusFilter = sanitize($_GET['status'] ?? 'all');
$searchQ      = sanitize($_GET['q']      ?? '');
$page         = max(1, (int)($_GET['page'] ?? 1));
$perPage      = 20;
$offset       = ($page - 1) * $perPage;

$where = [];
if ($statusFilter === 'flagged') {
    $where[] = 'r.flagged = 1';
} elseif ($statusFilter !== 'all') {
    $where[] = "r.status = '" . $conn->real_escape_string($statusFilter) . "'";
}
if ($searchQ) {
    $sq = $conn->real_escape_string($searchQ);
    $where[] = "(u.username LIKE '%$sq%' OR m.title LIKE '%$sq%' OR r.review_text LIKE '%$sq%')";
}
$whereSQL = $where ? 'WHERE ' . implode(' AND ', $where) : '';

// Count
$totalRows = $conn->query("
    SELECT COUNT(*) as c FROM reviews r
    JOIN users u ON r.user_id=u.id
    JOIN movies m ON r.movie_id=m.id
    $whereSQL
")->fetch_assoc()['c'];
$totalPages = ceil($totalRows / $perPage);

// Fetch
$reviews = $conn->query("
    SELECT r.*, u.username, u.email, m.title as movie_title,
           (SELECT COUNT(*) FROM review_likes rl WHERE rl.review_id=r.id) as like_count
    FROM reviews r
    JOIN users u ON r.user_id=u.id
    JOIN movies m ON r.movie_id=m.id
    $whereSQL
    ORDER BY r.flagged DESC, r.created_at DESC
    LIMIT $perPage OFFSET $offset
");

// Quick stats
$stats = [
    'total'    => $conn->query("SELECT COUNT(*) as c FROM reviews")->fetch_assoc()['c'],
    'approved' => $conn->query("SELECT COUNT(*) as c FROM reviews WHERE status='approved'")->fetch_assoc()['c'],
    'pending'  => $conn->query("SELECT COUNT(*) as c FROM reviews WHERE status='pending'")->fetch_assoc()['c'],
    'rejected' => $conn->query("SELECT COUNT(*) as c FROM reviews WHERE status='rejected'")->fetch_assoc()['c'],
    'flagged'  => $conn->query("SELECT COUNT(*) as c FROM reviews WHERE flagged=1")->fetch_assoc()['c'],
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Review Moderation — Admin</title>
    <link rel="stylesheet" href="<?= SITE_URL ?>/css/style.css">
    <style>
        .status-badge { display:inline-block; border-radius:5px; padding:2px 8px; font-size:10px; font-weight:700; text-transform:uppercase; letter-spacing:.5px; }
        .sb-approved { background:rgba(74,222,128,.15); color:#4ade80; }
        .sb-pending  { background:rgba(245,158,11,.15); color:#fbbf24; }
        .sb-rejected { background:rgba(229,9,20,.15);   color:var(--accent); }
        .review-text-cell { max-width:280px; font-size:12px; color:var(--text-muted); white-space:nowrap; overflow:hidden; text-overflow:ellipsis; cursor:pointer; }
        .flagged-row { background:rgba(245,158,11,.05) !important; }
        .star-mini { color:var(--gold); font-size:12px; }
        .filter-bar { display:flex; gap:8px; flex-wrap:wrap; align-items:center; }
        .search-box { background:var(--bg-dark); border:1px solid var(--border); border-radius:8px; padding:7px 12px; color:var(--text-white); font-size:13px; outline:none; }
        .search-box:focus { border-color:var(--accent); }
        .review-modal { display:none; position:fixed; inset:0; background:rgba(0,0,0,.7); z-index:9999; align-items:center; justify-content:center; }
        .review-modal.open { display:flex; }
        .modal-card { background:var(--bg-card); border:1px solid var(--border); border-radius:14px; padding:28px; max-width:600px; width:90%; max-height:80vh; overflow-y:auto; }
        .modal-card h3 { font-size:17px; font-weight:700; color:var(--text-white); margin-bottom:12px; }
        .modal-body { font-size:14px; color:var(--text-light); line-height:1.7; white-space:pre-wrap; }
    </style>
</head>
<body>
<div class="admin-layout">
    <?php require_once 'includes/sidebar.php'; ?>
    <div class="admin-main">
        <div class="admin-topbar">
            <h1 class="admin-page-title">💬 Review Moderation</h1>
        </div>

        <!-- Stats Row -->
        <div class="stats-grid fade-in" style="margin-bottom:24px;">
            <div class="stat-card"><div class="stat-icon">💬</div><div class="stat-value"><?= $stats['total'] ?></div><div class="stat-label">Total Reviews</div></div>
            <div class="stat-card"><div class="stat-icon">✅</div><div class="stat-value" style="color:#4ade80"><?= $stats['approved'] ?></div><div class="stat-label">Approved</div></div>
            <div class="stat-card"><div class="stat-icon">⏳</div><div class="stat-value" style="color:#fbbf24"><?= $stats['pending'] ?></div><div class="stat-label">Pending</div></div>
            <div class="stat-card"><div class="stat-icon">🚫</div><div class="stat-value" style="color:var(--accent)"><?= $stats['rejected'] ?></div><div class="stat-label">Rejected</div></div>
            <div class="stat-card"><div class="stat-icon">🚩</div><div class="stat-value" style="color:#f59e0b"><?= $stats['flagged'] ?></div><div class="stat-label">Flagged</div></div>
        </div>

        <?php if ($msg): ?><div class="alert alert-success" style="margin-bottom:16px;">✅ <?= $msg ?></div><?php endif; ?>
        <?php if ($error): ?><div class="alert alert-error" style="margin-bottom:16px;">❌ <?= $error ?></div><?php endif; ?>

        <!-- Filter Bar -->
        <div class="data-table-wrap">
            <div class="data-table-header" style="flex-wrap:wrap;gap:10px;">
                <span class="data-table-title">All Reviews</span>
                <div class="filter-bar">
                    <form method="GET" style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;">
                        <input type="text" name="q" class="search-box" placeholder="Search user / movie / text..."
                               value="<?= htmlspecialchars($searchQ) ?>">
                        <select name="status" class="search-box" onchange="this.form.submit()">
                            <option value="all" <?= $statusFilter==='all'?'selected':'' ?>>All Status</option>
                            <option value="approved" <?= $statusFilter==='approved'?'selected':'' ?>>Approved</option>
                            <option value="pending" <?= $statusFilter==='pending'?'selected':'' ?>>Pending</option>
                            <option value="rejected" <?= $statusFilter==='rejected'?'selected':'' ?>>Rejected</option>
                            <option value="flagged" <?= $statusFilter==='flagged'?'selected':'' ?>>🚩 Flagged</option>
                        </select>
                        <button type="submit" class="btn btn-sm btn-primary">🔍 Search</button>
                        <a href="reviews.php" class="btn btn-sm btn-outline">Reset</a>
                    </form>
                </div>
            </div>

            <form method="POST" id="bulkForm">
            <table class="data-table">
                <thead>
                    <tr>
                        <th style="width:32px;"><input type="checkbox" id="selectAll" onclick="toggleAll(this)"></th>
                        <th>User</th>
                        <th>Movie</th>
                        <th>Review</th>
                        <th>Score</th>
                        <th>Likes</th>
                        <th>Status</th>
                        <th>Date</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                <?php if ($reviews && $reviews->num_rows > 0): ?>
                    <?php while ($r = $reviews->fetch_assoc()): ?>
                    <tr class="<?= $r['flagged'] ? 'flagged-row' : '' ?>">
                        <td><input type="checkbox" name="selected[]" value="<?= $r['id'] ?>"></td>
                        <td>
                            <div style="display:flex;align-items:center;gap:6px;">
                                <div style="width:28px;height:28px;background:var(--accent);border-radius:6px;display:flex;align-items:center;justify-content:center;font-size:11px;font-weight:700;flex-shrink:0;"><?= strtoupper(substr($r['username'],0,1)) ?></div>
                                <div>
                                    <div style="font-size:13px;color:var(--text-white);font-weight:500;"><?= htmlspecialchars($r['username']) ?></div>
                                    <div style="font-size:11px;color:var(--text-dim);"><?= htmlspecialchars($r['email']) ?></div>
                                </div>
                            </div>
                        </td>
                        <td style="font-size:13px;color:var(--text-light);max-width:140px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;">
                            <a href="<?= SITE_URL ?>/movie.php?id=<?= $r['movie_id'] ?>" target="_blank" style="color:var(--text-light);text-decoration:none;"><?= htmlspecialchars($r['movie_title']) ?></a>
                        </td>
                        <td>
                            <?php if ($r['flagged']): ?><span style="font-size:11px;color:#f59e0b;margin-right:4px;">🚩 Flagged</span><?php endif; ?>
                            <span class="review-text-cell"
                                  onclick="openModal('<?= addslashes(htmlspecialchars($r['review_text'])) ?>', '<?= addslashes(htmlspecialchars($r['username'])) ?>', '<?= addslashes(htmlspecialchars($r['movie_title'])) ?>')"
                                  title="Click to expand">
                                <?= htmlspecialchars($r['review_text']) ?>
                            </span>
                        </td>
                        <td>
                            <span class="star-mini"><?= str_repeat('★', $r['score']) . str_repeat('☆', 5-$r['score']) ?></span>
                            <span style="font-size:11px;color:var(--text-dim);"> <?= $r['score'] ?>/5</span>
                        </td>
                        <td style="font-size:13px;color:var(--text-muted);">❤️ <?= $r['like_count'] ?></td>
                        <td><span class="status-badge sb-<?= $r['status'] ?>"><?= $r['status'] ?></span></td>
                        <td style="font-size:11px;color:var(--text-dim);"><?= date('d M y', strtotime($r['created_at'])) ?></td>
                        <td>
                            <div style="display:flex;gap:4px;flex-wrap:wrap;">
                                <?php if ($r['status'] !== 'approved'): ?>
                                <a href="?action=approve&id=<?= $r['id'] ?>" class="btn btn-sm" style="background:rgba(74,222,128,.1);color:#4ade80;border:1px solid rgba(74,222,128,.3);font-size:11px;padding:3px 8px;">✓ Approve</a>
                                <?php endif; ?>
                                <?php if ($r['status'] !== 'rejected'): ?>
                                <a href="?action=reject&id=<?= $r['id'] ?>" class="btn btn-sm btn-outline" style="font-size:11px;padding:3px 8px;">✗ Reject</a>
                                <?php endif; ?>
                                <?php if (!$r['flagged']): ?>
                                <a href="?action=flag&id=<?= $r['id'] ?>" class="btn btn-sm" style="background:rgba(245,158,11,.1);color:#fbbf24;border:1px solid rgba(245,158,11,.3);font-size:11px;padding:3px 8px;">🚩</a>
                                <?php else: ?>
                                <a href="?action=unflag&id=<?= $r['id'] ?>" class="btn btn-sm btn-outline" style="font-size:11px;padding:3px 8px;">✅</a>
                                <?php endif; ?>
                                <a href="?action=delete&id=<?= $r['id'] ?>" class="btn btn-sm" style="background:rgba(229,9,20,.1);color:var(--accent);border:1px solid var(--border-accent);font-size:11px;padding:3px 8px;" onclick="return confirm('Delete this review?')">🗑</a>
                            </div>
                        </td>
                    </tr>
                    <?php endwhile; ?>
                <?php else: ?>
                    <tr><td colspan="9" style="text-align:center;padding:40px;color:var(--text-dim);">No reviews found.</td></tr>
                <?php endif; ?>
                </tbody>
            </table>

            <!-- Bulk Actions -->
            <div style="padding:12px 20px;display:flex;align-items:center;gap:10px;border-top:1px solid var(--border);">
                <span style="font-size:13px;color:var(--text-muted);">With selected:</span>
                <button type="submit" name="bulk_delete" class="btn btn-sm" style="background:rgba(229,9,20,.1);color:var(--accent);border:1px solid var(--border-accent);"
                        onclick="return confirm('Delete selected reviews?')">🗑 Delete Selected</button>
            </div>
            </form>

            <!-- Pagination -->
            <?php if ($totalPages > 1): ?>
            <div style="padding:16px 20px;display:flex;gap:6px;justify-content:center;flex-wrap:wrap;">
                <?php for ($p=1;$p<=$totalPages;$p++): ?>
                <a href="?page=<?=$p?>&status=<?=urlencode($statusFilter)?>&q=<?=urlencode($searchQ)?>"
                   class="btn btn-sm <?= $p===$page ? 'btn-primary' : 'btn-outline' ?>"><?=$p?></a>
                <?php endfor; ?>
            </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- Review Expand Modal -->
<div class="review-modal" id="reviewModal" onclick="if(event.target===this)closeModal()">
    <div class="modal-card">
        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:12px;">
            <h3 id="modalTitle">Review</h3>
            <button onclick="closeModal()" style="background:none;border:none;color:var(--text-muted);font-size:20px;cursor:pointer;">×</button>
        </div>
        <div id="modalMeta" style="font-size:12px;color:var(--text-muted);margin-bottom:12px;"></div>
        <div class="modal-body" id="modalBody"></div>
    </div>
</div>

<script>
function toggleAll(cb) {
    document.querySelectorAll('input[name="selected[]"]').forEach(c => c.checked = cb.checked);
}
function openModal(text, user, movie) {
    document.getElementById('modalTitle').textContent = 'Review by @' + user;
    document.getElementById('modalMeta').textContent = 'Movie: ' + movie;
    document.getElementById('modalBody').textContent = text;
    document.getElementById('reviewModal').classList.add('open');
}
function closeModal() { document.getElementById('reviewModal').classList.remove('open'); }
</script>
</body>
</html>
