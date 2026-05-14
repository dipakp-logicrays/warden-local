FROM php:8.4-apache-bookworm

RUN apt-get update \
    && apt-get install -y --no-install-recommends curl ca-certificates \
    && docker-php-ext-install mysqli \
    && rm -rf /var/lib/apt/lists/*

# Remap www-data to UID 1000 / GID 1000 so Apache workers can read host-mounted
# files (composer.lock, app/etc/env.php, .git/HEAD) which are owned by the host
# user (UID 1000) with mode 660.
RUN usermod -u 1000 www-data \
    && groupmod -g 1000 www-data

# Allow .htaccess directives in the docroot so we can configure ErrorDocument
# (404 → /404.php) and lock down partial includes.
RUN sed -i 's|AllowOverride None|AllowOverride All|g' /etc/apache2/apache2.conf

# Apache default DocumentRoot is /var/www/html — already serves on port 80.
# index.php is enabled by default in php-apache images.
