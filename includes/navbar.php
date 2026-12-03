<?php
// ============================================================
// includes/navbar.php — Top Navigation Bar
// ============================================================
?>
<!-- Dark mode CSS -->
<link rel="stylesheet" href="<?= SITE_URL ?>/css/darkmode.css">
<!-- Toast Container -->
<div id="toast-container"></div>

<nav class="navbar" id="mainNav">
    <a href="<?= SITE_URL ?>/index.php" class="nav-logo">MOVIEMATE</a>

    <div class="nav-links">
        <a href="<?= SITE_URL ?>/index.php"
           class="<?= basename($_SERVER['PHP_SELF']) === 'index.php' ? 'active' : '' ?>">Home</a>
        <a href="<?= SITE_URL ?>/movies.php"
           class="<?= basename($_SERVER['PHP_SELF']) === 'movies.php' ? 'active' : '' ?>">Movies</a>
        <a href="<?= SITE_URL ?>/top10.php"
           class="<?= basename($_SERVER['PHP_SELF']) === 'top10.php' ? 'active' : '' ?>">🏆 Top 10</a>
        <?php if (isLoggedIn()): ?>
        <a href="<?= SITE_URL ?>/watchlist.php"
           class="<?= basename($_SERVER['PHP_SELF']) === 'watchlist.php' ? 'active' : '' ?>">My List</a>
        <a href="<?= SITE_URL ?>/continue_watching.php"
           class="<?= basename($_SERVER['PHP_SELF']) === 'continue_watching.php' ? 'active' : '' ?>">▶ Continue</a>
        <a href="<?= SITE_URL ?>/subscription.php"
           class="<?= basename($_SERVER['PHP_SELF']) === 'continue_watching.php' ? 'active' : '' ?>">💎 subscription</a>
        <a href="<?= SITE_URL ?>/reviews.php"
           class="<?= basename($_SERVER['PHP_SELF']) === 'continue_watching.php' ? 'active' : '' ?>">⭐ My Reviews</a>
        <?php endif; ?>
        <?php if (isAdmin()): ?>
        <a href="<?= SITE_URL ?>/admin/index.php"
           class="<?= strpos($_SERVER['PHP_SELF'], 'admin') !== false ? 'active' : '' ?>">&#9881; Admin</a>
        <?php endif; ?>
    </div>

    <div class="nav-right navbar-actions" data-dm-inject>
        <!-- Dark mode toggle injected by darkmode.js -->
        <!-- Search Form -->
        <form class="nav-search-form" action="<?= SITE_URL ?>/movies.php" method="GET">
            <input type="text" name="search"
                   placeholder="Search movies..."
                   value="<?= isset($_GET['search']) ? sanitize($_GET['search']) : '' ?>"
                   autocomplete="off">
            <button type="submit">&#128269;</button>
        </form>

        <?php if (isLoggedIn()): ?>
        <!-- Notifications Bell -->
        <?php
        $notifBell = 0;
if (isset($conn) && isset($_SESSION['user_id'])) {
    $nb = $conn->prepare("SELECT COUNT(*) as c FROM notifications WHERE user_id=? AND is_read=0");

    if (!$nb) {
        die("Prepare failed: " . $conn->error);
    }

    $nb->bind_param('i', $_SESSION['user_id']);
    $nb->execute();

    $result = $nb->get_result();
    $row = $result->fetch_assoc();

    $notifBell = $row['c'] ?? 0;

    $nb->close();
}?>
        <a href="<?= SITE_URL ?>/notifications.php" style="position:relative;color:var(--text-muted);text-decoration:none;font-size:18px;padding:4px;" title="Notifications">
            🔔<?php if ($notifBell > 0): ?><span style="position:absolute;top:-2px;right:-4px;background:var(--accent);color:#fff;border-radius:50%;width:16px;height:16px;font-size:9px;font-weight:700;display:flex;align-items:center;justify-content:center;"><?= $notifBell ?></span><?php endif; ?>
        </a>
        <!-- User Avatar Dropdown -->
        <div class="user-avatar-nav">
            <?= strtoupper(substr($_SESSION['username'], 0, 1)) ?>
            <div class="user-dropdown">
                <a href="<?= SITE_URL ?>/dashboard.php">&#128100; Dashboard</a>
                <a href="<?= SITE_URL ?>/watchlist.php">&#9776; My Watchlist</a>
                <a href="<?= SITE_URL ?>/continue_watching.php">▶ Continue Watching</a>
                <a href="<?= SITE_URL ?>/notifications.php">🔔 Notifications</a>
                <?php if (isAdmin()): ?>
                <hr>
                <a href="<?= SITE_URL ?>/admin/index.php">&#9881; Admin Panel</a>
                <?php endif; ?>
                <hr>
                <a href="<?= SITE_URL ?>/logout.php">&#10004; Logout</a>
            </div>
        </div>
        <?php else: ?>
        <a href="<?= SITE_URL ?>/register.php">&#128100; Register</a>
        <a href="<?= SITE_URL ?>/login.php" class="btn btn-nav-login">Sign In</a>
        <?php endif; ?>
    </div>
</nav>

<!-- Dark mode JS -->
<script src="<?= SITE_URL ?>/js/darkmode.js"></script>
<script>
// Navbar scroll effect
window.addEventListener('scroll', function() {
    var nav = document.getElementById('mainNav');
    if (window.scrollY > 50) {
        nav.classList.add('scrolled');
    } else {
        nav.classList.remove('scrolled');
    }
});

// Toast notification system
function showToast(message, type) {
    type = type || 'info';
    var container = document.getElementById('toast-container');
    var toast = document.createElement('div');
    toast.className = 'toast ' + type;
    var icons = { success: '✅', error: '❌', info: 'ℹ️', warning: '⚠️' };
    toast.innerHTML = '<span>' + (icons[type] || 'ℹ️') + '</span><span>' + message + '</span>';
    container.appendChild(toast);
    setTimeout(function() { toast.classList.add('show'); }, 10);
    setTimeout(function() {
        toast.classList.remove('show');
        setTimeout(function() { toast.remove(); }, 300);
    }, 3500);
}
</script>
