FROM php:8.2-apache
RUN docker-php-ext-install pdo pdo_mysql
RUN a2enmod rewrite
# Aumentar límites de subida para fotos y videos (entrada + salida)
RUN echo "upload_max_filesize = 100M" > /usr/local/etc/php/conf.d/uploads.ini && \
    echo "post_max_size = 220M" >> /usr/local/etc/php/conf.d/uploads.ini && \
    echo "max_execution_time = 120" >> /usr/local/etc/php/conf.d/uploads.ini && \
    echo "memory_limit = 512M" >> /usr/local/etc/php/conf.d/uploads.ini
COPY ./sigav-web /var/www/html/
RUN mkdir -p /var/www/html/assets/img/evidencias /var/www/html/uploads/grabaciones && chown -R www-data:www-data /var/www/html
EXPOSE 80
