<?php
// ============================================================
// ajax/watchlist.php — Watchlist Toggle AJAX Handler
// ============================================================
require_once '../config.php';

header('Content-Type: application/json');

if (!isLoggedIn()) {
    echo json_encode(['success' => false, 'message' => 'Not logged in']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Invalid request']);
    exit;
}

$movieId = (int)($_POST['movie_id'] ?? 0);
$userId  = (int)$_SESSION['user_id'];

if (!$movieId) {
    echo json_encode(['success' => false, 'message' => 'Invalid movie ID']);
    exit;
}

// Verify movie exists
$check = $conn->prepare("SELECT id FROM movies WHERE id = ? LIMIT 1");
$check->bind_param('i', $movieId);
$check->execute();
if ($check->get_result()->num_rows === 0) {
    echo json_encode(['success' => false, 'message' => 'Movie not found']);
    exit;
}

// Check if already in watchlist
$exist = $conn->prepare("SELECT id FROM watchlist WHERE user_id = ? AND movie_id = ?");
$exist->bind_param('ii', $userId, $movieId);
$exist->execute();
$inList = $exist->get_result()->num_rows > 0;

if ($inList) {
    // Remove
    $del = $conn->prepare("DELETE FROM watchlist WHERE user_id = ? AND movie_id = ?");
    $del->bind_param('ii', $userId, $movieId);
    $del->execute();
    echo json_encode(['success' => true, 'added' => false]);
} else {
    // Add
    $ins = $conn->prepare("INSERT INTO watchlist (user_id, movie_id) VALUES (?, ?)");
    $ins->bind_param('ii', $userId, $movieId);
    $ins->execute();
    echo json_encode(['success' => true, 'added' => true]);
}
