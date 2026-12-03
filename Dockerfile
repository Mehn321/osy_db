FROM php:8.5-apache-trixie

# Use the official Composer binary to install PHP dependencies during the image build.
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

# Install required system packages and PHP extensions
RUN apt-get update && apt-get upgrade -y && apt-get install -y --no-install-recommends \
    ca-certificates \
    libonig-dev \
    libzip-dev \
    libjpeg62-turbo-dev \
    libpng-dev \
    libwebp-dev \
    zip \
    unzip \
    && docker-php-ext-configure gd --with-jpeg --with-webp \
    && docker-php-ext-install pdo_mysql mysqli mbstring zip gd \
    && apt-get clean \
    && rm -rf /var/lib/apt/lists/*

# Enable Apache modules for rewriting, compression, and caching headers
RUN a2enmod rewrite deflate headers expires

# Uploaded files are served only through authenticated PHP endpoints.
RUN printf '<Directory /var/www/html/uploads>\n Require all denied\n</Directory>\n' \
    > /etc/apache2/conf-available/uploads-private.conf \
    && a2enconf uploads-private expires

# Enable and tune PHP OPcache so classes and templates are not re-parsed on every request
RUN (php -m | grep -qi opcache || docker-php-ext-install opcache) \
    && { \
        echo 'opcache.enable=1'; \
        echo 'opcache.enable_cli=0'; \
        echo 'opcache.memory_consumption=128'; \
        echo 'opcache.interned_strings_buffer=16'; \
        echo 'opcache.max_accelerated_files=10000'; \
        echo 'opcache.validate_timestamps=0'; \
        echo 'opcache.save_comments=1'; \
    } > /usr/local/etc/php/conf.d/opcache-recommended.ini

# Set working directory
WORKDIR /var/www/html

# Copy the custom entrypoint script
COPY docker-entrypoint.sh /usr/local/bin/
RUN chmod +x /usr/local/bin/docker-entrypoint.sh

# Copy application files (we'll rely on volume mount for development, but good practice to copy)
COPY . /var/www/html/

# Keep runtime thumbnail and data caches writable by Apache.
RUN mkdir -p /var/www/html/cache/thumbs \
    && chown www-data:www-data /var/www/html/cache /var/www/html/cache/thumbs

# Install production dependencies, including minishlink/web-push.
RUN composer install --no-dev --no-interaction --prefer-dist --optimize-autoloader

# Expose port 80
EXPOSE 80

# Use the custom entrypoint
ENTRYPOINT ["docker-entrypoint.sh"]

# Default command
CMD ["apache2-foreground"]
