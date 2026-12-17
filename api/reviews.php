<?php
require __DIR__ . '/../src/helpers.php';
$pdo = Database::get();
$method = $_SERVER['REQUEST_METHOD'];

function validReview(array $in): array {
    $rating  = (int)($in['rating'] ?? 0);
    $content = trim($in['content'] ?? '');
    $min = Settings::get('review_min_chars');
    if ($rating < 1 || $rating > 5 || mb_strlen($content) < $min || mb_strlen($content) > 3000) {
        out(422, ['error' => "Rating 1-5 và nội dung $min-3000 ký tự"]);
    }
    return [$rating, $content];
}

if ($method === 'GET') {                                       // READ
    if (isset($_GET['mine'])) {                                // lịch sử đánh giá của chính mình
        $u = requireRole(['student']);
        $st = $pdo->prepare("SELECT r.id, r.house_id, h.title, r.rating, r.content, r.ai_summary, r.sentiment, r.ai_status, r.created_at
                             FROM reviews r JOIN houses h ON h.id = r.house_id
                             WHERE r.user_id = ? ORDER BY r.created_at DESC LIMIT 50");
        $st->execute([$u['id']]);
        out(200, $st->fetchAll());
    }
    $st = $pdo->prepare("SELECT r.id, r.user_id, r.rating, r.content, r.ai_summary, r.sentiment,
                                r.ai_tags, r.ai_status, r.created_at, u.full_name
                         FROM reviews r JOIN users u ON u.id = r.user_id
                         WHERE r.house_id = ? ORDER BY r.created_at DESC LIMIT 30");
    $st->execute([(int)($_GET['house_id'] ?? 0)]);
    $rows = $st->fetchAll();
    foreach ($rows as &$r) $r['ai_tags'] = $r['ai_tags'] ? json_decode($r['ai_tags'], true) : [];
    out(200, $rows);
}

$in = input();

if ($method === 'POST') {                                      // CREATE
    $user = requireRole(['student']);
    $houseId = (int)($in['house_id'] ?? 0);
    [$rating, $content] = validReview($in);

    $st = $pdo->prepare("SELECT owner_id, title FROM houses WHERE id = ?");
    $st->execute([$houseId]);
    $house = $st->fetch();
    if (!$house) out(404, ['error' => 'Không tìm thấy nhà trọ']);

    try {
        $pdo->beginTransaction();
        $pdo->prepare("INSERT INTO reviews (house_id,user_id,rating,content) VALUES (?,?,?,?)")
            ->execute([$houseId, $user['id'], $rating, $content]);
        $reviewId = (int)$pdo->lastInsertId();
        refreshHouseStats($pdo, $houseId);
        $pdo->commit();                                        // review đã an toàn trong DB
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        out(409, ['error' => 'Bạn đã đánh giá trọ này rồi (hãy sửa review cũ)']);
    }

    Notifier::send($pdo, (int)$house['owner_id'], "Trọ \"{$house['title']}\" có đánh giá {$rating} sao mới từ {$user['full_name']}", 'index.html');

    // AI chạy NGOÀI transaction để không giữ khóa DB khi chờ API
    $ai = processReviewAI($pdo, $reviewId, $houseId, $content);
    if ($ai) maybeSummarizeHouse($pdo, $houseId);
    out(201, ['id' => $reviewId, 'ai' => $ai,
              'note' => $ai ? null : 'Đã lưu. Phần tóm tắt AI sẽ được cập nhật sau.']);
}

if ($method === 'PUT') {                                       // UPDATE (chỉ review của mình)
    $user = requireRole(['student']);
    $id = (int)($in['id'] ?? 0);
    [$rating, $content] = validReview($in);
    $st = $pdo->prepare("SELECT house_id FROM reviews WHERE id = ? AND user_id = ?");
    $st->execute([$id, $user['id']]);
    $houseId = $st->fetchColumn();
    if ($houseId === false) out(404, ['error' => 'Không tìm thấy review của bạn']);

    $pdo->prepare("UPDATE reviews SET rating=?, content=?, ai_status='pending',
                   ai_summary=NULL, sentiment=NULL, ai_tags=NULL WHERE id=?")
        ->execute([$rating, $content, $id]);
    refreshHouseStats($pdo, (int)$houseId);
    $ai = processReviewAI($pdo, $id, (int)$houseId, $content);
    out(200, ['ok' => true, 'ai' => $ai]);
}

if ($method === 'DELETE') {                                    // DELETE (chủ review hoặc admin)
    $user = requireRole(['student', 'admin']);
    $id = (int)($_GET['id'] ?? 0);
    $st = $pdo->prepare("SELECT house_id, user_id FROM reviews WHERE id = ?");
    $st->execute([$id]);
    $r = $st->fetch();
    if (!$r) out(404, ['error' => 'Không tìm thấy review']);
    if ($user['role'] !== 'admin' && (int)$r['user_id'] !== (int)$user['id']) out(403, ['error' => 'Không đủ quyền']);
    $pdo->prepare("DELETE FROM reviews WHERE id = ?")->execute([$id]);
    refreshHouseStats($pdo, (int)$r['house_id']);
    out(200, ['ok' => true]);
}

out(405, ['error' => 'Method not allowed']);
