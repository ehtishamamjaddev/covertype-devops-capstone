# Stage 1: install production PHP dependencies via Composer
FROM composer:2 AS vendor

WORKDIR /app
COPY composer.json ./
RUN composer install --no-dev --prefer-dist --no-interaction --optimize-autoloader

# Stage 2: PHP 8.3 + Apache runtime
FROM php:8.3-apache AS runtime

RUN apt-get update \
    && apt-get install -y --no-install-recommends libsqlite3-dev curl \
    && docker-php-ext-install pdo_sqlite opcache \
    && a2enmod rewrite setenvif \
    && rm -rf /var/lib/apt/lists/*

COPY apache.conf /etc/apache2/sites-available/000-default.conf

WORKDIR /var/www/html
COPY --from=vendor /app/vendor ./vendor
COPY src ./src
COPY public ./public
COPY composer.json ./

RUN mkdir -p /var/lib/covertype \
    && chown -R www-data:www-data /var/lib/covertype /var/www/html

EXPOSE 80

HEALTHCHECK --interval=15s --timeout=5s --start-period=10s --retries=4 \
    CMD curl -fsS http://127.0.0.1/api | grep -q '"service":"Covertype PHP Backend API"' || exit 1
