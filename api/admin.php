<?php
// API trang quản trị (chỉ admin): thống kê, người dùng, cài đặt, xuất CSV, quét lại AI
require __DIR__ . '/../src/helpers.php';
require __DIR__ . '/../src/Queue.php';
require __DIR__ . '/../src/Rentals.php';

$admin = requireRole(['admin']);
$pdo = Database::get();
$action = $_GET['action'] ?? '';
$method = $_SERVER['REQUEST_METHOD'];
$in = $method === 'GET' ? [] : input();
const ROLES = ['student', 'landlord', 'admin'];

if ($action === 'stats' && $method === 'GET') {
    Rentals::expire($pdo);
    $pairs = fn(string $sql) => $pdo->query($sql)->fetchAll(PDO::FETCH_KEY_PAIR);
    $one = fn(string $sql) => (int)$pdo->query($sql)->fetchColumn();
    $tok = $pdo->query("SELECT COALESCE(SUM(prompt_tokens),0) AS tin, COALESCE(SUM(completion_tokens),0) AS tout,
                               COALESCE(SUM(status='ok'),0) AS ok, COALESCE(SUM(status='error'),0) AS err
                        FROM ai_usage_logs")->fetch();
    out(200, [
        'users'   => $pairs("SELECT role, COUNT(*) FROM users GROUP BY role"),
        'locked'  => $one("SELECT COUNT(*) FROM users WHERE status = 'locked'"),
        'houses'  => $one("SELECT COUNT(*) FROM houses"),
        'house_status' => $pairs("SELECT status, COUNT(*) FROM houses GROUP BY status"),
        'rentals' => $pairs("SELECT status, COUNT(*) FROM rentals GROUP BY status"),
        'revenue' => $one("SELECT COALESCE(SUM(monthly_price),0) FROM rentals WHERE status = 'active'"),
        'reviews' => $pairs("SELECT ai_status, COUNT(*) FROM reviews GROUP BY ai_status"),
        'images'  => $pairs("SELECT ai_status, COUNT(*) FROM house_images GROUP BY ai_status"),
        'jobs'    => $pairs("SELECT status, COUNT(*) FROM ai_jobs GROUP BY status"),
        'tokens'  => ['in' => (int)$tok['tin'], 'out' => (int)$tok['tout']],
        'calls'   => ['ok' => (int)$tok['ok'], 'error' => (int)$tok['err']],
        'tasks'   => $pdo->query("SELECT task, COUNT(*) AS calls, SUM(status='ok') AS ok, SUM(status='error') AS err,
                                         COALESCE(SUM(prompt_tokens),0) AS tin, COALESCE(SUM(completion_tokens),0) AS tout
                                  FROM ai_usage_logs GROUP BY task ORDER BY calls DESC")->fetchAll(),
        'errors'  => $pdo->query("SELECT created_at, task, error_message FROM ai_usage_logs
                                  WHERE status = 'error' ORDER BY id DESC LIMIT 8")->fetchAll(),
    ]);
}

if ($action === 'users' && $method === 'GET') {
    $q = '%' . str_replace(['%', '_'], ['\\%', '\\_'], trim($_GET['q'] ?? '')) . '%';
    $st = $pdo->prepare("SELECT u.id, u.email, u.full_name, u.role, u.status, u.created_at,
                                (SELECT COUNT(*) FROM houses h WHERE h.owner_id = u.id)  AS house_count,
                                (SELECT COUNT(*) FROM reviews r WHERE r.user_id = u.id) AS review_count
                         FROM users u WHERE u.email LIKE ? OR u.full_name LIKE ? ORDER BY u.id LIMIT 200");
    $st->execute([$q, $q]);
    out(200, $st->fetchAll());
}

if ($action === 'create_user' && $method === 'POST') {
    $email = trim($in['email'] ?? ''); $name = trim($in['full_name'] ?? '');
    $pass = (string)($in['password'] ?? ''); $role = $in['role'] ?? '';
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || $name === '' || strlen($pass) < 6 || !in_array($role, ROLES, true)) {
        out(422, ['error' => 'Email, họ tên, vai trò hoặc mật khẩu (>=6 ký tự) không hợp lệ']);
    }
    try {
        $pdo->prepare("INSERT INTO users (email, password_hash, full_name, role) VALUES (?,?,?,?)")
            ->execute([$email, password_hash($pass, PASSWORD_DEFAULT), mb_substr($name, 0, 100), $role]);
    } catch (PDOException $e) { out(409, ['error' => 'Email đã được sử dụng']); }
    out(201, ['ok' => true]);
}

if ($action === 'update_user' && $method === 'POST') {
    $id = (int)($in['id'] ?? 0); $role = $in['role'] ?? ''; $status = $in['status'] ?? '';
    if (!in_array($role, ROLES, true) || !in_array($status, ['active', 'locked'], true)) out(422, ['error' => 'Dữ liệu không hợp lệ']);
    if ($id === (int)$admin['id']) out(422, ['error' => 'Không thể đổi vai trò hoặc khóa chính tài khoản đang đăng nhập']);
    $st = $pdo->prepare("UPDATE users SET role = ?, status = ? WHERE id = ?");
    $st->execute([$role, $status, $id]);
    out(200, ['ok' => true]);
}

if ($action === 'reset_password' && $method === 'POST') {
    $id = (int)($in['id'] ?? 0); $pass = (string)($in['password'] ?? '');
    if (strlen($pass) < 6) out(422, ['error' => 'Mật khẩu phải từ 6 ký tự']);
    $pdo->prepare("UPDATE users SET password_hash = ? WHERE id = ?")->execute([password_hash($pass, PASSWORD_DEFAULT), $id]);
    out(200, ['ok' => true]);
}

if ($action === 'delete_user' && $method === 'DELETE') {
    $id = (int)($_GET['id'] ?? 0);
    if ($id === (int)$admin['id']) out(422, ['error' => 'Không thể xóa chính mình']);
    try {
        $pdo->prepare("DELETE FROM users WHERE id = ?")->execute([$id]);
    } catch (PDOException $e) {
        out(409, ['error' => 'Tài khoản còn nhà trọ, review hoặc ảnh liên quan. Hãy chuyển trạng thái sang "Khóa" thay vì xóa.']);
    }
    out(200, ['ok' => true]);
}

if ($action === 'settings') {
    if ($method === 'GET') {
        $defs = [];
        foreach (Settings::DEFS as $k => [$d, $min, $max, $label]) $defs[$k] = ['label' => $label, 'min' => $min, 'max' => $max];
        out(200, ['values' => Settings::all(), 'defs' => $defs]);
    }
    if ($method === 'POST') {
        try { Settings::save($pdo, $in); } catch (InvalidArgumentException $e) { out(422, ['error' => $e->getMessage()]); }
        out(200, ['ok' => true, 'values' => Settings::all()]);
    }
}

if ($action === 'rescan' && $method === 'POST') {          // "Quét & chạy lại AI"
    $rows = $pdo->query("SELECT id, house_id, content FROM reviews WHERE ai_status = 'pending' ORDER BY id LIMIT 5")->fetchAll();
    $ok = 0; $houses = [];
    foreach ($rows as $r) {
        if (processReviewAI($pdo, (int)$r['id'], (int)$r['house_id'], $r['content'])) { $ok++; $houses[(int)$r['house_id']] = true; }
    }
    foreach (array_keys($houses) as $hid) maybeSummarizeHouse($pdo, $hid);
    $pdo->exec("UPDATE house_images SET ai_status = 'pending' WHERE ai_status = 'failed'");
    $requeued = (int)$pdo->exec("UPDATE ai_jobs SET status = 'pending', attempts = 0, available_at = NOW() WHERE status = 'failed'");
    $q = Queue::run($pdo, 3);
    out(200, ['reviews_checked' => count($rows), 'reviews_ok' => $ok, 'jobs_requeued' => $requeued,
              'jobs_processed' => $q['processed'], 'jobs_ok' => $q['ok']]);
}

if ($action === 'export' && $method === 'GET') {            // xuất CSV (UTF-8 có BOM để Excel đọc đúng tiếng Việt)
    $queries = [
        'houses'   => "SELECT h.id, h.title, h.address, h.district, h.price, h.area_m2, h.avg_rating, h.review_count,
                              u.full_name AS landlord, h.created_at
                       FROM houses h JOIN users u ON u.id = h.owner_id ORDER BY h.id",
        'reviews'  => "SELECT r.id, h.title AS house, u.full_name AS student, r.rating, r.sentiment, r.ai_status,
                              r.ai_summary, r.content, r.created_at
                       FROM reviews r JOIN houses h ON h.id = r.house_id JOIN users u ON u.id = r.user_id ORDER BY r.id",
        'ai_usage' => "SELECT id, task, model, prompt_tokens, completion_tokens, status, error_message, created_at
                       FROM ai_usage_logs ORDER BY id",
        'rentals'  => "SELECT r.id, h.title AS house, t.full_name AS tenant, t.email AS tenant_email, r.start_date, r.end_date,
                              r.monthly_price, r.deposit, r.status, r.created_at
                       FROM rentals r JOIN houses h ON h.id = r.house_id JOIN users t ON t.id = r.tenant_id ORDER BY r.id",
        'users'    => "SELECT id, email, full_name, role, status, created_at FROM users ORDER BY id",   // không xuất mật khẩu
    ];
    $type = $_GET['type'] ?? '';
    if (!isset($queries[$type])) out(400, ['error' => 'Loại báo cáo không hợp lệ']);

    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $type . '_' . date('Ymd_His') . '.csv"');
    echo "\xEF\xBB\xBF";
    $fh = fopen('php://output', 'w');
    // Chống CSV injection: ô bắt đầu bằng = + - @ sẽ bị Excel hiểu là công thức
    $safe = fn($v) => preg_match('/^[=+\-@\t\r]/', (string)$v) ? "'" . $v : $v;
    $first = true;
    foreach ($pdo->query($queries[$type]) as $row) {
        if ($first) { fputcsv($fh, array_keys($row), ',', '"', ''); $first = false; }
        fputcsv($fh, array_map($safe, $row), ',', '"', '');
    }
    if ($first) fputcsv($fh, ['(không có dữ liệu)'], ',', '"', '');
    fclose($fh);
    exit;
}

out(400, ['error' => 'Action không hợp lệ']);
