# ReliefGrid as a public demo in one container (README, "Public demo").
# It holds the application, its built CSS/JavaScript and a SQLite database that is rebuilt with the
# demo data every time the container starts. No database server and no secret is needed.

# 1. Build the CSS and JavaScript
FROM node:22-alpine AS assets
WORKDIR /app
COPY . .
RUN npm ci && npm run build

# 2. The application
FROM php:8.3-cli
ADD --chmod=0755 https://github.com/mlocati/docker-php-extension-installer/releases/latest/download/install-php-extensions /usr/local/bin/
RUN install-php-extensions gd exif intl zip opcache \
 && printf 'opcache.enable_cli=1\nupload_max_filesize=10M\npost_max_size=45M\n' > /usr/local/etc/php/conf.d/reliefgrid.ini
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
ENV COMPOSER_ALLOW_SUPERUSER=1

WORKDIR /app
COPY . .
COPY --from=assets /app/public/build public/build
RUN composer install --no-dev --optimize-autoloader --no-interaction

# The demo's settings. A host only has to provide PORT (Render does) and, optionally, APP_URL.
ENV APP_ENV=production \
    APP_DEBUG=false \
    LOG_CHANNEL=stderr \
    DB_CONNECTION=sqlite \
    SESSION_DRIVER=database \
    CACHE_STORE=database \
    QUEUE_CONNECTION=sync \
    PHP_CLI_SERVER_WORKERS=4

EXPOSE 10000
CMD ["sh", "docker/start.sh"]
