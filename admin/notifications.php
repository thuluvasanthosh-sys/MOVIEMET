<?php
// ============================================================
// admin/notifications.php — Admin Notifications Manager (ADMIN)
// ============================================================
require_once '../config.php';
requireAdmin();

// Ensure notifications table exists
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

$msg   = '';
$error = '';

// ── CSRF token generation ─────────────────────────────────────
if (session_status() === PHP_SESSION_NONE) session_start();
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrfToken = $_SESSION['csrf_token'];

// ── Send notification ─────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['send'])) {

    // CSRF check
    if (!hash_equals($csrfToken, $_POST['csrf_token'] ?? '')) {
        $error = 'Invalid CSRF token. Please refresh and try again.';
    } else {
        $target  = sanitize($_POST['target']  ?? 'all');
        $title   = sanitize($_POST['title']   ?? '');
        $message = sanitize($_POST['message'] ?? '');
        $type    = sanitize($_POST['type']    ?? 'info');
        $link    = trim($_POST['link']        ?? '');

        $validTypes = ['info', 'success', 'warning', 'movie', 'system'];
        if (!in_array($type, $validTypes)) $type = 'info';

        // Server-side validation mirrors the JS rules
        $titleLen   = mb_strlen($title);
        $messageLen = mb_strlen($message);

        if ($titleLen < 3 || $titleLen > 100) {
            $error = 'Title must be between 3 and 100 characters.';
        } elseif ($messageLen < 10 || $messageLen > 1000) {
            $error = 'Message must be between 10 and 1000 characters.';
        } elseif (!empty($link) && !filter_var($link, FILTER_VALIDATE_URL)) {
            $error = 'Link must be a valid URL (e.g. https://example.com).';
        } else {
            // Sanitize link: allow only http/https to prevent javascript: URIs
            $linkVal = '/notifications.php';
            if (!empty($link)) {
                $parsedScheme = parse_url($link, PHP_URL_SCHEME);
                if (in_array(strtolower($parsedScheme), ['http', 'https'])) {
                    $linkVal = $link;
                } else {
                    $error = 'Link must start with http:// or https://.';
                }
            }

            if (empty($error)) {
                if ($target === 'all') {
                    $users = $conn->query("SELECT id FROM users WHERE role = 'user'");
                    $count = 0;
                    // FIX: prepare once, bind and execute inside loop
                    $ins = $conn->prepare("INSERT INTO notifications (user_id, title, message, type, link) VALUES (?,?,?,?,?)");
                    while ($u = $users->fetch_assoc()) {
                        $ins->bind_param('issss', $u['id'], $title, $message, $type, $linkVal);
                        $ins->execute();
                        $count++;
                    }
                    // FIX: escape $msg output (htmlspecialchars applied at render)
                    $msg = "Notification sent to {$count} user(s)!";
                } else {
                    $uid = (int)$target;
                    if ($uid <= 0) {
                        $error = 'Invalid target user.';
                    } else {
                        $ins = $conn->prepare("INSERT INTO notifications (user_id, title, message, type, link) VALUES (?,?,?,?,?)");
                        $ins->bind_param('issss', $uid, $title, $message, $type, $linkVal);
                        if ($ins->execute()) {
                            $msg = 'Notification sent to selected user!';
                        } else {
                            $error = 'Failed to send notification.';
                        }
                    }
                }
            }
        }
    }
}

// ── Delete notification ───────────────────────────────────────
// FIX: removed duplicate dangling prepare()->bind_param() call
if (isset($_GET['delete'])) {
    $nid = (int)$_GET['delete'];
    if ($nid > 0) {
        $del = $conn->prepare("DELETE FROM notifications WHERE id = ?");
        $del->bind_param('i', $nid);
        $del->execute();
    }
    redirect(SITE_URL . '/admin/notifications.php');
}

