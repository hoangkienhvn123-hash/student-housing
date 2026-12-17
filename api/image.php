<?php
// Phục vụ file ảnh qua PHP (thư mục storage/ bị chặn truy cập trực tiếp)
require __DIR__ . '/../src/Database.php';
require __DIR__ . '/../src/ImageStore.php';

$st = Database::get()->prepare("SELECT filename FROM house_images WHERE id = ?");
$st->execute([(int)($_GET['id'] ?? 0)]);
$name = $st->fetchColumn();
$path = $name ? ImageStore::path($name, isset($_GET['thumb'])) : '';
if (!$path || !is_file($path)) { http_response_code(404); exit; }

header('Content-Type: image/jpeg');
header('Content-Length: ' . filesize($path));
header('Cache-Control: public, max-age=86400');
header('X-Content-Type-Options: nosniff');
readfile($path);
