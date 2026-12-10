FROM php:8.2-apache

# Install system dependencies and required PHP extensions (only compiling non-builtin modules)
RUN set -eux; \
    apt-get update; \
    apt-get install -y --no-install-recommends \
        curl \
        git \
        qpdf \
        unzip \
        libfreetype6-dev \
        libjpeg62-turbo-dev \
        libonig-dev \
        libpng-dev \
        libsqlite3-dev \
        libzip-dev; \
    docker-php-ext-configure gd --with-freetype --with-jpeg; \
    for ext in pdo pdo_mysql pdo_sqlite mbstring iconv zip gd; do \
        if ! php -m | grep -iq "^${ext}$"; then \
            docker-php-ext-install -j"$(nproc)" "${ext}"; \
        fi; \
    done; \
    php -r 'foreach (["pdo","pdo_mysql","pdo_sqlite","mbstring","iconv","zip","gd","openssl","json"] as $e) { if (!extension_loaded($e)) { fwrite(STDERR, "Missing PHP extension: $e\n"); exit(1); } }'; \
    a2enmod rewrite headers; \
    rm -rf /var/lib/apt/lists/*

# Production PHP hardening defaults
RUN { \
        echo 'expose_php = Off'; \
        echo 'display_errors = Off'; \
        echo 'display_startup_errors = Off'; \
        echo 'log_errors = On'; \
        echo 'error_log = /proc/self/fd/2'; \
        echo 'upload_max_filesize = 25M'; \
        echo 'post_max_size = 50M'; \
        echo 'max_execution_time = 120'; \
        echo 'memory_limit = 256M'; \
    } > /usr/local/etc/php/conf.d/sak-production.ini

# Configure hardened Apache VirtualHost (DocumentRoot -> /var/www/html/public)
COPY docker/apache-vhost.conf /etc/apache2/sites-available/000-default.conf

# Install Composer 2 from official image
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /var/www/html

# Install production PHP dependencies first for optimal layer caching
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-interaction --prefer-dist --no-autoloader --no-scripts

# Copy application source and generate optimized production autoloader
COPY . .
RUN composer dump-autoload --no-dev --optimize --no-interaction \
    && mkdir -p /var/www/html/storage/generated/uploads \
    && chown -R www-data:www-data /var/www/html/storage \
    && chmod -R 0775 /var/www/html/storage

# Install dynamic-PORT Apache entrypoint (force LF endings as safeguard)
COPY docker/entrypoint.sh /usr/local/bin/sak-entrypoint.sh
RUN sed -i 's/\r$//' /usr/local/bin/sak-entrypoint.sh \
    && chmod +x /usr/local/bin/sak-entrypoint.sh

EXPOSE 80

HEALTHCHECK --interval=30s --timeout=5s --start-period=10s --retries=3 \
    CMD sh -c 'curl -fsS "http://127.0.0.1:${PORT:-80}/health.php" >/dev/null || exit 1'

ENTRYPOINT ["/usr/local/bin/sak-entrypoint.sh"]
