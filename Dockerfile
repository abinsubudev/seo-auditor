# The public server. Lighthouse needs Chrome, which is too heavy for a small one, so it is not in here.
FROM php:8.4-apache

ENV PORT=10000 AUDITS_PER_HOUR=10
COPY . /app

RUN mv "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini" \
 && sed -ri 's!Listen 80$!Listen ${PORT}!' /etc/apache2/ports.conf \
 && sed -ri -e 's!:80>!:${PORT}>!' -e 's!/var/www/html!/app/public!' /etc/apache2/sites-available/000-default.conf \
 && printf 'ServerName localhost\nServerTokens Prod\n<Directory /app/public>\n    Require all granted\n    Options -Indexes\n</Directory>\n<IfModule mpm_prefork_module>\n    StartServers 2\n    MaxRequestWorkers 12\n</IfModule>\n' > /etc/apache2/conf-available/app.conf \
 && a2enconf app
