<?php
class Rentals {
    /** Hợp đồng quá ngày kết thúc thì tự chuyển "đã kết thúc" và trả nhà trọ về "còn trống" */
    public static function expire(PDO $pdo): void {
        try {
            $pdo->exec("UPDATE houses h JOIN rentals r ON r.house_id = h.id AND r.status = 'active' AND r.end_date < CURDATE()
                        SET h.status = 'available'");
            $pdo->exec("UPDATE rentals SET status = 'ended', ended_at = NOW() WHERE status = 'active' AND end_date < CURDATE()");
        } catch (Throwable $e) { /* chưa tạo bảng rentals: bỏ qua */ }
    }
}
