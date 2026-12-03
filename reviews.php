<?php
// ============================================================
// reviews.php — Ratings & Reviews (USER)
// ============================================================
require_once 'config.php';
requireLogin();

$userId = $_SESSION['user_id'];

// Create reviews table if not exists
$conn->query("CREATE TABLE IF NOT EXISTS reviews (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    user_id     INT NOT NULL,
    movie_id    INT NOT NULL,
    review_text TEXT NOT NULL,
    score       TINYINT NOT NULL CHECK (score BETWEEN 1 AND 5),
    likes       INT DEFAULT 0,
    created_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY unique_review (user_id, movie_id),
    FOREIGN KEY (user_id)  REFERENCES users(id)  ON DELETE CASCADE,
    FOREIGN KEY (movie_id) REFERENCES movies(id) ON DELETE CASCADE
) ENGINE=InnoDB");

$conn->query("CREATE TABLE IF NOT EXISTS review_likes (
    id         INT AUTO_INCREMENT PRIMARY KEY,
    user_id    INT NOT NULL,
    review_id  INT NOT NULL,
    UNIQUE KEY unique_like (user_id, review_id),
    FOREIGN KEY (user_id)   REFERENCES users(id)    ON DELETE CASCADE,
    FOREIGN KEY (review_id) REFERENCES reviews(id)  ON DELETE CASCADE
) ENGINE=InnoDB");

$msg = $error = '';

// Handle like/unlike (AJAX)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['like_review'])) {
    header('Content-Type: application/json');
    $rid = (int)($_POST['review_id'] ?? 0);
    $chk = $conn->prepare("SELECT id FROM review_likes WHERE user_id=? AND review_id=?");
    $chk->bind_param('ii', $userId, $rid);
    $chk->execute();
    if ($chk->get_result()->num_rows > 0) {
        $del = $conn->prepare("DELETE FROM review_likes WHERE user_id=? AND review_id=?");
        $del->bind_param('ii', $userId, $rid);
        $del->execute();
        $conn->query("UPDATE reviews SET likes = GREATEST(likes-1,0) WHERE id=$rid");
        echo json_encode(['liked'=>false]);
    } else {
        $ins = $conn->prepare("INSERT INTO review_likes (user_id,review_id) VALUES (?,?)");
        $ins->bind_param('ii', $userId, $rid);
        $ins->execute();
        $conn->query("UPDATE reviews SET likes = likes+1 WHERE id=$rid");
        echo json_encode(['liked'=>true]);
    }
    exit;
}

