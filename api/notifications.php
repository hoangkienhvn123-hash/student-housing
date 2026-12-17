<?php
require __DIR__ . '/../src/helpers.php';
$user = requireRole(['student', 'landlord', 'admin']);
$pdo = Database::get();
$method = $_SERVER['REQUEST_METHOD'];

$unread = function () use ($pdo, $user): int {
    $st = $pdo->prepare("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0");
    $st->execute([$user['id']]);
    return (int)$st->fetchColumn();
};

if ($method === 'GET') {
    if (isset($_GET['count'])) out(200, ['unread' => $unread()]);
    $st = $pdo->prepare("SELECT id, message, link, is_read, created_at FROM notifications WHERE user_id = ? ORDER BY id DESC LIMIT 30");
    $st->execute([$user['id']]);
    out(200, ['items' => $st->fetchAll(), 'unread' => $unread()]);
}

if ($method === 'POST') {                                      // đánh dấu đã đọc (chỉ thông báo của chính mình)
    $pdo->prepare("UPDATE notifications SET is_read = 1 WHERE user_id = ?")->execute([$user['id']]);
    out(200, ['ok' => true]);
}
out(405, ['error' => 'Method not allowed']);
