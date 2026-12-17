<?php
require_once __DIR__ . '/Database.php';
require_once __DIR__ . '/AIService.php';
require_once __DIR__ . '/ImageStore.php';
require_once __DIR__ . '/Settings.php';
require_once __DIR__ . '/Notifier.php';

/**
 * Hàng đợi công việc đơn giản bằng MySQL.
 *  - push(): thêm job (status=pending)
 *  - run():  lấy job tới hạn, "nhận" job bằng UPDATE có điều kiện (an toàn khi nhiều worker chạy cùng lúc),
 *            thất bại thì retry với backoff, quá số lần thì đánh dấu failed.
 */
class Queue {
    public static function push(PDO $pdo, string $type, int $refId): void {
        $pdo->prepare("INSERT INTO ai_jobs (job_type, ref_id) VALUES (?, ?)")->execute([$type, $refId]);
    }

    public static function run(PDO $pdo, int $limit = 2): array {
        $res = ['processed' => 0, 'ok' => 0, 'retry' => 0, 'failed' => 0];

        // Job kẹt ở 'processing' quá 5 phút (worker chết giữa chừng) thì trả về hàng đợi
        $pdo->exec("UPDATE ai_jobs SET status='pending' WHERE status='processing' AND started_at < (NOW() - INTERVAL 5 MINUTE)");

        $jobs = $pdo->query("SELECT id, job_type, ref_id, attempts FROM ai_jobs
                             WHERE status='pending' AND available_at <= NOW()
                             ORDER BY id LIMIT " . max(1, (int)$limit))->fetchAll();

        foreach ($jobs as $job) {
            $claim = $pdo->prepare("UPDATE ai_jobs SET status='processing', attempts=attempts+1, started_at=NOW()
                                    WHERE id=? AND status='pending'");
            $claim->execute([$job['id']]);
            if ($claim->rowCount() !== 1) continue;           // worker khác đã nhận job này
            $attempt = (int)$job['attempts'] + 1;
            $res['processed']++;

            try {
                self::handle($pdo, $job);
                $pdo->prepare("UPDATE ai_jobs SET status='done', finished_at=NOW(), last_error=NULL WHERE id=?")
                    ->execute([$job['id']]);
                $res['ok']++;
            } catch (Throwable $e) {
                $msg = mb_substr($e->getMessage(), 0, 250);
                if ($attempt >= Settings::get('ai_max_attempts')) {
                    $pdo->prepare("UPDATE ai_jobs SET status='failed', finished_at=NOW(), last_error=? WHERE id=?")
                        ->execute([$msg, $job['id']]);
                    if ($job['job_type'] === 'image_ai') {
                        $pdo->prepare("UPDATE house_images SET ai_status='failed' WHERE id=?")->execute([$job['ref_id']]);
                        self::notifyFailed($pdo, (int)$job['ref_id']);
                    }
                    $res['failed']++;
                } else {
                    $delay = Settings::get('ai_retry_delay_sec') * $attempt;   // backoff tăng dần theo số lần thử
                    $pdo->prepare("UPDATE ai_jobs SET status='pending', last_error=?, available_at=DATE_ADD(NOW(), INTERVAL ? SECOND) WHERE id=?")
                        ->execute([$msg, $delay, $job['id']]);
                    $res['retry']++;
                }
            }
        }
        return $res;
    }

    private static function handle(PDO $pdo, array $job): void {
        if ($job['job_type'] !== 'image_ai') throw new RuntimeException('Loại job không hỗ trợ');

        $st = $pdo->prepare("SELECT i.id, i.house_id, i.filename, i.uploader_id, h.title FROM house_images i
                             JOIN houses h ON h.id = i.house_id WHERE i.id = ?");
        $st->execute([$job['ref_id']]);
        $img = $st->fetch();
        if (!$img) return;                                    // ảnh đã bị xóa: coi như xong

        $pdo->prepare("UPDATE house_images SET ai_status='processing' WHERE id=?")->execute([$img['id']]);
        $path = ImageStore::path($img['filename']);
        $ai = new AIService();
        try {
            if (!is_file($path)) throw new RuntimeException('Thiếu file ảnh');
            $r = $ai->describeImage((string)file_get_contents($path), 'image/jpeg');
        } catch (Throwable $e) {
            self::log($pdo, (int)$img['house_id'], $ai->getModel(), 0, 0, 'error', $e->getMessage());
            $pdo->prepare("UPDATE house_images SET ai_status='pending' WHERE id=?")->execute([$img['id']]);
            throw $e;
        }
        $pdo->prepare("UPDATE house_images SET ai_alt=?, ai_description=?, ai_tags=?, ai_room_type=?, ai_status='done' WHERE id=?")
            ->execute([$r['alt'], $r['description'], json_encode($r['tags'], JSON_UNESCAPED_UNICODE), $r['room_type'], $img['id']]);
        self::log($pdo, (int)$img['house_id'], $ai->getModel(), $r['tokens_in'], $r['tokens_out'], 'ok');
        // Ảnh cuối cùng của trọ được xử lý xong thì báo cho người tải lên
        $left = $pdo->prepare("SELECT COUNT(*) FROM house_images WHERE house_id = ? AND ai_status IN ('pending','processing')");
        $left->execute([$img['house_id']]);
        if ((int)$left->fetchColumn() === 0) {
            Notifier::send($pdo, (int)$img['uploader_id'], "AI đã mô tả xong ảnh của trọ \"{$img['title']}\"", 'index.html');
        }
    }

    private static function notifyFailed(PDO $pdo, int $imageId): void {
        $st = $pdo->prepare("SELECT i.uploader_id, h.title FROM house_images i JOIN houses h ON h.id = i.house_id WHERE i.id = ?");
        $st->execute([$imageId]);
        if ($r = $st->fetch()) {
            Notifier::send($pdo, (int)$r['uploader_id'], "AI không mô tả được 1 ảnh của trọ \"{$r['title']}\" sau nhiều lần thử. Admin có thể chạy lại ở trang quản trị.", 'index.html');
        }
    }

    private static function log(PDO $pdo, int $houseId, string $model, int $in, int $out, string $status, ?string $err = null): void {
        $pdo->prepare("INSERT INTO ai_usage_logs (house_id, task, model, prompt_tokens, completion_tokens, status, error_message)
                       VALUES (?,?,?,?,?,?,?)")
            ->execute([$houseId, 'image_describe', $model, $in, $out, $status, $err ? mb_substr($err, 0, 250) : null]);
    }
}
