FROM php:8.3-apache

# Thư viện cho GD (xử lý ảnh), PDO MySQL, EXIF. cURL, mbstring, fileinfo đã có sẵn trong image.
RUN apt-get update && apt-get install -y --no-install-recommends \
        libpng-dev libjpeg-dev libwebp-dev libfreetype6-dev \
    && rm -rf /var/lib/apt/lists/* \
    && docker-php-ext-configure gd --with-jpeg --with-webp --with-freetype \
    && docker-php-ext-install -j"$(nproc)" gd pdo_mysql exif

# Bật .htaccess, header bảo mật; tắt liệt kê thư mục
RUN a2enmod rewrite headers \
    && sed -ri 's/AllowOverride None/AllowOverride All/g' /etc/apache2/apache2.conf \
    && printf '<Directory /var/www/html>\n    Options -Indexes\n</Directory>\n' > /etc/apache2/conf-available/noindex.conf \
    && printf 'ServerName localhost\n' > /etc/apache2/conf-available/servername.conf \
    && a2enconf noindex servername

COPY docker/php.ini /usr/local/etc/php/conf.d/app.ini
WORKDIR /var/www/html
COPY . /var/www/html

# Online dự án nằm ở thư mục gốc (không có /student-housing), sửa đường dẫn trang 404
RUN sed -i 's#/student-housing/public/#/public/#g' .htaccess public/404.html \
    && mkdir -p storage/images storage/sessions \
    && chown -R www-data:www-data storage

COPY docker/entrypoint.sh /usr/local/bin/entrypoint.sh
RUN chmod +x /usr/local/bin/entrypoint.sh
ENV PORT=8080
EXPOSE 8080
CMD ["entrypoint.sh"]
