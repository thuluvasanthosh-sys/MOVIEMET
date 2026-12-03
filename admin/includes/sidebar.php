<?php
// admin/includes/sidebar.php
$currentPage = basename($_SERVER['PHP_SELF']);
?>
<aside class="admin-sidebar">
    <div class="admin-brand">
        <div class="logo">MOVIEMATE</div>
        <div class="sub">Admin Panel</div>
    </div>
    <nav class="admin-nav">
        <a href="<?= SITE_URL ?>/admin/index.php"
           class="<?= $currentPage === 'index.php' ? 'active' : '' ?>">
            <span class="nav-icon">&#128202;</span> Dashboard
        </a>
        <a href="<?= SITE_URL ?>/admin/movies.php"
           class="<?= $currentPage === 'movies.php' ? 'active' : '' ?>">
            <span class="nav-icon">&#127916;</span> Movies
        </a>
        <a href="<?= SITE_URL ?>/admin/add_movie.php"
           class="<?= $currentPage === 'add_movie.php' ? 'active' : '' ?>">
            <span class="nav-icon">&#43;</span> Add Movie
        </a>
        <a href="<?= SITE_URL ?>/admin/users.php"
           class="<?= $currentPage === 'users.php' ? 'active' : '' ?>">
            <span class="nav-icon">&#128100;</span> Users
        </a>
        <div style="height:1px;background:var(--border);margin:12px 20px;"></div>
        <div style="padding:6px 20px 4px;font-size:10px;text-transform:uppercase;letter-spacing:1px;color:var(--text-dim);font-weight:700;">Analytics</div>
        <a href="<?= SITE_URL ?>/admin/trending.php"
           class="<?= $currentPage === 'trending.php' ? 'active' : '' ?>">
            <span class="nav-icon">📈</span> View Count / Trending
        </a>
        <a href="<?= SITE_URL ?>/admin/likes.php"
           class="<?= $currentPage === 'likes.php' ? 'active' : '' ?>">
            <span class="nav-icon">👍</span> Likes &amp; Dislikes
        </a>
        <div style="height:1px;background:var(--border);margin:12px 20px;"></div>
        <div style="padding:6px 20px 4px;font-size:10px;text-transform:uppercase;letter-spacing:1px;color:var(--text-dim);font-weight:700;">Content</div>
        <a href="<?= SITE_URL ?>/admin/genres.php"
           class="<?= $currentPage === 'genres.php' ? 'active' : '' ?>">
            <span class="nav-icon">🎭</span> Genre Management
        </a>
        <a href="<?= SITE_URL ?>/admin/reviews.php"
           class="<?= $currentPage === 'reviews.php' ? 'active' : '' ?>">
            <span class="nav-icon">💬</span> Review Moderation
        </a>
        <div style="height:1px;background:var(--border);margin:12px 20px;"></div>
        <div style="padding:6px 20px 4px;font-size:10px;text-transform:uppercase;letter-spacing:1px;color:var(--text-dim);font-weight:700;">Users</div>
        <a href="<?= SITE_URL ?>/admin/subscribers.php"
           class="<?= $currentPage === 'subscribers.php' ? 'active' : '' ?>">
            <span class="nav-icon">💎</span> Subscribers
        </a>
        <a href="<?= SITE_URL ?>/admin/notifications.php"
           class="<?= $currentPage === 'notifications.php' ? 'active' : '' ?>">
            <span class="nav-icon">🔔</span> Notifications
        </a>
        <div style="height:1px;background:var(--border);margin:12px 20px;"></div>
        <a href="<?= SITE_URL ?>/index.php">
            <span class="nav-icon">&#127968;</span> View Site
        </a>
        <a href="<?= SITE_URL ?>/logout.php" style="color:#f87171 !important;">
            <span class="nav-icon">&#10004;</span> Logout
        </a>
    </nav>
</aside>
