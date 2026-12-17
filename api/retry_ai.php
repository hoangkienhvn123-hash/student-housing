<?php
// Admin mở URL này (hoặc cho cron gọi) để xử lý lại các review đang 'pending'
require __DIR__ . '/../src/helpers.php';
requireRole(['admin']);
$pdo = Database::get();

$rows = $pdo->query("SELECT id, house_id, content FROM reviews WHERE ai_status = 'pending' ORDER BY id LIMIT 10")->fetchAll();
$done = 0; $houses = [];
foreach ($rows as $r) {
    if (processReviewAI($pdo, (int)$r['id'], (int)$r['house_id'], $r['content'])) {
        $done++;
        $houses[(int)$r['house_id']] = true;
    }
}
foreach (array_keys($houses) as $hid) maybeSummarizeHouse($pdo, $hid);
out(200, ['checked' => count($rows), 'success' => $done]);
