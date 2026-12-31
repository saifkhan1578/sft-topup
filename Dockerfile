FROM php:8.3-apache
RUN apt-get update && apt-get install -y --no-install-recommends libcurl4-openssl-dev libpng-dev libjpeg-dev libwebp-dev libzip-dev libonig-dev ca-certificates \
 && docker-php-ext-configure gd --with-jpeg --with-webp \
 && docker-php-ext-install pdo_mysql curl gd mbstring zip bcmath \
 && a2enmod rewrite headers deflate expires \
 && apt-get clean && rm -rf /var/lib/apt/lists/*
COPY . /var/www/html/
RUN chown -R www-data:www-data /var/www/html/uploads && sed -i 's/Listen 80/Listen ${PORT:-80}/' /etc/apache2/ports.conf || true
# Render injects $PORT; Apache must listen on it
CMD ["sh","-c","sed -i \"s/Listen .*/Listen ${PORT:-10000}/\" /etc/apache2/ports.conf && sed -i \"s/<VirtualHost \\*:.*>/<VirtualHost *:${PORT:-10000}>/\" /etc/apache2/sites-available/000-default.conf && apache2-foreground"]
