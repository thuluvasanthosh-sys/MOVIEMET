<?php
// ============================================================
// admin/genres.php — Genre / Category Management (ADMIN)
// ============================================================
require_once '../config.php';
requireAdmin();

// Create genres table if not exists
$conn->query("CREATE TABLE IF NOT EXISTS genres (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    name        VARCHAR(50) NOT NULL UNIQUE,
    slug        VARCHAR(60) NOT NULL UNIQUE,
    description TEXT,
    color       VARCHAR(7) DEFAULT '#e50914',
    icon        VARCHAR(10) DEFAULT '🎬',
    is_active   TINYINT(1) DEFAULT 1,
    sort_order  INT DEFAULT 0,
    created_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB");

// Seed default genres if empty
$gc = $conn->query("SELECT COUNT(*) as c FROM genres")->fetch_assoc()['c'];
if ($gc == 0) {
    $defaults = [
        ['Action','action','High-octane thrills and stunts','#e50914','💥',1],
        ['Comedy','comedy','Laughs and light-hearted fun','#f59e0b','😂',2],
        ['Drama','drama','Emotional and character-driven stories','#3b82f6','🎭',3],
        ['Horror','horror','Fear, suspense and the supernatural','#7c3aed','👻',4],
        ['Sci-Fi','sci-fi','Science fiction and futuristic worlds','#06b6d4','🚀',5],
        ['Romance','romance','Love stories and relationships','#ec4899','💕',6],
        ['Thriller','thriller','Suspense and psychological tension','#10b981','🔪',7],
        ['Animation','animation','Animated films for all ages','#f97316','🎨',8],
        ['Documentary','documentary','Real-world stories and facts','#6b7280','📽',9],
        ['Fantasy','fantasy','Magic, mythical worlds and creatures','#8b5cf6','🧙',10],
    ];
    $ins = $conn->prepare("INSERT IGNORE INTO genres (name,slug,description,color,icon,sort_order) VALUES (?,?,?,?,?,?)");
    foreach ($defaults as $d) {
        $ins->bind_param('sssssi', $d[0], $d[1], $d[2], $d[3], $d[4], $d[5]);
        $ins->execute();
    }
}

$msg   = '';
$error = '';

// ── Handle Add / Edit ─────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_genre'])) {

    $gid   = (int)($_POST['genre_id'] ?? 0);
    $name  = sanitize($_POST['name'] ?? '');
    $desc  = sanitize($_POST['description'] ?? '');
    $color = preg_match('/^#[0-9a-f]{6}$/i', $_POST['color'] ?? '') ? $_POST['color'] : '#e50914';
    $icon  = sanitize($_POST['icon'] ?? '🎬');
    $active = isset($_POST['is_active']) ? 1 : 0;

    // Generate slug
    $slug = strtolower(preg_replace('/[^a-z0-9]+/i', '-', $name));
    $slug = trim($slug, '-');

    if (empty($name)) {
        $error = 'Genre name is required.';
    } else {

        // Check duplicate name
        $checkSql = "SELECT id FROM genres WHERE name = ?" . ($gid ? " AND id != ?" : "");
        $checkStmt = $conn->prepare($checkSql);

        if ($gid) {
            $checkStmt->bind_param("si", $name, $gid);
        } else {
            $checkStmt->bind_param("s", $name);
        }

        $checkStmt->execute();
        $checkStmt->store_result();

        if ($checkStmt->num_rows > 0) {
            $error = 'Genre name already exists.';
        } else {

            if ($gid) {
                $stmt = $conn->prepare("
                    UPDATE genres 
                    SET name=?, slug=?, description=?, color=?, icon=?, is_active=? 
                    WHERE id=?
                ");
                $stmt->bind_param("sssssii", $name, $slug, $desc, $color, $icon, $active, $gid);

            } else {
                $stmt = $conn->prepare("
                    INSERT INTO genres (name, slug, description, color, icon, is_active) 
                    VALUES (?, ?, ?, ?, ?, ?)
                ");
                $stmt->bind_param("sssssi", $name, $slug, $desc, $color, $icon, $active);
            }

            if ($stmt->execute()) {
                $msg = $gid ? 'Genre updated successfully!' : 'Genre added successfully!';
            } else {
                $error = 'Database error: ' . $stmt->error;
            }

            $stmt->close();
        }

        $checkStmt->close();
    }
}
?>
<?php

// ── Handle Delete ─────────────────────────────────────────────
if (isset($_GET['delete'])) {
    $gid = (int)$_GET['delete'];
    $del = $conn->prepare("DELETE FROM genres WHERE id = ?");
    $del->bind_param('i', $gid);
    if ($del->execute()) { $msg = 'Genre deleted.'; }
    else { $error = 'Cannot delete: genre may be in use.'; }
}

// ── Handle Toggle Active ──────────────────────────────────────
if (isset($_GET['toggle'])) {
    $gid = (int)$_GET['toggle'];
    $conn->query("UPDATE genres SET is_active = NOT is_active WHERE id = $gid");
    redirect(SITE_URL . '/admin/genres.php');
}

// ── Fetch for edit ────────────────────────────────────────────
$editGenre = null;
if (isset($_GET['edit'])) {
    $stmt = $conn->prepare("SELECT * FROM genres WHERE id = ?");
    $stmt->bind_param('i', (int)$_GET['edit']);
    $stmt->execute();
    $editGenre = $stmt->get_result()->fetch_assoc();
}

// ── Fetch all genres with movie counts ───────────────────────
$genres = $conn->query("
    SELECT g.*, (SELECT COUNT(*) FROM movies m WHERE m.category = g.name) as movie_count
    FROM genres g
    ORDER BY g.sort_order ASC, g.name ASC
");
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Genre Management — Admin</title>
    <link rel="stylesheet" href="<?= SITE_URL ?>/css/style.css">
    <style>
        .genre-grid { display:grid; grid-template-columns:repeat(auto-fill,minmax(260px,1fr)); gap:16px; padding:20px; }
        .genre-card { background:var(--bg-dark); border:1px solid var(--border); border-radius:12px; padding:18px; display:flex; flex-direction:column; gap:10px; transition:border-color 0.2s; }
        .genre-card:hover { border-color:var(--border-accent); }
        .genre-card.inactive { opacity:0.5; }
        .genre-header { display:flex; align-items:center; gap:10px; }
        .genre-icon-circle { width:42px; height:42px; border-radius:10px; display:flex; align-items:center; justify-content:center; font-size:20px; flex-shrink:0; }
        .genre-name { font-size:16px; font-weight:700; color:var(--text-white); }
        .genre-slug { font-size:11px; color:var(--text-dim); font-family:monospace; }
        .genre-desc { font-size:12px; color:var(--text-muted); line-height:1.5; }
        .genre-footer { display:flex; align-items:center; justify-content:space-between; gap:8px; margin-top:4px; }
        .movie-count { font-size:12px; color:var(--text-muted); }
        .form-card { background:var(--bg-card); border:1px solid var(--border); border-radius:14px; padding:24px; margin-bottom:24px; }
        .color-preview { width:32px; height:32px; border-radius:6px; border:2px solid var(--border); cursor:pointer; flex-shrink:0; }

        /* ── Validation styles ── */
        .field-error { color:#ff4d4f; font-size:11px; margin-top:4px; display:none; }
        .field-error.visible { display:block; }
        .form-control.invalid { border-color:#ff4d4f !important; }
        .form-control.valid   { border-color:#22c55e !important; }
        .char-counter { font-size:11px; color:var(--text-dim); float:right; margin-top:2px; }
        .char-counter.warn  { color:#f59e0b; }
        .char-counter.limit { color:#ff4d4f; }
        #iconPreview { font-size:28px; line-height:1; padding:4px 0; }
        #slugPreview { font-size:11px; color:var(--text-dim); font-family:monospace; margin-top:4px; }
    </style>
</head>
<body>
<div class="admin-layout">
    <?php require_once 'includes/sidebar.php'; ?>
    <div class="admin-main">
        <div class="admin-topbar">
            <h1 class="admin-page-title">🎭 Genre Management</h1>
            <span style="font-size:13px;color:var(--text-muted);"><?= $conn->query("SELECT COUNT(*) as c FROM genres")->fetch_assoc()['c'] ?> genres configured</span>
        </div>

        <?php if ($msg): ?><div class="alert alert-success" style="margin-bottom:16px;">✅ <?= $msg ?></div><?php endif; ?>
        <?php if ($error): ?><div class="alert alert-error" style="margin-bottom:16px;">❌ <?= $error ?></div><?php endif; ?>

        <!-- Add / Edit Form -->
        <div class="form-card">
            <h2 style="font-size:18px;font-weight:700;color:var(--text-white);margin-bottom:20px;">
                <?= $editGenre ? '✏️ Edit Genre: ' . htmlspecialchars($editGenre['name']) : '➕ Add New Genre' ?>
            </h2>
            <form method="POST" id="genreForm" novalidate>
                <?php if ($editGenre): ?>
                <input type="hidden" name="genre_id" value="<?= $editGenre['id'] ?>">
                <?php endif; ?>

                <div style="display:grid;grid-template-columns:1fr 1fr;gap:16px;">
                    <!-- Genre Name -->
                    <div class="form-group">
                        <label class="form-label">Genre Name *</label>
                        <input type="text" name="name" id="genreName" class="form-control"
                               value="<?= $editGenre ? htmlspecialchars($editGenre['name']) : '' ?>"
                               placeholder="e.g. Action"
                               maxlength="50"
                               autocomplete="off">
                        <div id="slugPreview"><?= $editGenre ? '/'.htmlspecialchars($editGenre['slug']) : '' ?></div>
                        <span class="field-error" id="nameErr">Genre name is required (2–50 characters).</span>
                    </div>

                    <!-- Icon -->
                    <div class="form-group">
                        <label class="form-label">Icon (emoji)</label>
                        <input type="text" name="icon" id="genreIcon" class="form-control"
                               value="<?= $editGenre ? htmlspecialchars($editGenre['icon']) : '🎬' ?>"
                               placeholder="🎬" maxlength="4" style="font-size:20px;">
                        <div id="iconPreview"><?= $editGenre ? htmlspecialchars($editGenre['icon']) : '🎬' ?></div>
                        <span class="field-error" id="iconErr">Please enter a single emoji (max 4 chars).</span>
                    </div>
                </div>

                <!-- Description -->
                <div class="form-group">
                    <label class="form-label">
                        Description
                        <span class="char-counter" id="descCounter">0 / 200</span>
                    </label>
                    <textarea name="description" id="genreDesc" class="form-control" rows="2"
                              placeholder="Short description..." maxlength="200"><?= $editGenre ? htmlspecialchars($editGenre['description']) : '' ?></textarea>
                    <span class="field-error" id="descErr">Description cannot exceed 200 characters.</span>
                </div>

                <!-- Color + Active -->
                <div style="display:flex;align-items:center;gap:16px;margin-bottom:16px;">
                    <div>
                        <label class="form-label">Accent Color</label>
                        <div style="display:flex;align-items:center;gap:8px;margin-top:6px;">
                            <input type="color" name="color" id="colorPicker"
                                   value="<?= $editGenre ? $editGenre['color'] : '#e50914' ?>"
                                   style="width:44px;height:36px;border:none;background:none;cursor:pointer;padding:0;">
                            <input type="text" id="colorHex" class="form-control"
                                   value="<?= $editGenre ? $editGenre['color'] : '#e50914' ?>"
                                   placeholder="#e50914"
                                   maxlength="7"
                                   style="width:110px;font-family:monospace;">
                            <span class="field-error" id="colorErr" style="margin-top:0;margin-left:4px;">Invalid hex color (e.g. #e50914).</span>
                        </div>
                    </div>
                    <div style="padding-top:24px;">
                        <label style="display:flex;align-items:center;gap:8px;cursor:pointer;">
                            <input type="checkbox" name="is_active" value="1"
                                   <?= (!$editGenre || $editGenre['is_active']) ? 'checked' : '' ?>
                                   style="width:16px;height:16px;accent-color:var(--accent);">
                            <span style="font-size:14px;color:var(--text-light);">Active (visible to users)</span>
                        </label>
                    </div>
                </div>

                <div style="display:flex;gap:10px;">
                    <button type="submit" name="save_genre" class="btn btn-primary">
                        <?= $editGenre ? '💾 Update Genre' : '➕ Add Genre' ?>
                    </button>
                    <?php if ($editGenre): ?>
                    <a href="genres.php" class="btn btn-secondary">Cancel</a>
                    <?php endif; ?>
                </div>
            </form>
        </div>

        <!-- Genres Grid -->
        <div class="data-table-wrap">
            <div class="data-table-header">
                <span class="data-table-title">All Genres</span>
            </div>
            <div class="genre-grid">
                <?php while ($g = $genres->fetch_assoc()): ?>
                <div class="genre-card <?= $g['is_active'] ? '' : 'inactive' ?>">
                    <div class="genre-header">
                        <div class="genre-icon-circle" style="background:<?= $g['color'] ?>22;">
                            <?= $g['icon'] ?>
                        </div>
                        <div>
                            <div class="genre-name" style="color:<?= $g['color'] ?>"><?= htmlspecialchars($g['name']) ?></div>
                            <div class="genre-slug">/<?= htmlspecialchars($g['slug']) ?></div>
                        </div>
                        <?php if (!$g['is_active']): ?>
                        <span style="margin-left:auto;font-size:10px;color:var(--text-dim);background:var(--bg-card);padding:2px 6px;border-radius:4px;">HIDDEN</span>
                        <?php endif; ?>
                    </div>
                    <?php if ($g['description']): ?>
                    <div class="genre-desc"><?= htmlspecialchars($g['description']) ?></div>
                    <?php endif; ?>
                    <div class="genre-footer">
                        <span class="movie-count">🎬 <?= $g['movie_count'] ?> movies</span>
                        <div style="display:flex;gap:6px;">
                            <a href="?edit=<?= $g['id'] ?>" class="btn btn-sm btn-outline">✏️ Edit</a>
                            <a href="?toggle=<?= $g['id'] ?>" class="btn btn-sm btn-outline" title="Toggle active">
                                <?= $g['is_active'] ? '🔴 Hide' : '🟢 Show' ?>
                            </a>
                            <button class="btn btn-sm" style="background:rgba(229,9,20,0.1);color:var(--accent);border:1px solid var(--border-accent);"
                                    onclick="confirmDelete('?delete=<?= $g['id'] ?>', '<?= addslashes($g['name']) ?>')">
                                🗑
                            </button>
                        </div>
                    </div>
                </div>
                <?php endwhile; ?>
            </div>
        </div>
    </div>
</div>

<script>
// ─────────────────────────────────────────────────────────────
// GENRES.PHP — JavaScript Validation
// ─────────────────────────────────────────────────────────────

// ── Helpers ──────────────────────────────────────────────────
function showErr(id, msg) {
    var el = document.getElementById(id);
    if (!el) return;
    el.textContent = msg || el.textContent;
    el.classList.add('visible');
}
function clearErr(id) {
    var el = document.getElementById(id);
    if (el) el.classList.remove('visible');
}
function setValidity(input, valid) {
    input.classList.toggle('valid',   valid);
    input.classList.toggle('invalid', !valid);
}

// ── Slug preview generator ────────────────────────────────────
function makeSlug(str) {
    return str.toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '');
}

// ── Genre Name ───────────────────────────────────────────────
var nameInput = document.getElementById('genreName');
var slugPreview = document.getElementById('slugPreview');

function validateName() {
    var v = nameInput.value.trim();
    if (v.length < 2 || v.length > 50) {
        showErr('nameErr', 'Genre name must be between 2 and 50 characters.');
        setValidity(nameInput, false);
        slugPreview.textContent = '';
        return false;
    }
    if (!/^[a-zA-Z0-9\s\-\/]+$/.test(v)) {
        showErr('nameErr', 'Only letters, numbers, spaces, hyphens, and slashes allowed.');
        setValidity(nameInput, false);
        return false;
    }
    clearErr('nameErr');
    setValidity(nameInput, true);
    slugPreview.textContent = '/' + makeSlug(v);
    return true;
}

if (nameInput) {
    nameInput.addEventListener('input',  validateName);
    nameInput.addEventListener('blur',   validateName);
    // Run on page load if editing
    if (nameInput.value) validateName();
}

// ── Icon ─────────────────────────────────────────────────────
var iconInput   = document.getElementById('genreIcon');
var iconPreview = document.getElementById('iconPreview');

function validateIcon() {
    var v = iconInput.value.trim();
    if (v.length === 0 || v.length > 4) {
        showErr('iconErr', 'Please enter a single emoji (max 4 chars).');
        setValidity(iconInput, false);
        return false;
    }
    clearErr('iconErr');
    setValidity(iconInput, true);
    iconPreview.textContent = v;
    return true;
}

if (iconInput) {
    iconInput.addEventListener('input', validateIcon);
    iconInput.addEventListener('blur',  validateIcon);
    if (iconInput.value) validateIcon();
}

// ── Description Counter ───────────────────────────────────────
var descInput   = document.getElementById('genreDesc');
var descCounter = document.getElementById('descCounter');

function updateDescCounter() {
    if (!descInput || !descCounter) return;
    var len = descInput.value.length;
    var max = 200;
    descCounter.textContent = len + ' / ' + max;
    descCounter.className = 'char-counter' + (len >= max ? ' limit' : len >= 160 ? ' warn' : '');
    if (len > max) {
        showErr('descErr', 'Description cannot exceed 200 characters.');
        setValidity(descInput, false);
    } else {
        clearErr('descErr');
        if (len > 0) setValidity(descInput, true);
        else { descInput.classList.remove('valid', 'invalid'); }
    }
}

if (descInput) {
    descInput.addEventListener('input', updateDescCounter);
    updateDescCounter(); // initialise on page load
}

// ── Color Picker / Hex Input ──────────────────────────────────
var picker   = document.getElementById('colorPicker');
var hexInput = document.getElementById('colorHex');

function isValidHex(v) { return /^#[0-9a-fA-F]{6}$/.test(v); }

function validateColor() {
    var v = hexInput.value.trim();
    if (!isValidHex(v)) {
        showErr('colorErr', 'Must be a valid 6-digit hex color (e.g. #e50914).');
        setValidity(hexInput, false);
        return false;
    }
    clearErr('colorErr');
    setValidity(hexInput, true);
    // Keep picker in sync
    picker.value = v;
    return true;
}

if (picker) {
    picker.addEventListener('input', function () {
        hexInput.value = this.value;
        clearErr('colorErr');
        setValidity(hexInput, true);
    });
}
if (hexInput) {
    hexInput.addEventListener('input', function () {
        // Auto-prepend # if missing
        if (this.value.length > 0 && this.value[0] !== '#') {
            this.value = '#' + this.value.replace(/#/g, '');
        }
        if (isValidHex(this.value)) { picker.value = this.value; }
        validateColor();
    });
    hexInput.addEventListener('blur', validateColor);
}

// ── Form Submit Guard ─────────────────────────────────────────
var genreForm = document.getElementById('genreForm');
if (genreForm) {
    genreForm.addEventListener('submit', function (e) {
        var ok = true;
        if (!validateName())  ok = false;
        if (!validateIcon())  ok = false;
        if (!validateColor()) ok = false;
        updateDescCounter();
        if (descInput && descInput.value.length > 200) ok = false;

        if (!ok) {
            e.preventDefault();
            // Scroll to first invalid field
            var first = genreForm.querySelector('.invalid');
            if (first) { first.scrollIntoView({ behavior: 'smooth', block: 'center' }); first.focus(); }
        }
    });
}

// ── Delete Confirmation (safer than inline onclick) ───────────
function confirmDelete(url, name) {
    if (confirm('Delete genre "' + name + '"?\nThis cannot be undone.')) {
        window.location = url;
    }
}
</script>
</body>
</html>
