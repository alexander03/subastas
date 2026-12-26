FROM php:8.2-apache-bookworm

ENV TZ=America/Lima

RUN apt-get update && apt-get install -y --no-install-recommends \
        unzip libpng-dev libjpeg-dev libfreetype6-dev libonig-dev libzip-dev \
    && docker-php-ext-configure gd --with-jpeg --with-freetype \
    && docker-php-ext-install -j"$(nproc)" pdo_mysql mbstring exif pcntl bcmath zip gd opcache \
    && a2enmod rewrite \
    && rm -rf /var/lib/apt/lists/*

COPY docker/php.ini /usr/local/etc/php/conf.d/zz-app.ini
COPY docker/apache.conf /etc/apache2/sites-available/000-default.conf
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /var/www/html

# En desarrollo se pasa vacío para instalar también phpunit
ARG COMPOSER_FLAGS="--no-dev"
COPY composer.json composer.lock ./
RUN composer install $COMPOSER_FLAGS --no-scripts --no-autoloader --no-interaction --prefer-dist

COPY . .
RUN mkdir -p storage/app/public storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs public/media bootstrap/cache \
    && ln -sfn ../storage/app/public public/storage \
    && composer dump-autoload --optimize $COMPOSER_FLAGS \
    && chown -R www-data:www-data storage bootstrap/cache public/media
