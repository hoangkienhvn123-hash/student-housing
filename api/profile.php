<?php
require __DIR__ . '/../src/helpers.php';
$user = requireRole(['student', 'landlord', 'admin']);
$pdo = Database::get();
$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET') {
    $st = $pdo->prepare("SELECT id, email, full_name, phone, school, role, created_at FROM users WHERE id = ?");
    $st->execute([$user['id']]);
    out(200, $st->fetch());
}
if ($method !== 'POST') out(405, ['error' => 'Method not allowed']);
$in = input();
$action = $_GET['action'] ?? '';

if ($action === 'update') {
    $name = trim($in['full_name'] ?? '');
    $phone = trim($in['phone'] ?? '');
    $school = mb_substr(trim($in['school'] ?? ''), 0, 100);
    if ($name === '') out(422, ['error' => 'Họ tên không được để trống']);
    if ($phone !== '' && !preg_match('/^[0-9+\s().-]{8,20}$/', $phone)) out(422, ['error' => 'Số điện thoại không hợp lệ']);
    $name = mb_substr($name, 0, 100);
    $pdo->prepare("UPDATE users SET full_name = ?, phone = ?, school = ? WHERE id = ?")
        ->execute([$name, $phone ?: null, $school ?: null, $user['id']]);
    $_SESSION['user']['full_name'] = $name;
    out(200, ['ok' => true]);
}

if ($action === 'password') {
    $cur = (string)($in['current_password'] ?? '');
    $new = (string)($in['new_password'] ?? '');
    if (strlen($new) < 6) out(422, ['error' => 'Mật khẩu mới phải từ 6 ký tự']);
    $st = $pdo->prepare("SELECT password_hash FROM users WHERE id = ?");
    $st->execute([$user['id']]);
    if (!password_verify($cur, (string)$st->fetchColumn())) out(403, ['error' => 'Mật khẩu hiện tại không đúng']);
    $pdo->prepare("UPDATE users SET password_hash = ? WHERE id = ?")->execute([password_hash($new, PASSWORD_DEFAULT), $user['id']]);
    session_regenerate_id(true);
    out(200, ['ok' => true]);
}

out(400, ['error' => 'Action không hợp lệ']);
