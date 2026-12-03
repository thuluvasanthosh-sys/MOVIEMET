<?php
// ============================================================
// notifications.php — User Notifications (USER)
// ============================================================
require_once 'config.php';
requireLogin();

$userId = $_SESSION['user_id'];

// Create notifications table if not exists
$conn->query("CREATE TABLE IF NOT EXISTS notifications (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    user_id     INT NOT NULL,
    title       VARCHAR(200) NOT NULL,
    message     TEXT NOT NULL,
    type        ENUM('info','success','warning','movie','system') DEFAULT 'info',
    is_read     TINYINT(1) DEFAULT 0,
    link        VARCHAR(500) DEFAULT NULL,
    created_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB");

// Handle mark as read
if (isset($_GET['mark_read'])) {
    $nid = (int)$_GET['mark_read'];
    $stmt = $conn->prepare("UPDATE notifications SET is_read = 1 WHERE id = ? AND user_id = ?");
    $stmt->bind_param('ii', $nid, $userId);
    $stmt->execute();
    redirect(SITE_URL . '/notifications.php');
}

// Handle mark all as read
if (isset($_GET['mark_all'])) {
    $conn->prepare("UPDATE notifications SET is_read = 1 WHERE user_id = ?")->bind_param('i', $userId) && true;
    $stmt = $conn->prepare("UPDATE notifications SET is_read = 1 WHERE user_id = ?");
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    redirect(SITE_URL . '/notifications.php');
}

// Handle delete
if (isset($_GET['delete'])) {
    $nid = (int)$_GET['delete'];
    $stmt = $conn->prepare("DELETE FROM notifications WHERE id = ? AND user_id = ?");
    $stmt->bind_param('ii', $nid, $userId);
    $stmt->execute();
    redirect(SITE_URL . '/notifications.php');
}

// Seed sample notifications if none exist
$cnt = $conn->prepare("SELECT COUNT(*) as c FROM notifications WHERE user_id = ?");
$cnt->bind_param('i', $userId);
$cnt->execute();
if ($cnt->get_result()->fetch_assoc()['c'] == 0) {
    $samples = [
        [$userId, '🎬 New Movie Added', 'Spider-Man has been added to our library. Watch now!', 'movie', SITE_URL.'/movies.php'],
        [$userId, '⭐ Your Rating Saved', 'Your 5-star rating for Inception was saved successfully.', 'success', '/movies.php'],
        [$userId, '🔔 Welcome to Moviemet!', 'Thanks for joining! Explore thousands of movies.', 'info', SITE_URL.'/movies.php'],
        [$userId, '💎 Upgrade Available', 'Unlock 4K streaming with our Ultimate plan.', 'warning', SITE_URL.'/subscription.php'],
    ];
    $ins = $conn->prepare("INSERT INTO notifications (user_id, title, message, type, link) VALUES (?,?,?,?,?)");
    foreach ($samples as $s) {
        $ins->bind_param('issss', $s[0], $s[1], $s[2], $s[3], $s[4]);
        $ins->execute();
    }
}

// Fetch notifications
$notifications = $conn->prepare("SELECT * FROM notifications WHERE user_id = ? ORDER BY created_at DESC");
$notifications->bind_param('i', $userId);
$notifications->execute();
$notifs = $notifications->get_result();

$unreadCount = $conn->prepare("SELECT COUNT(*) as c FROM notifications WHERE user_id = ? AND is_read = 0");
$unreadCount->bind_param('i', $userId);
$unreadCount->execute();
$unread = $unreadCount->get_result()->fetch_assoc()['c'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Notifications — Moviemet</title>
    <link rel="stylesheet" href="<?= SITE_URL ?>/css/style.css">
    <style>
        .notifs-wrap { max-width:800px; margin:0 auto; padding:80px 5% 60px; }
        .notifs-header { display:flex; align-items:center; justify-content:space-between; margin-bottom:24px; }
        .notifs-title { font-size:28px; font-weight:700; color:var(--text-white); display:flex; align-items:center; gap:10px; }
        .unread-badge { background:var(--accent); color:#fff; border-radius:20px; padding:2px 10px; font-size:13px; font-weight:700; }
        .notif-item { background:var(--bg-card); border:1px solid var(--border); border-radius:12px; padding:18px 20px; display:flex; align-items:flex-start; gap:14px; margin-bottom:10px; transition:background 0.2s; position:relative; }
        .notif-item.unread { border-left:3px solid var(--accent); background:rgba(229,9,20,0.04); }
        .notif-icon { width:40px; height:40px; border-radius:10px; display:flex; align-items:center; justify-content:center; font-size:18px; flex-shrink:0; }
        .notif-icon.info    { background:rgba(59,130,246,0.15); }
        .notif-icon.success { background:rgba(74,222,128,0.15); }
        .notif-icon.warning { background:rgba(245,158,11,0.15); }
        .notif-icon.movie   { background:rgba(229,9,20,0.15); }
        .notif-icon.system  { background:rgba(107,114,128,0.15); }
        .notif-body { flex:1; min-width:0; }
        .notif-title { font-size:15px; font-weight:600; color:var(--text-white); margin-bottom:4px; }
        .notif-msg   { font-size:13px; color:var(--text-muted); line-height:1.5; }
        .notif-time  { font-size:11px; color:var(--text-dim); margin-top:6px; }
        .notif-actions { display:flex; gap:6px; align-items:center; flex-shrink:0; }
        .dot { width:8px; height:8px; border-radius:50%; background:var(--accent); position:absolute; top:18px; right:60px; }
        .empty-notifs { text-align:center; padding:60px 20px; color:var(--text-dim); }
        .empty-notifs .icon { font-size:56px; margin-bottom:16px; }
    </style>
</head>
<body>
<?php require_once 'includes/navbar.php'; ?>

<div class="notifs-wrap">
    <div class="notifs-header">
        <div class="notifs-title">
            🔔 Notifications
            <?php if ($unread > 0): ?>
                <span class="unread-badge"><?= $unread ?> new</span>
            <?php endif; ?>
        </div>
        <?php if ($unread > 0): ?>
        <a href="?mark_all=1" class="btn btn-secondary btn-sm">✓ Mark All Read</a>
        <?php endif; ?>
    </div>

    <?php if ($notifs->num_rows > 0): ?>
        <?php
        $icons = ['info'=>'ℹ️','success'=>'✅','warning'=>'⚠️','movie'=>'🎬','system'=>'⚙️'];
        while ($n = $notifs->fetch_assoc()):
            $isUnread = !$n['is_read'];
        ?>
        <div class="notif-item <?= $isUnread ? 'unread' : '' ?>">
            <div class="notif-icon <?= $n['type'] ?>"><?= $icons[$n['type']] ?? 'ℹ️' ?></div>
            <div class="notif-body">
                <div class="notif-title"><?= htmlspecialchars($n['title']) ?></div>
                <div class="notif-msg"><?= htmlspecialchars($n['message']) ?></div>
                <div class="notif-time">
                    <?= date('d M Y, g:i A', strtotime($n['created_at'])) ?>
                    <?php if ($n['link']): ?>
                        · <a href="<?= htmlspecialchars($n['link']) ?>" style="color:var(--accent);">View</a>
                    <?php endif; ?>
                </div>
            </div>
            <?php if ($isUnread): ?><div class="dot"></div><?php endif; ?>
            <div class="notif-actions">
                <?php if ($isUnread): ?>
                <a href="?mark_read=<?= $n['id'] ?>" class="btn btn-sm btn-outline" title="Mark read" style="font-size:11px;padding:4px 8px;">✓</a>
                <?php endif; ?>
                <a href="?delete=<?= $n['id'] ?>" class="btn btn-sm" title="Delete"
                   style="background:rgba(229,9,20,0.1);color:var(--accent);border:1px solid var(--border-accent);font-size:11px;padding:4px 8px;"
                   onclick="return confirm('Delete this notification?')">🗑</a>
            </div>
        </div>
        <?php endwhile; ?>
    <?php else: ?>
        <div class="empty-notifs">
            <div class="icon">🔕</div>
            <h3 style="color:var(--text-muted);font-size:18px;">No notifications yet</h3>
            <p>We'll notify you about new movies, updates and more.</p>
        </div>
    <?php endif; ?>
</div>

<?php require_once 'includes/footer.php'; ?>
</body>
</html>
