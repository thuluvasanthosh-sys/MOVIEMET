<?php
// ============================================================
// admin/add_movie.php — Add / Edit Movie
// ============================================================
require_once '../config.php';
requireAdmin();

$editId  = isset($_GET['edit']) ? (int)$_GET['edit'] : 0;
$movie   = null;
$msg     = '';
$error   = '';
$isEdit  = false;

// ── Load movie for editing ────────────────────────────────────
if ($editId) {
    $eq = $conn->prepare("SELECT * FROM movies WHERE id = ? LIMIT 1");
    $eq->bind_param('i', $editId);
    $eq->execute();
    $movie = $eq->get_result()->fetch_assoc();
    if ($movie) $isEdit = true;
}

// ── Handle Form Submission ────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $title       = sanitize($_POST['title'] ?? '');
    $description = sanitize($_POST['description'] ?? '');
    $category    = sanitize($_POST['category'] ?? '');
    $year        = (int)($_POST['year'] ?? 0);
    $rating      = (float)($_POST['rating'] ?? 0);
    $duration    = sanitize($_POST['duration'] ?? '');
    $featured    = isset($_POST['featured']) ? 1 : 0;
    $postEditId  = (int)($_POST['edit_id'] ?? 0);

    if (empty($title) || empty($category)) {
        $error = 'Title and Category are required.';
    } elseif ($rating < 0 || $rating > 10) {
        $error = 'Rating must be between 0 and 10.';
    } else {
        $thumbnailName = $postEditId ? ($movie['thumbnail'] ?? '') : '';
        $videoName     = $postEditId ? ($movie['video_path'] ?? '') : '';

        // ── Handle Thumbnail Upload ───────────────────────────
        if (!empty($_FILES['thumbnail']['name'])) {
            $allowed = ['jpg','jpeg','png','webp','gif'];
            $ext = strtolower(pathinfo($_FILES['thumbnail']['name'], PATHINFO_EXTENSION));
            if (!in_array($ext, $allowed)) {
                $error = 'Invalid image format. Allowed: JPG, PNG, WEBP, GIF.';
            } elseif ($_FILES['thumbnail']['size'] > 5 * 1024 * 1024) {
                $error = 'Image must be under 5MB.';
            } else {
                $newThumb = uniqid('thumb_') . '.' . $ext;
                if (move_uploaded_file($_FILES['thumbnail']['tmp_name'], IMAGE_PATH . $newThumb)) {
                    if ($thumbnailName && file_exists(IMAGE_PATH . $thumbnailName)) {
                        @unlink(IMAGE_PATH . $thumbnailName);
                    }
                    $thumbnailName = $newThumb;
                } else {
                    $error = 'Failed to upload image. Check uploads/images/ folder permissions.';
                }
            }
        }

        // ── Handle Video Upload ───────────────────────────────
        if (!$error && !empty($_FILES['video']['name'])) {
            $allowedVid = ['mp4','webm','ogg','avi','mkv','mov'];
            $ext = strtolower(pathinfo($_FILES['video']['name'], PATHINFO_EXTENSION));
            if (!in_array($ext, $allowedVid)) {
                $error = 'Invalid video format. Allowed: MP4, WEBM, OGG, AVI, MKV, MOV.';
            } elseif ($_FILES['video']['size'] > 2 * 1024 * 1024 * 1024) {
                $error = 'Video must be under 2GB.';
            } else {
                $newVid = uniqid('video_') . '.' . $ext;
                if (move_uploaded_file($_FILES['video']['tmp_name'], VIDEO_PATH . $newVid)) {
                    if ($videoName && file_exists(VIDEO_PATH . $videoName)) {
                        @unlink(VIDEO_PATH . $videoName);
                    }
                    $videoName = $newVid;
                } else {
                    $error = 'Failed to upload video. Check uploads/videos/ folder permissions.';
                }
            }
        }

        // ── Save to Database ──────────────────────────────────
        if (!$error) {
            if ($postEditId) {
                $stmt = $conn->prepare("UPDATE movies SET title=?, description=?, category=?, year=?, rating=?, duration=?, video_path=?, thumbnail=?, featured=? WHERE id=?");
                $stmt->bind_param('sssiidssii', $title, $description, $category, $year, $rating, $duration, $videoName, $thumbnailName, $featured, $postEditId);
            } else {
                $stmt = $conn->prepare("INSERT INTO movies (title, description, category, year, rating, duration, video_path, thumbnail, featured) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
                $stmt->bind_param('sssiidssi', $title, $description, $category, $year, $rating, $duration, $videoName, $thumbnailName, $featured);
            }

            if ($stmt->execute()) {
                $newId = $postEditId ?: $conn->insert_id;
                $msg = $postEditId ? 'Movie updated successfully!' : 'Movie added successfully!';
                $reload = $conn->prepare("SELECT * FROM movies WHERE id = ? LIMIT 1");
                $reload->bind_param('i', $newId);
                $reload->execute();
                $movie  = $reload->get_result()->fetch_assoc();
                $isEdit = true;
                $editId = $newId;
            } else {
                $error = 'Database error: ' . $conn->error;
            }
        }
    }
}

