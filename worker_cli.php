<?php
// Worker chạy nền bằng dòng lệnh:  php worker_cli.php
// Tự lấy job trong bảng ai_jobs và xử lý liên tục (Ctrl+C để dừng).
if (PHP_SAPI !== 'cli') { http_response_code(403); exit('Chỉ chạy bằng dòng lệnh'); }
require __DIR__ . '/src/Queue.php';

$pdo = Database::get();
echo "Worker đã chạy. Đang chờ job...\n";
while (true) {
    $r = Queue::run($pdo, 5);
    if ($r['processed'] === 0) { sleep(2); continue; }
    echo date('H:i:s') . " xử lý {$r['processed']} job: ok={$r['ok']} retry={$r['retry']} failed={$r['failed']}\n";
}
