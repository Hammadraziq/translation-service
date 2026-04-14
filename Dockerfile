FROM php:8.3-fpm

# Install system dependencies
RUN apt-get update && apt-get install -y \
    git \
    curl \
    libpng-dev \
    libonig-dev \
    libxml2-dev \
    libzip-dev \
    libicu-dev \
    zip \
    unzip \
    && apt-get clean \
    && rm -rf /var/lib/apt/lists/*

# Install PHP extensions
RUN docker-php-ext-install \
    pdo_mysql \
    mbstring \
    exif \
    pcntl \
    bcmath \
    intl \
    zip

# Raise memory limit so composer install and phpunit do not OOM
RUN echo "memory_limit = 512M" > /usr/local/etc/php/conf.d/memory.ini

# Install Composer
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /var/www/html

# Copy application files
COPY . .

# Install PHP dependencies (no dev packages — boost/sail/pail stay out)
RUN composer install --optimize-autoloader --no-interaction

# Create .env from example so artisan commands work during build.
# The real runtime values come from docker-compose environment: section.
RUN cp .env.example .env && php artisan key:generate --ansi

# Regenerate package discovery with only production providers.
# This overwrites any stale bootstrap/cache/packages.php that was on the host
# and prevents "class not found" for dev-only providers (e.g. BoostServiceProvider).
RUN php artisan package:discover --ansi

# Set permissions
RUN chown -R www-data:www-data /var/www/html/storage /var/www/html/bootstrap/cache

EXPOSE 9000

CMD ["php-fpm"]
