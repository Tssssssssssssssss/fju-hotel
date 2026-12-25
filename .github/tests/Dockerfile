FROM php:8.2-apache
RUN docker-php-ext-install pdo_mysql && sed -i 's/^Listen 80$/Listen 127.0.0.1:8088/' /etc/apache2/ports.conf
COPY hotel.conf /etc/apache2/conf-enabled/hotel.conf
