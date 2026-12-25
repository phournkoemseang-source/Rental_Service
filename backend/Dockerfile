# Build context = the backend/ directory.
# On Render: Root Directory = "backend", Dockerfile Path = "Dockerfile".
# (In render.yaml that is: rootDir: backend, dockerfilePath: ./Dockerfile.)
# All COPY paths below are relative to backend/.
FROM php:8.2-cli

RUN apt-get update && apt-get install -y \
    git \
    zip \
    unzip \
    libzip-dev \
    libpng-dev \
    libonig-dev \
    libxml2-dev \
    && docker-php-ext-install pdo_mysql mbstring exif pcntl bcmath gd zip opcache \
    && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /var/www/html

COPY composer.json composer.lock ./
# --no-scripts/--no-autoloader: artisan does not exist yet, so Laravel's
# post-autoload-dump script (php artisan package:discover) must not run here.
RUN composer install --no-dev --no-scripts --no-autoloader --no-interaction

COPY . .

RUN composer install --no-dev --optimize-autoloader --no-interaction

RUN php artisan storage:link

# PHP allows 2 MB per file and 8 MB per request by default, too little for several photos.
RUN printf 'upload_max_filesize=10M\npost_max_size=60M\nmemory_limit=256M\nopcache.validate_timestamps=0\n' > /usr/local/etc/php/conf.d/uploads.ini

# Errors go to the host's log page; several requests can run at once.
ENV LOG_CHANNEL=stderr PHP_CLI_SERVER_WORKERS=4 DB_PERSISTENT=true

RUN chown -R www-data:www-data storage bootstrap/cache
USER www-data

EXPOSE 10000
CMD ["sh", "-c", "php artisan migrate --force --no-interaction && php artisan db:seed --class=ProductionSeeder --force --no-interaction && php artisan config:cache && php artisan route:cache && cd public && exec php -S 0.0.0.0:$PORT ../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php"]