// Handle submit / edit review
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['submit_review'])) {
    $movieId = (int)($_POST['movie_id'] ?? 0);
    $score   = (int)($_POST['score']   ?? 0);
    $text    = trim($_POST['review_text'] ?? '');
    if (!$movieId || $score < 1 || $score > 5 || strlen($text) < 10) {
        $error = 'Please select a movie, give a rating (1-5), and write at least 10 characters.';
    } else {
        $stmt = $conn->prepare("INSERT INTO reviews (user_id,movie_id,score,review_text)
                                VALUES(?,?,?,?)
                                ON DUPLICATE KEY UPDATE score=VALUES(score),review_text=VALUES(review_text),updated_at=NOW()");
        $stmt->bind_param('iiis', $userId, $movieId, $score, $text);
        if ($stmt->execute()) { $msg = '✅ Review submitted successfully!'; }
        else { $error = 'Failed to submit review. Please try again.'; }
    }
}

// Handle delete
if (isset($_GET['delete_review'])) {
    $rid = (int)$_GET['delete_review'];
    $del = $conn->prepare("DELETE FROM reviews WHERE id=? AND user_id=?");
    $del->bind_param('ii', $rid, $userId);
    $del->execute();
    redirect(SITE_URL . '/reviews.php');
}

// My reviews
$rStmt = $conn->prepare("SELECT r.*,m.title,m.thumbnail,m.category FROM reviews r
    JOIN movies m ON r.movie_id=m.id WHERE r.user_id=? ORDER BY r.created_at DESC");
$rStmt->bind_param('i', $userId);
$rStmt->execute();
$myReviews = $rStmt->get_result();

// Community reviews
$communityReviews = $conn->query("
    SELECT r.*,u.username,m.title,m.thumbnail,
    (SELECT COUNT(*) FROM review_likes rl WHERE rl.review_id=r.id AND rl.user_id=$userId) as i_liked
    FROM reviews r JOIN users u ON r.user_id=u.id JOIN movies m ON r.movie_id=m.id
    ORDER BY r.created_at DESC LIMIT 30");

// All movies for dropdown
$allMovies = $conn->query("SELECT id,title FROM movies ORDER BY title ASC");
$preloadMovie = (int)($_GET['movie_id'] ?? 0);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Ratings &amp; Reviews — Moviemet</title>
    <link rel="stylesheet" href="<?= SITE_URL ?>/css/style.css">
    <style>
        .reviews-wrap{max-width:1000px;margin:0 auto;padding:80px 5% 60px}
        .r-tabs{display:flex;gap:0;border-bottom:1px solid var(--border);margin-bottom:28px}
        .r-tab{background:none;border:none;padding:12px 24px;font-size:14px;font-weight:600;color:var(--text-muted);cursor:pointer;border-bottom:2px solid transparent;transition:.2s}
        .r-tab.active{color:var(--accent);border-bottom-color:var(--accent)}
        .r-panel{display:none}.r-panel.active{display:block}
        .review-card{background:var(--bg-card);border:1px solid var(--border);border-radius:12px;padding:20px;margin-bottom:14px}
        .review-header{display:flex;align-items:flex-start;gap:12px;margin-bottom:10px}
        .review-thumb{width:48px;height:68px;object-fit:cover;border-radius:6px;background:var(--bg-dark);flex-shrink:0}
        .star-row{display:flex;gap:2px;margin:4px 0}
        .star{font-size:15px;color:var(--border)}.star.f{color:var(--gold)}
        .review-text{font-size:14px;color:var(--text-light);line-height:1.7}
        .review-footer{display:flex;align-items:center;justify-content:space-between;margin-top:10px}
        .review-time{font-size:11px;color:var(--text-dim)}
        .like-btn{background:none;border:1px solid var(--border);border-radius:6px;padding:4px 12px;font-size:12px;color:var(--text-muted);cursor:pointer;display:flex;align-items:center;gap:5px;transition:.2s}
        .like-btn.liked{background:rgba(229,9,20,.1);border-color:var(--border-accent);color:var(--accent)}
        .write-form{background:var(--bg-card);border:1px solid var(--border);border-radius:12px;padding:28px;margin-bottom:24px}
        .star-pick{display:flex;gap:6px;margin-bottom:4px}
        .sp-btn{background:none;border:none;font-size:30px;color:var(--border);cursor:pointer;padding:0;transition:.15s}
        .sp-btn.on,.sp-btn.hov{color:var(--gold)}
        .no-content{text-align:center;padding:50px 20px;color:var(--text-dim)}

        /* ── Validation styles ── */
        .field-error{color:#ff4d4f;font-size:11px;margin-top:5px;display:none}
        .field-error.visible{display:block}
        .form-control.invalid{border-color:#ff4d4f !important}
        .form-control.valid{border-color:#22c55e !important}
        #ratingErr{color:#ff4d4f;font-size:11px;margin-top:4px;display:none}
        #ratingErr.visible{display:block}
        .char-counter{font-size:11px;color:var(--text-dim);float:right;margin-top:2px}
        .char-counter.warn{color:#f59e0b}
        .char-counter.ok{color:#22c55e}
    </style>
</head>
<body>
<?php require_once 'includes/navbar.php'; ?>
<div class="reviews-wrap">
    <h1 style="font-size:28px;font-weight:700;color:var(--text-white);margin-bottom:20px;">⭐ Ratings &amp; Reviews</h1>

    <?php if ($msg):  ?><div class="alert alert-success"><?= $msg ?></div><?php endif; ?>
    <?php if ($error): ?><div class="alert alert-error">❌ <?= $error ?></div><?php endif; ?>

    <div class="r-tabs">
        <button class="r-tab active" onclick="switchTab('write')">✏️ Write a Review</button>
        <button class="r-tab" onclick="switchTab('mine')">📋 My Reviews (<?= $myReviews->num_rows ?>)</button>
        <button class="r-tab" onclick="switchTab('community')">🌍 Community</button>
    </div>

    <!-- Write Tab -->
    <div class="r-panel active" id="tab-write">
        <div class="write-form">
            <h3 style="font-size:18px;font-weight:700;color:var(--text-white);margin-bottom:20px;">✏️ Write a Review</h3>
            <form method="POST" id="reviewForm" novalidate>

                <!-- Movie Select -->
                <div class="form-group">
                    <label class="form-label">Select Movie</label>
                    <select name="movie_id" id="movieSelect" class="form-control">
                        <option value="">-- Choose a movie --</option>
                        <?php while ($m = $allMovies->fetch_assoc()): ?>
                        <option value="<?= $m['id'] ?>" <?= $preloadMovie==$m['id'] ? 'selected' : '' ?>>
                            <?= htmlspecialchars($m['title']) ?>
                        </option>
                        <?php endwhile; ?>
                    </select>
                    <span class="field-error" id="movieErr">Please select a movie.</span>
                </div>

                <!-- Star Rating -->
                <div class="form-group">
                    <label class="form-label">Your Rating</label>
                    <div class="star-pick" id="starPick">
                        <?php for($i=1;$i<=5;$i++): ?>
                        <button type="button" class="sp-btn" data-v="<?=$i?>"
                            onmouseover="hov(<?=$i?>)" onmouseout="unHov()" onclick="pick(<?=$i?>)">★</button>
                        <?php endfor; ?>
                    </div>
                    <div id="pickLabel" style="font-size:12px;color:var(--text-muted);min-height:18px;margin-bottom:4px;">Click to rate</div>
                    <span id="ratingErr">Please select a star rating (1–5).</span>
                    <input type="hidden" name="score" id="scoreVal" value="0">
                </div>

                <!-- Review Text -->
                <div class="form-group">
                    <label class="form-label">
                        Your Review
                        <span style="color:var(--text-dim);font-size:11px;">(min 10 chars)</span>
                        <span class="char-counter" id="reviewCounter">0 / 2000</span>
                    </label>
                    <textarea name="review_text" id="reviewText" class="form-control" rows="4"
                              placeholder="Share your thoughts about this movie..."
                              minlength="10" maxlength="2000"
                              style="resize:vertical;font-family:inherit;"></textarea>
                    <span class="field-error" id="reviewErr">Review must be at least 10 characters.</span>
                </div>

                <button type="submit" name="submit_review" class="btn btn-primary">Submit Review</button>
            </form>
        </div>
    </div>

    <!-- My Reviews Tab -->
    <div class="r-panel" id="tab-mine">
        <?php if ($myReviews->num_rows > 0):
            $myReviews->data_seek(0);
            while ($r = $myReviews->fetch_assoc()):
                $th = $r['thumbnail'] ? SITE_URL.'/uploads/images/'.htmlspecialchars($r['thumbnail']) : ''; ?>
        <div class="review-card">
            <div class="review-header">
                <?php if($th): ?><img src="<?=$th?>" class="review-thumb" alt=""><?php else: ?>
                <div class="review-thumb" style="display:flex;align-items:center;justify-content:center;font-size:20px;">🎬</div><?php endif; ?>
                <div style="flex:1">
                    <div style="font-size:15px;font-weight:700;"><a href="<?=SITE_URL?>/movie.php?id=<?=$r['movie_id']?>" style="color:var(--text-white);text-decoration:none;"><?=htmlspecialchars($r['title'])?></a></div>
                    <div style="font-size:12px;color:var(--text-muted);"><?=htmlspecialchars($r['category'])?></div>
                    <div class="star-row"><?php for($s=1;$s<=5;$s++): ?><span class="star <?=$s<=$r['score']?'f':''?>">★</span><?php endfor; ?><span style="font-size:12px;color:var(--text-muted);margin-left:6px;"><?=$r['score']?>/5</span></div>
                </div>
                <div style="display:flex;gap:6px;">
                    <a href="reviews.php?movie_id=<?=$r['movie_id']?>" class="btn btn-sm btn-outline">✏️ Edit</a>
                    <a href="reviews.php?delete_review=<?=$r['id']?>"
                       class="btn btn-sm"
                       style="background:rgba(229,9,20,.1);color:var(--accent);border:1px solid var(--border-accent);"
                       onclick="return confirmDeleteReview(event, this)">🗑️</a>
                </div>
            </div>
            <div class="review-text"><?=nl2br(htmlspecialchars($r['review_text']))?></div>
            <div class="review-footer">
                <div class="review-time"><?=date('d M Y, g:i A',strtotime($r['created_at']))?></div>
                <div style="font-size:12px;color:var(--text-dim);">❤️ <?=$r['likes']?> likes</div>
            </div>
        </div>
        <?php endwhile; else: ?>
        <div class="no-content"><div style="font-size:48px;margin-bottom:12px;">📝</div><h3 style="color:var(--text-muted);">No reviews yet</h3><p>Share your thoughts on a movie.</p><button class="btn btn-primary" onclick="switchTab('write')" style="margin-top:12px;">Write First Review</button></div>
        <?php endif; ?>
    </div>

    <!-- Community Tab -->
    <div class="r-panel" id="tab-community">
        <?php if ($communityReviews && $communityReviews->num_rows > 0):
            while ($r = $communityReviews->fetch_assoc()):
                $th = $r['thumbnail'] ? SITE_URL.'/uploads/images/'.htmlspecialchars($r['thumbnail']) : ''; ?>
        <div class="review-card">
            <div class="review-header">
                <?php if($th): ?><img src="<?=$th?>" class="review-thumb" alt=""><?php else: ?>
                <div class="review-thumb" style="display:flex;align-items:center;justify-content:center;font-size:20px;">🎬</div><?php endif; ?>
                <div style="flex:1">
                    <div style="font-size:15px;font-weight:700;"><a href="<?=SITE_URL?>/movie.php?id=<?=$r['movie_id']?>" style="color:var(--text-white);text-decoration:none;"><?=htmlspecialchars($r['title'])?></a></div>
                    <div style="font-size:12px;color:var(--text-muted);">by @<?=htmlspecialchars($r['username'])?></div>
                    <div class="star-row"><?php for($s=1;$s<=5;$s++): ?><span class="star <?=$s<=$r['score']?'f':''?>">★</span><?php endfor; ?><span style="font-size:12px;color:var(--text-muted);margin-left:6px;"><?=$r['score']?>/5</span></div>
                </div>
            </div>
            <div class="review-text"><?=nl2br(htmlspecialchars($r['review_text']))?></div>
            <div class="review-footer">
                <div class="review-time"><?=date('d M Y',strtotime($r['created_at']))?></div>
                <button class="like-btn <?=$r['i_liked']?'liked':''?>" onclick="likeReview(<?=$r['id']?>,this)">
                    <?=$r['i_liked']?'❤️':'🤍'?> <span class="lc"><?=$r['likes']?></span>
                </button>
            </div>
        </div>
        <?php endwhile; else: ?>
        <div class="no-content"><div style="font-size:48px;margin-bottom:12px;">🌍</div><h3 style="color:var(--text-muted);">No community reviews yet</h3><p>Be the first to share!</p></div>
        <?php endif; ?>
    </div>
</div>
<?php require_once 'includes/footer.php'; ?>
<script>
// ─────────────────────────────────────────────────────────────
// REVIEWS.PHP — JavaScript Validation
// ─────────────────────────────────────────────────────────────

// ── Tab switcher ─────────────────────────────────────────────
function switchTab(n) {
    document.querySelectorAll('.r-panel').forEach(function(p) { p.classList.remove('active'); });
    document.querySelectorAll('.r-tab').forEach(function(b)   { b.classList.remove('active'); });
    document.getElementById('tab-' + n).classList.add('active');
    var m = { write:0, mine:1, community:2 };
    document.querySelectorAll('.r-tab')[m[n]].classList.add('active');
}

// ── Star rating state ─────────────────────────────────────────
var picked = 0;
var lbls   = ['', 'Terrible 😞', 'Poor 😐', 'Okay 🙂', 'Good 😊', 'Excellent 🤩'];

function hov(n) {
    document.querySelectorAll('.sp-btn').forEach(function(b, i) {
        b.classList.toggle('hov', i < n);
    });
}
function unHov() {
    document.querySelectorAll('.sp-btn').forEach(function(b, i) {
        b.classList.remove('hov');
        b.classList.toggle('on', i < picked);
    });
}
function pick(n) {
    picked = n;
    document.getElementById('scoreVal').value = n;
    document.getElementById('pickLabel').textContent = lbls[n];
    clearErr('ratingErr');
    unHov();
}

// ── Helpers ──────────────────────────────────────────────────
function showErr(id, msg) {
    var el = document.getElementById(id);
    if (!el) return;
    if (msg) el.textContent = msg;
    el.classList.add('visible');
}
function clearErr(id) {
    var el = document.getElementById(id);
    if (el) el.classList.remove('visible');
}
function setValidity(el, valid) {
    el.classList.toggle('valid',   valid);
    el.classList.toggle('invalid', !valid);
}

// ── Movie Select Validation ───────────────────────────────────
var movieSelect = document.getElementById('movieSelect');

function validateMovie() {
    if (!movieSelect.value) {
        showErr('movieErr', 'Please select a movie.');
        setValidity(movieSelect, false);
        return false;
    }
    clearErr('movieErr');
    setValidity(movieSelect, true);
    return true;
}

if (movieSelect) {
    movieSelect.addEventListener('change', validateMovie);
    movieSelect.addEventListener('blur',   validateMovie);
}

// ── Star Rating Validation ────────────────────────────────────
function validateRating() {
    if (picked < 1 || picked > 5) {
        showErr('ratingErr', 'Please select a star rating (1–5).');
        return false;
    }
    clearErr('ratingErr');
    return true;
}

// ── Review Text Validation + Counter ─────────────────────────
var reviewText    = document.getElementById('reviewText');
var reviewCounter = document.getElementById('reviewCounter');

var MIN_CHARS = 10;
var MAX_CHARS = 2000;

function updateReviewCounter() {
    if (!reviewText || !reviewCounter) return;
    var len = reviewText.value.length;
    reviewCounter.textContent = len + ' / ' + MAX_CHARS;
    reviewCounter.className = 'char-counter' + (len >= MAX_CHARS ? ' warn' : len >= MIN_CHARS ? ' ok' : '');
}

function validateReviewText() {
    if (!reviewText) return true;
    var len = reviewText.value.trim().length;
    updateReviewCounter();
    if (len < MIN_CHARS) {
        showErr('reviewErr', 'Review must be at least ' + MIN_CHARS + ' characters.');
        setValidity(reviewText, false);
        return false;
    }
    if (len > MAX_CHARS) {
        showErr('reviewErr', 'Review cannot exceed ' + MAX_CHARS + ' characters.');
        setValidity(reviewText, false);
        return false;
    }
    clearErr('reviewErr');
    setValidity(reviewText, true);
    return true;
}

if (reviewText) {
    reviewText.addEventListener('input', function() {
        updateReviewCounter();
        // Live validation only after the user has typed enough to trigger it
        if (reviewText.value.length >= MIN_CHARS) validateReviewText();
    });
    reviewText.addEventListener('blur', validateReviewText);
    updateReviewCounter();
}

// ── Form Submit Guard ─────────────────────────────────────────
var reviewForm = document.getElementById('reviewForm');
if (reviewForm) {
    reviewForm.addEventListener('submit', function(e) {
        var ok = true;
        if (!validateMovie())      ok = false;
        if (!validateRating())     ok = false;
        if (!validateReviewText()) ok = false;

        if (!ok) {
            e.preventDefault();
            var first = reviewForm.querySelector('.invalid, #ratingErr.visible');
            if (first) { first.scrollIntoView({ behavior: 'smooth', block: 'center' }); }
        }
    });
}

// ── Delete Confirmation ───────────────────────────────────────
function confirmDeleteReview(e, link) {
    if (!confirm('Delete this review? This cannot be undone.')) {
        e.preventDefault();
        return false;
    }
    return true;
}

// ── Like / Unlike (AJAX) ──────────────────────────────────────
function likeReview(rid, btn) {
    btn.disabled = true; // prevent double-click
    var xhr = new XMLHttpRequest();
    xhr.open('POST', '<?= SITE_URL ?>/reviews.php', true);
    xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
    xhr.onload = function() {
        btn.disabled = false;
        if (xhr.status === 200) {
            try {
                var r  = JSON.parse(xhr.responseText);
                var lc = btn.querySelector('.lc');
                var n  = parseInt(lc.textContent, 10);
                btn.innerHTML = (r.liked ? '❤️' : '🤍') + ' <span class="lc">' + (r.liked ? n + 1 : Math.max(0, n - 1)) + '</span>';
                btn.classList.toggle('liked', r.liked);
            } catch (err) {
                console.error('Like parse error:', err);
            }
        }
    };
    xhr.onerror = function() {
        btn.disabled = false;
        alert('Network error. Please try again.');
    };
    xhr.send('like_review=1&review_id=' + rid);
}

<?php if ($preloadMovie): ?>
// Pre-select movie from query string
var ms = document.querySelector('[name=movie_id]');
if (ms) { ms.value = '<?= $preloadMovie ?>'; validateMovie(); }
<?php endif; ?>
</script>
</body>
</html>
