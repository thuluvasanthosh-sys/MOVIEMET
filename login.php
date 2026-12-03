<?php
// ============================================================
// login.php — User Login Page
// ============================================================
require_once 'config.php';

// Redirect if already logged in
if (isLoggedIn()) redirect(SITE_URL . '/dashboard.php');

$error = '';
$redirect = isset($_GET['redirect']) ? $_GET['redirect'] : SITE_URL . '/dashboard.php';

// ── Handle Login POST ─────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = sanitize($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';

    if (empty($username) || empty($password)) {
        $error = 'Please fill in all fields.';
    } else {
        // Fetch user by username or email
        $stmt = $conn->prepare("SELECT id, username, password, role FROM users WHERE username = ? OR email = ? LIMIT 1");
        $stmt->bind_param('ss', $username, $username);
        $stmt->execute();
        $result = $stmt->get_result();
        $user = $result->fetch_assoc();

        if ($user && password_verify($password, $user['password'])) {
            // Regenerate session ID for security
            session_regenerate_id(true);
            $_SESSION['user_id']  = $user['id'];
            $_SESSION['username'] = $user['username'];
            $_SESSION['role']     = $user['role'];

            // Redirect
            if ($user['role'] === 'admin') {
                redirect(SITE_URL . '/admin/index.php');
            } else {
                redirect($redirect);
            }
        } else {
            $error = 'Invalid username or password.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sign In — Moviemate</title>
    <link rel="stylesheet" href="<?= SITE_URL ?>/css/style.css">
</head>
<body>
     <a href="<?= SITE_URL ?>/index.php"
     class="<?= basename($_SERVER['PHP_SELF']) === 'index.php' ? 'active' : '' ?>">Home</a>

<div class="auth-page">
    <div class="auth-bg"></div>
    <div class="auth-card fade-in">
        <div class="auth-logo">MOVIEMATE</div>
        <div class="auth-subtitle">Your personal movie universe</div>

        <h2 class="auth-title">Sign In</h2>

        <?php if ($error): ?>
        <div class="alert alert-error">&#10060; <?= $error ?></div>
        <?php endif; ?>

        <form id="loginForm" method="POST" action="">
            <div class="form-group">
                <label class="form-label">Username or Email</label>
                <input type="text" name="username" id="username"
                       class="form-control"
                       placeholder="Enter your username or email"
                       value="<?= isset($_POST['username']) ? sanitize($_POST['username']) : '' ?>"
                       autocomplete="username">
                <div class="form-error" id="usernameError">Please enter your username or email.</div>
            </div>
            <div class="form-group">
                <label class="form-label">Password</label>
                <input type="password" name="password" id="password"
                       class="form-control"
                       placeholder="Enter your password"
                       autocomplete="current-password">
                <div class="form-error" id="passwordError">Please enter your password.</div>
            </div>

            <button type="submit" class="btn btn-primary btn-full" id="loginBtn" style="margin-top:8px;">
                Sign In
            </button>
            <p style="text-align:center;margin-top:14px;font-size:13px;">
                <a href="<?= SITE_URL ?>/forgot_password.php" style="color:var(--text-muted);"></a>
            </p>
        </form>

        <p style="text-align:center; margin-top:20px; font-size:13px; color:var(--text-muted);">
            New to Moviemate?
            <a href="<?= SITE_URL ?>/register.php" style="color:var(--accent); font-weight:600;">Create Account</a>
        </p>

        <p style="text-align:center; margin-top:20px; font-size:13px; color:var(--text-muted);">
            <--Back to home
            <a href="<?= SITE_URL ?>/index.php" style="color:var(--accent); font-weight:600;"> Click!</a>
        </p>

        <!-- Demo credentials hint -->
        <div class="alert alert-info" style="margin-top:16px; font-size:12px;">
            <span>&#8505;</span>
            <span>Demo: username <strong>admin</strong> / password <strong>password</strong></span>
        </div>
    </div>
</div>

<script>
// Form validation
document.getElementById('loginForm').addEventListener('submit', function(e) {
    var valid = true;
    var username = document.getElementById('username');
    var password = document.getElementById('password');
    var uErr = document.getElementById('usernameError');
    var pErr = document.getElementById('passwordError');

    // Reset errors
    username.classList.remove('error');
    password.classList.remove('error');
    uErr.classList.remove('show');
    pErr.classList.remove('show');

    if (!username.value.trim()) {
        username.classList.add('error');
        uErr.classList.add('show');
        valid = false;
    }
    if (!password.value) {
        password.classList.add('error');
        pErr.classList.add('show');
        valid = false;
    }
    if (!valid) {
        e.preventDefault();
        return;
    }

    // Show loading state
    var btn = document.getElementById('loginBtn');
    btn.innerHTML = '<span class="spinner"></span> Signing in...';
    btn.disabled = true;
});

// Real-time validation clear
document.getElementById('username').addEventListener('input', function() {
    this.classList.remove('error');
    document.getElementById('usernameError').classList.remove('show');
});
document.getElementById('password').addEventListener('input', function() {
    this.classList.remove('error');
    document.getElementById('passwordError').classList.remove('show');
});
</script>
</body>
</html>
