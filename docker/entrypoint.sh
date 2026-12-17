#!/bin/sh
set -e
PORT="${PORT:-8080}"

# Railway cấp cổng qua biến PORT: cho Apache nghe đúng cổng đó
sed -ri "s/Listen [0-9]+/Listen ${PORT}/" /etc/apache2/ports.conf
sed -ri "s/<VirtualHost \*:[0-9]+>/<VirtualHost *:${PORT}>/" /etc/apache2/sites-available/000-default.conf

# Khi gắn Volume vào storage/, thư mục bị làm trống: tạo lại thư mục con và file chặn truy cập trực tiếp
mkdir -p /var/www/html/storage/images /var/www/html/storage/sessions
[ -f /var/www/html/storage/.htaccess ] || printf 'Require all denied\n' > /var/www/html/storage/.htaccess
chown -R www-data:www-data /var/www/html/storage

exec apache2-foreground
