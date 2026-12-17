<?php
require_once __DIR__ . '/Database.php';

/**
 * Cài đặt hệ thống lưu trong bảng `settings`, admin chỉnh ở trang quản trị và có hiệu lực ngay.
 * Chưa có trong DB thì dùng giá trị mặc định bên dưới.
 */
class Settings {
    // key => [mặc định, min, max, nhãn hiển thị]
    const DEFS = [
        'ai_enabled'           => [1, 0, 1,   'Bật AI (1 = bật, 0 = tắt để thử chế độ fallback)'],
        'max_upload_mb'        => [5, 1, 20,  'Dung lượng tối đa mỗi ảnh (MB)'],
        'max_files_per_batch'  => [10, 1, 20, 'Số ảnh tối đa mỗi lần tải lên'],
        'max_images_per_house' => [30, 1, 100, 'Số ảnh tối đa của mỗi nhà trọ'],
        'ai_max_attempts'      => [3, 1, 10,  'Số lần thử lại tối đa khi AI lỗi'],
        'ai_retry_delay_sec'   => [20, 5, 600, 'Thời gian chờ giữa các lần thử lại (giây, nhân theo số lần thử)'],
        'summary_every'        => [3, 1, 20,  'Cứ bao nhiêu review mới thì AI tổng hợp lại tóm tắt của trọ'],
        'review_min_chars'     => [10, 5, 200, 'Số ký tự tối thiểu của một review'],
        'session_timeout_min'  => [30, 1, 480, 'Phiên đăng nhập hết hạn sau bao nhiêu phút không hoạt động'],
    ];
    private static ?array $cache = null;

    public static function all(): array {
        if (self::$cache === null) {
            self::$cache = array_map(fn($d) => $d[0], self::DEFS);
            try {
                $rows = Database::get()->query("SELECT name, value FROM settings")->fetchAll(PDO::FETCH_KEY_PAIR);
                foreach ($rows as $k => $v) if (isset(self::DEFS[$k])) self::$cache[$k] = (int)$v;
            } catch (Throwable $e) { /* chưa tạo bảng settings: dùng mặc định */ }
        }
        return self::$cache;
    }

    public static function get(string $key): int {
        return self::all()[$key] ?? self::DEFS[$key][0];
    }

    /** Kiểm tra toàn bộ giá trị trước, hợp lệ hết mới lưu. Lỗi thì ném InvalidArgumentException */
    public static function save(PDO $pdo, array $input): void {
        $clean = [];
        foreach (self::DEFS as $k => [$def, $min, $max, $label]) {
            if (!array_key_exists($k, $input)) continue;
            $v = filter_var($input[$k], FILTER_VALIDATE_INT);
            if ($v === false || $v < $min || $v > $max) {
                throw new InvalidArgumentException("\"$label\" phải là số nguyên từ $min đến $max");
            }
            $clean[$k] = $v;
        }
        $st = $pdo->prepare("REPLACE INTO settings (name, value) VALUES (?, ?)");
        foreach ($clean as $k => $v) $st->execute([$k, (string)$v]);
        self::$cache = null;
    }
}
