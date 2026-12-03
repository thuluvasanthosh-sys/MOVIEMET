<?php
// ============================================================
// admin/subscribers.php — Subscribers Management (ADMIN)
// ============================================================
require_once '../config.php';
requireAdmin();

// Ensure subscription columns exist on users table
// Fetch existing columns once
$columns = [];
$result = $conn->query("SHOW COLUMNS FROM users");
while ($row = $result->fetch_assoc()) {
    $columns[] = $row['Field'];
}

// Add subscription column if missing
if (!in_array('subscription', $columns)) {
    $conn->query("
        ALTER TABLE users 
        ADD COLUMN subscription VARCHAR(20) DEFAULT 'free'
    ");
}

// Add subscription_expires column if missing
if (!in_array('subscription_expires', $columns)) {
    $conn->query("
        ALTER TABLE users 
        ADD COLUMN subscription_expires DATE DEFAULT NULL
    ");
}

$msg = $error = '';

// ── Manual plan update ────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_plan'])) {
    $uid     = (int)$_POST['user_id'];
    $plan    = sanitize($_POST['plan']);
    $expires = !empty($_POST['expires']) ? $_POST['expires'] : null;
    $validPlans = ['free','basic','premium','ultimate'];
    if (in_array($plan, $validPlans)) {
        $stmt = $conn->prepare("UPDATE users SET subscription=?, subscription_expires=? WHERE id=?");
        $stmt->bind_param('ssi', $plan, $expires, $uid);
        if ($stmt->execute()) {
            $msg = "Plan updated for user #$uid to " . ucfirst($plan) . ".";
        } else {
            $error = "Failed to update plan.";
        }
    }
}

// ── Revoke (set to free) ──────────────────────────────────────
if (isset($_GET['revoke'])) {
    $uid = (int)$_GET['revoke'];
    $conn->query("UPDATE users SET subscription='free', subscription_expires=NULL WHERE id=$uid");
    $msg = "Subscription revoked.";
}

// ── Filters ───────────────────────────────────────────────────
$planFilter = sanitize($_GET['plan']   ?? 'all');
$search     = sanitize($_GET['q']      ?? '');
$sort       = sanitize($_GET['sort']   ?? 'date');
$page       = max(1,(int)($_GET['page'] ?? 1));
$perPage    = 20;
$offset     = ($page-1)*$perPage;

$where = ["u.role='user'"];
if ($planFilter !== 'all') $where[] = "u.subscription='" . $conn->real_escape_string($planFilter) . "'";
if ($search) {
    $s = $conn->real_escape_string($search);
    $where[] = "(u.username LIKE '%$s%' OR u.email LIKE '%$s%')";
}
$whereSQL = 'WHERE ' . implode(' AND ', $where);

$orderSQL = match($sort) {
    'name'       => 'u.username ASC',
    'expires'    => 'u.subscription_expires DESC',
    'plan'       => 'u.subscription ASC',
    default      => 'u.created_at DESC',
};

// Total
$totalSubs = $conn->query("SELECT COUNT(*) as c FROM users u $whereSQL")->fetch_assoc()['c'];
$totalPages = ceil($totalSubs/$perPage);

// Fetch users
$users = $conn->query("
    SELECT u.*,
           (SELECT COUNT(*) FROM watchlist WHERE user_id=u.id) as wl_count,
           (SELECT COUNT(*) FROM reviews WHERE user_id=u.id) as review_count
    FROM users u
    $whereSQL
    ORDER BY $orderSQL
    LIMIT $perPage OFFSET $offset
");

// Plan stats
$planStats = [];
foreach (['free','basic','premium','ultimate'] as $p) {
    $planStats[$p] = $conn->query("SELECT COUNT(*) as c FROM users WHERE role='user' AND subscription='$p'")->fetch_assoc()['c'];
}
$totalUsers     = array_sum($planStats);
$paidUsers      = $totalUsers - $planStats['free'];
$expiringSoon   = $conn->query("SELECT COUNT(*) as c FROM users WHERE subscription != 'free' AND subscription_expires BETWEEN NOW() AND DATE_ADD(NOW(), INTERVAL 7 DAY)")->fetch_assoc()['c'];
$expired        = $conn->query("SELECT COUNT(*) as c FROM users WHERE subscription != 'free' AND subscription_expires < NOW()")->fetch_assoc()['c'];

$planColors = ['free'=>'#6b7280','basic'=>'#3b82f6','premium'=>'#e50914','ultimate'=>'#f59e0b'];
$planIcons  = ['free'=>'🆓','basic'=>'🔵','premium'=>'🔴','ultimate'=>'⭐'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Subscribers — Admin</title>
    <link rel="stylesheet" href="<?= SITE_URL ?>/css/style.css">
    <style>
        .plan-badge { display:inline-block; border-radius:5px; padding:2px 9px; font-size:11px; font-weight:700; text-transform:uppercase; letter-spacing:.5px; }
        .pb-free     { background:rgba(107,114,128,.2); color:#9ca3af; }
        .pb-basic    { background:rgba(59,130,246,.15); color:#60a5fa; }
        .pb-premium  { background:rgba(229,9,20,.15);   color:var(--accent); }
        .pb-ultimate { background:rgba(245,158,11,.15); color:#fbbf24; }
        .plan-card { background:var(--bg-card); border:1px solid var(--border); border-radius:12px; padding:20px; text-align:center; }
        .plan-donut { width:60px; height:60px; border-radius:50%; display:flex; align-items:center; justify-content:center; font-size:24px; margin:0 auto 10px; }
        .expiring-badge { background:rgba(245,158,11,.15); color:#fbbf24; border:1px solid rgba(245,158,11,.3); border-radius:5px; padding:1px 7px; font-size:10px; font-weight:700; }
        .expired-badge  { background:rgba(229,9,20,.1); color:var(--accent); border:1px solid var(--border-accent); border-radius:5px; padding:1px 7px; font-size:10px; font-weight:700; }
        .modal-overlay { display:none; position:fixed; inset:0; background:rgba(0,0,0,.7); z-index:9999; align-items:center; justify-content:center; }
        .modal-overlay.open { display:flex; }
        .modal-box { background:var(--bg-card); border:1px solid var(--border); border-radius:14px; padding:28px; max-width:440px; width:92%; }
        .modal-box h3 { font-size:17px; font-weight:700; color:var(--text-white); margin-bottom:20px; }
        .search-box { background:var(--bg-dark); border:1px solid var(--border); border-radius:8px; padding:7px 12px; color:var(--text-white); font-size:13px; outline:none; }
        .search-box:focus { border-color:var(--accent); }
    </style>
</head>
<body>
<div class="admin-layout">
    <?php require_once 'includes/sidebar.php'; ?>
    <div class="admin-main">
        <div class="admin-topbar">
            <h1 class="admin-page-title">💎 Subscribers</h1>
        </div>

        <!-- Plan Stats Cards -->
        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(160px,1fr));gap:16px;margin-bottom:24px;">
            <?php foreach ($planStats as $plan => $count):
                $pct = $totalUsers > 0 ? round(($count/$totalUsers)*100) : 0; ?>
            <div class="plan-card">
                <div class="plan-donut" style="background:<?= $planColors[$plan] ?>22;">
                    <?= $planIcons[$plan] ?>
                </div>
                <div style="font-size:26px;font-weight:800;color:<?= $planColors[$plan] ?>;"><?= $count ?></div>
                <div style="font-size:13px;font-weight:600;color:var(--text-white);"><?= ucfirst($plan) ?></div>
                <div style="font-size:11px;color:var(--text-dim);"><?= $pct ?>% of users</div>
            </div>
            <?php endforeach; ?>
        </div>

        <!-- Key Metrics -->
        <div class="stats-grid fade-in" style="margin-bottom:24px;">
            <div class="stat-card"><div class="stat-icon">👥</div><div class="stat-value"><?= $totalUsers ?></div><div class="stat-label">Total Users</div></div>
            <div class="stat-card"><div class="stat-icon">💳</div><div class="stat-value" style="color:#4ade80"><?= $paidUsers ?></div><div class="stat-label">Paid Subscribers</div></div>
            <div class="stat-card"><div class="stat-icon">⚠️</div><div class="stat-value" style="color:#fbbf24"><?= $expiringSoon ?></div><div class="stat-label">Expiring in 7 Days</div></div>
            <div class="stat-card"><div class="stat-icon">❌</div><div class="stat-value" style="color:var(--accent)"><?= $expired ?></div><div class="stat-label">Expired</div></div>
        </div>

        <?php if ($msg): ?><div class="alert alert-success" style="margin-bottom:16px;">✅ <?= $msg ?></div><?php endif; ?>
        <?php if ($error): ?><div class="alert alert-error" style="margin-bottom:16px;">❌ <?= $error ?></div><?php endif; ?>

        <!-- Filter Bar -->
        <div class="data-table-wrap">
            <div class="data-table-header" style="flex-wrap:wrap;gap:10px;">
                <span class="data-table-title">All Subscribers (<?= $totalSubs ?>)</span>
                <form method="GET" style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;">
                    <input type="text" name="q" class="search-box" placeholder="Search name or email..." value="<?= htmlspecialchars($search) ?>">
                    <select name="plan" class="search-box" onchange="this.form.submit()">
                        <option value="all" <?= $planFilter==='all'?'selected':'' ?>>All Plans</option>
                        <option value="free" <?= $planFilter==='free'?'selected':'' ?>>Free</option>
                        <option value="basic" <?= $planFilter==='basic'?'selected':'' ?>>Basic</option>
                        <option value="premium" <?= $planFilter==='premium'?'selected':'' ?>>Premium</option>
                        <option value="ultimate" <?= $planFilter==='ultimate'?'selected':'' ?>>Ultimate</option>
                    </select>
                    <select name="sort" class="search-box" onchange="this.form.submit()">
                        <option value="date" <?= $sort==='date'?'selected':'' ?>>Sort: Join Date</option>
                        <option value="name" <?= $sort==='name'?'selected':'' ?>>Sort: Name</option>
                        <option value="plan" <?= $sort==='plan'?'selected':'' ?>>Sort: Plan</option>
                        <option value="expires" <?= $sort==='expires'?'selected':'' ?>>Sort: Expiry</option>
                    </select>
                    <button type="submit" class="btn btn-sm btn-primary">🔍</button>
                    <a href="subscribers.php" class="btn btn-sm btn-outline">Reset</a>
                </form>
            </div>

            <table class="data-table">
                <thead>
                    <tr>
                        <th>#</th>
                        <th>User</th>
                        <th>Email</th>
                        <th>Plan</th>
                        <th>Expires</th>
                        <th>Joined</th>
                        <th>Activity</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                <?php if ($users && $users->num_rows > 0):
                    $i = $offset;
                    while ($u = $users->fetch_assoc()):
                        $i++;
                        $plan = $u['subscription'] ?? 'free';
                        $isExpired = !empty($u['subscription_expires']) && strtotime($u['subscription_expires']) < time() && $plan !== 'free';
                        $isExpiring = !empty($u['subscription_expires']) && strtotime($u['subscription_expires']) <= strtotime('+7 days') && strtotime($u['subscription_expires']) >= time();
                ?>
                <tr <?= $isExpired ? 'style="opacity:0.7;"' : '' ?>>
                    <td style="color:var(--text-dim);font-size:12px;"><?= $i ?></td>
                    <td>
                        <div style="display:flex;align-items:center;gap:8px;">
                            <div style="width:32px;height:32px;background:<?= $planColors[$plan] ?>;border-radius:8px;display:flex;align-items:center;justify-content:center;font-size:13px;font-weight:700;flex-shrink:0;">
                                <?= strtoupper(substr($u['username'],0,1)) ?>
                            </div>
                            <span style="color:var(--text-white);font-size:14px;font-weight:500;"><?= htmlspecialchars($u['username']) ?></span>
                        </div>
                    </td>
                    <td style="font-size:12px;color:var(--text-muted);"><?= htmlspecialchars($u['email']) ?></td>
                    <td>
                        <span class="plan-badge pb-<?= $plan ?>"><?= $planIcons[$plan] ?> <?= ucfirst($plan) ?></span>
                    </td>
                    <td>
                        <?php if ($plan === 'free'): ?>
                        <span style="font-size:12px;color:var(--text-dim);">—</span>
                        <?php elseif ($isExpired): ?>
                        <span class="expired-badge">Expired <?= date('d M y', strtotime($u['subscription_expires'])) ?></span>
                        <?php elseif ($isExpiring): ?>
                        <span class="expiring-badge">⚠️ <?= date('d M', strtotime($u['subscription_expires'])) ?></span>
                        <?php else: ?>
                        <span style="font-size:12px;color:var(--text-light);"><?= date('d M Y', strtotime($u['subscription_expires'])) ?></span>
                        <?php endif; ?>
                    </td>
                    <td style="font-size:12px;color:var(--text-dim);"><?= date('d M Y', strtotime($u['created_at'])) ?></td>
                    <td style="font-size:12px;color:var(--text-muted);">
                        📋 <?= $u['wl_count'] ?> &nbsp; 💬 <?= $u['review_count'] ?>
                    </td>
                    <td>
                        <div style="display:flex;gap:4px;">
                            <button class="btn btn-sm btn-outline" style="font-size:11px;padding:3px 8px;"
                                    onclick="openEditModal(<?= $u['id'] ?>,'<?= htmlspecialchars($u['username']) ?>','<?= $plan ?>','<?= $u['subscription_expires'] ?? '' ?>')">
                                ✏️ Plan
                            </button>
                            <?php if ($plan !== 'free'): ?>
                            <a href="?revoke=<?= $u['id'] ?>" class="btn btn-sm" style="background:rgba(229,9,20,.1);color:var(--accent);border:1px solid var(--border-accent);font-size:11px;padding:3px 8px;"
                               onclick="return confirm('Revoke subscription for <?= htmlspecialchars($u['username']) ?>?')">🚫</a>
                            <?php endif; ?>
                        </div>
                    </td>
                </tr>
                <?php endwhile; else: ?>
                    <tr><td colspan="8" style="text-align:center;padding:40px;color:var(--text-dim);">No users found.</td></tr>
                <?php endif; ?>
                </tbody>
            </table>

            <!-- Pagination -->
            <?php if ($totalPages > 1): ?>
            <div style="padding:14px 20px;display:flex;gap:6px;justify-content:center;flex-wrap:wrap;">
                <?php for($p=1;$p<=$totalPages;$p++): ?>
                <a href="?page=<?=$p?>&plan=<?=urlencode($planFilter)?>&q=<?=urlencode($search)?>&sort=<?=$sort?>" class="btn btn-sm <?=$p===$page?'btn-primary':'btn-outline'?>"><?=$p?></a>
                <?php endfor; ?>
            </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- Edit Plan Modal -->
<div class="modal-overlay" id="editModal" onclick="if(event.target===this)closeModal()">
    <div class="modal-box">
        <h3>✏️ Update Subscription Plan</h3>
        <form method="POST">
            <input type="hidden" name="user_id" id="modal_uid">
            <div class="form-group" style="margin-bottom:12px;">
                <label class="form-label" id="modal_username_label">User</label>
            </div>
            <div class="form-group">
                <label class="form-label">Plan</label>
                <select name="plan" id="modal_plan" class="form-control">
                    <option value="free">🆓 Free</option>
                    <option value="basic">🔵 Basic</option>
                    <option value="premium">🔴 Premium</option>
                    <option value="ultimate">⭐ Ultimate</option>
                </select>
            </div>
            <div class="form-group">
                <label class="form-label">Expiry Date <span style="color:var(--text-dim);font-size:11px;">(leave blank for free)</span></label>
                <input type="date" name="expires" id="modal_expires" class="form-control"
                       min="<?= date('Y-m-d') ?>">
            </div>
            <div style="display:flex;gap:10px;margin-top:20px;">
                <button type="submit" name="update_plan" class="btn btn-primary">💾 Update Plan</button>
                <button type="button" onclick="closeModal()" class="btn btn-secondary">Cancel</button>
            </div>
        </form>
    </div>
</div>
<script>
function openEditModal(uid, username, plan, expires) {
    document.getElementById('modal_uid').value = uid;
    document.getElementById('modal_username_label').textContent = 'User: @' + username;
    document.getElementById('modal_plan').value = plan;
    document.getElementById('modal_expires').value = expires || '';
    document.getElementById('editModal').classList.add('open');
}
function closeModal() { document.getElementById('editModal').classList.remove('open'); }
</script>
</body>
</html>
