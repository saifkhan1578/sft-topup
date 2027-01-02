FROM php:8.3-apache
RUN apt-get update && apt-get install -y --no-install-recommends libcurl4-openssl-dev libpng-dev libjpeg-dev libwebp-dev libzip-dev libonig-dev ca-certificates \
 && docker-php-ext-configure gd --with-jpeg --with-webp \
 && docker-php-ext-install pdo_mysql curl gd mbstring zip bcmath opcache \
 && a2enmod rewrite headers deflate expires \
 && apt-get clean && rm -rf /var/lib/apt/lists/*
# Speed: opcache + gzip + static asset caching
RUN { \
  echo 'opcache.enable=1'; \
  echo 'opcache.memory_consumption=128'; \
  echo 'opcache.interned_strings_buffer=16'; \
  echo 'opcache.max_accelerated_files=10000'; \
  echo 'opcache.validate_timestamps=0'; \
  echo 'realpath_cache_size=4096K'; \
  echo 'realpath_cache_ttl=600'; \
} > /usr/local/etc/php/conf.d/opcache.ini \
 && { \
  echo '<Directory /var/www/html>'; \
  echo '    AllowOverride All'; \
  echo '    Require all granted'; \
  echo '</Directory>'; \
  echo '<IfModule mod_deflate.c>'; \
  echo '    AddOutputFilterByType DEFLATE text/html text/plain text/css application/javascript application/json image/svg+xml'; \
  echo '</IfModule>'; \
  echo '<IfModule mod_expires.c>'; \
  echo '    ExpiresActive On'; \
  echo '    ExpiresByType image/png "access plus 30 days"'; \
  echo '    ExpiresByType image/jpeg "access plus 30 days"'; \
  echo '    ExpiresByType image/webp "access plus 30 days"'; \
  echo '    ExpiresByType image/svg+xml "access plus 30 days"'; \
  echo '    ExpiresByType text/css "access plus 7 days"'; \
  echo '    ExpiresByType application/javascript "access plus 7 days"'; \
  echo '</IfModule>'; \
} > /etc/apache2/conf-available/sft-speed.conf \
 && a2enconf sft-speed
COPY . /var/www/html/
RUN mkdir -p /var/www/html/uploads \
 && printf '<FilesMatch "\\.(php|phtml|phar)$">\\n    Require all denied\\n</FilesMatch>\\n' > /var/www/html/uploads/.htaccess \
 && chown -R www-data:www-data /var/www/html/uploads && sed -i 's/Listen 80/Listen ${PORT:-80}/' /etc/apache2/ports.conf || true
# Render injects $PORT; Apache must listen on it
CMD ["sh","-c","sed -i \"s/Listen .*/Listen ${PORT:-10000}/\" /etc/apache2/ports.conf && sed -i \"s/<VirtualHost \\*:.*>/<VirtualHost *:${PORT:-10000}>/\" /etc/apache2/sites-available/000-default.conf && apache2-foreground"]
