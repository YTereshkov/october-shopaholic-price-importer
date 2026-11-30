FROM php:8.5.13-fpm-trixie

RUN apt-get update \
    && apt-get install -y --no-install-recommends \
        git \
        libfreetype-dev \
        libjpeg62-turbo-dev \
        libpng-dev \
        libzip-dev \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install -j"$(nproc)" gd pdo_mysql zip \
    && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2.11.3 /usr/bin/composer /usr/local/bin/composer
