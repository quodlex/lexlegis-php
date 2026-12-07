FROM php:8.3-cli
RUN apt-get update && apt-get install -y --no-install-recommends git unzip libpq-dev $PHPIZE_DEPS \
    && docker-php-ext-install pdo_mysql pdo_pgsql pcntl \
    && pecl install pcov-1.0.12 && docker-php-ext-enable pcov \
    && echo 'pcov.enabled=0' > /usr/local/etc/php/conf.d/zz-pcov.ini \
    && apt-get purge -y --auto-remove $PHPIZE_DEPS && rm -rf /var/lib/apt/lists/* /tmp/pear
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

RUN useradd --create-home --uid 1000 app
USER app
