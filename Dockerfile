# One image for the whole system (website + API), used by Render (see render.yaml).
# Local development still uses docker-compose.yml and backend/Dockerfile: this file is not used there.

# ---- 1) build the React website -------------------------------------------------------------
FROM node:22-alpine AS web
WORKDIR /web
COPY frontend/package.json frontend/package-lock.json ./
RUN npm ci
COPY frontend/ ./
# Empty = the website calls the API on its own address (same site, so no CORS or cross-site cookie trouble).
ENV VITE_API_URL=""
ENV VITE_PSGC_CITY_CODE=064524000
RUN npm run build

# ---- 2) the Laravel app, served by Apache, that also serves the built website ----------------
FROM php:8.3-apache

RUN apt-get update \
 && apt-get install -y --no-install-recommends git unzip libzip-dev libpng-dev libjpeg-dev libfreetype6-dev \
 && docker-php-ext-configure gd --with-freetype --with-jpeg \
 && docker-php-ext-install zip gd pdo_mysql opcache \
 && a2enmod rewrite headers \
 && rm -rf /var/lib/apt/lists/*

# Production PHP settings: no error screens, room for photos, and the code is cached (it never changes inside the image).
RUN cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini" \
 && { echo "upload_max_filesize=8M"; echo "post_max_size=12M"; echo "expose_php=Off"; \
      echo "opcache.enable=1"; echo "opcache.memory_consumption=128"; echo "opcache.validate_timestamps=0"; } > "$PHP_INI_DIR/conf.d/zz-ipermit.ini"

# Apache serves /app/public, and Laravel's .htaccess does the routing.
RUN sed -ri 's!DocumentRoot /var/www/html!DocumentRoot /app/public!' /etc/apache2/sites-available/000-default.conf \
 && printf '%s\n' 'ServerName localhost' 'ServerTokens Prod' 'ServerSignature Off' \
      'Header always set X-Content-Type-Options "nosniff"' 'Header always set X-Frame-Options "SAMEORIGIN"' \
      'Header always set Referrer-Policy "strict-origin-when-cross-origin"' \
      '<Directory /app/public>' '    AllowOverride All' '    Require all granted' '</Directory>' > /etc/apache2/conf-available/zz-ipermit.conf \
 && a2enconf zz-ipermit

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /app

# Packages first (cached while composer files do not change). The S3 package is what lets uploads go to Cloudflare R2.
COPY backend/composer.json backend/composer.lock ./
RUN composer require league/flysystem-aws-s3-v3:"^3.0" --no-update --no-interaction \
 && composer update league/flysystem-aws-s3-v3 --with-dependencies --no-dev --prefer-dist --no-interaction --no-scripts

# The app, then the built website on top of its public folder (index.html becomes spa.html, which routes/web.php serves).
COPY backend/ ./
COPY --from=web /web/dist/ ./public/
RUN mv public/index.html public/spa.html \
 && rm -f bootstrap/cache/*.php \
 && mkdir -p storage/framework/cache storage/framework/sessions storage/framework/views storage/logs storage/app/public bootstrap/cache \
 && composer dump-autoload --no-dev --optimize --no-interaction \
 && php artisan storage:link || true \
 && chown -R www-data:www-data storage bootstrap/cache

COPY docker/render-entrypoint.sh /usr/local/bin/entrypoint.sh
RUN chmod +x /usr/local/bin/entrypoint.sh

ENV APP_ENV=production APP_DEBUG=false
EXPOSE 10000
CMD ["/usr/local/bin/entrypoint.sh"]
