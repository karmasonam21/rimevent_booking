FROM php:8.3-apache

ENV PORT=10000

RUN docker-php-ext-install pdo_mysql \
    && a2enmod rewrite headers

WORKDIR /var/www/html

COPY plain-php/ /var/www/html/
COPY docker/start-apache.sh /usr/local/bin/start-apache

RUN mkdir -p /var/www/seed /var/www/html/uploads /var/www/html/storage/sessions \
    && if [ -d /var/www/html/uploads ]; then cp -a /var/www/html/uploads /var/www/seed/uploads; fi \
    && chown -R www-data:www-data /var/www/html /var/www/seed \
    && chmod +x /usr/local/bin/start-apache

EXPOSE 10000

CMD ["sh", "/usr/local/bin/start-apache"]
