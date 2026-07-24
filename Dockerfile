FROM php:8.3-fpm-bookworm

ENV DEBIAN_FRONTEND=noninteractive \
    TZ=Asia/Shanghai \
    DB_MODE=embedded \
    DB_HOST=127.0.0.1 \
    DB_PORT=3306 \
    DB_NAME=qujianma \
    DB_USER=qujianma \
    APP_BASE_URL=http://localhost:8077

RUN apt-get update && apt-get install -y --no-install-recommends \
        nginx mariadb-server mariadb-client supervisor cron curl ca-certificates \
        libcurl4-openssl-dev libgmp-dev libonig-dev libzip-dev \
    && docker-php-ext-install -j"$(nproc)" pdo_mysql gmp \
    && rm -rf /var/lib/apt/lists/* /var/www/html/* \
    && mkdir -p /run/mysqld /run/nginx /var/lib/qujianma /var/log/supervisor

WORKDIR /var/www/html
COPY . /var/www/html
COPY docker/nginx.conf /etc/nginx/nginx.conf
COPY docker/supervisord.conf /etc/supervisor/conf.d/qujianma.conf
COPY docker/entrypoint.sh /usr/local/bin/qujianma-entrypoint

RUN chmod +x /usr/local/bin/qujianma-entrypoint \
    && mkdir -p data \
    && chown -R www-data:www-data /var/www/html/data /var/lib/qujianma \
    && chmod 755 /var/www/html

EXPOSE 80
VOLUME ["/var/lib/mysql", "/var/lib/qujianma"]
HEALTHCHECK --interval=30s --timeout=8s --start-period=60s --retries=5 CMD ["php", "/var/www/html/docker/healthcheck.php"]
ENTRYPOINT ["/usr/local/bin/qujianma-entrypoint"]
