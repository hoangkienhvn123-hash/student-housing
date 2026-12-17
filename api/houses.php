<?php
require __DIR__ . '/../src/helpers.php';
$pdo = Database::get();
$method = $_SERVER['REQUEST_METHOD'];

function validHouse(array $in): array {
    $title = trim($in['title'] ?? '');
    $addr  = trim($in['address'] ?? '');
    $price = (int)($in['price'] ?? 0);
    if ($title === '' || $addr === '' || $price <= 0) out(422, ['error' => 'Cần tiêu đề, địa chỉ và giá hợp lệ']);
    return [
        mb_substr($title, 0, 150), trim($in['description'] ?? ''), mb_substr($addr, 0, 255),
        mb_substr(trim($in['district'] ?? ''), 0, 80), $price,
        ($in['area_m2'] ?? '') === '' ? null : (float)$in['area_m2'],
    ];
}

/** Kiểm tra quyền sở hữu: chủ trọ chỉ sửa/xóa trọ của mình, admin được tất cả */
function ownedHouse(PDO $pdo, int $id, array $user): void {
    $st = $pdo->prepare("SELECT owner_id FROM houses WHERE id = ?");
    $st->execute([$id]);
    $owner = $st->fetchColumn();
    if ($owner === false) out(404, ['error' => 'Không tìm thấy nhà trọ']);
    if ($user['role'] !== 'admin' && (int)$owner !== (int)$user['id']) out(403, ['error' => 'Không phải trọ của bạn']);
}

if ($method === 'GET') {
    require_once __DIR__ . '/../src/Rentals.php';
    Rentals::expire($pdo);
    if (isset($_GET['id'])) {                                   // chi tiết 1 trọ
        $st = $pdo->prepare("SELECT h.*, u.full_name AS owner_name FROM houses h
                             JOIN users u ON u.id = h.owner_id WHERE h.id = ?");
        $st->execute([(int)$_GET['id']]);
        $h = $st->fetch();
        if (!$h) out(404, ['error' => 'Không tìm thấy nhà trọ']);
        $h['ai_summary'] = $h['ai_summary'] ? json_decode($h['ai_summary'], true) : null;
        out(200, $h);
    }

    // Danh sách: lọc + keyset pagination (cursor = id cuối cùng của trang trước)
    $where = []; $p = [];
    if (($_GET['district'] ?? '') !== '') { $where[] = 'district = ?'; $p[] = $_GET['district']; }
    if (($_GET['min'] ?? '') !== '')      { $where[] = 'price >= ?';   $p[] = (int)$_GET['min']; }
    if (($_GET['max'] ?? '') !== '')      { $where[] = 'price <= ?';   $p[] = (int)$_GET['max']; }
    if (trim($_GET['q'] ?? '') !== '') {
        $like = '%' . str_replace(['%', '_'], ['\\%', '\\_'], trim($_GET['q'])) . '%';
        $where[] = '(title LIKE ? OR address LIKE ? OR description LIKE ?)';
        array_push($p, $like, $like, $like);
    }
    if (($_GET['min_rating'] ?? '') !== '') { $where[] = 'avg_rating >= ?'; $p[] = (float)$_GET['min_rating']; }
    if (($_GET['available_only'] ?? '') === '1') { $where[] = "status = 'available'"; }
    if (($_GET['has_images'] ?? '') === '1') { $where[] = 'EXISTS (SELECT 1 FROM house_images i WHERE i.house_id = houses.id)'; }

    // Tổng số kết quả (chỉ tính ở trang đầu, khi chưa có cursor)
    $total = null;
    if (($_GET['cursor'] ?? '') === '') {
        $cs = $pdo->prepare("SELECT COUNT(*) FROM houses" . ($where ? ' WHERE ' . implode(' AND ', $where) : ''));
        $cs->execute($p);
        $total = (int)$cs->fetchColumn();
    }
    if (($_GET['cursor'] ?? '') !== '') { $where[] = 'id < ?'; $p[] = (int)$_GET['cursor']; }

    $limit = 9;
    $sql = "SELECT id, title, address, district, price, area_m2, avg_rating, review_count, owner_id, status,
                (SELECT i.id FROM house_images i WHERE i.house_id = houses.id ORDER BY i.id LIMIT 1) AS cover_id,
                (SELECT i.ai_alt FROM house_images i WHERE i.house_id = houses.id ORDER BY i.id LIMIT 1) AS cover_alt
           FROM houses"
         . ($where ? ' WHERE ' . implode(' AND ', $where) : '')
         . " ORDER BY id DESC LIMIT " . ($limit + 1);              // lấy dư 1 dòng để biết còn trang sau
    $st = $pdo->prepare($sql);
    $st->execute($p);
    $rows = $st->fetchAll();
    $hasMore = count($rows) > $limit;
    if ($hasMore) array_pop($rows);
    out(200, ['items' => $rows, 'next_cursor' => $hasMore ? end($rows)['id'] : null, 'total' => $total]);
}

$user = requireRole(['landlord', 'admin']);
$in = input();

if ($method === 'POST') {
    [$t, $d, $a, $dist, $price, $area] = validHouse($in);
    $dup = $pdo->prepare("SELECT 1 FROM houses WHERE owner_id = ? AND title = ? AND address = ?");
    $dup->execute([$user['id'], $t, $a]);
    if ($dup->fetchColumn()) out(409, ['error' => 'Nhà trọ này (cùng tiêu đề và địa chỉ) đã tồn tại']);
    $pdo->prepare("INSERT INTO houses (owner_id,title,description,address,district,price,area_m2) VALUES (?,?,?,?,?,?,?)")
        ->execute([$user['id'], $t, $d, $a, $dist, $price, $area]);
    out(201, ['id' => (int)$pdo->lastInsertId()]);
}

if ($method === 'PUT') {
    $id = (int)($in['id'] ?? 0);
    ownedHouse($pdo, $id, $user);
    [$t, $d, $a, $dist, $price, $area] = validHouse($in);
    $pdo->prepare("UPDATE houses SET title=?,description=?,address=?,district=?,price=?,area_m2=? WHERE id=?")
        ->execute([$t, $d, $a, $dist, $price, $area, $id]);
    out(200, ['ok' => true]);
}

if ($method === 'DELETE') {
    $id = (int)($_GET['id'] ?? 0);
    ownedHouse($pdo, $id, $user);
    $st = $pdo->prepare("SELECT status FROM houses WHERE id = ?");
    $st->execute([$id]);
    if ($st->fetchColumn() === 'rented') out(409, ['error' => 'Nhà trọ đang cho thuê. Hãy kết thúc hợp đồng trước khi xóa']);
    require_once __DIR__ . '/../src/ImageStore.php';
    ImageStore::deleteForHouse($pdo, $id);          // xóa file ảnh + job trước khi xóa trọ
    $pdo->prepare("DELETE FROM houses WHERE id = ?")->execute([$id]);
    out(200, ['ok' => true]);
}

out(405, ['error' => 'Method not allowed']);
