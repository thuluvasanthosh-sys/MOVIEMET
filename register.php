<?php
// ============================================================
// register.php — User Registration Page
// ============================================================
require_once 'config.php';

if (isLoggedIn()) redirect(SITE_URL . '/dashboard.php');

$error   = '';
$success = '';

// ── Handle Registration POST ──────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = sanitize($_POST['username'] ?? '');
    $email    = sanitize($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    $confirm  = $_POST['confirm_password'] ?? '';

    // Server-side validation
    if (empty($username) || empty($email) || empty($password) || empty($confirm)) {
        $error = 'All fields are required.';
    } elseif (strlen($username) < 3 || strlen($username) > 30) {
        $error = 'Username must be 3–30 characters.';
    } elseif (!preg_match('/^[a-zA-Z0-9_]+$/', $username)) {
        $error = 'Username can only contain letters, numbers, and underscores.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Please enter a valid email address.';
    } elseif (strlen($password) < 6) {
        $error = 'Password must be at least 6 characters.';
    } elseif ($password !== $confirm) {
        $error = 'Passwords do not match.';
    } else {
        // Check for duplicate username / email
        $check = $conn->prepare("SELECT id FROM users WHERE username = ? OR email = ? LIMIT 1");
        $check->bind_param('ss', $username, $email);
        $check->execute();
        $check->store_result();

        if ($check->num_rows > 0) {
            $error = 'Username or email already exists.';
        } else {
            // ✅ Hash password (THIS WAS MISSING)
            $hashed = password_hash($password, PASSWORD_BCRYPT);

            if ($hashed === false) {
                $error = 'Password hashing failed.';
            } else {
                $role = 'user';
                $subscription = 'free';

                $ins = $conn->prepare("INSERT INTO users (username, email, password, role, subscription) VALUES (?, ?, ?, ?, ?)");
                $ins->bind_param('sssss', $username, $email, $hashed, $role, $subscription);

                if ($ins->execute()) {
                    $success = 'Account created! Redirecting to login...';
                } else {
                    $error = 'Registration failed. Please try again.';
                }
            }
        }
    }
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Create Account — Moviemate</title>
    <link rel="stylesheet" href="<?= SITE_URL ?>/css/style.css">
</head>
<body>

 <a href="<?= SITE_URL ?>/index.php"
           class="<?= basename($_SERVER['PHP_SELF']) === 'index.php' ? 'active' : '' ?>">Home</a>

<div class="auth-page">
    <div class="auth-bg"></div>
    <div class="auth-card fade-in">
        <div class="auth-logo">MOVIEMATE</div>
        <div class="auth-subtitle">Join millions of movie lovers</div>

        <h2 class="auth-title">Create Account</h2>

        <?php if ($error): ?>
        <div class="alert alert-error">&#10060; <?= $error ?></div>
        <?php endif; ?>
        <?php if ($success): ?>
        <div class="alert alert-success" id="successAlert">&#10004; <?= $success ?></div>
        <script>setTimeout(function(){ window.location.href='<?= SITE_URL ?>/login.php'; }, 2000);</script>
        <?php endif; ?>

        <form id="registerForm" method="POST" action="">
            <div class="form-group">
                <label class="form-label">Username</label>
                <input type="text" name="username" id="reg_username"
                       class="form-control"
                       placeholder="Choose a username"
                       value="<?= isset($_POST['username']) ? sanitize($_POST['username']) : '' ?>"
                       autocomplete="username">
                <div class="form-error" id="usernameErr">Username must be 3–30 characters, letters/numbers/underscores only.</div>
            </div>
            <div class="form-group">
                <label class="form-label">Email Address</label>
                <input type="email" name="email" id="reg_email"
                       class="form-control"
                       placeholder="your@email.com"
                       value="<?= isset($_POST['email']) ? sanitize($_POST['email']) : '' ?>"
                       autocomplete="email">
                <div class="form-error" id="emailErr">Please enter a valid email address.</div>
            </div>
            <div class="form-group">
                <label class="form-label">Password</label>
                <input type="password" name="password" id="reg_password"
                       class="form-control"
                       placeholder="Minimum 6 characters"
                       autocomplete="new-password">
                <div class="form-error" id="passwordErr">Password must be at least 6 characters.</div>
            </div>
            <div class="form-group">
                <label class="form-label">Confirm Password</label>
                <input type="password" name="confirm_password" id="reg_confirm"
                       class="form-control"
                       placeholder="Repeat your password"
                       autocomplete="new-password">
                <div class="form-error" id="confirmErr">Passwords do not match.</div>
            </div>

            <!-- Password strength indicator -->
            <div style="margin-bottom:16px;">
                <div style="display:flex;gap:4px;height:3px;">
                    <div id="str1" style="flex:1;background:var(--border);border-radius:2px;transition:background 0.3s;"></div>
                    <div id="str2" style="flex:1;background:var(--border);border-radius:2px;transition:background 0.3s;"></div>
                    <div id="str3" style="flex:1;background:var(--border);border-radius:2px;transition:background 0.3s;"></div>
                    <div id="str4" style="flex:1;background:var(--border);border-radius:2px;transition:background 0.3s;"></div>
                </div>
                <div id="strLabel" style="font-size:11px;color:var(--text-dim);margin-top:4px;"></div>
            </div>

            <button type="submit" class="btn btn-primary btn-full" id="regBtn">
                Create Account
            </button>
        </form>

        <p style="text-align:center; margin-top:20px; font-size:13px; color:var(--text-muted);">
            Already have an account?
            <a href="<?= SITE_URL ?>/login.php" style="color:var(--accent); font-weight:600;">Sign In</a>
        </p>
        <p style="text-align:center; margin-top:20px; font-size:13px; color:var(--text-muted);">
            <--Back to home
            <a href="<?= SITE_URL ?>/index.php" style="color:var(--accent); font-weight:600;"> Click!</a>
        </p>
    </div>
</div>

<script>
// Password strength checker
document.getElementById('reg_password').addEventListener('input', function() {
    var val = this.value;
    var strength = 0;
    if (val.length >= 6)  strength++;
    if (val.length >= 10) strength++;
    if (/[A-Z]/.test(val) && /[a-z]/.test(val)) strength++;
    if (/[0-9!@#$%^&*]/.test(val)) strength++;

    var colors = ['', '#e50914', '#f59e0b', '#3b82f6', '#4ade80'];
    var labels = ['', 'Weak', 'Fair', 'Good', 'Strong'];
    for (var i = 1; i <= 4; i++) {
        document.getElementById('str' + i).style.background = i <= strength ? colors[strength] : 'var(--border)';
    }
    document.getElementById('strLabel').textContent = val.length > 0 ? labels[strength] : '';
    document.getElementById('strLabel').style.color = colors[strength];
});

// Form validation
document.getElementById('registerForm').addEventListener('submit', function(e) {
    var valid = true;
    var username = document.getElementById('reg_username');
    var email    = document.getElementById('reg_email');
    var password = document.getElementById('reg_password');
    var confirm  = document.getElementById('reg_confirm');

    // Reset all
    [username, email, password, confirm].forEach(function(el) { el.classList.remove('error'); });
    ['usernameErr','emailErr','passwordErr','confirmErr'].forEach(function(id) {
        document.getElementById(id).classList.remove('show');
    });

    if (!username.value.trim() || username.value.length < 3 || !/^[a-zA-Z0-9_]+$/.test(username.value)) {
        username.classList.add('error');
        document.getElementById('usernameErr').classList.add('show');
        valid = false;
    }
    if (!email.value.trim() || !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email.value)) {
        email.classList.add('error');
        document.getElementById('emailErr').classList.add('show');
        valid = false;
    }
    if (!password.value || password.value.length < 6) {
        password.classList.add('error');
        document.getElementById('passwordErr').classList.add('show');
        valid = false;
    }
    if (confirm.value !== password.value) {
        confirm.classList.add('error');
        document.getElementById('confirmErr').classList.add('show');
        valid = false;
    }
    if (!valid) { e.preventDefault(); return; }

    var btn = document.getElementById('regBtn');
    btn.innerHTML = '<span class="spinner"></span> Creating...';
    btn.disabled = true;
});
</script>
</body>
</html>
