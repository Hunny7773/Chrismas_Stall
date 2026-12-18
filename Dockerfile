FROM php:8.2-apache

RUN apt-get update && apt-get install -y libonig-dev libpng-dev libjpeg62-turbo-dev libzip-dev \
    && docker-php-ext-install mbstring pdo_mysql \
    && a2enmod rewrite headers \
    && echo "Listen 10000" >> /etc/apache2/ports.conf \
    && rm -rf /var/lib/apt/lists/*

WORKDIR /var/www/html
COPY . /var/www/html

RUN chown -R www-data:www-data /var/www/html \
    && chmod -R 755 /var/www/html

EXPOSE 10000
ENV PORT=10000

COPY docker/apache.conf /etc/apache2/sites-available/000-default.conf

CMD ["apache2-foreground"]
