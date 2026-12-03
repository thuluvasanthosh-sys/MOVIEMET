<?php
// ============================================================
// admin/users.php — Manage Users
// ============================================================
require_once '../config.php';
requireAdmin();

$msg   = '';
$error = '';

// ── Delete User ───────────────────────────────────────────────
if (isset($_GET['delete']) && is_numeric($_GET['delete'])) {
    $delId = (int)$_GET['delete'];
    if ($delId === (int)$_SESSION['user_id']) {
        $error = 'You cannot delete your own account.';
    } else {
        $del = $conn->prepare("DELETE FROM users WHERE id = ?");
        $del->bind_param('i', $delId);
        if ($del->execute()) {
            $msg = 'User deleted successfully.';
        } else {
            $error = 'Failed to delete user.';
        }
    }
}

// ── Toggle Role ───────────────────────────────────────────────
if (isset($_GET['toggle_role']) && is_numeric($_GET['toggle_role'])) {
    $uid = (int)$_GET['toggle_role'];
    if ($uid === (int)$_SESSION['user_id']) {
        $error = 'You cannot change your own role.';
    } else {
        $conn->query("UPDATE users SET role = CASE WHEN role='admin' THEN 'user' ELSE 'admin' END WHERE id = $uid");
        $msg = 'User role updated.';
    }
}

// ── Pagination + Search ───────────────────────────────────────
$search  = sanitize($_GET['q'] ?? '');
$page    = max(1, (int)($_GET['page'] ?? 1));
$perPage = 20;
$offset  = ($page - 1) * $perPage;

$where = $search ? "WHERE username LIKE '%" . $conn->real_escape_string($search) . "%' OR email LIKE '%" . $conn->real_escape_string($search) . "%'" : '';
$total = $conn->query("SELECT COUNT(*) as c FROM users $where")->fetch_assoc()['c'];
$totalPages = ceil($total / $perPage);

$users = $conn->query("SELECT u.*, (SELECT COUNT(*) FROM watchlist WHERE user_id = u.id) as wl_count FROM users u $where ORDER BY u.created_at DESC LIMIT $perPage OFFSET $offset");
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Users — Moviemate Admin</title>
    <link rel="stylesheet" href="<?= SITE_URL ?>/css/style.css">
</head>
<body>
<div class="admin-layout">
    <?php require_once 'includes/sidebar.php'; ?>

    <div class="admin-main">
        <div class="admin-topbar">
            <h1 class="admin-page-title">Users</h1>
            <span style="font-size:14px;color:var(--text-muted);">Total: <?= $total ?> users</span>
        </div>

        <?php if ($msg):  ?><div class="alert alert-success">&#10004; <?= $msg ?></div><?php endif; ?>
        <?php if ($error): ?><div class="alert alert-error">&#10060; <?= $error ?></div><?php endif; ?>

        <!-- Search -->
        <form method="GET" style="margin-bottom:20px;display:flex;gap:10px;align-items:center;">
            <input type="text" name="q" class="form-control" placeholder="Search by username or email..."
                   value="<?= htmlspecialchars($search) ?>" style="max-width:320px;">
            <button type="submit" class="btn btn-secondary">&#128269; Search</button>
            <?php if ($search): ?><a href="users.php" class="btn btn-secondary">Clear</a><?php endif; ?>
        </form>

        <div class="data-table-wrap">
            <div class="data-table-header">
                <span class="data-table-title">All Users (<?= $total ?>)</span>
            </div>
            <table class="data-table">
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Username</th>
                        <th>Email</th>
                        <th>Role</th>
                        <th>Watchlist</th>
                        <th>Joined</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                <?php if ($users && $users->num_rows > 0): ?>
                    <?php while ($u = $users->fetch_assoc()): ?>
                    <tr <?= $u['id'] == $_SESSION['user_id'] ? 'style="background:rgba(229,9,20,0.04)"' : '' ?>>
                        <td style="color:var(--text-dim);"><?= $u['id'] ?></td>
                        <td>
                            <div style="display:flex;align-items:center;gap:8px;">
                                <div style="width:30px;height:30px;background:var(--accent);border-radius:6px;display:flex;align-items:center;justify-content:center;font-size:12px;font-weight:700;flex-shrink:0;">
                                    <?= strtoupper(substr($u['username'], 0, 1)) ?>
                                </div>
                                <span style="color:var(--text-white);font-weight:500;">
                                    <?= htmlspecialchars($u['username']) ?>
                                    <?= $u['id'] == $_SESSION['user_id'] ? '<span style="font-size:10px;color:var(--accent);margin-left:4px;">(You)</span>' : '' ?>
                                </span>
                            </div>
                        </td>
                        <td><?= htmlspecialchars($u['email']) ?></td>
                        <td>
                            <span class="badge badge-<?= $u['role'] ?>"><?= $u['role'] ?></span>
                        </td>
                        <td>&#9776; <?= $u['wl_count'] ?></td>
                        <td><?= date('M j, Y', strtotime($u['created_at'])) ?></td>
                        <td>
                            <div style="display:flex;gap:6px;">
                                <?php if ($u['id'] != $_SESSION['user_id']): ?>
                                <a href="?toggle_role=<?= $u['id'] ?><?= $search ? '&q=' . urlencode($search) : '' ?>"
                                   class="btn btn-sm btn-outline"
                                   title="Toggle admin/user role"
                                   onclick="return confirm('Change role for <?= addslashes($u['username']) ?>?')">
                                    &#8645; Role
                                </a>
                                <button class="btn btn-sm"
                                        style="background:rgba(229,9,20,0.15);color:var(--accent);border:1px solid var(--border-accent);"
                                        onclick="confirmDeleteUser(<?= $u['id'] ?>, '<?= addslashes($u['username']) ?>')">
                                    &#128465; Delete
                                </button>
                                <?php else: ?>
                                <span style="font-size:12px;color:var(--text-dim);padding:6px;">Current user</span>
                                <?php endif; ?>
                            </div>
                        </td>
                    </tr>
                    <?php endwhile; ?>
                <?php else: ?>
                    <tr><td colspan="7" style="text-align:center;padding:40px;color:var(--text-dim);">No users found.</td></tr>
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
function confirmDeleteUser(id, username) {
    if (confirm('Delete user "' + username + '"?\nThis will also delete all their watchlist entries and ratings.')) {
        window.location.href = 'users.php?delete=' + id;
    }
}
</script>
</body>
</html>
