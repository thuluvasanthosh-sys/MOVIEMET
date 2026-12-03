<?php
// ============================================================
// top10.php — Top 10 Movies by Ranking (USER)
// ============================================================
require_once 'config.php';

$cat = sanitize($_GET['cat'] ?? 'all');
$baseWhere = ($cat !== 'all') ? "WHERE m.category = '" . $conn->real_escape_string($cat) . "'" : '';

$top10 = $conn->query("
    SELECT m.*,
           ROUND((m.rating * 0.6) + ((m.views / GREATEST((SELECT MAX(views) FROM movies),1)) * 10 * 0.4), 2) AS score
    FROM movies m
    $baseWhere
    ORDER BY score DESC
    LIMIT 10
");

$categories = array_merge(['all'], getCategories());

$watchlistIds = [];
if (isLoggedIn()) {
    $wlq = $conn->prepare("SELECT movie_id FROM watchlist WHERE user_id=?");
    $wlq->bind_param('i', $_SESSION['user_id']);
    $wlq->execute();
    $wlr = $wlq->get_result();
    while ($r = $wlr->fetch_assoc()) $watchlistIds[] = $r['movie_id'];
}

$medals = ['🥇','🥈','🥉'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Top 10 Movies — Moviemet</title>
    <link rel="stylesheet" href="<?= SITE_URL ?>/css/style.css">
    <style>
        .t10-wrap{max-width:900px;margin:0 auto;padding:80px 5% 60px}
        .t10-hero{text-align:center;margin-bottom:36px}
        .t10-hero h1{font-size:clamp(28px,5vw,46px);font-weight:900;color:var(--text-white)}
        .t10-hero h1 span{color:var(--accent)}
        .cat-filter{display:flex;flex-wrap:wrap;gap:8px;justify-content:center;margin-bottom:36px}
        .cat-btn{padding:7px 18px;border-radius:20px;border:1px solid var(--border);background:var(--bg-card);
                 color:var(--text-muted);font-size:13px;font-weight:600;cursor:pointer;text-decoration:none;transition:.2s}
        .cat-btn:hover,.cat-btn.active{background:var(--accent);border-color:var(--accent);color:#fff}
        .t10-list{display:flex;flex-direction:column;gap:14px}
        .t-item{background:var(--bg-card);border:1px solid var(--border);border-radius:14px;
                display:flex;align-items:center;gap:16px;padding:16px 20px;
                transition:transform .2s,box-shadow .2s;position:relative;overflow:hidden}
        .t-item:hover{transform:translateX(5px);box-shadow:0 8px 40px rgba(0,0,0,.4)}
        .t-item.r1{border-color:#f59e0b;background:rgba(245,158,11,.05)}
        .t-item.r2{border-color:#9ca3af;background:rgba(156,163,175,.04)}
        .t-item.r3{border-color:#cd7f32;background:rgba(205,127,50,.04)}
        .rank-n{font-size:clamp(26px,4vw,40px);font-weight:900;color:var(--text-dim);width:56px;text-align:center;flex-shrink:0;line-height:1}
        .r1 .rank-n{color:#f59e0b}.r2 .rank-n{color:#9ca3af}.r3 .rank-n{color:#cd7f32}
        .rank-thumb{width:58px;height:82px;object-fit:cover;border-radius:8px;flex-shrink:0;background:var(--bg-dark)}
        .rank-info{flex:1;min-width:0}
        .rank-title{font-size:16px;font-weight:700;color:var(--text-white);white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
        .rank-meta{display:flex;flex-wrap:wrap;gap:8px;margin-top:6px;align-items:center}
        .rank-score{font-size:14px;color:var(--gold);font-weight:700}
        .r-badge{font-size:11px;background:rgba(229,9,20,.1);color:var(--accent);border:1px solid var(--border-accent);border-radius:6px;padding:2px 8px}
        .r-views{font-size:12px;color:var(--text-muted)}
        .score-wrap{width:84px;flex-shrink:0;text-align:right}
        .score-bar{height:5px;border-radius:3px;background:var(--border);overflow:hidden;margin-top:4px}
        .score-fill{height:100%;border-radius:3px;background:linear-gradient(90deg,var(--accent),#f59e0b)}
        .score-lbl{font-size:10px;color:var(--text-dim);margin-bottom:2px}
        .rank-acts{display:flex;flex-direction:column;gap:6px;flex-shrink:0}
        .no-res{text-align:center;padding:60px 20px;color:var(--text-dim)}
        @media(max-width:600px){.score-wrap{display:none}.rank-n{width:38px;font-size:22px}.rank-acts{flex-direction:row}}
    </style>
</head>
<body>
<?php require_once 'includes/navbar.php'; ?>
<div class="t10-wrap">
    <div class="t10-hero">
        <h1>🏆 Top <span>10</span> Movies</h1>
        <p style="color:var(--text-muted);font-size:15px;margin-top:8px;">Ranked by combined rating &amp; popularity</p>
    </div>

    <div class="cat-filter">
        <?php foreach ($categories as $c): ?>
        <a href="top10.php?cat=<?= urlencode($c) ?>" class="cat-btn <?= $cat===$c?'active':'' ?>">
            <?= $c==='all' ? '🌟 All Genres' : htmlspecialchars($c) ?>
        </a>
        <?php endforeach; ?>
    </div>

    <div class="t10-list">
        <?php if ($top10 && $top10->num_rows > 0):
            $rank = 0;
            while ($m = $top10->fetch_assoc()):
                $rank++;
                $th   = $m['thumbnail'] ? SITE_URL.'/uploads/images/'.htmlspecialchars($m['thumbnail']) : '';
                $inWl = in_array($m['id'], $watchlistIds);
                $pct  = min(100, round(($m['score'] / 10) * 100));
                $rc   = $rank<=3 ? "r$rank" : '';
                $medal = $medals[$rank-1] ?? "#$rank";
        ?>
        <div class="t-item <?= $rc ?>">
            <div class="rank-n"><?= $medal ?></div>
            <?php if($th): ?>
            <img src="<?=$th?>" class="rank-thumb" alt="<?=htmlspecialchars($m['title'])?>">
            <?php else: ?>
            <div class="rank-thumb" style="display:flex;align-items:center;justify-content:center;font-size:22px;">🎬</div>
            <?php endif; ?>
            <div class="rank-info">
                <div class="rank-title">
                    <a href="<?=SITE_URL?>/movie.php?id=<?=$m['id']?>" style="color:inherit;text-decoration:none;"><?=htmlspecialchars($m['title'])?></a>
                </div>
                <div class="rank-meta">
                    <span class="rank-score">⭐ <?=number_format($m['rating'],1)?>/10</span>
                    <span class="r-badge"><?=htmlspecialchars($m['category'])?></span>
                    <?php if($m['year']): ?><span class="r-badge" style="border-color:var(--border);color:var(--text-muted);background:none;"><?=$m['year']?></span><?php endif; ?>
                    <span class="r-views">👁 <?=number_format($m['views'])?> views</span>
                </div>
            </div>
            <div class="score-wrap">
                <div class="score-lbl">Score <?=$m['score']?></div>
                <div class="score-bar"><div class="score-fill" style="width:<?=$pct?>%"></div></div>
            </div>
            <div class="rank-acts">
                <a href="<?=SITE_URL?>/movie.php?id=<?=$m['id']?>" class="btn btn-sm btn-primary">▶ Play</a>
                <?php if(isLoggedIn()): ?>
                <button class="btn btn-sm <?=$inWl?'btn-secondary':'btn-outline'?>"
                        onclick="toggleWl(<?=$m['id']?>,this)">
                    <?=$inWl?'✓ Saved':'+ List'?>
                </button>
                <?php endif; ?>
            </div>
        </div>
        <?php endwhile; else: ?>
        <div class="no-res">
            <div style="font-size:48px;margin-bottom:12px;">🎬</div>
            <h3 style="color:var(--text-muted);">No movies found</h3>
            <a href="top10.php" class="btn btn-primary" style="margin-top:12px;">View All</a>
        </div>
        <?php endif; ?>
    </div>

    <div style="background:var(--bg-card);border:1px solid var(--border);border-radius:12px;padding:20px;margin-top:36px;">
        <h3 style="font-size:15px;font-weight:700;color:var(--text-white);margin-bottom:8px;">📊 How We Rank</h3>
        <p style="font-size:13px;color:var(--text-muted);line-height:1.7;">
            <strong style="color:var(--text-light);">Score = (Rating × 0.6) + (Popularity × 0.4)</strong><br>
            Popularity is relative to the most-viewed movie. This balances quality ratings with real-world audience demand.
        </p>
    </div>
</div>
<?php require_once 'includes/footer.php'; ?>
<script>
function toggleWl(id,btn){
    <?php if(!isLoggedIn()): ?>window.location.href='<?=SITE_URL?>/login.php';return;<?php endif;?>
    var xhr=new XMLHttpRequest();xhr.open('POST','<?=SITE_URL?>/ajax/watchlist.php',true);
    xhr.setRequestHeader('Content-Type','application/x-www-form-urlencoded');
    xhr.onload=function(){if(xhr.status===200){var r=JSON.parse(xhr.responseText);if(r.success){
        btn.classList.toggle('btn-secondary',r.added);btn.classList.toggle('btn-outline',!r.added);
        btn.textContent=r.added?'✓ Saved':'+ List';}}};
    xhr.send('movie_id='+id);
}
</script>
</body>
</html>
