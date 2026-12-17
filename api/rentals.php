<?php
// Hợp đồng thuê: chủ trọ tạo/kết thúc, sinh viên xem hợp đồng của mình
require __DIR__ . '/../src/helpers.php';
require __DIR__ . '/../src/Rentals.php';
$user = requireRole(['student', 'landlord', 'admin']);
$pdo = Database::get();
Rentals::expire($pdo);
$method = $_SERVER['REQUEST_METHOD'];
$in = $method === 'GET' ? [] : input();

if ($method === 'GET') {
    if (($_GET['scope'] ?? 'mine') === 'owner') {              // hợp đồng của các trọ do mình sở hữu
        if ($user['role'] === 'student') out(403, ['error' => 'Không đủ quyền']);
        $sql = "SELECT r.id, r.house_id, r.start_date, r.end_date, r.monthly_price, r.deposit, r.note, r.status, r.created_at, r.ended_at,
                       h.title, t.full_name AS tenant_name, t.email AS tenant_email, t.phone AS tenant_phone, t.school AS tenant_school
                FROM rentals r JOIN houses h ON h.id = r.house_id JOIN users t ON t.id = r.tenant_id WHERE 1 = 1";
        $p = [];
        if ($user['role'] !== 'admin') { $sql .= " AND h.owner_id = ?"; $p[] = $user['id']; }
        if (!empty($_GET['house_id'])) { $sql .= " AND r.house_id = ?"; $p[] = (int)$_GET['house_id']; }
        $sql .= " ORDER BY r.status = 'active' DESC, r.id DESC LIMIT 100";
        $st = $pdo->prepare($sql);
        $st->execute($p);
        out(200, $st->fetchAll());
    }
    $st = $pdo->prepare("SELECT r.id, r.house_id, r.start_date, r.end_date, r.monthly_price, r.deposit, r.note, r.status,
                                h.title, h.address, o.full_name AS owner_name, o.phone AS owner_phone
                         FROM rentals r JOIN houses h ON h.id = r.house_id JOIN users o ON o.id = h.owner_id
                         WHERE r.tenant_id = ? ORDER BY r.status = 'active' DESC, r.id DESC LIMIT 50");
    $st->execute([$user['id']]);
    out(200, $st->fetchAll());
}

if ($user['role'] === 'student') out(403, ['error' => 'Chỉ chủ trọ hoặc admin mới quản lý hợp đồng thuê']);

if ($method === 'POST') {                                      // tạo hợp đồng
    $houseId = (int)($in['house_id'] ?? 0);
    $email = trim($in['tenant_email'] ?? '');
    $start = trim($in['start_date'] ?? '');
    $months = (int)($in['months'] ?? 0);
    $note = mb_substr(trim($in['note'] ?? ''), 0, 255);
    $d = DateTime::createFromFormat('Y-m-d', $start);
    if (!$d || $d->format('Y-m-d') !== $start) out(422, ['error' => 'Ngày bắt đầu không hợp lệ']);
    if ($months < 1 || $months > 36) out(422, ['error' => 'Thời hạn thuê từ 1 đến 36 tháng']);
    $today = new DateTime('today');
    if ($d < (clone $today)->modify('-30 days') || $d > (clone $today)->modify('+90 days')) {
        out(422, ['error' => 'Ngày bắt đầu phải nằm trong khoảng từ 30 ngày trước đến 90 ngày sau hôm nay']);
    }
    $end = (clone $d)->modify("+$months months")->modify('-1 day');

    $fail = function (int $code, string $msg) use ($pdo) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        out($code, ['error' => $msg]);
    };
    try {
        $pdo->beginTransaction();
        // Khóa dòng nhà trọ để hai yêu cầu cùng lúc không tạo được 2 hợp đồng cho một phòng
        $st = $pdo->prepare("SELECT owner_id, title, price, status FROM houses WHERE id = ? FOR UPDATE");
        $st->execute([$houseId]);
        $h = $st->fetch();
        if (!$h) $fail(404, 'Không tìm thấy nhà trọ');
        if ($user['role'] !== 'admin' && (int)$h['owner_id'] !== (int)$user['id']) $fail(403, 'Không phải trọ của bạn');
        if ($h['status'] !== 'available') $fail(409, 'Nhà trọ này đã cho thuê');

        $st = $pdo->prepare("SELECT id, full_name, role, status FROM users WHERE email = ?");
        $st->execute([$email]);
        $t = $st->fetch();
        if (!$t || $t['role'] !== 'student' || $t['status'] !== 'active') $fail(422, 'Không tìm thấy tài khoản sinh viên đang hoạt động với email này');

        $st = $pdo->prepare("SELECT 1 FROM rentals WHERE tenant_id = ? AND status = 'active'");
        $st->execute([$t['id']]);
        if ($st->fetchColumn()) $fail(409, 'Sinh viên này đang thuê một phòng khác');

        $price = (int)$h['price'];
        $deposit = ($in['deposit'] ?? '') === '' ? $price : (int)$in['deposit'];
        if ($deposit < 0) $fail(422, 'Tiền cọc không hợp lệ');

        $pdo->prepare("INSERT INTO rentals (house_id, tenant_id, start_date, end_date, monthly_price, deposit, note, created_by)
                       VALUES (?,?,?,?,?,?,?,?)")
            ->execute([$houseId, $t['id'], $d->format('Y-m-d'), $end->format('Y-m-d'), $price, $deposit, $note ?: null, $user['id']]);
        $rentalId = (int)$pdo->lastInsertId();
        $pdo->prepare("UPDATE houses SET status = 'rented' WHERE id = ?")->execute([$houseId]);
        $pdo->commit();
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        out(500, ['error' => 'Lỗi cơ sở dữ liệu']);
    }
    Notifier::send($pdo, (int)$t['id'], "Hợp đồng thuê trọ \"{$h['title']}\" đã được tạo: từ " . $d->format('d/m/Y') . " đến " . $end->format('d/m/Y')
        . ", " . number_format($price, 0, ',', '.') . " đ/tháng", 'profile.html');
    out(201, ['id' => $rentalId]);
}

if ($method === 'PUT') {                                       // kết thúc hoặc hủy hợp đồng
    $id = (int)($in['id'] ?? 0);
    $action = $in['action'] ?? '';
    if (!in_array($action, ['end', 'cancel'], true)) out(422, ['error' => 'Thao tác không hợp lệ']);
    $st = $pdo->prepare("SELECT r.status, r.house_id, r.tenant_id, h.owner_id, h.title
                         FROM rentals r JOIN houses h ON h.id = r.house_id WHERE r.id = ?");
    $st->execute([$id]);
    $r = $st->fetch();
    if (!$r) out(404, ['error' => 'Không tìm thấy hợp đồng']);
    if ($user['role'] !== 'admin' && (int)$r['owner_id'] !== (int)$user['id']) out(403, ['error' => 'Không phải trọ của bạn']);
    if ($r['status'] !== 'active') out(409, ['error' => 'Hợp đồng này không còn hiệu lực']);

    $pdo->beginTransaction();
    $pdo->prepare("UPDATE rentals SET status = ?, ended_at = NOW() WHERE id = ?")->execute([$action === 'end' ? 'ended' : 'cancelled', $id]);
    $pdo->prepare("UPDATE houses SET status = 'available' WHERE id = ?")->execute([$r['house_id']]);
    $pdo->commit();
    Notifier::send($pdo, (int)$r['tenant_id'], "Hợp đồng thuê trọ \"{$r['title']}\" " . ($action === 'end' ? 'đã kết thúc' : 'đã bị hủy'), 'profile.html');
    out(200, ['ok' => true]);
}

out(405, ['error' => 'Method not allowed']);
