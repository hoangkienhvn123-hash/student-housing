<?php
require __DIR__ . '/../src/helpers.php';
require __DIR__ . '/../src/Queue.php';
$pdo = Database::get();
$action = $_GET['action'] ?? '';
$houseId = (int)($_GET['house_id'] ?? 0);

function remaining(PDO $pdo, int $houseId): int {
    $sql = "SELECT COUNT(*) FROM house_images WHERE ai_status IN ('pending','processing')";
    $p = [];
    if ($houseId) { $sql .= " AND house_id = ?"; $p[] = $houseId; }
    $st = $pdo->prepare($sql);
    $st->execute($p);
    return (int)$st->fetchColumn();
}

if ($action === 'status') {                                    // đếm ảnh theo trạng thái AI
    $st = $pdo->prepare("SELECT ai_status, COUNT(*) c FROM house_images WHERE house_id = ? GROUP BY ai_status");
    $st->execute([$houseId]);
    $out = ['pending' => 0, 'processing' => 0, 'done' => 0, 'failed' => 0];
    foreach ($st->fetchAll() as $r) $out[$r['ai_status']] = (int)$r['c'];
    out(200, $out);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') out(405, ['error' => 'Method not allowed']);

if ($action === 'run') {                                       // "worker": xử lý vài job rồi trả kết quả
    requireRole(['landlord', 'admin']);
    $r = Queue::run($pdo, 2);
    $r['remaining'] = remaining($pdo, $houseId);
    out(200, $r);
}

if ($action === 'retry_failed') {                              // admin cho chạy lại job đã failed
    requireRole(['admin']);
    $pdo->exec("UPDATE house_images SET ai_status='pending' WHERE ai_status='failed'");
    $n = $pdo->exec("UPDATE ai_jobs SET status='pending', attempts=0, available_at=NOW() WHERE status='failed'");
    out(200, ['requeued' => (int)$n]);
}

out(400, ['error' => 'Action không hợp lệ']);
