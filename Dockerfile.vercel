FROM dunglas/frankenphp:1-php8.4-alpine

RUN install-php-extensions pdo_mysql

WORKDIR /app
COPY --chown=www-data:www-data . /app
RUN mkdir -p /app/uploads && chown www-data:www-data /app/uploads
COPY Caddyfile /etc/caddy/Caddyfile

EXPOSE 80