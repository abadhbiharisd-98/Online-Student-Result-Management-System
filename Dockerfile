FROM php:8.2-apache

# Install system dependencies and PHP extensions (mysqli, pdo_mysql, gd, zip)
RUN apt-get update && apt-get install -y --no-install-recommends \
    libpng-dev \
    libjpeg62-turbo-dev \
    libfreetype6-dev \
    libzip-dev \
    zip \
    unzip \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install -j"$(nproc)" mysqli pdo_mysql gd zip \
    && a2enmod rewrite headers \
    && rm -rf /var/lib/apt/lists/*

# PHP production-safe defaults (prevent warnings from breaking JSON/AJAX responses)
RUN { \
      echo "display_errors=Off"; \
      echo "log_errors=On"; \
      echo "error_reporting=E_ALL & ~E_DEPRECATED & ~E_STRICT"; \
      echo "upload_max_filesize=20M"; \
      echo "post_max_size=25M"; \
    } > /usr/local/etc/php/conf.d/osrs.ini

WORKDIR /var/www/html

# Copy application files
COPY osrs/ /var/www/html/

# Copy and prepare Apache startup script
COPY start.sh /usr/local/bin/start.sh
RUN sed -i 's/\r$//' /usr/local/bin/start.sh && chmod +x /usr/local/bin/start.sh

# Ensure uploads directory exists and is writable by Apache
RUN mkdir -p /var/www/html/assets/uploads \
    && chown -R www-data:www-data /var/www/html

EXPOSE 10000

CMD ["/usr/local/bin/start.sh"]
