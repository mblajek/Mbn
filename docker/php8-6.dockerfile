FROM php:8.6-apache

RUN echo "ServerName mbn-php8-6:80">>/etc/apache2/apache2.conf
RUN a2enmod rewrite
