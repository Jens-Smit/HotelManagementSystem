FROM php:8.4-fpm-bookworm

# Install system dependencies
RUN apt-get update && apt-get install -y --no-install-recommends \
    git \
    curl \
    libpng-dev \
    libjpeg-dev \
    libfreetype6-dev \
    libonig-dev \
    libxml2-dev \
    libzip-dev \
    zip \
    unzip \
    libicu-dev \
    libpq-dev \
    libcurl4-openssl-dev \
    libssl-dev \
    default-mysql-client \
    && rm -rf /var/lib/apt/lists/*

# Install PHP extensions (split for better error isolation)
RUN docker-php-ext-install \
        pdo_mysql \
        pdo_pgsql \
        mysqli \
        bcmath \
        exif

# Configure and install GD in the same layer: docker-php-ext-install cleans
# the PHP source tree, so configuring GD in an earlier layer loses its options.
RUN docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install gd \
    && php -r 'if (!function_exists("imagecreatefromjpeg")) { fwrite(STDERR, "GD JPEG support was not built\n"); exit(1); }'

RUN docker-php-ext-install \
        mbstring \
        xml \
        curl \
        zip \
        intl \
        opcache

# Install APCu via PECL (latest version supports PHP 8.4)
RUN pecl install apcu \
    && docker-php-ext-enable apcu

# Install Composer
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

# Set working directory
WORKDIR /var/www/html

# Copy application files
COPY . /var/www/html

# Create necessary directories and set permissions
RUN mkdir -p /var/www/html/var/cache /var/www/html/var/log /var/www/html/public/uploads \
    && chown -R www-data:www-data /var/www/html \
    && chmod -R 755 /var/www/html

# Copy PHP configuration
COPY .docker/php/php.ini /usr/local/etc/php/conf.d/custom.ini
COPY .docker/php/www.conf /usr/local/etc/php-fpm.d/www.conf

# Copy entrypoint script
COPY .docker/php/entrypoint.sh /usr/local/bin/entrypoint.sh
RUN chmod +x /usr/local/bin/entrypoint.sh

ENTRYPOINT ["/usr/local/bin/entrypoint.sh"]
CMD ["php-fpm"]

EXPOSE 9000
