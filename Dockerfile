FROM php:8.2-apache

# Instal ekstensi MySQL dan utilitas Composer
RUN apt-get update && apt-get install -y zip unzip git libonig-dev \
    && docker-php-ext-install pdo_mysql mbstring \
    && a2enmod rewrite

# Arahkan root Apache ke folder public/ Laravel
ENV APACHE_DOCUMENT_ROOT=/var/www/html/public
RUN sed -ri -e 's!/var/www/html!${APACHE_DOCUMENT_ROOT}!g' /etc/apache2/sites-available/*.conf
RUN sed -ri -e 's!/var/www/!${APACHE_DOCUMENT_ROOT}!g' /etc/apache2/apache2.conf /etc/apache2/conf-available/*.conf

WORKDIR /var/www/html
COPY . .

# Instal dependensi Composer dan atur izin folder storage
COPY --from=composer:latest /usr/bin/composer /usr/bin/composer
RUN composer install --no-dev --optimize-autoloader \
    && chown -R www-data:www-data /var/www/html/storage /var/www/html/bootstrap/cache

EXPOSE 80