FROM php:8.5-apache-trixie

# Use the official Composer binary to install PHP dependencies during the image build.
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

# Install required system packages and PHP extensions
RUN apt-get update && apt-get upgrade -y && apt-get install -y --no-install-recommends \
    ca-certificates \
    libonig-dev \
    libzip-dev \
    zip \
    unzip \
    && docker-php-ext-install pdo_mysql mysqli mbstring zip \
    && apt-get clean \
    && rm -rf /var/lib/apt/lists/*

# Enable Apache modules for rewriting, compression, and caching headers
RUN a2enmod rewrite deflate headers expires

# Set working directory
WORKDIR /var/www/html

# Copy the custom entrypoint script
COPY docker-entrypoint.sh /usr/local/bin/
RUN chmod +x /usr/local/bin/docker-entrypoint.sh

# Copy application files (we'll rely on volume mount for development, but good practice to copy)
COPY . /var/www/html/

# Install production dependencies, including minishlink/web-push.
RUN composer install --no-dev --no-interaction --prefer-dist --optimize-autoloader

# Expose port 80
EXPOSE 80

# Use the custom entrypoint
ENTRYPOINT ["docker-entrypoint.sh"]

# Default command
CMD ["apache2-foreground"]
