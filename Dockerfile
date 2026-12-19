FROM dunglas/frankenphp:1-php8.4-alpine

RUN apk add --no-cache ca-certificates libcap-utils \
    && setcap -r /usr/local/bin/frankenphp \
    && update-ca-certificates \
    && install-php-extensions pdo_mysql fileinfo \
    && cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini" \
    && printf '%s\n' \
        'upload_max_filesize = 8M' \
        'post_max_size = 8M' \
        'memory_limit = 256M' \
        'max_execution_time = 60' \
        'session.gc_maxlifetime = 1800' \
        > "$PHP_INI_DIR/conf.d/app.ini"

WORKDIR /app
COPY --chown=www-data:www-data . /app
COPY Caddyfile /etc/caddy/Caddyfile
RUN mkdir -p /app/uploads /config/caddy /data/caddy \
    && chown -R www-data:www-data /app /config/caddy /data/caddy

ENV PORT=10000
EXPOSE 10000
USER www-data
CMD ["frankenphp", "run", "--config", "/etc/caddy/Caddyfile"]
