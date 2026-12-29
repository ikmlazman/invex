FROM php:8.2-apache

# Install system dependencies and PHP extensions needed by Invex (MySQL + SQLite fallback)
RUN apt-get update && apt-get install -y --no-install-recommends \
        libsqlite3-dev \
    && docker-php-ext-install mysqli pdo pdo_sqlite \
    && a2enmod rewrite headers \
    && rm -rf /var/lib/apt/lists/*

# Production PHP defaults
RUN { \
        echo "display_errors=Off"; \
        echo "log_errors=On"; \
        echo "expose_php=Off"; \
        echo "session.cookie_httponly=1"; \
        echo "session.use_strict_mode=1"; \
        echo "date.timezone=Asia/Kuala_Lumpur"; \
    } > /usr/local/etc/php/conf.d/invex-prod.ini

WORKDIR /var/www/html

# Copy application source
COPY . /var/www/html/

# Move entrypoint outside webroot and make executable
RUN mv /var/www/html/docker-entrypoint.sh /usr/local/bin/docker-entrypoint.sh \
    && chmod +x /usr/local/bin/docker-entrypoint.sh \
    && rm -f /var/www/html/Dockerfile /var/www/html/render.yaml /var/www/html/config.example.php \
    && chown -R www-data:www-data /var/www/html

ENV PORT=10000
EXPOSE 10000

ENTRYPOINT ["/usr/local/bin/docker-entrypoint.sh"]