// ── Fetch recent notifications ────────────────────────────────
$notifs = $conn->query("
    SELECT n.*, u.username
    FROM notifications n
    JOIN users u ON n.user_id = u.id
    ORDER BY n.created_at DESC
    LIMIT 50
");

// ── Stats ─────────────────────────────────────────────────────
$totalNotifs = $conn->query("SELECT COUNT(*) as c FROM notifications")->fetch_assoc()['c'];
$unread      = $conn->query("SELECT COUNT(*) as c FROM notifications WHERE is_read = 0")->fetch_assoc()['c'];
$read        = $totalNotifs - $unread;

// ── Users list for targeting ──────────────────────────────────
$allUsers = $conn->query("SELECT id, username, email FROM users WHERE role = 'user' ORDER BY username");
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Notifications — Admin</title>
    <link rel="stylesheet" href="<?= SITE_URL ?>/css/style.css">
    <style>
        .notif-type-badge { display:inline-block; border-radius:4px; padding:2px 8px; font-size:10px; font-weight:700; text-transform:uppercase; letter-spacing:0.5px; }
        .notif-type-info    { background:rgba(59,130,246,0.15);  color:#60a5fa; }
        .notif-type-success { background:rgba(74,222,128,0.15);  color:#4ade80; }
        .notif-type-warning { background:rgba(245,158,11,0.15);  color:#fbbf24; }
        .notif-type-movie   { background:rgba(229,9,20,0.15);    color:var(--accent); }
        .notif-type-system  { background:rgba(107,114,128,0.15); color:#9ca3af; }
        .compose-card { background:var(--bg-card); border:1px solid var(--border); border-radius:14px; padding:28px; margin-bottom:24px; }
        .compose-card h2 { font-size:18px; font-weight:700; color:var(--text-white); margin-bottom:20px; }
        .type-picker { display:flex; gap:8px; flex-wrap:wrap; margin-bottom:4px; }
        .type-opt { display:none; }
        .type-opt + label { padding:6px 14px; border:1px solid var(--border); border-radius:20px; font-size:12px; font-weight:600; cursor:pointer; color:var(--text-muted); transition:all 0.2s; }
        .type-opt:checked + label { border-color:var(--accent); color:var(--accent); background:rgba(229,9,20,0.08); }
        .read-dot { width:8px; height:8px; border-radius:50%; display:inline-block; }
        .read-dot.unread { background:var(--accent); }
        .read-dot.read   { background:var(--border); }

        /* ── JS Validation styles ── */
        .field-error {
            color: #f87171;
            font-size: 11px;
            margin-top: 4px;
            display: none;
            align-items: center;
            gap: 4px;
        }
        .field-error.visible { display: flex; }
        .form-control.invalid { border-color: #f87171 !important; box-shadow: 0 0 0 2px rgba(248,113,113,0.15); }
        .form-control.valid   { border-color: #4ade80 !important; }
        .char-counter {
            font-size: 11px;
            color: var(--text-dim);
            text-align: right;
            margin-top: 3px;
            transition: color 0.2s;
        }
        .char-counter.warn  { color: #fbbf24; }
        .char-counter.over  { color: #f87171; font-weight: 600; }
        #send-btn:disabled  { opacity: 0.5; cursor: not-allowed; }
        .form-summary-error {
            background: rgba(248,113,113,0.1);
            border: 1px solid rgba(248,113,113,0.35);
            border-radius: 8px;
            padding: 10px 14px;
            color: #f87171;
            font-size: 13px;
            margin-bottom: 14px;
            display: none;
        }
        .form-summary-error.visible { display: block; }
        .spinner {
            display: inline-block;
            width: 14px; height: 14px;
            border: 2px solid rgba(255,255,255,0.3);
            border-top-color: #fff;
            border-radius: 50%;
            animation: spin 0.7s linear infinite;
            vertical-align: middle;
            margin-right: 6px;
            display: none;
        }
        @keyframes spin { to { transform: rotate(360deg); } }
    </style>
</head>
<body>
<div class="admin-layout">
    <?php require_once 'includes/sidebar.php'; ?>
    <div class="admin-main">
        <div class="admin-topbar">
            <h1 class="admin-page-title">🔔 Notifications</h1>
            <div style="font-size:13px;color:var(--text-muted);"><?= (int)$totalNotifs ?> total · <?= (int)$unread ?> unread</div>
        </div>

        <!-- Stats -->
        <div class="stats-grid fade-in" style="grid-template-columns:repeat(3,1fr);max-width:500px;margin-bottom:24px;">
            <div class="stat-card"><div class="stat-icon">📨</div><div class="stat-value"><?= (int)$totalNotifs ?></div><div class="stat-label">Total Sent</div></div>
            <div class="stat-card"><div class="stat-icon">🔴</div><div class="stat-value"><?= (int)$unread ?></div><div class="stat-label">Unread</div></div>
            <div class="stat-card"><div class="stat-icon">✅</div><div class="stat-value"><?= (int)$read ?></div><div class="stat-label">Read</div></div>
        </div>

        <!-- FIX: escape $msg and $error with htmlspecialchars to prevent XSS -->
        <?php if ($msg): ?>
            <div class="alert alert-success" style="margin-bottom:20px;">✅ <?= htmlspecialchars($msg) ?></div>
        <?php endif; ?>
        <?php if ($error): ?>
            <div class="alert alert-error" style="margin-bottom:20px;">❌ <?= htmlspecialchars($error) ?></div>
        <?php endif; ?>

        <!-- Compose -->
        <div class="compose-card">
            <h2>📢 Send Notification</h2>

            <!-- JS summary error banner -->
            <div class="form-summary-error" id="form-summary-error" role="alert" aria-live="polite"></div>

            <form method="POST" id="notif-form" novalidate>
                <!-- CSRF token -->
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">

                <div style="display:grid;grid-template-columns:1fr 1fr;gap:16px;">
                    <!-- Target -->
                    <div class="form-group">
                        <label class="form-label" for="target">Send To</label>
                        <select name="target" id="target" class="form-control">
                            <option value="all">📢 All Users (Broadcast)</option>
                            <?php while ($u = $allUsers->fetch_assoc()): ?>
                            <option value="<?= (int)$u['id'] ?>">
                                <?= htmlspecialchars($u['username']) ?> (<?= htmlspecialchars($u['email']) ?>)
                            </option>
                            <?php endwhile; ?>
                        </select>
                    </div>

                    <!-- Title -->
                    <div class="form-group">
                        <label class="form-label" for="notif-title">Title <span style="color:#f87171">*</span></label>
                        <input type="text" name="title" id="notif-title" class="form-control"
                               placeholder="Notification title…" maxlength="100" autocomplete="off">
                        <div class="char-counter" id="title-counter">0 / 100</div>
                        <div class="field-error" id="title-error">⚠ <span></span></div>
                    </div>
                </div>

                <!-- Message -->
                <div class="form-group">
                    <label class="form-label" for="notif-message">Message <span style="color:#f87171">*</span></label>
                    <textarea name="message" id="notif-message" class="form-control" rows="3"
                              placeholder="Write your message…" maxlength="1000"
                              style="resize:vertical;"></textarea>
                    <div class="char-counter" id="message-counter">0 / 1000</div>
                    <div class="field-error" id="message-error">⚠ <span></span></div>
                </div>

                <div style="display:grid;grid-template-columns:1fr 1fr;gap:16px;">
                    <!-- Type -->
                    <div class="form-group">
                        <label class="form-label">Type</label>
                        <div class="type-picker">
                            <?php foreach (['info'=>'ℹ️ Info','success'=>'✅ Success','warning'=>'⚠️ Warning','movie'=>'🎬 Movie','system'=>'⚙️ System'] as $v=>$l): ?>
                            <input type="radio" name="type" value="<?= $v ?>" id="type_<?= $v ?>" class="type-opt" <?= $v==='info' ? 'checked' : '' ?>>
                            <label for="type_<?= $v ?>"><?= $l ?></label>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <!-- Link -->
                    <div class="form-group">
                        <label class="form-label" for="notif-link">Link <span style="color:var(--text-dim);font-weight:400;">(optional)</span></label>
                        <input type="url" name="link" id="notif-link" class="form-control"
                               placeholder="https://…" autocomplete="off">
                        <div class="field-error" id="link-error">⚠ <span></span></div>
                    </div>
                </div>

                <button type="submit" name="send" id="send-btn" class="btn btn-primary">
                    <span class="spinner" id="send-spinner"></span>
                    📤 Send Notification
                </button>
            </form>
        </div>

        <!-- Recent Notifications Table -->
        <div class="data-table-wrap">
            <div class="data-table-header">
                <span class="data-table-title">📋 Recent Notifications (Last 50)</span>
            </div>
            <table class="data-table">
                <thead>
                    <tr>
                        <th style="width:16px;"></th>
                        <th>User</th>
                        <th>Title</th>
                        <th>Message</th>
                        <th>Type</th>
                        <th>Sent</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                <?php if ($notifs && $notifs->num_rows > 0): ?>
                    <?php while ($n = $notifs->fetch_assoc()): ?>
                    <tr>
                        <td><span class="read-dot <?= $n['is_read'] ? 'read' : 'unread' ?>"></span></td>
                        <td>
                            <div style="display:flex;align-items:center;gap:6px;">
                                <div style="width:24px;height:24px;background:var(--accent);border-radius:5px;display:flex;align-items:center;justify-content:center;font-size:10px;font-weight:700;flex-shrink:0;">
                                    <?= htmlspecialchars(strtoupper(substr($n['username'], 0, 1))) ?>
                                </div>
                                <span style="color:var(--text-light);"><?= htmlspecialchars($n['username']) ?></span>
                            </div>
                        </td>
                        <td style="color:var(--text-white);font-weight:500;max-width:160px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;"><?= htmlspecialchars($n['title']) ?></td>
                        <td style="color:var(--text-muted);font-size:12px;max-width:200px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;"><?= htmlspecialchars($n['message']) ?></td>
                        <td><span class="notif-type-badge notif-type-<?= htmlspecialchars($n['type']) ?>"><?= htmlspecialchars($n['type']) ?></span></td>
                        <td style="font-size:12px;color:var(--text-dim);"><?= htmlspecialchars(date('d M y, g:i A', strtotime($n['created_at']))) ?></td>
                        <td>
                            <a href="?delete=<?= (int)$n['id'] ?>" class="btn btn-sm"
                               style="background:rgba(229,9,20,0.12);color:var(--accent);border:1px solid var(--border-accent);"
                               onclick="return confirmDelete(event, this)">🗑</a>
                        </td>
                    </tr>
                    <?php endwhile; ?>
                <?php else: ?>
                    <tr><td colspan="7" style="text-align:center;padding:40px;color:var(--text-dim);">No notifications sent yet.</td></tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<script>
(function () {
    'use strict';

    // ── Config ────────────────────────────────────────────────
    const RULES = {
        title: {
            min: 3, max: 100,
            required: true,
            messages: {
                required : 'Title is required.',
                min      : 'Title must be at least 3 characters.',
                max      : 'Title cannot exceed 100 characters.',
            }
        },
        message: {
            min: 10, max: 1000,
            required: true,
            messages: {
                required : 'Message is required.',
                min      : 'Message must be at least 10 characters.',
                max      : 'Message cannot exceed 1000 characters.',
            }
        },
        link: {
            required: false,
            url: true,
            messages: {
                url: 'Please enter a valid URL starting with http:// or https://',
            }
        }
    };

    // ── Element refs ──────────────────────────────────────────
    const form        = document.getElementById('notif-form');
    const sendBtn     = document.getElementById('send-btn');
    const spinner     = document.getElementById('send-spinner');
    const summaryBox  = document.getElementById('form-summary-error');

    const titleInput   = document.getElementById('notif-title');
    const messageInput = document.getElementById('notif-message');
    const linkInput    = document.getElementById('notif-link');

    const titleCounter   = document.getElementById('title-counter');
    const messageCounter = document.getElementById('message-counter');

    // ── Helpers ───────────────────────────────────────────────
    function getErrorEl(fieldId) {
        return document.getElementById(fieldId + '-error');
    }

    function setError(input, errorEl, msg) {
        input.classList.add('invalid');
        input.classList.remove('valid');
        errorEl.classList.add('visible');
        errorEl.querySelector('span').textContent = msg;
        input.setAttribute('aria-invalid', 'true');
    }

    function clearError(input, errorEl) {
        input.classList.remove('invalid');
        errorEl.classList.remove('visible');
        errorEl.querySelector('span').textContent = '';
        input.removeAttribute('aria-invalid');
    }

    function markValid(input) {
        input.classList.add('valid');
    }

    function isValidUrl(value) {
        try {
            const u = new URL(value);
            return u.protocol === 'http:' || u.protocol === 'https:';
        } catch (_) {
            return false;
        }
    }

    function updateCounter(counter, current, max) {
        counter.textContent = current + ' / ' + max;
        counter.classList.toggle('warn', current >= max * 0.85 && current < max);
        counter.classList.toggle('over', current > max);
    }

    // ── Single-field validator ────────────────────────────────
    function validateField(input, ruleName) {
        const rule     = RULES[ruleName];
        const errorEl  = getErrorEl(input.id.replace('notif-', ''));
        const val      = input.value.trim();
        const len      = val.length;

        if (rule.required && len === 0) {
            setError(input, errorEl, rule.messages.required);
            return false;
        }
        if (rule.min && len > 0 && len < rule.min) {
            setError(input, errorEl, rule.messages.min);
            return false;
        }
        if (rule.max && len > rule.max) {
            setError(input, errorEl, rule.messages.max);
            return false;
        }
        if (rule.url && len > 0 && !isValidUrl(val)) {
            setError(input, errorEl, rule.messages.url);
            return false;
        }

        clearError(input, errorEl);
        if (len > 0) markValid(input);
        return true;
    }

    // ── Full form validation ──────────────────────────────────
    function validateAll() {
        const results = [
            validateField(titleInput,   'title'),
            validateField(messageInput, 'message'),
            validateField(linkInput,    'link'),
        ];
        return results.every(Boolean);
    }

    // ── Live char counters ────────────────────────────────────
    titleInput.addEventListener('input', function () {
        updateCounter(titleCounter, this.value.length, RULES.title.max);
        if (this.classList.contains('invalid') || this.value.length >= RULES.title.min) {
            validateField(this, 'title');
        }
    });

    messageInput.addEventListener('input', function () {
        updateCounter(messageCounter, this.value.length, RULES.message.max);
        if (this.classList.contains('invalid') || this.value.length >= RULES.message.min) {
            validateField(this, 'message');
        }
    });

    // ── Live validation on blur ───────────────────────────────
    titleInput.addEventListener('blur',   () => validateField(titleInput,   'title'));
    messageInput.addEventListener('blur', () => validateField(messageInput, 'message'));
    linkInput.addEventListener('blur',    () => validateField(linkInput,    'link'));

    // Clear link error on input
    linkInput.addEventListener('input', function () {
        if (this.classList.contains('invalid')) validateField(this, 'link');
    });

    // ── Submit handler ────────────────────────────────────────
    form.addEventListener('submit', function (e) {
        summaryBox.classList.remove('visible');
        summaryBox.textContent = '';

        const valid = validateAll();

        if (!valid) {
            e.preventDefault();

            // Collect visible field errors for summary
            const errorMessages = [];
            ['title', 'message', 'link'].forEach(function (id) {
                const el = document.getElementById(id + '-error');
                if (el && el.classList.contains('visible')) {
                    errorMessages.push(el.querySelector('span').textContent);
                }
            });

            summaryBox.textContent = 'Please fix the following: ' + errorMessages.join(' · ');
            summaryBox.classList.add('visible');

            // Scroll to first invalid field
            const firstInvalid = form.querySelector('.invalid');
            if (firstInvalid) {
                firstInvalid.scrollIntoView({ behavior: 'smooth', block: 'center' });
                firstInvalid.focus();
            }
            return;
        }

        // Show spinner while submitting
        sendBtn.disabled = true;
        spinner.style.display = 'inline-block';
    });

    // ── Delete confirmation (replaces inline onclick) ─────────
    window.confirmDelete = function (e, anchor) {
        if (!confirm('Are you sure you want to delete this notification? This action cannot be undone.')) {
            e.preventDefault();
            return false;
        }
        return true;
    };
})();
</script>
</body>
</html>