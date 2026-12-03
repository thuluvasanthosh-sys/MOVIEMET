<?php
// ============================================================
// subscription.php — Subscription Plans (USER)
// ============================================================
require_once 'config.php';
requireLogin();

if (session_status() === PHP_SESSION_NONE) session_start();

$userId = $_SESSION['user_id'];

// ── CSRF token ────────────────────────────────────────────────
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrfToken = $_SESSION['csrf_token'];

// ── Ensure columns exist (compatible with MySQL 5.7+) ────────
// ADD COLUMN IF NOT EXISTS is only MySQL 8.0.29+, so we use SHOW COLUMNS instead
$_cols = ['subscription', 'subscription_expires', 'subscription_cancelled_at'];
$_defs = [
    'subscription'             => "VARCHAR(20)  NOT NULL DEFAULT 'free'",
    'subscription_expires'     => "DATE         DEFAULT NULL",
    'subscription_cancelled_at'=> "TIMESTAMP    NULL DEFAULT NULL",
];
$_existing = [];
$_res = $conn->query("SHOW COLUMNS FROM users");
while ($_row = $_res->fetch_assoc()) $_existing[] = $_row['Field'];
foreach ($_cols as $_col) {
    if (!in_array($_col, $_existing)) {
        $conn->query("ALTER TABLE users ADD COLUMN {$_col} {$_defs[$_col]}");
    }
}
unset($_cols, $_defs, $_existing, $_res, $_row, $_col);

$msg   = '';
$error = '';

// ── Subscribe ─────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['subscribe'])) {
    // CSRF check
    if (!hash_equals($csrfToken, $_POST['csrf_token'] ?? '')) {
        $error = 'Invalid request. Please refresh and try again.';
    } else {
        $plan = sanitize($_POST['plan'] ?? '');
        // FIX: validate UPI ref server-side too
        $upiRef  = trim($_POST['upi_ref']  ?? '');
        $method  = sanitize($_POST['method'] ?? '');

        $validPlans   = ['basic', 'premium', 'ultimate'];
        $validMethods = ['upi', 'card', 'netbanking', 'wallet'];

        if (!in_array($plan, $validPlans)) {
            $error = 'Invalid plan selected.';
        } elseif (!in_array($method, $validMethods)) {
            $error = 'Invalid payment method.';
        } elseif (empty($upiRef) || strlen($upiRef) < 6) {
            $error = 'Invalid payment reference. Please complete payment first.';
        } else {
            $expires = date('Y-m-d', strtotime('+30 days'));
            $upd = $conn->prepare(
                "UPDATE users SET subscription = ?, subscription_expires = ?, subscription_cancelled_at = NULL WHERE id = ?"
            );
            $upd->bind_param('ssi', $plan, $expires, $userId);
            if ($upd->execute()) {
                // FIX: htmlspecialchars applied at render, safe to set here
                $msg = "Successfully subscribed to " . ucfirst($plan) . " plan!";
                $_SESSION['subscription'] = $plan;
            } else {
                $error = "Failed to update subscription. Please try again.";
            }
        }
    }
}

// ── Downgrade to Free ─────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['downgrade'])) {
    if (!hash_equals($csrfToken, $_POST['csrf_token'] ?? '')) {
        $error = 'Invalid request. Please refresh and try again.';
    } else {
        $upd = $conn->prepare("UPDATE users SET subscription = 'free', subscription_expires = NULL, subscription_cancelled_at = NULL WHERE id = ?");
        $upd->bind_param('i', $userId);
        if ($upd->execute()) {
            $msg = "You have been moved to the Free plan.";
            $_SESSION['subscription'] = 'free';
        } else {
            $error = "Failed to downgrade. Please try again.";
        }
    }
}

// ── Cancel subscription (end at period end) ───────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['cancel'])) {
    if (!hash_equals($csrfToken, $_POST['csrf_token'] ?? '')) {
        $error = 'Invalid request. Please refresh and try again.';
    } else {
        $now = date('Y-m-d H:i:s');
        $upd = $conn->prepare("UPDATE users SET subscription_cancelled_at = ? WHERE id = ?");
        $upd->bind_param('si', $now, $userId);
        if ($upd->execute()) {
            $msg = "Your subscription has been cancelled. You'll retain access until your billing period ends.";
        } else {
            $error = "Failed to cancel subscription. Please try again.";
        }
    }
}

// ── Reload fresh user data ────────────────────────────────────
$uStmt = $conn->prepare("SELECT id, username, email, subscription, subscription_expires, subscription_cancelled_at FROM users WHERE id = ? LIMIT 1");
$uStmt->bind_param('i', $userId);
$uStmt->execute();
$user = $uStmt->get_result()->fetch_assoc();

$currentPlan = $user['subscription'] ?? 'free';
$isCancelled = !empty($user['subscription_cancelled_at']);
$isExpired   = !empty($user['subscription_expires']) && strtotime($user['subscription_expires']) < time();

// If already expired and cancelled, reset to free automatically
if ($isExpired && $isCancelled) {
    $conn->prepare("UPDATE users SET subscription = 'free', subscription_expires = NULL, subscription_cancelled_at = NULL WHERE id = ?")->bind_param('i', $userId)->execute ?? null;
    // re-read
    $uStmt->execute();
    $user = $uStmt->get_result()->fetch_assoc();
    $currentPlan = 'free';
    $isCancelled  = false;
    $isExpired    = false;
}

