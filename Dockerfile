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

# ---- 2) the Laravel app that also serves the built website ---------------------------------
FROM php:8.3-cli

RUN apt-get update \
 && apt-get install -y --no-install-recommends git unzip libzip-dev libpng-dev libjpeg-dev libfreetype6-dev \
 && docker-php-ext-configure gd --with-freetype --with-jpeg \
 && docker-php-ext-install zip gd pcntl pdo_mysql \
 && rm -rf /var/lib/apt/lists/*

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
 && chmod -R ug+rwX storage bootstrap/cache

COPY docker/render-entrypoint.sh /usr/local/bin/entrypoint.sh
RUN chmod +x /usr/local/bin/entrypoint.sh

ENV APP_ENV=production APP_DEBUG=false PHP_CLI_SERVER_WORKERS=4
EXPOSE 10000
CMD ["/usr/local/bin/entrypoint.sh"]
