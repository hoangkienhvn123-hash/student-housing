<?php
require_once __DIR__ . '/Database.php';
require_once __DIR__ . '/AIService.php';
require_once __DIR__ . '/Settings.php';
require_once __DIR__ . '/Notifier.php';
date_default_timezone_set('Asia/Ho_Chi_Minh');

if (session_status() === PHP_SESSION_NONE) {
    // Lưu session trong thư mục riêng của dự án để không bị tiến trình PHP khác dọn mất sớm
    $sessDir = __DIR__ . '/../storage/sessions';
    if (!is_dir($sessDir)) @mkdir($sessDir, 0775, true);
    if (is_dir($sessDir) && is_writable($sessDir)) session_save_path($sessDir);
    ini_set('session.gc_maxlifetime', '28800');
    $https = !empty($_SERVER['HTTPS']) || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');   // sau proxy của Railway
    session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax', 'secure' => $https]);
    session_start();
}
// Hết hạn phiên nếu không hoạt động quá N phút (chỉnh ở trang quản trị > Cài đặt)
if (!empty($_SESSION['user'])) {
    $idle = time() - (int)($_SESSION['last_active'] ?? time());
    if ($idle > Settings::get('session_timeout_min') * 60) $_SESSION = [];
    else $_SESSION['last_active'] = time();
}
header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');

function out(int $code, $data): void {
    http_response_code($code);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

function input(): array {
    return json_decode(file_get_contents('php://input'), true) ?? [];
}

/** Bắt buộc đăng nhập và đúng vai trò, trả về user hiện tại */
function requireRole(array $roles): array {
    if (empty($_SESSION['user'])) out(401, ['error' => 'Phiên đăng nhập đã hết hạn hoặc bạn chưa đăng nhập. Vui lòng đăng nhập lại.', 'code' => 'session_expired']);
    // Tài khoản bị admin khóa giữa chừng thì đăng xuất ngay
    $st = Database::get()->prepare("SELECT status FROM users WHERE id = ?");
    $st->execute([$_SESSION['user']['id']]);
    if ($st->fetchColumn() !== 'active') { $_SESSION = []; session_destroy(); out(403, ['error' => 'Tài khoản đã bị khóa hoặc không tồn tại']); }
    if (!in_array($_SESSION['user']['role'], $roles, true)) out(403, ['error' => 'Không đủ quyền']);
    return $_SESSION['user'];
}

function refreshHouseStats(PDO $pdo, int $houseId): void {
    $pdo->prepare("UPDATE houses SET
            review_count = (SELECT COUNT(*) FROM reviews WHERE house_id = ?),
            avg_rating = COALESCE((SELECT ROUND(AVG(rating),1) FROM reviews WHERE house_id = ?), 0)
        WHERE id = ?")->execute([$houseId, $houseId, $houseId]);
}

function logAI(PDO $pdo, ?int $reviewId, ?int $houseId, string $task, string $model,
               int $in, int $out, string $status, ?string $err = null): void {
    $pdo->prepare("INSERT INTO ai_usage_logs
        (review_id, house_id, task, model, prompt_tokens, completion_tokens, status, error_message)
        VALUES (?,?,?,?,?,?,?,?)")
        ->execute([$reviewId, $houseId, $task, $model, $in, $out, $status, $err ? mb_substr($err, 0, 250) : null]);
}

/** Gọi AI cho 1 review. Lỗi AI không làm mất review: giữ 'pending' để retry sau. */
function processReviewAI(PDO $pdo, int $reviewId, int $houseId, string $content): ?array {
    $ai = new AIService();
    try {
        $r = $ai->analyzeReview($content);
        $pdo->prepare("UPDATE reviews SET ai_summary=?, sentiment=?, ai_tags=?, ai_status='done' WHERE id=?")
            ->execute([$r['summary'], $r['sentiment'], json_encode($r['tags'], JSON_UNESCAPED_UNICODE), $reviewId]);
        logAI($pdo, $reviewId, $houseId, 'review_summary', $ai->getModel(), $r['tokens_in'], $r['tokens_out'], 'ok');
        return $r;
    } catch (Throwable $e) {
        logAI($pdo, $reviewId, $houseId, 'review_summary', $ai->getModel(), 0, 0, 'error', $e->getMessage());
        return null;
    }
}

/** Đủ N review mới thì tạo lại bản tóm tắt tổng hợp của trọ */
function maybeSummarizeHouse(PDO $pdo, int $houseId): void {
    $n = Settings::get('summary_every');
    $st = $pdo->prepare("SELECT review_count FROM houses WHERE id = ?");
    $st->execute([$houseId]);
    $count = (int)$st->fetchColumn();
    if ($count < $n || $count % $n !== 0) return;

    $st = $pdo->prepare("SELECT rating, content FROM reviews WHERE house_id = ? ORDER BY created_at DESC LIMIT 20");
    $st->execute([$houseId]);
    $ai = new AIService();
    try {
        $r = $ai->summarizeHouse($st->fetchAll());
        $pdo->prepare("UPDATE houses SET ai_summary=?, ai_summary_at=NOW() WHERE id=?")
            ->execute([json_encode(['overview' => $r['overview'], 'pros' => $r['pros'], 'cons' => $r['cons']],
                JSON_UNESCAPED_UNICODE), $houseId]);
        logAI($pdo, null, $houseId, 'house_summary', $ai->getModel(), $r['tokens_in'], $r['tokens_out'], 'ok');
    } catch (Throwable $e) {
        logAI($pdo, null, $houseId, 'house_summary', $ai->getModel(), 0, 0, 'error', $e->getMessage());
    }
}
