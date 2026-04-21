FROM php:8.2-apache

RUN apt-get update && apt-get install -y libzip-dev zip unzip git \
    && docker-php-ext-install zip

RUN pecl install redis && docker-php-ext-enable redis

COPY --from=composer:latest /usr/bin/composer /usr/bin/composer

COPY . /var/www/html/

RUN composer install --no-dev --optimize-autoloader

# Включить mod_rewrite
RUN a2enmod rewrite

# Разрешить использование .htaccess
RUN sed -i 's/AllowOverride None/AllowOverride All/g' /etc/apache2/apache2.conf

# Создать .htaccess для маршрутизации всех запросов через index.php
RUN echo '<IfModule mod_rewrite.c>\n\
    RewriteEngine On\n\
    RewriteCond %{REQUEST_FILENAME} !-f\n\
    RewriteCond %{REQUEST_FILENAME} !-d\n\
    RewriteRule ^ index.php [QSA,L]\n\
</IfModule>' > /var/www/html/.htaccess

EXPOSE 80

CMD ["apache2-foreground"]