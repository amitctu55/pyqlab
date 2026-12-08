FROM php:8.2-apache

# Install required system libraries & PHP extensions
RUN apt-get update && apt-get install -y --no-install-recommends \
    libpng-dev \
    libjpeg62-turbo-dev \
    libwebp-dev \
    libfreetype6-dev \
    libzip-dev \
    unzip \
  && docker-php-ext-configure gd --with-freetype --with-jpeg --with-webp \
  && docker-php-ext-install -j$(nproc) pdo pdo_mysql gd opcache \
  && a2enmod rewrite headers \
  && rm -rf /var/lib/apt/lists/*

# Enable .htaccess overrides and set DocumentRoot
RUN sed -i 's/AllowOverride None/AllowOverride All/g' /etc/apache2/apache2.conf

WORKDIR /var/www/html
COPY . /var/www/html

# Ensure writable uploads directory
RUN mkdir -p /var/www/html/uploads/gallery /var/www/html/uploads/achievers /var/www/html/uploads/mentors \
  && chown -R www-data:www-data /var/www/html/uploads \
  && chmod -R 775 /var/www/html/uploads

EXPOSE 80
CMD ["apache2-foreground"]
