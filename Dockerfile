FROM php:8.3-cli
RUN apt-get update && apt-get install -y --no-install-recommends git unzip libpq-dev && docker-php-ext-install pdo_mysql pdo_pgsql pcntl
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
