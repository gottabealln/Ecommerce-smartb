FROM php:8.2-apache

# Install system dependencies & PHP extensions (PDO MySQL, GD, Fileinfo, CA certs for Cloud MySQL SSL)
RUN apt-get update && apt-get install -y --no-install-recommends \
        libpng-dev \
        libjpeg62-turbo-dev \
        libwebp-dev \
        libfreetype6-dev \
        ca-certificates \
    && docker-php-ext-configure gd --with-freetype --with-jpeg --with-webp \
    && docker-php-ext-install -j$(nproc) pdo pdo_mysql mysqli gd \
    && a2enmod rewrite headers \
    && rm -rf /var/lib/apt/lists/*

# Increase PHP upload limits for store photos & product videos (up to 25MB)
RUN { \
        echo "upload_max_filesize = 30M"; \
        echo "post_max_size = 35M"; \
        echo "memory_limit = 256M"; \
        echo "max_execution_time = 60"; \
    } > /usr/local/etc/php/conf.d/uploads.ini

# Allow .htaccess overrides if needed
RUN sed -i 's/AllowOverride None/AllowOverride All/g' /etc/apache2/apache2.conf

WORKDIR /var/www/html

# Copy application files
COPY . /var/www/html/

# Ensure upload directories exist and are writable by Apache, and strip any Windows CRLF from entrypoint
RUN mkdir -p /var/www/html/uploads/store /var/www/html/uploads/products /var/www/html/uploads/videos \
    && chown -R www-data:www-data /var/www/html/uploads \
    && chmod -R 775 /var/www/html/uploads \
    && sed -i 's/\r$//' /var/www/html/docker/entrypoint.sh \
    && chmod +x /var/www/html/docker/entrypoint.sh

# Render defaults to port 10000 and passes $PORT at runtime
ENV PORT=10000
EXPOSE 10000

ENTRYPOINT ["/var/www/html/docker/entrypoint.sh"]
