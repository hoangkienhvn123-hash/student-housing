<?php
require __DIR__ . '/../src/helpers.php';
require __DIR__ . '/../src/ImageStore.php';
require __DIR__ . '/../src/Queue.php';

$pdo = Database::get();
$method = $_SERVER['REQUEST_METHOD'];
$maxBytes = Settings::get('max_upload_mb') * 1048576;
$maxFiles = Settings::get('max_files_per_batch');
$maxPerHouse = Settings::get('max_images_per_house');

/** Chủ trọ chỉ thao tác ảnh của trọ mình, admin được tất cả */
function imgAccess(PDO $pdo, int $houseId, array $user): void {
    $st = $pdo->prepare("SELECT owner_id FROM houses WHERE id = ?");
    $st->execute([$houseId]);
    $owner = $st->fetchColumn();
    if ($owner === false) out(404, ['error' => 'Không tìm thấy nhà trọ']);
    if ($user['role'] !== 'admin' && (int)$owner !== (int)$user['id']) out(403, ['error' => 'Không phải trọ của bạn']);
}

/** Chuẩn hóa $_FILES['images'] (nhiều file) thành danh sách từng file */
function normalizeFiles($f): array {
    if (!$f) return [];
    if (!is_array($f['name'])) return $f['name'] === '' ? [] : [$f];
    $list = [];
    foreach ($f['name'] as $i => $n) {
        if ($f['error'][$i] === UPLOAD_ERR_NO_FILE) continue;
        $list[] = ['name' => $n, 'type' => $f['type'][$i], 'tmp_name' => $f['tmp_name'][$i],
                   'error' => $f['error'][$i], 'size' => $f['size'][$i]];
    }
    return $list;
}

if ($method === 'GET') {
    if (isset($_GET['limits'])) out(200, ['max_mb' => Settings::get('max_upload_mb'), 'max_files' => $maxFiles]);
    $st = $pdo->prepare("SELECT id, house_id, ai_alt, ai_description, ai_tags, ai_room_type, ai_status, created_at
                         FROM house_images WHERE house_id = ? ORDER BY id");
    $st->execute([(int)($_GET['house_id'] ?? 0)]);
    $rows = $st->fetchAll();
    foreach ($rows as &$r) $r['ai_tags'] = $r['ai_tags'] ? json_decode($r['ai_tags'], true) : [];
    out(200, $rows);
}

$user = requireRole(['landlord', 'admin']);

if ($method === 'POST') {                                       // BATCH UPLOAD
    // Nếu tổng dung lượng vượt post_max_size, PHP bỏ trống $_FILES và $_POST
    if (empty($_FILES) && empty($_POST) && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
        out(413, ['error' => 'Tổng dung lượng vượt post_max_size của PHP (' . ini_get('post_max_size') . '). Hãy chọn ít ảnh hơn hoặc tăng giới hạn trong php.ini.']);
    }
    $houseId = (int)($_POST['house_id'] ?? 0);
    imgAccess($pdo, $houseId, $user);

    $files = normalizeFiles($_FILES['images'] ?? null);
    if (!$files) out(422, ['error' => 'Chưa chọn ảnh']);
    if (count($files) > $maxFiles) out(422, ['error' => "Tối đa $maxFiles ảnh mỗi lần tải"]);

    $st = $pdo->prepare("SELECT COUNT(*) FROM house_images WHERE house_id = ?");
    $st->execute([$houseId]);
    if ((int)$st->fetchColumn() + count($files) > $maxPerHouse) out(422, ['error' => "Mỗi nhà trọ tối đa $maxPerHouse ảnh"]);

    $results = [];
    foreach ($files as $f) {
        $name = mb_substr(basename((string)$f['name']), 0, 150);
        $saved = null;
        try {
            $saved = ImageStore::saveUploaded($f, $maxBytes);
            // Ảnh + job phải cùng lưu hoặc cùng hủy, để không có ảnh nào "mồ côi" khỏi hàng đợi
            $pdo->beginTransaction();
            $pdo->prepare("INSERT INTO house_images (house_id, uploader_id, filename, original_name, width, height, size_bytes)
                           VALUES (?,?,?,?,?,?,?)")
                ->execute([$houseId, $user['id'], $saved['filename'], $name, $saved['width'], $saved['height'], $saved['size']]);
            $imgId = (int)$pdo->lastInsertId();
            Queue::push($pdo, 'image_ai', $imgId);
            $pdo->commit();
            $results[] = ['name' => $name, 'ok' => true, 'id' => $imgId];
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            if ($saved) ImageStore::deleteFiles($saved['filename']);
            $msg = $e instanceof PDOException ? 'Lỗi cơ sở dữ liệu'
                 : ($e instanceof RuntimeException ? $e->getMessage() : 'Lỗi hệ thống');
            $results[] = ['name' => $name, 'ok' => false, 'error' => $msg];
        }
    }
    out(201, ['results' => $results]);
}

if ($method === 'DELETE') {
    $id = (int)($_GET['id'] ?? 0);
    $st = $pdo->prepare("SELECT house_id, filename FROM house_images WHERE id = ?");
    $st->execute([$id]);
    $img = $st->fetch();
    if (!$img) out(404, ['error' => 'Không tìm thấy ảnh']);
    imgAccess($pdo, (int)$img['house_id'], $user);
    ImageStore::deleteFiles($img['filename']);
    $pdo->prepare("DELETE FROM ai_jobs WHERE job_type='image_ai' AND ref_id=?")->execute([$id]);
    $pdo->prepare("DELETE FROM house_images WHERE id=?")->execute([$id]);
    out(200, ['ok' => true]);
}

out(405, ['error' => 'Method not allowed']);
