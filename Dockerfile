FROM php:8.3-apache

RUN apt-get update && apt-get install -y --no-install-recommends \
        libpng-dev \
        libjpeg62-turbo-dev \
        libwebp-dev \
    && docker-php-ext-configure gd --with-jpeg --with-webp \
    && docker-php-ext-install -j"$(nproc)" pdo_mysql gd \
    && a2enmod rewrite headers \
    && rm -rf /var/lib/apt/lists/*

RUN printf '%s\n' \
    '<Directory /var/www/html>' \
    '    Options -Indexes +FollowSymLinks' \
    '    AllowOverride All' \
    '    Require all granted' \
    '</Directory>' \
    'ServerTokens Prod' \
    'ServerSignature Off' \
    > /etc/apache2/conf-available/vigie-security.conf \
    && a2enconf vigie-security \
    && printf '%s\n' \
    'expose_php = Off' \
    'display_errors = Off' \
    'display_startup_errors = Off' \
    'log_errors = On' \
    'upload_max_filesize = 4M' \
    'post_max_size = 8M' \
    > /usr/local/etc/php/conf.d/vigie.ini

WORKDIR /var/www/html
COPY . /var/www/html

RUN mkdir -p /var/www/html/uploads /var/www/html/storage/logs \
    && chown -R www-data:www-data /var/www/html/uploads /var/www/html/storage \
    && chmod -R 750 /var/www/html/uploads /var/www/html/storage

EXPOSE 80

CMD ["sh", "-c", "PORT_TO_BIND=${PORT:-80}; sed -i \"s/Listen 80/Listen ${PORT_TO_BIND}/\" /etc/apache2/ports.conf && sed -i \"s/<VirtualHost \\*:80>/<VirtualHost *:${PORT_TO_BIND}>/\" /etc/apache2/sites-available/000-default.conf && exec apache2-foreground"]
