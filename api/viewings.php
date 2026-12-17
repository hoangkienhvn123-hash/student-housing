<?php
// Lịch xem phòng: sinh viên đặt, chủ trọ xác nhận/từ chối, sinh viên hoặc chủ trọ có thể hủy
require __DIR__ . '/../src/helpers.php';
$user = requireRole(['student', 'landlord', 'admin']);
$pdo = Database::get();
$method = $_SERVER['REQUEST_METHOD'];
$in = $method === 'GET' ? [] : input();

if ($method === 'GET') {
    if (($_GET['scope'] ?? 'mine') === 'incoming') {           // yêu cầu gửi tới chủ trọ
        if ($user['role'] === 'student') out(403, ['error' => 'Không đủ quyền']);
        $sql = "SELECT v.id, v.visit_at, v.note, v.status, h.title,
                       u.full_name AS student_name, u.phone AS student_phone, u.school AS student_school
                FROM viewings v JOIN houses h ON h.id = v.house_id JOIN users u ON u.id = v.student_id"
             . ($user['role'] === 'admin' ? '' : ' WHERE h.owner_id = ?') . " ORDER BY v.visit_at DESC LIMIT 100";
        $st = $pdo->prepare($sql);
        $st->execute($user['role'] === 'admin' ? [] : [$user['id']]);
        out(200, $st->fetchAll());
    }
    $st = $pdo->prepare("SELECT v.id, v.house_id, v.visit_at, v.note, v.status, h.title, h.address,
                                o.full_name AS owner_name, o.phone AS owner_phone
                         FROM viewings v JOIN houses h ON h.id = v.house_id JOIN users o ON o.id = h.owner_id
                         WHERE v.student_id = ? ORDER BY v.visit_at DESC LIMIT 100");
    $st->execute([$user['id']]);
    out(200, $st->fetchAll());
}

if ($method === 'POST') {                                      // sinh viên đặt lịch
    if ($user['role'] !== 'student') out(403, ['error' => 'Chỉ sinh viên mới đặt lịch xem phòng']);
    $houseId = (int)($in['house_id'] ?? 0);
    $when = trim($in['visit_at'] ?? '');
    $note = mb_substr(trim($in['note'] ?? ''), 0, 255);
    $dt = DateTime::createFromFormat('Y-m-d\TH:i', $when);
    if (!$dt || $dt->format('Y-m-d\TH:i') !== $when) out(422, ['error' => 'Ngày giờ không hợp lệ']);
    $now = new DateTime();
    if ($dt <= $now || $dt > (clone $now)->modify('+60 days')) out(422, ['error' => 'Hãy chọn thời gian trong vòng 60 ngày tới']);

    $st = $pdo->prepare("SELECT owner_id, title, status FROM houses WHERE id = ?");
    $st->execute([$houseId]);
    $h = $st->fetch();
    if (!$h) out(404, ['error' => 'Không tìm thấy nhà trọ']);
    if ($h['status'] !== 'available') out(409, ['error' => 'Phòng này đã cho thuê, không thể đặt lịch xem']);
    $ts = $dt->format('Y-m-d H:i:00');
    // Một sinh viên không thể có 2 lịch xem phòng cách nhau dưới 60 phút
    $c = $pdo->prepare("SELECT 1 FROM viewings WHERE student_id = ? AND status IN ('pending','confirmed')
                        AND ABS(TIMESTAMPDIFF(MINUTE, visit_at, ?)) < 60 LIMIT 1");
    $c->execute([$user['id'], $ts]);
    if ($c->fetchColumn()) out(409, ['error' => 'Bạn đã có lịch xem phòng khác trong khoảng giờ này (cách nhau tối thiểu 60 phút)']);
    try {
        $pdo->prepare("INSERT INTO viewings (house_id, student_id, visit_at, note) VALUES (?,?,?,?)")
            ->execute([$houseId, $user['id'], $dt->format('Y-m-d H:i:00'), $note ?: null]);
    } catch (PDOException $e) { out(409, ['error' => 'Bạn đã đặt lịch này rồi']); }
    Notifier::send($pdo, (int)$h['owner_id'], "{$user['full_name']} đặt lịch xem trọ \"{$h['title']}\" lúc " . $dt->format('H:i d/m/Y'), 'profile.html');
    out(201, ['ok' => true]);
}

if ($method === 'PUT') {                                       // đổi trạng thái
    $id = (int)($in['id'] ?? 0);
    $status = $in['status'] ?? '';
    $st = $pdo->prepare("SELECT v.student_id, v.status, v.visit_at, h.owner_id, h.title
                         FROM viewings v JOIN houses h ON h.id = v.house_id WHERE v.id = ?");
    $st->execute([$id]);
    $v = $st->fetch();
    if (!$v) out(404, ['error' => 'Không tìm thấy lịch hẹn']);
    $when = (new DateTime($v['visit_at']))->format('H:i d/m/Y');

    if ($user['role'] === 'student') {                         // sinh viên chỉ hủy lịch của mình
        if ((int)$v['student_id'] !== (int)$user['id'] || $status !== 'cancelled' || !in_array($v['status'], ['pending', 'confirmed'], true)) {
            out(403, ['error' => 'Không thể thực hiện thao tác này']);
        }
        $pdo->prepare("UPDATE viewings SET status = 'cancelled' WHERE id = ?")->execute([$id]);
        Notifier::send($pdo, (int)$v['owner_id'], "{$user['full_name']} đã hủy lịch xem trọ \"{$v['title']}\" lúc $when", 'profile.html');
        out(200, ['ok' => true]);
    }
    // chủ trọ / admin: chỉ xử lý lịch của trọ mình, và chỉ khi đang chờ
    if ($user['role'] !== 'admin' && (int)$v['owner_id'] !== (int)$user['id']) out(403, ['error' => 'Không phải trọ của bạn']);
    if (!in_array($status, ['confirmed', 'declined'], true) || $v['status'] !== 'pending') out(422, ['error' => 'Không thể thực hiện thao tác này']);
    if ($status === 'confirmed') {                              // một nhà trọ không xác nhận 2 lịch cách nhau dưới 60 phút
        $c = $pdo->prepare("SELECT 1 FROM viewings v2 JOIN viewings v1 ON v1.id = ?
                            WHERE v2.house_id = v1.house_id AND v2.status = 'confirmed' AND v2.id <> v1.id
                              AND ABS(TIMESTAMPDIFF(MINUTE, v2.visit_at, v1.visit_at)) < 60 LIMIT 1");
        $c->execute([$id]);
        if ($c->fetchColumn()) out(409, ['error' => 'Đã có lịch hẹn khác được xác nhận trong khung giờ này. Hãy từ chối hoặc chọn giờ khác.']);
    }
    $pdo->prepare("UPDATE viewings SET status = ? WHERE id = ?")->execute([$status, $id]);
    $text = $status === 'confirmed' ? 'đã được xác nhận' : 'bị từ chối';
    Notifier::send($pdo, (int)$v['student_id'], "Lịch xem trọ \"{$v['title']}\" lúc $when $text", 'profile.html');
    out(200, ['ok' => true]);
}

out(405, ['error' => 'Method not allowed']);
