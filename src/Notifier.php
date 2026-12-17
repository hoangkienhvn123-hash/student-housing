<?php
/** Gửi thông báo trong ứng dụng. Lỗi khi gửi không được làm hỏng nghiệp vụ chính nên bỏ qua. */
class Notifier {
    public static function send(PDO $pdo, int $userId, string $message, ?string $link = null): void {
        try {
            $pdo->prepare("INSERT INTO notifications (user_id, message, link) VALUES (?,?,?)")
                ->execute([$userId, mb_substr($message, 0, 255), $link]);
        } catch (Throwable $e) { /* bỏ qua */ }
    }
}
