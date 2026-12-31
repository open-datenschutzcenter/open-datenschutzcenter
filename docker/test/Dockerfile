# Only for trying out a branch with test data, never for production.
FROM thecodingmachine/php:8.3-v4-cli-node22
ENV PHP_EXTENSION_INTL=1 PHP_EXTENSION_GD=1 PHP_EXTENSION_XSL=1 PHP_EXTENSION_PDO_MYSQL=1 COMPOSER_ALLOW_SUPERUSER=1
USER root
WORKDIR /var/www/html
COPY package.json package-lock.json composer.json composer.lock ./
RUN npm ci --no-audit --no-fund \
    && composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction
COPY . .
RUN npm run build \
    && composer dump-autoload --no-dev --optimize \
    && rm -rf node_modules
CMD ["sh", "docker/test/start.sh"]
