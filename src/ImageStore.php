<?php
/**
 * Lưu ảnh an toàn: kiểm tra MIME thật, giới hạn kích thước, mã hóa lại bằng GD
 * (xóa metadata/mã độc nhúng trong ảnh), đặt tên ngẫu nhiên, tạo thumbnail.
 */
class ImageStore {
    const MAX_SIDE  = 1600;
    const THUMB     = 400;
    const MAX_PIXELS = 16000000;   // chặn ảnh "bom" độ phân giải làm tràn RAM

    public static function dir(): string {
        $d = __DIR__ . '/../storage/images';
        if (!is_dir($d)) mkdir($d, 0775, true);
        return $d;
    }

    public static function path(string $base, bool $thumb = false): string {
        $base = preg_replace('/[^a-f0-9]/', '', $base);
        return self::dir() . '/' . $base . ($thumb ? '_t' : '') . '.jpg';
    }

    public static function deleteFiles(string $base): void {
        foreach ([false, true] as $t) {
            $p = self::path($base, $t);
            if (is_file($p)) @unlink($p);
        }
    }

    /** Xóa toàn bộ ảnh + job của 1 nhà trọ (gọi trước khi xóa nhà trọ) */
    public static function deleteForHouse(PDO $pdo, int $houseId): void {
        $st = $pdo->prepare("SELECT id, filename FROM house_images WHERE house_id = ?");
        $st->execute([$houseId]);
        foreach ($st->fetchAll() as $r) {
            self::deleteFiles($r['filename']);
            $pdo->prepare("DELETE FROM ai_jobs WHERE job_type = 'image_ai' AND ref_id = ?")->execute([$r['id']]);
        }
    }

    private static function uploadError(int $code): string {
        return match ($code) {
            UPLOAD_ERR_INI_SIZE   => 'Ảnh vượt giới hạn upload_max_filesize của PHP (' . ini_get('upload_max_filesize') . ')',
            UPLOAD_ERR_FORM_SIZE  => 'Ảnh quá lớn',
            UPLOAD_ERR_PARTIAL    => 'Ảnh tải lên không đầy đủ',
            UPLOAD_ERR_NO_TMP_DIR, UPLOAD_ERR_CANT_WRITE => 'Server không ghi được file tạm',
            default               => 'Lỗi tải ảnh (mã ' . $code . ')',
        };
    }

    /** Kiểm tra + xử lý 1 file trong $_FILES. Trả về [filename, width, height, size]; lỗi thì ném RuntimeException */
    public static function saveUploaded(array $f, int $maxBytes): array {
        if (($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) throw new RuntimeException(self::uploadError((int)$f['error']));
        if ($f['size'] > $maxBytes) throw new RuntimeException('Ảnh vượt quá ' . round($maxBytes / 1048576) . ' MB');
        if (!is_uploaded_file($f['tmp_name'])) throw new RuntimeException('File không hợp lệ');

        // Kiểm tra MIME bằng nội dung thật, không tin $f['type'] hay đuôi file do client gửi
        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);
        if (!in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
            throw new RuntimeException('Chỉ nhận ảnh JPG, PNG, WEBP');
        }
        $info = @getimagesize($f['tmp_name']);
        if (!$info) throw new RuntimeException('Không phải ảnh hợp lệ');
        if ($info[0] * $info[1] > self::MAX_PIXELS) throw new RuntimeException('Độ phân giải ảnh quá lớn');

        $src = @imagecreatefromstring((string)file_get_contents($f['tmp_name']));
        if (!$src) throw new RuntimeException('Không đọc được ảnh');

        // Sửa hướng xoay của ảnh chụp từ điện thoại (GD sẽ bỏ EXIF nên phải xoay trước)
        if ($mime === 'image/jpeg' && function_exists('exif_read_data')) {
            $ex = @exif_read_data($f['tmp_name']);
            $angle = [3 => 180, 6 => -90, 8 => 90][$ex['Orientation'] ?? 1] ?? 0;
            if ($angle) {
                $rot = imagerotate($src, $angle, 0);
                if ($rot) $src = $rot;
            }
        }

        $base = bin2hex(random_bytes(16));
        $main = self::fit($src, self::MAX_SIDE);
        $thumb = self::fit($src, self::THUMB);
        $ok = imagejpeg($main, self::path($base), 82) && imagejpeg($thumb, self::path($base, true), 80);
        $w = imagesx($main); $h = imagesy($main);
        if (!$ok) { self::deleteFiles($base); throw new RuntimeException('Không lưu được ảnh'); }
        return ['filename' => $base, 'width' => $w, 'height' => $h, 'size' => (int)filesize(self::path($base))];
    }

    /** Thu nhỏ (không phóng to), nền trắng cho ảnh PNG/WEBP trong suốt */
    private static function fit($src, int $max) {
        $w = imagesx($src); $h = imagesy($src);
        $scale = min(1, $max / max($w, $h));
        $nw = max(1, (int)round($w * $scale)); $nh = max(1, (int)round($h * $scale));
        $dst = imagecreatetruecolor($nw, $nh);
        imagefill($dst, 0, 0, imagecolorallocate($dst, 255, 255, 255));
        imagecopyresampled($dst, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);
        return $dst;
    }
}
