<?php
require __DIR__ . '/../src/helpers.php';
$pdo = Database::get();
$action = $_GET['action'] ?? '';

if ($action === 'me') {
    out(200, ['user' => $_SESSION['user'] ?? null]);
}

if ($action === 'logout') {
    $_SESSION = [];
    session_destroy();
    out(200, ['ok' => true]);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') out(405, ['error' => 'Method not allowed']);
$in = input();

if ($action === 'login') {
    $st = $pdo->prepare("SELECT id, email, password_hash, full_name, role, status FROM users WHERE email = ?");
    $st->execute([trim($in['email'] ?? '')]);
    $u = $st->fetch();
    if (!$u || !password_verify($in['password'] ?? '', $u['password_hash'])) {
        out(401, ['error' => 'Sai email hoặc mật khẩu']);
    }
    if ($u['status'] !== 'active') out(403, ['error' => 'Tài khoản đã bị khóa']);
    session_regenerate_id(true);               // chống session fixation
    unset($u['password_hash'], $u['status']);
    $_SESSION['user'] = $u;
    $_SESSION['last_active'] = time();
    out(200, ['user' => $u]);
}

if ($action === 'register') {
    $email = trim($in['email'] ?? '');
    $name  = trim($in['full_name'] ?? '');
    $pass  = (string)($in['password'] ?? '');
    $role  = ($in['role'] ?? '') === 'landlord' ? 'landlord' : 'student';   // không cho tự đăng ký admin
    $phone = trim($in['phone'] ?? '');
    $school = mb_substr(trim($in['school'] ?? ''), 0, 100);
    if ($phone !== '' && !preg_match('/^[0-9+\s().-]{8,20}$/', $phone)) out(422, ['error' => 'Số điện thoại không hợp lệ']);
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || $name === '' || strlen($pass) < 6) {
        out(422, ['error' => 'Email, họ tên hoặc mật khẩu (>=6 ký tự) không hợp lệ']);
    }
    try {
        $pdo->prepare("INSERT INTO users (email, password_hash, full_name, phone, school, role) VALUES (?,?,?,?,?,?)")
            ->execute([$email, password_hash($pass, PASSWORD_DEFAULT), mb_substr($name, 0, 100), $phone ?: null, $school ?: null, $role]);
    } catch (PDOException $e) {
        out(409, ['error' => 'Email đã được sử dụng']);
    }
    out(201, ['ok' => true]);
}

out(400, ['error' => 'Action không hợp lệ']);
