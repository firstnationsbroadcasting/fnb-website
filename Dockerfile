# The official image supplies Drupal core and its matching vendor dependencies.
FROM drupal:11.4.11-apache@sha256:a418c4cd3941f2a31de8659a2a3da9657a29a1a871b078885b090cd482ce0764 AS runtime
USER root
RUN apt-get update && apt-get install -y --no-install-recommends libicu-dev mariadb-client ca-certificates curl openssl git python3 unzip awscli && rm -rf /var/lib/apt/lists/*
RUN docker-php-ext-install -j4 intl && mv /opt/drupal /app
ENV COMPOSER_ALLOW_SUPERUSER=1
WORKDIR /app
COPY composer.json composer.lock ./
# Existing image packages are retained; Composer adds the locked Drush tooling.
RUN composer install --no-dev --no-interaction --prefer-dist --optimize-autoloader && rm -rf /root/.cache/composer
COPY web/modules/custom/ web/modules/custom/
COPY web/themes/custom/ web/themes/custom/
COPY web/sites/default/settings.php web/sites/default/settings.php
COPY config/ config/
COPY build/ build/
COPY scripts/ scripts/
COPY docker/ docker/
RUN sh scripts/fetch-rds-ca
COPY docker/healthz.php web/healthz.php
COPY docs/ docs/
COPY deploy/ deploy/
# Git ignore rules belong to the checkout, not the runtime image.
COPY backup.sh restore.sh start.sh startup-site.sh shutdown-site.sh compose.yaml README.md Dockerfile .dockerignore ./
RUN chmod -R a+rX web/modules/custom web/themes/custom config build scripts docker docs deploy && chmod a+r web/sites/default/settings.php web/healthz.php composer.json composer.lock backup.sh restore.sh start.sh startup-site.sh shutdown-site.sh compose.yaml README.md Dockerfile .dockerignore && a2enmod rewrite headers proxy proxy_http ssl allowmethods && cp docker/apache.conf /etc/apache2/sites-available/000-default.conf && sed -i 's/Listen 80/Listen 8080/' /etc/apache2/ports.conf && mkdir -p web/sites/default/files /var/drupal/private /var/site-publish /tmp/apache2 && chown -R www-data:www-data web/sites/default/files /var/drupal/private /var/site-publish /tmp/apache2 && chmod +x scripts/*
ENV APACHE_RUN_DIR=/tmp/apache2 APACHE_PID_FILE=/tmp/apache2/apache2.pid APACHE_LOCK_DIR=/tmp/apache2 DRUPAL_PRIVATE_PATH=/var/drupal/private
USER www-data
EXPOSE 8080
CMD ["apache2-foreground"]
