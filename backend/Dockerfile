FROM php:8.4-cli-bookworm

RUN apt-get update \
    && apt-get install -y --no-install-recommends libpq-dev unzip \
    && docker-php-ext-install pdo_pgsql pcntl \
    && rm -rf /var/lib/apt/lists/*

RUN php -r 'if (! in_array("argon2id", password_algos(), true)) { fwrite(STDERR, "PHP runtime does not support Argon2id\\n"); exit(1); }'

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /var/www/html
