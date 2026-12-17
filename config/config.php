<?php
// Cấu hình đọc từ biến môi trường khi chạy online (Railway...). Trên máy cá nhân dùng giá trị mặc định bên dưới.
// KHÓA API KHÔNG ghi ở file này (file này được phép đưa lên Git).
//  - Máy cá nhân: tạo config/config.local.php (xem config.local.example.php), file đó không bị đưa lên Git.
//  - Chạy online: đặt biến môi trường GEMINI_API_KEY.
$env = function (string $k, string $default = '') {
    $v = getenv($k);
    return ($v === false || $v === '') ? $default : $v;
};

$cfg = [
    'db_host' => $env('MYSQLHOST', '127.0.0.1'),
    'db_port' => (int)$env('MYSQLPORT', '3306'),
    'db_name' => $env('MYSQLDATABASE', 'student_housing'),
    'db_user' => $env('MYSQLUSER', 'root'),
    'db_pass' => $env('MYSQLPASSWORD', ''),          // Wamp mặc định để trống

    'gemini_key'   => $env('GEMINI_API_KEY', 'DAN_API_KEY_GEMINI_VAO_DAY'),
    'gemini_model' => $env('GEMINI_MODEL', 'gemini-2.5-flash'),   // lỗi model: xem tên mới nhất trong tài liệu Gemini

    'cacert_path'  => '',   // lỗi SSL trên máy khác: điền __DIR__ . '/cacert.pem'
];

if (is_file(__DIR__ . '/config.local.php')) {
    $cfg = array_merge($cfg, require __DIR__ . '/config.local.php');
}
return $cfg;
