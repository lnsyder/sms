FROM php:8.5-fpm

RUN apt-get update && apt-get install -y \
    git \
    unzip \
    libzip-dev \
    && docker-php-ext-install pdo pdo_mysql zip \
    && apt-get clean && rm -rf /var/lib/apt/lists/*

COPY --from=composer:latest /usr/bin/composer /usr/bin/composer

RUN ln -snf /usr/share/zoneinfo/Australia/Melbourne /etc/localtime \
    && echo "Australia/Melbourne" > /etc/timezone

RUN echo "date.timezone = Australia/Melbourne" > /usr/local/etc/php/conf.d/timezone.ini

WORKDIR /var/www/html

CMD ["php-fpm"]
