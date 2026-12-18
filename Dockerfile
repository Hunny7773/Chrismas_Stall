FROM php:8.2-apache

RUN apt-get update && apt-get install -y libonig-dev libpng-dev libjpeg62-turbo-dev libzip-dev \
    && docker-php-ext-install mbstring pdo_mysql \
    && a2enmod rewrite headers \
    && sed -i 's/^Listen 80$/Listen ${PORT}/; s/^\tListen 443$/\tListen 8443/; s/^\s*Listen 443$/    Listen 8443/' /etc/apache2/ports.conf \
    && rm -rf /var/lib/apt/lists/*

WORKDIR /var/www/html
COPY . /var/www/html

RUN chown -R www-data:www-data /var/www/html \
    && chmod -R 755 /var/www/html

ENV PORT=8080
EXPOSE 8080

COPY docker/apache.conf /etc/apache2/sites-available/000-default.conf

CMD ["apache2-foreground"]
