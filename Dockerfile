FROM php:8.3-apache

RUN apt-get update \
    && apt-get install -y --no-install-recommends libpq-dev libpng-dev libjpeg62-turbo-dev libfreetype6-dev libzip-dev libicu-dev unzip \
    && docker-php-ext-configure gd --with-jpeg --with-freetype \
    && docker-php-ext-install -j"$(nproc)" pgsql mysqli gd zip intl opcache \
    && a2enmod rewrite \
    && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer

WORKDIR /var/www/html
COPY . .

# writable at runtime and not reachable by browsers; everything else stays owned by root
ENV STREBER_DATA_DIR=/var/lib/streber
RUN mkdir -p /var/lib/streber/settings /var/lib/streber/tmp /var/lib/streber/files /var/lib/streber/image_cache /var/lib/streber/rss \
    && chown -R www-data:www-data /var/lib/streber