$categories = getCategories();
$yearMin = 1900;
$yearMax = date('Y') + 2;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $isEdit ? 'Edit Movie' : 'Add Movie' ?> — Moviemate Admin</title>
    <link rel="stylesheet" href="<?= SITE_URL ?>/css/style.css">
    <style>
        .preview-img  { width:120px; border-radius:8px; margin-top:10px; border:1px solid var(--border); }
        .preview-video { width:100%; max-width:400px; border-radius:8px; margin-top:10px; }

        /* ── Validation styles ── */
        .form-control.error      { border-color: #e53e3e !important; }
        .form-error              { display:none; color:#e53e3e; font-size:12px; margin-top:4px; }
        .form-error.show         { display:block; }
        .field-ok                { border-color: #38a169 !important; }
    </style>
</head>
<body>
<div class="admin-layout">
    <?php require_once 'includes/sidebar.php'; ?>

    <div class="admin-main">
        <div class="admin-topbar">
            <h1 class="admin-page-title"><?= $isEdit ? '&#9998; Edit Movie' : '&#43; Add Movie' ?></h1>
            <a href="movies.php" class="btn btn-secondary btn-sm">&#8592; Back to Movies</a>
        </div>

        <?php if ($msg):  ?><div class="alert alert-success">&#10004; <?= $msg ?></div><?php endif; ?>
        <?php if ($error): ?><div class="alert alert-error">&#10060; <?= $error ?></div><?php endif; ?>

        <form id="movieForm" method="POST" enctype="multipart/form-data" novalidate>
            <input type="hidden" name="edit_id" value="<?= $isEdit ? $editId : 0 ?>">

            <div style="display:grid;grid-template-columns:1fr 1fr;gap:24px;">
                <!-- Left Column -->
                <div>
                    <div style="background:var(--bg-card);border:1px solid var(--border);border-radius:var(--radius-lg);padding:24px;margin-bottom:20px;">
                        <h3 style="font-size:15px;font-weight:600;color:var(--text-white);margin-bottom:20px;border-bottom:1px solid var(--border);padding-bottom:12px;">
                            &#127916; Movie Information
                        </h3>

                        <!-- Title -->
                        <div class="form-group">
                            <label class="form-label">Movie Title <span style="color:#e53e3e">*</span></label>
                            <input type="text" name="title" class="form-control" id="movieTitle"
                                   placeholder="Enter movie title"
                                   value="<?= $movie ? htmlspecialchars($movie['title']) : '' ?>">
                            <div class="form-error" id="titleErr"></div>
                        </div>

                        <!-- Description -->
                        <div class="form-group">
                            <label class="form-label">Description</label>
                            <textarea name="description" id="movieDesc" class="form-control" rows="5"
                                      placeholder="Enter movie description..."><?= $movie ? htmlspecialchars($movie['description']) : '' ?></textarea>
                            <div class="form-error" id="descErr"></div>
                        </div>

                        <div class="form-row">
                            <!-- Category -->
                            <div class="form-group">
                                <label class="form-label">Category <span style="color:#e53e3e">*</span></label>
                                <select name="category" class="form-control" id="movieCat">
                                    <option value="">Select Category</option>
                                    <?php foreach ($categories as $cat): ?>
                                    <option value="<?= $cat ?>" <?= ($movie && $movie['category'] === $cat) ? 'selected' : '' ?>>
                                        <?= $cat ?>
                                    </option>
                                    <?php endforeach; ?>
                                </select>
                                <div class="form-error" id="catErr"></div>
                            </div>

                            <!-- Year -->
                            <div class="form-group">
                                <label class="form-label">Release Year</label>
                                <input type="number" name="year" class="form-control" id="movieYear"
                                       placeholder="e.g. 2024"
                                       min="<?= $yearMin ?>" max="<?= $yearMax ?>"
                                       value="<?= $movie ? $movie['year'] : '' ?>">
                                <div class="form-error" id="yearErr"></div>
                            </div>
                        </div>

                        <div class="form-row">
                            <!-- Rating -->
                            <div class="form-group">
                                <label class="form-label">Rating (0–10)</label>
                                <input type="number" name="rating" class="form-control" id="movieRating"
                                       placeholder="e.g. 8.5"
                                       min="0" max="10" step="0.1"
                                       value="<?= $movie ? $movie['rating'] : '' ?>">
                                <div class="form-error" id="ratingErr"></div>
                            </div>

                            <!-- Duration -->
                            <div class="form-group">
                                <label class="form-label">Duration</label>
                                <input type="text" name="duration" class="form-control" id="movieDuration"
                                       placeholder="e.g. 2h 30m"
                                       value="<?= $movie ? htmlspecialchars($movie['duration']) : '' ?>">
                                <div class="form-error" id="durationErr"></div>
                            </div>
                        </div>

                        <!-- Featured -->
                        <div class="form-group" style="display:flex;align-items:center;gap:10px;margin-top:4px;">
                            <input type="checkbox" name="featured" id="featured"
                                   style="width:16px;height:16px;accent-color:var(--accent);"
                                   <?= ($movie && $movie['featured']) ? 'checked' : '' ?>>
                            <label for="featured" style="color:var(--text-light);font-size:14px;cursor:pointer;">
                                &#11088; Mark as Featured (shown on homepage hero)
                            </label>
                        </div>
                    </div>
                </div>

                <!-- Right Column -->
                <div>
                    <!-- Thumbnail Upload -->
                    <div style="background:var(--bg-card);border:1px solid var(--border);border-radius:var(--radius-lg);padding:24px;margin-bottom:20px;">
                        <h3 style="font-size:15px;font-weight:600;color:var(--text-white);margin-bottom:20px;border-bottom:1px solid var(--border);padding-bottom:12px;">
                            &#128247; Movie Thumbnail
                        </h3>
                        <div class="file-upload-zone" onclick="document.getElementById('thumbInput').click()">
                            <div class="upload-icon">&#128247;</div>
                            <div id="thumbLabel" style="font-size:14px;margin-bottom:4px;">Click to upload thumbnail</div>
                            <div style="font-size:12px;">JPG, PNG, WEBP, GIF — Max 5MB</div>
                            <input type="file" id="thumbInput" name="thumbnail"
                                   accept="image/*" onchange="previewThumb(this)">
                        </div>
                        <div class="form-error" id="thumbErr"></div>
                        <?php if ($movie && $movie['thumbnail']): ?>
                        <div style="margin-top:12px;">
                            <div style="font-size:11px;color:var(--text-dim);margin-bottom:6px;">Current thumbnail:</div>
                            <img src="<?= SITE_URL ?>/uploads/images/<?= htmlspecialchars($movie['thumbnail']) ?>"
                                 class="preview-img" id="thumbPreview" alt="Thumbnail">
                        </div>
                        <?php else: ?>
                        <img id="thumbPreview" class="preview-img" style="display:none;" alt="Preview">
                        <?php endif; ?>
                    </div>

                    <!-- Video Upload -->
                    <div style="background:var(--bg-card);border:1px solid var(--border);border-radius:var(--radius-lg);padding:24px;">
                        <h3 style="font-size:15px;font-weight:600;color:var(--text-white);margin-bottom:20px;border-bottom:1px solid var(--border);padding-bottom:12px;">
                            &#127910; Video File
                        </h3>
                        <div class="file-upload-zone" onclick="document.getElementById('videoInput').click()">
                            <div class="upload-icon">&#127910;</div>
                            <div id="videoLabel" style="font-size:14px;margin-bottom:4px;">Click to upload video</div>
                            <div style="font-size:12px;">MP4, WEBM, OGG, AVI, MKV, MOV — Max 2GB</div>
                            <input type="file" id="videoInput" name="video"
                                   accept="video/*" onchange="previewVideo(this)">
                        </div>
                        <div class="form-error" id="videoErr"></div>
                        <?php if ($movie && $movie['video_path']): ?>
                        <div style="margin-top:12px;">
                            <div style="font-size:11px;color:var(--text-dim);margin-bottom:6px;">Current video:</div>
                            <div style="font-size:13px;color:var(--accent);padding:8px 12px;background:rgba(229,9,20,0.1);border-radius:6px;">
                                &#127910; <?= htmlspecialchars($movie['video_path']) ?>
                            </div>
                        </div>
                        <?php endif; ?>
                        <video id="videoPreview" class="preview-video" controls style="display:none;"></video>
                        <div id="uploadProgress" style="display:none;margin-top:12px;">
                            <div style="font-size:12px;color:var(--text-muted);margin-bottom:6px;">Uploading...</div>
                            <div style="height:4px;background:var(--border);border-radius:2px;">
                                <div id="progressBar" style="height:100%;width:0%;background:var(--accent);border-radius:2px;transition:width 0.3s;"></div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Submit -->
            <div style="margin-top:24px;display:flex;gap:12px;justify-content:flex-end;">
                <a href="movies.php" class="btn btn-secondary">Cancel</a>
                <button type="submit" class="btn btn-primary btn-lg" id="submitBtn">
                    <?= $isEdit ? '&#9998; Update Movie' : '&#43; Add Movie' ?>
                </button>
            </div>
        </form>
    </div>
</div>

<script>
// ============================================================
// Validation — add_movie.php
// ============================================================

const YEAR_MIN = 1900;
const YEAR_MAX = new Date().getFullYear() + 2;
const MAX_IMAGE_MB = 5;
const MAX_VIDEO_GB = 2;
const MAX_IMAGE_BYTES = MAX_IMAGE_MB * 1024 * 1024;
const MAX_VIDEO_BYTES = MAX_VIDEO_GB * 1024 * 1024 * 1024;
const ALLOWED_IMAGE = ['jpg','jpeg','png','webp','gif'];
const ALLOWED_VIDEO = ['mp4','webm','ogg','avi','mkv','mov'];

// ── Helpers ───────────────────────────────────────────────────
function ext(filename) {
    const i = filename.lastIndexOf('.');
    return i >= 0 ? filename.slice(i + 1).toLowerCase() : '';
}

function setError(fieldId, errId, msg) {
    const f = document.getElementById(fieldId);
    const e = document.getElementById(errId);
    if (f) { f.classList.add('error'); f.classList.remove('field-ok'); }
    if (e) { e.textContent = msg; e.classList.add('show'); }
}

function setOk(fieldId, errId) {
    const f = document.getElementById(fieldId);
    const e = document.getElementById(errId);
    if (f) { f.classList.remove('error'); f.classList.add('field-ok'); }
    if (e) { e.textContent = ''; e.classList.remove('show'); }
}

function clearState(fieldId, errId) {
    const f = document.getElementById(fieldId);
    const e = document.getElementById(errId);
    if (f) { f.classList.remove('error', 'field-ok'); }
    if (e) { e.textContent = ''; e.classList.remove('show'); }
}

// ── Field validators ──────────────────────────────────────────

function validateTitle() {
    const el = document.getElementById('movieTitle');
    const v  = el.value.trim();
    if (!v) {
        setError('movieTitle', 'titleErr', 'Movie title is required.');
        return false;
    }
    if (v.length > 255) {
        setError('movieTitle', 'titleErr', 'Title must be 255 characters or fewer.');
        return false;
    }
    setOk('movieTitle', 'titleErr');
    return true;
}

function validateDesc() {
    const el = document.getElementById('movieDesc');
    if (!el) return true;
    if (el.value.length > 5000) {
        setError('movieDesc', 'descErr', 'Description must be 5000 characters or fewer.');
        return false;
    }
    clearState('movieDesc', 'descErr');
    return true;
}

function validateCategory() {
    const el = document.getElementById('movieCat');
    if (!el.value) {
        setError('movieCat', 'catErr', 'Please select a category.');
        return false;
    }
    setOk('movieCat', 'catErr');
    return true;
}

function validateYear() {
    const el = document.getElementById('movieYear');
    if (!el.value) { clearState('movieYear', 'yearErr'); return true; } // optional
    const y = parseInt(el.value, 10);
    if (isNaN(y) || !Number.isInteger(y)) {
        setError('movieYear', 'yearErr', 'Year must be a whole number.');
        return false;
    }
    if (y < YEAR_MIN || y > YEAR_MAX) {
        setError('movieYear', 'yearErr', `Year must be between ${YEAR_MIN} and ${YEAR_MAX}.`);
        return false;
    }
    setOk('movieYear', 'yearErr');
    return true;
}

function validateRating() {
    const el = document.getElementById('movieRating');
    if (el.value === '') { clearState('movieRating', 'ratingErr'); return true; } // optional
    const r = parseFloat(el.value);
    if (isNaN(r)) {
        setError('movieRating', 'ratingErr', 'Rating must be a number.');
        return false;
    }
    if (r < 0 || r > 10) {
        setError('movieRating', 'ratingErr', 'Rating must be between 0 and 10.');
        return false;
    }
    setOk('movieRating', 'ratingErr');
    return true;
}

function validateDuration() {
    const el = document.getElementById('movieDuration');
    const v  = el.value.trim();
    if (!v) { clearState('movieDuration', 'durationErr'); return true; } // optional
    // Accepts: "2h 30m" | "2h" | "90m" | "1h30m"
    if (!/^(\d+h)?\s*(\d+m)?$/.test(v) || v === '') {
        setError('movieDuration', 'durationErr', "Use format like '2h 30m', '2h', or '90m'.");
        return false;
    }
    setOk('movieDuration', 'durationErr');
    return true;
}

function validateThumbnail() {
    const input = document.getElementById('thumbInput');
    if (!input.files || !input.files[0]) { clearState('thumbInput', 'thumbErr'); return true; } // optional
    const file = input.files[0];
    if (!ALLOWED_IMAGE.includes(ext(file.name))) {
        setError('thumbInput', 'thumbErr', 'Invalid format. Allowed: JPG, JPEG, PNG, WEBP, GIF.');
        return false;
    }
    if (file.size > MAX_IMAGE_BYTES) {
        setError('thumbInput', 'thumbErr', `Image must be under ${MAX_IMAGE_MB}MB. Yours: ${(file.size/1024/1024).toFixed(1)}MB.`);
        return false;
    }
    clearState('thumbInput', 'thumbErr');
    return true;
}

function validateVideo() {
    const input = document.getElementById('videoInput');
    if (!input.files || !input.files[0]) { clearState('videoInput', 'videoErr'); return true; } // optional
    const file = input.files[0];
    if (!ALLOWED_VIDEO.includes(ext(file.name))) {
        setError('videoInput', 'videoErr', 'Invalid format. Allowed: MP4, WEBM, OGG, AVI, MKV, MOV.');
        return false;
    }
    if (file.size > MAX_VIDEO_BYTES) {
        setError('videoInput', 'videoErr', `Video must be under ${MAX_VIDEO_GB}GB. Yours: ${(file.size/1024/1024/1024).toFixed(2)}GB.`);
        return false;
    }
    clearState('videoInput', 'videoErr');
    return true;
}

// ── Full form check ───────────────────────────────────────────
function validateAll() {
    // Run every validator; collect all results so all errors show at once
    const results = [
        validateTitle(),
        validateDesc(),
        validateCategory(),
        validateYear(),
        validateRating(),
        validateDuration(),
        validateThumbnail(),
        validateVideo(),
    ];
    return results.every(Boolean);
}

// ── Preview helpers ───────────────────────────────────────────
function previewThumb(input) {
    if (!input.files || !input.files[0]) return;
    validateThumbnail();
    const file = input.files[0];
    document.getElementById('thumbLabel').textContent =
        file.name + ' (' + (file.size / 1024 / 1024).toFixed(1) + ' MB)';
    const img = document.getElementById('thumbPreview');
    img.src = URL.createObjectURL(file);
    img.style.display = 'block';
}

function previewVideo(input) {
    if (!input.files || !input.files[0]) return;
    validateVideo();
    const file = input.files[0];
    document.getElementById('videoLabel').textContent =
        file.name + ' (' + (file.size / 1024 / 1024 / 1024).toFixed(2) + ' GB)';
    const vid = document.getElementById('videoPreview');
    vid.src = URL.createObjectURL(file);
    vid.style.display = 'block';
}

// ── Attach events ─────────────────────────────────────────────
document.addEventListener('DOMContentLoaded', function () {
    const form = document.getElementById('movieForm');

    // Live validation on blur / change
    document.getElementById('movieTitle')    .addEventListener('blur',   validateTitle);
    document.getElementById('movieDesc')     .addEventListener('blur',   validateDesc);
    document.getElementById('movieCat')      .addEventListener('change', validateCategory);
    document.getElementById('movieYear')     .addEventListener('blur',   validateYear);
    document.getElementById('movieRating')   .addEventListener('blur',   validateRating);
    document.getElementById('movieDuration') .addEventListener('blur',   validateDuration);
    // file inputs validated on change (inside previewThumb / previewVideo too)
    document.getElementById('thumbInput')    .addEventListener('change', validateThumbnail);
    document.getElementById('videoInput')    .addEventListener('change', validateVideo);

    // Submit
    form.addEventListener('submit', function (e) {
        if (!validateAll()) {
            e.preventDefault();
            // Scroll to the first invalid field smoothly
            const firstErr = form.querySelector('.form-control.error');
            if (firstErr) firstErr.scrollIntoView({ behavior: 'smooth', block: 'center' });
            return;
        }
        // Prevent double-submit
        const btn = document.getElementById('submitBtn');
        btn.disabled  = true;
        btn.innerHTML = '&#8987; Saving…';
    });
});
</script>
</body>
</html>