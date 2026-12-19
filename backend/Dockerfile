FROM php:8.5-cli-alpine

RUN apk add --no-cache postgresql-dev icu-dev libzip-dev \
    && docker-php-ext-install pdo_pgsql intl zip

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /app
COPY composer.json composer.lock symfony.lock ./
RUN composer install --no-interaction --no-scripts --no-autoloader --prefer-dist
COPY . .
RUN composer dump-autoload --optimize

EXPOSE 8000
# Serwer deweloperski; w produkcji zastąp FPM + nginx lub FrankenPHP.
CMD ["php", "-S", "0.0.0.0:8000", "-t", "public"]
