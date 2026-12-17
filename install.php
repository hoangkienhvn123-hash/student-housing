<?php
// Cài CSDL MỘT LẦN trên máy chủ online: mở /install.php?token=<INSTALL_TOKEN>
// Trang chỉ hoạt động khi đã đặt biến môi trường INSTALL_TOKEN. Cài xong hãy xóa biến này để tắt trang.
header('Content-Type: text/plain; charset=utf-8');
$token = getenv('INSTALL_TOKEN');
if (!$token) { http_response_code(404); exit("Chế độ cài đặt đang tắt (chưa đặt biến INSTALL_TOKEN).\n"); }
if (!hash_equals($token, (string)($_GET['token'] ?? ''))) { http_response_code(403); exit("Sai token.\n"); }

require __DIR__ . '/src/Database.php';
$pdo = Database::get();
$exists = $pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'users'")->fetchColumn();
if ($exists) exit("CSDL đã được cài đặt trước đó. Hãy xóa biến INSTALL_TOKEN để tắt trang này.\n");

$sql = (string)file_get_contents(__DIR__ . '/database.sql');
$sql = preg_replace('/^\s*--.*$/m', '', $sql);                                  // bỏ dòng chú thích
$sql = preg_replace('/^\s*(CREATE DATABASE|USE)\b[^;]*;/mi', '', $sql);          // trên Railway database đã có sẵn
$ok = 0;
foreach (preg_split('/;\s*(?:\r?\n|$)/', $sql) as $stmt) {
    $stmt = trim($stmt);
    if ($stmt === '') continue;
    try { $pdo->exec($stmt); $ok++; }
    catch (Throwable $e) {
        http_response_code(500);
        exit("Lỗi ở câu lệnh thứ " . ($ok + 1) . ": " . $e->getMessage() . "\n" . substr($stmt, 0, 200) . "\n");
    }
}
$pw = getenv('ADMIN_PASSWORD');
if ($pw) {
    $pdo->prepare("UPDATE users SET password_hash = ? WHERE email = 'admin@test.com'")->execute([password_hash($pw, PASSWORD_DEFAULT)]);
    echo "Đã đặt mật khẩu admin theo biến ADMIN_PASSWORD.\n";
}
echo "Xong: đã chạy $ok câu lệnh SQL.\n";
echo "Bước tiếp theo: xóa biến INSTALL_TOKEN (và ADMIN_PASSWORD) trong Railway, rồi mở trang chủ.\n";
