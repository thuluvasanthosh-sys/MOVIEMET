<?php
// ============================================================
// includes/footer.php — Site Footer
// ============================================================
?>
<footer>
    <div class="footer-top">
        <div class="footer-brand">
            <div class="logo">MOVIEMATE</div>
            <p>Your ultimate destination for movies. Stream the best content, anytime, anywhere. Dive into a world of entertainment.</p>
        </div>
        <div class="footer-col">
            <h4>Browse</h4>
            <a href="<?= SITE_URL ?>/movies.php?category=Action">Action</a>
            <a href="<?= SITE_URL ?>/movies.php?category=Comedy">Comedy</a>
            <a href="<?= SITE_URL ?>/movies.php?category=Drama">Drama</a>
            <a href="<?= SITE_URL ?>/movies.php?category=Horror">Horror</a>
            <a href="<?= SITE_URL ?>/movies.php?category=Sci-Fi">Sci-Fi</a>
        </div>
        <div class="footer-col">
            <h4>Account</h4>
            <?php if (isLoggedIn()): ?>
            <a href="<?= SITE_URL ?>/dashboard.php">Dashboard</a>
            <a href="<?= SITE_URL ?>/watchlist.php">My Watchlist</a>
            <a href="<?= SITE_URL ?>/logout.php">Logout</a>
            <?php else: ?>
            <a href="<?= SITE_URL ?>/login.php">Sign In</a>
            <a href="<?= SITE_URL ?>/register.php">Register</a>
            <?php endif; ?>
        </div>
        <div class="footer-col">
            <h4>Info</h4>
            <a href="#">About Us</a>
            <a href="#">Privacy Policy</a>
            <a href="#">Terms of Service</a>
            <a href="#">Help Center</a>
        </div>
    </div>
    <div class="footer-bottom">
        <span>&copy; <?= date('Y') ?> Moviemate. All rights reserved.</span>
        <span>Built with ❤️ using PHP &amp; MySQL</span>
    </div>
</footer>
