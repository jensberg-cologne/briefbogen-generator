FROM php:8.4-apache

# Systemwerkzeuge und PHP-Erweiterungen (mPDF: gd, mbstring; PHPWord: zip, xml; SQLite; cURL für Gotenberg)
RUN apt-get update \
    && apt-get install -y --no-install-recommends \
        libcurl4-openssl-dev \
        libzip-dev \
        libpng-dev \
        libjpeg-dev \
        libfreetype6-dev \
        libonig-dev \
        libxml2-dev \
        libsqlite3-dev \
        unzip \
        poppler-utils \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install curl zip gd mbstring xml pdo_sqlite \
    && rm -rf /var/lib/apt/lists/*

# Composer (nur im Build, für mPDF und PHPWord)
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

# PHP-Einstellungen
RUN printf "upload_max_filesize=20M\npost_max_size=25M\nmemory_limit=256M\nexpose_php=Off\n" \
    > /usr/local/etc/php/conf.d/app.ini

# PHP-Dokumentwurzel auf den Projektordner public setzen
ENV APACHE_DOCUMENT_ROOT=/var/www/html/public
RUN sed -ri 's!/var/www/html!${APACHE_DOCUMENT_ROOT}!g' \
        /etc/apache2/sites-available/000-default.conf \
        /etc/apache2/apache2.conf \
    && a2enmod headers

WORKDIR /var/www/html

# Abhängigkeiten zuerst (Docker-Layer-Cache)
COPY composer.json /var/www/html/composer.json
RUN composer install --no-dev --no-interaction --prefer-dist --optimize-autoloader

# App-Dateien in die Verzeichnisstruktur kopieren, die der PHP-Code erwartet
COPY public/ /var/www/html/public/
COPY src/ /var/www/html/src/
COPY storage/templates/ /var/www/html/storage/templates/

# Laufzeitverzeichnisse (SQLite-Datenbank, temporäre Ausgaben) – per Volume persistent
RUN mkdir -p /var/www/html/storage/output /var/www/html/data/logos /tmp/mpdf \
    && chown -R www-data:www-data /var/www/html/storage /var/www/html/data /tmp/mpdf \
    && find /var/www/html -type d -exec chmod 755 {} \; \
    && find /var/www/html -type f -exec chmod 644 {} \; \
    && chmod 775 /var/www/html/storage/output /var/www/html/data

# Apache gibt Port 80 des Containers weiter.
EXPOSE 80