$plans = [
    'free'     => [
        'name'     => 'Free',
        'price'    => '₹0',
        'period'   => 'forever',
        'color'    => '#6b7280',
        'badge'    => null,
        'features' => [
            ['text'=>'10 Movies / month',   'ok'=>true],
            ['text'=>'480p Quality',         'ok'=>true],
            ['text'=>'Ad-supported',         'ok'=>false],
            ['text'=>'1 Screen',             'ok'=>true],
            ['text'=>'No downloads',         'ok'=>false],
        ],
    ],
    'basic'    => [
        'name'     => 'Basic',
        'price'    => '₹149',
        'period'   => '/month',
        'color'    => '#3b82f6',
        'badge'    => null,
        'features' => [
            ['text'=>'Unlimited Movies',     'ok'=>true],
            ['text'=>'720p HD Quality',      'ok'=>true],
            ['text'=>'Ad-free',              'ok'=>true],
            ['text'=>'1 Screen',             'ok'=>true],
            ['text'=>'Downloads',            'ok'=>true],
        ],
    ],
    'premium'  => [
        'name'     => 'Premium',
        'price'    => '₹299',
        'period'   => '/month',
        'color'    => '#e50914',
        'badge'    => 'MOST POPULAR',
        'features' => [
            ['text'=>'Unlimited Movies',     'ok'=>true],
            ['text'=>'1080p Full HD',        'ok'=>true],
            ['text'=>'Ad-free',              'ok'=>true],
            ['text'=>'2 Screens',            'ok'=>true],
            ['text'=>'Downloads',            'ok'=>true],
        ],
    ],
    'ultimate' => [
        'name'     => 'Ultimate',
        'price'    => '₹499',
        'period'   => '/month',
        'color'    => '#f59e0b',
        'badge'    => 'BEST VALUE',
        'features' => [
            ['text'=>'Unlimited Movies',     'ok'=>true],
            ['text'=>'4K Ultra HD',          'ok'=>true],
            ['text'=>'Ad-free',              'ok'=>true],
            ['text'=>'4 Screens',            'ok'=>true],
            ['text'=>'Downloads + Early Access','ok'=>true],
        ],
    ],
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Subscription Plans — Moviemet</title>
    <link rel="stylesheet" href="<?= SITE_URL ?>/css/style.css">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Bebas+Neue&family=DM+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        /* ── Base overrides ── */
        body { font-family: 'DM Sans', sans-serif; }

        /* ── Hero ── */
        .plans-hero { text-align:center; padding:60px 5% 40px; position:relative; }
        .plans-hero h1 { font-family:'Bebas Neue',sans-serif; font-size:clamp(42px,7vw,80px); color:var(--text-white); letter-spacing:2px; line-height:1; }
        .plans-hero p  { color:var(--text-muted); font-size:16px; margin-top:10px; }
        .current-status-bar {
            display:inline-flex; align-items:center; gap:10px;
            margin-top:16px; padding:10px 20px;
            background:rgba(255,255,255,0.05); border:1px solid rgba(255,255,255,0.1);
            border-radius:40px; font-size:14px; color:var(--text-light);
        }
        .current-status-bar strong { color:#fff; }
        .cancelled-pill {
            background:rgba(245,158,11,0.15); color:#f59e0b;
            border:1px solid rgba(245,158,11,0.3);
            border-radius:20px; padding:2px 10px; font-size:12px; font-weight:600;
        }

        /* ── Plans grid ── */
        .plans-grid { display:grid; grid-template-columns:repeat(auto-fit,minmax(240px,1fr)); gap:24px; max-width:1140px; margin:0 auto; padding:0 5% 60px; }
        .plan-card {
            background:var(--bg-card); border:2px solid var(--border); border-radius:20px;
            padding:32px 24px; position:relative;
            transition:transform 0.25s, box-shadow 0.25s;
            display:flex; flex-direction:column;
        }
        .plan-card:hover { transform:translateY(-8px); box-shadow:0 24px 64px rgba(0,0,0,0.45); }
        .plan-card.current { border-color:var(--accent); box-shadow:0 0 0 1px var(--accent); }
        .plan-badge {
            position:absolute; top:-13px; left:50%; transform:translateX(-50%);
            font-size:10px; font-weight:700; padding:4px 16px;
            border-radius:20px; letter-spacing:1.5px; white-space:nowrap;
            font-family:'DM Sans', sans-serif;
        }
        .plan-name  { font-family:'Bebas Neue',sans-serif; font-size:28px; letter-spacing:1px; color:var(--text-white); }
        .plan-price { font-family:'Bebas Neue',sans-serif; font-size:52px; letter-spacing:-1px; margin:14px 0 2px; line-height:1; }
        .plan-period{ font-size:12px; color:var(--text-muted); margin-bottom:24px; }
        .plan-divider { border:none; border-top:1px solid var(--border); margin:0 0 20px; }
        .plan-features { list-style:none; padding:0; margin:0 0 28px; display:flex; flex-direction:column; gap:9px; flex:1; }
        .plan-features li { font-size:13.5px; color:var(--text-light); display:flex; align-items:center; gap:9px; }
        .feat-icon { width:18px; height:18px; border-radius:50%; display:flex; align-items:center; justify-content:center; font-size:10px; flex-shrink:0; font-weight:700; }
        .feat-yes { background:rgba(74,222,128,0.15); color:#4ade80; }
        .feat-no  { background:rgba(107,114,128,0.1);  color:#6b7280; }
        .plan-features li.no { color:var(--text-dim); }
        .current-badge { display:inline-flex; align-items:center; gap:6px; background:rgba(229,9,20,0.12); color:var(--accent); border:1px solid rgba(229,9,20,0.25); border-radius:8px; padding:5px 12px; font-size:12px; font-weight:600; margin-bottom:14px; width:fit-content; }
        .btn-full { width:100%; }
        .secure-note { font-size:11px; color:var(--text-dim); text-align:center; margin-top:10px; }

        /* ── Cancel button ── */
        .btn-cancel {
            width:100%; padding:10px; border-radius:10px;
            background:transparent; border:1px solid rgba(245,158,11,0.3);
            color:#f59e0b; font-size:13px; font-weight:600; cursor:pointer;
            margin-top:8px; transition:background 0.2s;
        }
        .btn-cancel:hover { background:rgba(245,158,11,0.08); }

        /* ── Alert ── */
        .alert { padding:12px 18px; border-radius:10px; font-size:14px; max-width:680px; margin:0 auto 20px; }
        .alert-success { background:rgba(74,222,128,0.1); border:1px solid rgba(74,222,128,0.3); color:#4ade80; }
        .alert-error   { background:rgba(248,113,113,0.1); border:1px solid rgba(248,113,113,0.3); color:#f87171; }

        /* ═══════════════════════════════════════════════════════
           PAYMENT MODAL
        ═══════════════════════════════════════════════════════ */
        .modal-overlay {
            position:fixed; inset:0; background:rgba(0,0,0,0.75);
            backdrop-filter:blur(6px); z-index:1000;
            display:none; align-items:center; justify-content:center;
            padding:20px;
        }
        .modal-overlay.open { display:flex; }

        .payment-modal {
            background:#131313; border:1px solid rgba(255,255,255,0.1);
            border-radius:24px; width:100%; max-width:500px;
            overflow:hidden; position:relative;
            animation: modalIn 0.3s cubic-bezier(0.34,1.56,0.64,1);
        }
        @keyframes modalIn { from { opacity:0; transform:scale(0.92) translateY(20px); } to { opacity:1; transform:none; } }

        .modal-header {
            padding:24px 28px 20px;
            border-bottom:1px solid rgba(255,255,255,0.07);
            display:flex; justify-content:space-between; align-items:flex-start;
        }
        .modal-plan-name { font-family:'Bebas Neue',sans-serif; font-size:30px; color:#fff; letter-spacing:1px; }
        .modal-plan-price { font-size:13px; color:var(--text-muted); margin-top:2px; }
        .modal-close {
            width:32px; height:32px; border-radius:50%;
            background:rgba(255,255,255,0.06); border:none;
            color:#fff; font-size:18px; cursor:pointer;
            display:flex; align-items:center; justify-content:center;
            flex-shrink:0; transition:background 0.2s;
        }
        .modal-close:hover { background:rgba(255,255,255,0.12); }

        .modal-body { padding:24px 28px; }

        /* Order summary */
        .order-summary {
            background:rgba(255,255,255,0.04); border:1px solid rgba(255,255,255,0.07);
            border-radius:12px; padding:16px; margin-bottom:22px;
        }
        .order-row { display:flex; justify-content:space-between; font-size:13px; margin-bottom:8px; color:var(--text-muted); }
        .order-row:last-child { margin-bottom:0; font-size:14px; font-weight:700; color:#fff; border-top:1px solid rgba(255,255,255,0.08); padding-top:10px; margin-top:4px; }
        .order-row span:last-child { color:#fff; }

        /* Method tabs */
        .method-tabs { display:flex; gap:8px; margin-bottom:20px; flex-wrap:wrap; }
        .method-tab {
            flex:1; min-width:80px; padding:10px 8px;
            border:1.5px solid rgba(255,255,255,0.1); border-radius:10px;
            background:transparent; color:var(--text-muted);
            font-size:12px; font-weight:600; cursor:pointer;
            transition:all 0.2s; text-align:center;
        }
        .method-tab.active {
            border-color:var(--accent);
            background:rgba(229,9,20,0.1);
            color:#fff;
        }
        .method-icon { font-size:20px; display:block; margin-bottom:4px; }

        /* Method panels */
        .method-panel { display:none; }
        .method-panel.active { display:block; }

        /* Form fields */
        .pay-label { font-size:12px; font-weight:600; color:var(--text-muted); margin-bottom:6px; display:block; text-transform:uppercase; letter-spacing:0.5px; }
        .pay-input {
            width:100%; background:rgba(255,255,255,0.05);
            border:1.5px solid rgba(255,255,255,0.1); border-radius:10px;
            padding:12px 14px; color:#fff; font-size:14px;
            font-family:'DM Sans', sans-serif; margin-bottom:16px;
            transition:border-color 0.2s; box-sizing:border-box;
        }
        .pay-input:focus { outline:none; border-color:rgba(229,9,20,0.5); }
        .pay-input.invalid { border-color:#f87171 !important; }
        .pay-input.valid   { border-color:#4ade80 !important; }
        .pay-input-row { display:grid; grid-template-columns:1fr 1fr; gap:12px; }

        /* UPI QR */
        .upi-qr-box {
            background:rgba(255,255,255,0.04); border:1px solid rgba(255,255,255,0.07);
            border-radius:12px; padding:20px; text-align:center; margin-bottom:16px;
        }
        .upi-qr-box .qr-placeholder {
            width:140px; height:140px; margin:0 auto 12px;
            background: repeating-conic-gradient(#222 0% 25%, #333 0% 50%) 0 0 / 10px 10px;
            border-radius:8px; position:relative; overflow:hidden;
        }
        .upi-qr-box .qr-placeholder::after {
            content:'QR'; position:absolute; inset:0;
            display:flex; align-items:center; justify-content:center;
            font-size:11px; color:rgba(255,255,255,0.2); letter-spacing:2px;
        }
        .upi-id { font-size:13px; color:var(--text-muted); }
        .upi-id strong { color:#fff; }

        /* Wallet grid */
        .wallet-grid { display:grid; grid-template-columns:repeat(3,1fr); gap:10px; margin-bottom:16px; }
        .wallet-opt {
            border:1.5px solid rgba(255,255,255,0.1); border-radius:10px;
            padding:12px 8px; text-align:center; cursor:pointer;
            font-size:12px; font-weight:600; color:var(--text-muted);
            transition:all 0.2s; background:transparent;
        }
        .wallet-opt:hover, .wallet-opt.selected {
            border-color:var(--accent); color:#fff;
            background:rgba(229,9,20,0.08);
        }
        .wallet-icon { font-size:22px; display:block; margin-bottom:4px; }

        /* Pay button */
        .pay-btn {
            width:100%; padding:15px; border-radius:12px;
            background:var(--accent); border:none; color:#fff;
            font-size:15px; font-weight:700; cursor:pointer;
            font-family:'DM Sans', sans-serif;
            display:flex; align-items:center; justify-content:center; gap:8px;
            transition:opacity 0.2s, transform 0.15s;
        }
        .pay-btn:hover  { opacity:0.9; transform:translateY(-1px); }
        .pay-btn:active { transform:translateY(0); }
        .pay-btn:disabled { opacity:0.5; cursor:not-allowed; transform:none; }
        .pay-spinner {
            width:16px; height:16px; border:2px solid rgba(255,255,255,0.3);
            border-top-color:#fff; border-radius:50%;
            animation:spin 0.7s linear infinite; display:none;
        }
        @keyframes spin { to { transform:rotate(360deg); } }

        .cancel-note { text-align:center; font-size:11px; color:var(--text-dim); margin-top:12px; }

        /* Field error */
        .field-err { font-size:11px; color:#f87171; margin-top:-12px; margin-bottom:12px; display:none; }
        .field-err.show { display:block; }

        /* ── Progress steps ── */
        .pay-steps {
            display:flex; align-items:center; gap:6px;
            padding:0 28px 18px; margin-top:-4px;
        }
        .pay-step {
            display:flex; align-items:center; gap:6px; font-size:12px;
            color:var(--text-dim); font-weight:500;
        }
        .pay-step.done { color:#4ade80; }
        .pay-step.active { color:#fff; }
        .step-dot {
            width:22px; height:22px; border-radius:50%; border:1.5px solid currentColor;
            display:flex; align-items:center; justify-content:center;
            font-size:10px; font-weight:700; flex-shrink:0;
        }
        .step-line { flex:1; height:1px; background:rgba(255,255,255,0.1); }

        /* ── Success state ── */
        .pay-success {
            display:none; text-align:center; padding:20px 0 10px;
        }
        .success-ring {
            width:70px; height:70px; border-radius:50%;
            background:rgba(74,222,128,0.12); border:2px solid #4ade80;
            display:flex; align-items:center; justify-content:center;
            font-size:30px; margin:0 auto 16px;
            animation: popIn 0.4s cubic-bezier(0.34,1.56,0.64,1);
        }
        @keyframes popIn { from { transform:scale(0); } to { transform:scale(1); } }

        /* ── FAQ ── */
        .faq-section { max-width:700px; margin:0 auto; padding:0 5% 60px; }
        .faq-section h2 { font-family:'Bebas Neue',sans-serif; font-size:36px; color:var(--text-white); margin-bottom:24px; text-align:center; letter-spacing:1px; }
        .faq-item { background:var(--bg-card); border:1px solid var(--border); border-radius:12px; padding:20px; margin-bottom:10px; }
        .faq-q { font-size:15px; font-weight:600; color:var(--text-white); cursor:pointer; display:flex; justify-content:space-between; align-items:center; user-select:none; }
        .faq-icon { font-style:normal; width:24px; height:24px; border-radius:50%; background:rgba(255,255,255,0.06); display:flex; align-items:center; justify-content:center; font-size:14px; flex-shrink:0; transition:background 0.2s; }
        .faq-q:hover .faq-icon { background:rgba(255,255,255,0.12); }
        .faq-a { font-size:14px; color:var(--text-muted); margin-top:12px; line-height:1.8; display:none; }
        .faq-a.open { display:block; }
    </style>
</head>
<body>
<?php require_once 'includes/navbar.php'; ?>

<!-- ═══════════════════════ PAYMENT MODAL ═══════════════════════ -->
<div class="modal-overlay" id="payModal" role="dialog" aria-modal="true" aria-labelledby="modal-plan-label">
    <div class="payment-modal">

        <!-- Header -->
        <div class="modal-header">
            <div>
                <div class="modal-plan-name" id="modal-plan-label">Subscribe</div>
                <div class="modal-plan-price" id="modal-plan-sub">Plan · ₹0/month</div>
            </div>
            <button class="modal-close" onclick="closePayModal()" aria-label="Close">✕</button>
        </div>

        <!-- Steps -->
        <div class="pay-steps" id="pay-steps">
            <div class="pay-step active" id="step1">
                <div class="step-dot">1</div> Review
            </div>
            <div class="step-line"></div>
            <div class="pay-step" id="step2">
                <div class="step-dot">2</div> Pay
            </div>
            <div class="step-line"></div>
            <div class="pay-step" id="step3">
                <div class="step-dot">3</div> Done
            </div>
        </div>

        <!-- Body -->
        <div class="modal-body">
            <!-- Success screen -->
            <div class="pay-success" id="pay-success">
                <div class="success-ring">✓</div>
                <div style="font-size:20px;font-weight:700;color:#fff;margin-bottom:8px;">Payment Successful!</div>
                <div style="font-size:14px;color:var(--text-muted);margin-bottom:24px;">Your subscription is now active. Enjoy unlimited streaming!</div>
                <div style="font-size:12px;color:var(--text-dim);" id="success-ref-display"></div>
            </div>

            <!-- Payment form (hidden on success) -->
            <div id="pay-form-area">
                <!-- Order summary -->
                <div class="order-summary">
                    <div class="order-row"><span>Plan</span><span id="sum-plan">—</span></div>
                    <div class="order-row"><span>Billing</span><span>Monthly</span></div>
                    <div class="order-row"><span>Cancel anytime</span><span>✓ Yes, free</span></div>
                    <div class="order-row"><span>Total today</span><span id="sum-price">₹0</span></div>
                </div>

                <!-- Method picker -->
                <div class="method-tabs" role="tablist" aria-label="Payment method">
                    <button class="method-tab active" role="tab" aria-selected="true"  onclick="switchMethod('upi',this)">
                        <span class="method-icon">📱</span>UPI
                    </button>
                    <button class="method-tab" role="tab" aria-selected="false" onclick="switchMethod('card',this)">
                        <span class="method-icon">💳</span>Card
                    </button>
                    <button class="method-tab" role="tab" aria-selected="false" onclick="switchMethod('netbanking',this)">
                        <span class="method-icon">🏦</span>Net Banking
                    </button>
                    <button class="method-tab" role="tab" aria-selected="false" onclick="switchMethod('wallet',this)">
                        <span class="method-icon">👛</span>Wallets
                    </button>
                </div>

                <!-- UPI Panel -->
                <div class="method-panel active" id="panel-upi">
                    <div class="upi-qr-box">
                        <div class="qr-placeholder"></div>
                        <div class="upi-id">Pay to: <strong>moviemet@upi</strong></div>
                        <div style="font-size:11px;color:var(--text-dim);margin-top:4px;">Scan with any UPI app</div>
                    </div>
                    <label class="pay-label" for="upi-id-input">Or enter UPI ID</label>
                    <input type="text" id="upi-id-input" class="pay-input" placeholder="yourname@bank">
                    <div class="field-err" id="err-upi-id">Please enter a valid UPI ID (e.g. name@bank)</div>
                    <label class="pay-label" for="upi-ref">Transaction / UTR Reference</label>
                    <input type="text" id="upi-ref" class="pay-input" placeholder="12-digit UTR number">
                    <div class="field-err" id="err-upi-ref">Enter the UTR / reference number after payment</div>
                </div>

                <!-- Card Panel -->
                <div class="method-panel" id="panel-card">
                    <label class="pay-label" for="card-num">Card Number</label>
                    <input type="text" id="card-num" class="pay-input" placeholder="1234 5678 9012 3456" maxlength="19" inputmode="numeric">
                    <div class="field-err" id="err-card-num">Enter a valid 16-digit card number</div>
                    <label class="pay-label" for="card-name">Name on Card</label>
                    <input type="text" id="card-name" class="pay-input" placeholder="Full name">
                    <div class="field-err" id="err-card-name">Please enter the cardholder name</div>
                    <div class="pay-input-row">
                        <div>
                            <label class="pay-label" for="card-exp">Expiry (MM/YY)</label>
                            <input type="text" id="card-exp" class="pay-input" placeholder="MM/YY" maxlength="5">
                            <div class="field-err" id="err-card-exp">Invalid expiry date</div>
                        </div>
                        <div>
                            <label class="pay-label" for="card-cvv">CVV</label>
                            <input type="password" id="card-cvv" class="pay-input" placeholder="•••" maxlength="4" inputmode="numeric">
                            <div class="field-err" id="err-card-cvv">Invalid CVV</div>
                        </div>
                    </div>
                </div>

                <!-- Net Banking Panel -->
                <div class="method-panel" id="panel-netbanking">
                    <label class="pay-label" for="nb-bank">Select Bank</label>
                    <select id="nb-bank" class="pay-input" style="cursor:pointer;">
                        <option value="">— Choose your bank —</option>
                        <option value="sbi">State Bank of India</option>
                        <option value="hdfc">HDFC Bank</option>
                        <option value="icici">ICICI Bank</option>
                        <option value="axis">Axis Bank</option>
                        <option value="kotak">Kotak Mahindra</option>
                        <option value="bob">Bank of Baroda</option>
                        <option value="pnb">Punjab National Bank</option>
                        <option value="other">Other Bank</option>
                    </select>
                    <div class="field-err" id="err-nb-bank">Please select your bank</div>
                    <label class="pay-label" for="nb-ref">Transaction Reference</label>
                    <input type="text" id="nb-ref" class="pay-input" placeholder="Reference number after payment">
                    <div class="field-err" id="err-nb-ref">Enter the transaction reference number</div>
                </div>

                <!-- Wallet Panel -->
                <div class="method-panel" id="panel-wallet">
                    <div class="wallet-grid">
                        <button class="wallet-opt" onclick="selectWallet(this,'paytm')">
                            <span class="wallet-icon">💙</span>Paytm
                        </button>
                        <button class="wallet-opt" onclick="selectWallet(this,'phonepe')">
                            <span class="wallet-icon">💜</span>PhonePe
                        </button>
                        <button class="wallet-opt" onclick="selectWallet(this,'googlepay')">
                            <span class="wallet-icon">🟢</span>GPay
                        </button>
                        <button class="wallet-opt" onclick="selectWallet(this,'amazonpay')">
                            <span class="wallet-icon">🟡</span>Amazon
                        </button>
                        <button class="wallet-opt" onclick="selectWallet(this,'mobikwik')">
                            <span class="wallet-icon">🔵</span>Mobikwik
                        </button>
                        <button class="wallet-opt" onclick="selectWallet(this,'freecharge')">
                            <span class="wallet-icon">🟠</span>Freecharge
                        </button>
                    </div>
                    <div class="field-err" id="err-wallet" style="margin-top:-8px;">Please select a wallet</div>
                    <label class="pay-label" for="wallet-ref">Transaction Reference</label>
                    <input type="text" id="wallet-ref" class="pay-input" placeholder="Reference number after payment">
                    <div class="field-err" id="err-wallet-ref">Enter the transaction reference number</div>
                </div>

                <!-- Hidden form submits to PHP -->
                <form method="POST" id="payment-submit-form">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">
                    <input type="hidden" name="plan"        id="hf-plan">
                    <input type="hidden" name="method"      id="hf-method">
                    <input type="hidden" name="upi_ref"     id="hf-upi-ref">
                    <input type="hidden" name="subscribe"   value="1">
                </form>

                <!-- Pay button -->
                <button class="pay-btn" id="pay-btn" onclick="submitPayment()">
                    <span class="pay-spinner" id="pay-spinner"></span>
                    <span id="pay-btn-text">🔒 Pay & Subscribe</span>
                </button>
                <div class="cancel-note">🔄 Cancel anytime · No hidden fees · Secure 256-bit encryption</div>
            </div>
        </div>
    </div>
</div>

<!-- ══════════════════════════════════════════════════════════ -->
<?php require_once 'includes/navbar.php'; ?>

<div class="plans-hero">
    <h1>Choose Your Plan</h1>
    <p>Unlimited movies, HD streaming &amp; exclusive content</p>
    <?php if ($currentPlan !== 'free'): ?>
        <div class="current-status-bar">
            ⭐ <strong><?= htmlspecialchars(ucfirst($currentPlan)) ?></strong> Plan
            <?php if (!empty($user['subscription_expires'])): ?>
                &nbsp;·&nbsp; Expires <?= htmlspecialchars(date('d M Y', strtotime($user['subscription_expires']))) ?>
            <?php endif; ?>
            <?php if ($isCancelled): ?>
                <span class="cancelled-pill">Cancelled</span>
            <?php endif; ?>
        </div>
    <?php endif; ?>
</div>

<?php if ($msg): ?>
    <div class="alert alert-success" style="max-width:680px;margin:0 auto 20px;">✅ <?= htmlspecialchars($msg) ?></div>
<?php endif; ?>
<?php if ($error): ?>
    <div class="alert alert-error" style="max-width:680px;margin:0 auto 20px;">❌ <?= htmlspecialchars($error) ?></div>
<?php endif; ?>

<div class="plans-grid">
    <?php foreach ($plans as $key => $plan): ?>
    <?php $isCurrent = ($key === $currentPlan); ?>
    <div class="plan-card <?= $isCurrent ? 'current' : '' ?>">

        <?php if ($plan['badge']): ?>
            <div class="plan-badge" style="background:<?= htmlspecialchars($plan['color']) ?>;color:#fff;">
                <?= htmlspecialchars($plan['badge']) ?>
            </div>
        <?php endif; ?>

        <?php if ($isCurrent): ?>
            <div class="current-badge">✓ Current Plan</div>
        <?php endif; ?>

        <div class="plan-name"><?= htmlspecialchars($plan['name']) ?></div>
        <div class="plan-price" style="color:<?= htmlspecialchars($plan['color']) ?>"><?= htmlspecialchars($plan['price']) ?></div>
        <div class="plan-period"><?= htmlspecialchars($plan['period']) ?></div>
        <hr class="plan-divider">

        <ul class="plan-features">
            <?php foreach ($plan['features'] as $f): ?>
            <li class="<?= $f['ok'] ? '' : 'no' ?>">
                <span class="feat-icon <?= $f['ok'] ? 'feat-yes' : 'feat-no' ?>"><?= $f['ok'] ? '✓' : '✗' ?></span>
                <?= htmlspecialchars($f['text']) ?>
            </li>
            <?php endforeach; ?>
        </ul>

        <?php if ($isCurrent): ?>
            <button class="btn btn-full"
                    style="background:var(--bg-dark);color:var(--text-dim);border:1px solid var(--border);cursor:default;border-radius:10px;padding:12px;"
                    disabled>Active Plan</button>

            <!-- Cancel anytime — shown only for paid, non-cancelled plans -->
            <?php if ($key !== 'free' && !$isCancelled): ?>
            <form method="POST" onsubmit="return confirm('Cancel your subscription? You keep access until <?= htmlspecialchars(date('d M Y', strtotime($user['subscription_expires'] ?? 'now'))) ?>.')">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">
                <input type="hidden" name="cancel" value="1">
                <button type="submit" class="btn-cancel">Cancel Subscription</button>
            </form>
            <?php elseif ($isCancelled): ?>
            <div style="font-size:12px;color:#f59e0b;text-align:center;margin-top:10px;padding:8px;background:rgba(245,158,11,0.07);border-radius:8px;">
                ⚠ Cancellation scheduled — access until <?= htmlspecialchars(date('d M Y', strtotime($user['subscription_expires'] ?? 'now'))) ?>
            </div>
            <?php endif; ?>

        <?php elseif ($key === 'free'): ?>
            <!-- Downgrade to free -->
            <?php if ($currentPlan !== 'free'): ?>
            <form method="POST" onsubmit="return confirm('Downgrade to Free plan? You will lose access to premium features immediately.')">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">
                <input type="hidden" name="downgrade" value="1">
                <button type="submit" class="btn btn-full"
                        style="background:transparent;border:1px solid var(--border);color:var(--text-muted);border-radius:10px;padding:12px;cursor:pointer;font-family:'DM Sans',sans-serif;font-size:14px;font-weight:600;width:100%;">
                    Downgrade to Free
                </button>
            </form>
            <?php else: ?>
            <button class="btn btn-full"
                    style="background:var(--bg-dark);color:var(--text-dim);border:1px solid var(--border);cursor:default;border-radius:10px;padding:12px;"
                    disabled>Current Plan</button>
            <?php endif; ?>

        <?php else: ?>
            <!-- Subscribe → opens payment modal -->
            <button class="btn btn-full"
                    style="background:<?= htmlspecialchars($plan['color']) ?>;border:none;color:#fff;border-radius:10px;padding:13px;font-size:14px;font-weight:700;cursor:pointer;font-family:'DM Sans',sans-serif;transition:opacity 0.2s;"
                    onmouseover="this.style.opacity='0.88'" onmouseout="this.style.opacity='1'"
                    onclick="openPayModal('<?= htmlspecialchars($key) ?>','<?= htmlspecialchars($plan['name']) ?>','<?= htmlspecialchars($plan['price']) ?>')">
                <?= $currentPlan === 'free' ? 'Subscribe Now' : 'Switch Plan' ?>
            </button>
            <div class="secure-note">🔒 Secure payment · Cancel anytime</div>
        <?php endif; ?>

    </div>
    <?php endforeach; ?>
</div>

<!-- FAQ -->
<div class="faq-section">
    <h2>Frequently Asked Questions</h2>
    <?php
    $faqs = [
        ['Can I cancel anytime?',                'Yes — cancel in one click from the subscription page. You keep full access until the end of your current billing period. No refund is charged after that.'],
        ['Is there a free trial?',               'New users get 7 days free on any paid plan. No credit card required to start the trial.'],
        ['What payment methods are accepted?',   'We accept UPI (Google Pay, PhonePe, Paytm), credit/debit cards (Visa, Mastercard, RuPay), net banking from 50+ banks, and popular wallets.'],
        ['How many screens can I use?',          'Free: 1 · Basic: 1 · Premium: 2 simultaneous · Ultimate: 4 simultaneous screens.'],
        ['Will my plan auto-renew?',             'Yes, paid plans renew automatically every 30 days. You can cancel anytime before the renewal date to avoid being charged.'],
        ['Can I switch plans mid-cycle?',        'Yes, upgrades are instant and prorated. Downgrades take effect at the next billing cycle.'],
    ];
    foreach ($faqs as [$q, $a]):
    ?>
    <div class="faq-item">
        <div class="faq-q" onclick="toggleFaq(this)">
            <?= htmlspecialchars($q) ?>
            <i class="faq-icon">+</i>
        </div>
        <div class="faq-a"><?= htmlspecialchars($a) ?></div>
    </div>
    <?php endforeach; ?>
</div>

<?php require_once 'includes/footer.php'; ?>

<script>
(function () {
'use strict';

// ── State ─────────────────────────────────────────────────────
let activePlan   = '';
let activeMethod = 'upi';
let selectedWallet = '';

// ── Open / close modal ─────────────────────────────────────────
window.openPayModal = function (planKey, planName, planPrice) {
    activePlan = planKey;
    document.getElementById('modal-plan-label').textContent = planName + ' Plan';
    document.getElementById('modal-plan-sub').textContent   = planName + ' · ' + planPrice + '/month';
    document.getElementById('sum-plan').textContent  = planName;
    document.getElementById('sum-price').textContent = planPrice;
    document.getElementById('hf-plan').value = planKey;
    resetModal();
    document.getElementById('payModal').classList.add('open');
    document.body.style.overflow = 'hidden';
};

window.closePayModal = function () {
    document.getElementById('payModal').classList.remove('open');
    document.body.style.overflow = '';
};

// Close on overlay click
document.getElementById('payModal').addEventListener('click', function (e) {
    if (e.target === this) closePayModal();
});
// Close on Escape
document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') closePayModal();
});

function resetModal() {
    document.getElementById('pay-success').style.display  = 'none';
    document.getElementById('pay-form-area').style.display = 'block';
    document.getElementById('pay-steps').style.display    = 'flex';
    setStep(1);
    switchMethod('upi', document.querySelector('.method-tab'));
    clearAllErrors();
    selectedWallet = '';
    document.querySelectorAll('.wallet-opt').forEach(el => el.classList.remove('selected'));
    // Clear inputs
    ['upi-id-input','upi-ref','card-num','card-name','card-exp','card-cvv','nb-ref','wallet-ref'].forEach(id => {
        const el = document.getElementById(id);
        if (el) el.value = '';
    });
    document.getElementById('nb-bank').value = '';
    document.getElementById('pay-btn').disabled = false;
    document.getElementById('pay-spinner').style.display = 'none';
    document.getElementById('pay-btn-text').textContent = '🔒 Pay & Subscribe';
}

// ── Step indicator ─────────────────────────────────────────────
function setStep(n) {
    [1,2,3].forEach(function (i) {
        const el = document.getElementById('step' + i);
        el.classList.remove('active','done');
        if (i < n)  el.classList.add('done');
        if (i === n) el.classList.add('active');
    });
}

// ── Method switching ───────────────────────────────────────────
window.switchMethod = function (method, tab) {
    activeMethod = method;
    document.querySelectorAll('.method-tab').forEach(t => { t.classList.remove('active'); t.setAttribute('aria-selected','false'); });
    tab.classList.add('active');
    tab.setAttribute('aria-selected','true');
    document.querySelectorAll('.method-panel').forEach(p => p.classList.remove('active'));
    document.getElementById('panel-' + method).classList.add('active');
    document.getElementById('hf-method').value = method;
    clearAllErrors();
    setStep(2);
};

// ── Wallet selection ───────────────────────────────────────────
window.selectWallet = function (btn, name) {
    document.querySelectorAll('.wallet-opt').forEach(el => el.classList.remove('selected'));
    btn.classList.add('selected');
    selectedWallet = name;
};

// ── Formatters ─────────────────────────────────────────────────
document.getElementById('card-num').addEventListener('input', function () {
    this.value = this.value.replace(/\D/g,'').replace(/(.{4})/g,'$1 ').trim().substring(0,19);
});
document.getElementById('card-exp').addEventListener('input', function () {
    this.value = this.value.replace(/\D/g,'').replace(/^(\d{2})(\d)/,'$1/$2').substring(0,5);
});

// ── Error helpers ──────────────────────────────────────────────
function showErr(id, show) {
    const el = document.getElementById(id);
    if (el) el.classList.toggle('show', show);
}
function markField(id, valid) {
    const el = document.getElementById(id);
    if (!el) return;
    el.classList.toggle('invalid', !valid);
    el.classList.toggle('valid',    valid);
}
function clearAllErrors() {
    document.querySelectorAll('.field-err').forEach(el => el.classList.remove('show'));
    document.querySelectorAll('.pay-input').forEach(el => { el.classList.remove('invalid','valid'); });
}

// ── Validate by method ─────────────────────────────────────────
function validate() {
    let ok = true;

    if (activeMethod === 'upi') {
        const upiId  = document.getElementById('upi-id-input').value.trim();
        const upiRef = document.getElementById('upi-ref').value.trim();
        const upiOk  = /^[\w.\-]{2,256}@[a-zA-Z]{2,64}$/.test(upiId);
        const refOk  = upiRef.length >= 6;

        // UPI ID is optional (user may have scanned QR), but ref is mandatory
        if (upiId && !upiOk) { showErr('err-upi-id', true); markField('upi-id-input', false); ok = false; }
        else                  { showErr('err-upi-id', false); if (upiId) markField('upi-id-input', true); }

        if (!refOk) { showErr('err-upi-ref', true); markField('upi-ref', false); ok = false; }
        else        { showErr('err-upi-ref', false); markField('upi-ref', true); }

        if (ok) document.getElementById('hf-upi-ref').value = upiRef;
    }

    if (activeMethod === 'card') {
        const num  = document.getElementById('card-num').value.replace(/\s/g,'');
        const name = document.getElementById('card-name').value.trim();
        const exp  = document.getElementById('card-exp').value.trim();
        const cvv  = document.getElementById('card-cvv').value.trim();

        const numOk  = /^\d{16}$/.test(num);
        const nameOk = name.length >= 3;
        const expOk  = /^(0[1-9]|1[0-2])\/\d{2}$/.test(exp) && (() => {
            const [m, y] = exp.split('/');
            const expDate = new Date(2000 + parseInt(y), parseInt(m) - 1, 1);
            return expDate > new Date();
        })();
        const cvvOk  = /^\d{3,4}$/.test(cvv);

        if (!numOk)  { showErr('err-card-num',  true); markField('card-num',  false); ok = false; } else { showErr('err-card-num',  false); markField('card-num',  true); }
        if (!nameOk) { showErr('err-card-name', true); markField('card-name', false); ok = false; } else { showErr('err-card-name', false); markField('card-name', true); }
        if (!expOk)  { showErr('err-card-exp',  true); markField('card-exp',  false); ok = false; } else { showErr('err-card-exp',  false); markField('card-exp',  true); }
        if (!cvvOk)  { showErr('err-card-cvv',  true); markField('card-cvv',  false); ok = false; } else { showErr('err-card-cvv',  false); markField('card-cvv',  true); }

        if (ok) document.getElementById('hf-upi-ref').value = 'CARD-' + num.slice(-4) + '-' + Date.now();
    }

    if (activeMethod === 'netbanking') {
        const bank = document.getElementById('nb-bank').value;
        const ref  = document.getElementById('nb-ref').value.trim();

        if (!bank) { showErr('err-nb-bank', true); markField('nb-bank', false); ok = false; } else { showErr('err-nb-bank', false); markField('nb-bank', true); }
        if (ref.length < 6) { showErr('err-nb-ref', true); markField('nb-ref', false); ok = false; } else { showErr('err-nb-ref', false); markField('nb-ref', true); }

        if (ok) document.getElementById('hf-upi-ref').value = 'NB-' + bank.toUpperCase() + '-' + ref;
    }

    if (activeMethod === 'wallet') {
        const ref = document.getElementById('wallet-ref').value.trim();

        if (!selectedWallet) { showErr('err-wallet', true); ok = false; } else { showErr('err-wallet', false); }
        if (ref.length < 6)  { showErr('err-wallet-ref', true); markField('wallet-ref', false); ok = false; } else { showErr('err-wallet-ref', false); markField('wallet-ref', true); }

        if (ok) document.getElementById('hf-upi-ref').value = selectedWallet.toUpperCase() + '-' + ref;
    }

    return ok;
}

// ── Submit ─────────────────────────────────────────────────────
window.submitPayment = function () {
    if (!validate()) return;

    const btn     = document.getElementById('pay-btn');
    const spinner = document.getElementById('pay-spinner');
    const btnText = document.getElementById('pay-btn-text');

    btn.disabled           = true;
    spinner.style.display  = 'inline-block';
    btnText.textContent    = 'Processing…';
    setStep(3);

    // Simulate brief processing delay then show success + submit
    setTimeout(function () {
        // Show success screen
        document.getElementById('pay-form-area').style.display = 'none';
        document.getElementById('pay-steps').style.display     = 'none';
        const successEl = document.getElementById('pay-success');
        successEl.style.display = 'block';
        document.getElementById('success-ref-display').textContent =
            'Ref: ' + (document.getElementById('hf-upi-ref').value || '—');

        // Submit the hidden form after 1.5 s so user sees the tick
        setTimeout(function () {
            document.getElementById('payment-submit-form').submit();
        }, 1500);
    }, 1800);
};

// ── FAQ ────────────────────────────────────────────────────────
window.toggleFaq = function (el) {
    const ans  = el.nextElementSibling;
    const icon = el.querySelector('.faq-icon');
    const open = ans.classList.toggle('open');
    icon.textContent = open ? '−' : '+';
};
})();
</script>
</body>
</html>