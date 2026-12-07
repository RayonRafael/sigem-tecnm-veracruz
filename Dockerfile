FROM php:8.4-apache

RUN apt-get update && apt-get install -y \
    git unzip libzip-dev libsqlite3-dev libicu-dev libpng-dev \
    && docker-php-ext-install pdo_sqlite pdo_mysql zip intl gd opcache \
    && a2enmod rewrite headers expires deflate \
    && (a2enmod brotli || true) \
    && rm -rf /var/lib/apt/lists/*

# PER-11: Habilitar compresión Brotli en Apache cuando mod_brotli está disponible
RUN printf '<IfModule mod_brotli.c>\n    AddOutputFilterByType BROTLI_COMPRESS text/html text/plain text/xml text/css text/javascript application/javascript application/json image/svg+xml\n</IfModule>\n' \
    > /etc/apache2/conf-available/sigem-brotli.conf \
    && a2enconf sigem-brotli

# BATCH 3A: Habilitar compresión zlib para respuestas PHP/HTTP en Render
RUN echo "zlib.output_compression = On" > /usr/local/etc/php/conf.d/compression.ini \
    && echo "zlib.output_compression_level = 6" >> /usr/local/etc/php/conf.d/compression.ini \
    && echo "memory_limit = 512M" >> /usr/local/etc/php/conf.d/compression.ini

RUN echo "expose_php = Off" >> /usr/local/etc/php/conf.d/security.ini

COPY docker/opcache.ini /usr/local/etc/php/conf.d/opcache.ini
COPY docker/apache-security.conf /etc/apache2/conf-available/sigem-security.conf
RUN a2enconf sigem-security

# Configurar DocumentRoot de Apache a la carpeta public de Laravel
ENV APACHE_DOCUMENT_ROOT=/var/www/html/public
RUN sed -ri -e 's!/var/www/html!${APACHE_DOCUMENT_ROOT}!g' /etc/apache2/sites-available/*.conf \
    && sed -ri -e 's!/var/www/!${APACHE_DOCUMENT_ROOT}!g' /etc/apache2/apache2.conf /etc/apache2/conf-available/*.conf

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /var/www/html

COPY . .

# APP_KEY se proporciona via variable de entorno en Render Dashboard
# NUNCA hardcodear la APP_KEY en este archivo
ENV APP_ENV=production \
    APP_DEBUG=false \
    SESSION_SECURE_COOKIE=true \
    SESSION_ENCRYPT=true \
    SESSION_LIFETIME=30

RUN mkdir -p storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs storage/fonts bootstrap/cache \
    && chmod -R 775 storage bootstrap/cache \
    && chown -R www-data:www-data storage bootstrap/cache

RUN composer install --no-dev --optimize-autoloader \
    && php artisan filament:assets

COPY docker/entrypoint.sh /usr/local/bin/sigem-entrypoint.sh
RUN chmod +x /usr/local/bin/sigem-entrypoint.sh

EXPOSE 10000

# Entrypoint idempotente para puerto dinámico de Render ($PORT) y cachés de runtime (migraciones en preDeployCommand)
CMD ["/usr/local/bin/sigem-entrypoint.sh"]
