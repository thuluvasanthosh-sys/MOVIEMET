<?php
// ============================================================
// ajax/rate.php — Movie Rating AJAX Handler
// ============================================================
require_once '../config.php';

header('Content-Type: application/json');

if (!isLoggedIn() || $_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false]); exit;
}

$movieId = (int)($_POST['movie_id'] ?? 0);
$score   = (int)($_POST['score']    ?? 0);
$userId  = (int)$_SESSION['user_id'];

if (!$movieId || $score < 1 || $score > 5) {
    echo json_encode(['success' => false, 'message' => 'Invalid data']); exit;
}

// Upsert rating
$stmt = $conn->prepare("
    INSERT INTO ratings (user_id, movie_id, score) VALUES (?, ?, ?)
    ON DUPLICATE KEY UPDATE score = VALUES(score), rated_at = NOW()
");
$stmt->bind_param('iii', $userId, $movieId, $score);
$stmt->execute();

// Recalculate average rating for the movie
$avg = $conn->prepare("SELECT AVG(score)*2 as avg_rating FROM ratings WHERE movie_id = ?");
$avg->bind_param('i', $movieId);
$avg->execute();
$newRating = round($avg->get_result()->fetch_assoc()['avg_rating'], 1);

$upd = $conn->prepare("UPDATE movies SET rating = ? WHERE id = ?");
$upd->bind_param('di', $newRating, $movieId);
$upd->execute();

echo json_encode(['success' => true, 'new_rating' => $newRating]);
