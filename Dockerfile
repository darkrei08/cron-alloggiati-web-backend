FROM composer:2 AS laravel

RUN composer create-project --no-interaction --prefer-dist laravel/laravel:12.12.2 /opt/laravel

FROM php:8.4-cli-bookworm

RUN apt-get update \
    && apt-get install -y --no-install-recommends libpq-dev \
    && docker-php-ext-install pdo_pgsql \
    && rm -rf /var/lib/apt/lists/*

WORKDIR /app
COPY --from=laravel /opt/laravel /app
COPY composer.json /app/composer.json
COPY bootstrap/app.php /app/bootstrap/app.php
COPY app/Http/Controllers /app/app/Http/Controllers
COPY app/Jobs /app/app/Jobs
COPY app/Models /app/app/Models
COPY app/Support /app/app/Support
COPY routes/api.php /app/routes/api.php
COPY database/migrations /app/database/migrations
# Laravel's create-project .env ships sqlite defaults and shadows the Compose
# DB_* variables in the `artisan serve` child process, so every HTTP request
# would open an empty sqlite file instead of PostgreSQL. The empty sqlite
# database from the same scaffold goes with it, so a missing DB_* variable
# fails loudly instead of writing to a database nobody reads. All settings
# come from the container environment.
RUN rm -f /app/.env /app/database/database.sqlite
COPY docker-entrypoint.sh /usr/local/bin/alloggiati-backend

RUN chmod +x /usr/local/bin/alloggiati-backend

EXPOSE 8000
HEALTHCHECK --interval=10s --timeout=5s --retries=12 CMD php -r '$response = @file_get_contents("http://127.0.0.1:8000/api/v1/health"); exit($response === false ? 1 : 0);'
ENTRYPOINT ["alloggiati-backend"]
