FROM thecodingmachine/php:8.3-v4-fpm-node22 AS builder
ARG VERSION
ENV PHP_EXTENSION_GD=1

COPY . /var/www/html

USER root

RUN npm install \
    && npm run build

RUN composer install --no-scripts

RUN sed -i "s/^laF_version=.*/laF_version=${VERSION}/" .env

RUN tar \
    --exclude='./.github' \
    --exclude='./.git' \
    --exclude='./node_modules' \
    --exclude='./var/cache' \
    --exclude='./var/log' \
    -zcvf /artifact.tgz .


FROM erseco/alpine-php-webserver:3.25-php84@sha256:8767f5ac0c5fb1aac96e9b37210b44388d609cf134bc8fd5452b98e37dbe3c74
ARG VERSION

LABEL version="${VERSION}" \
    Maintainer="H2 invent GmbH" \
    Description="Docker Image for Open Datenschutzcenter" \
    org.opencontainers.version="${VERSION}" \
    org.opencontainers.image.title="Open Datenschutzcenter" \
    org.opencontainers.image.license="AGPLv3" \
    org.opencontainers.image.vendor="H2 invent GmbH" \
    org.opencontainers.image.authors="Andreas Holzmann <support@h2-invent.com>" \
    org.opencontainers.image.source="https://github.com/open-datenschutzcenter/open-datenschutzcenter" \
    org.opencontainers.image.documentation="https://open-datenschutzcenter.de" \
    org.opencontainers.image.url="https://open-datenschutzcenter.de"

USER root

RUN apk upgrade --no-cache \
    && apk add --no-cache supercronic php84-pcntl php84-posix php84-sockets php84-xmlwriter php84-xsl

COPY docker/image/distributed_cron.sh /distributed_cron.sh
COPY --chown=nobody:nobody docker/image/00-cron_create.sh /docker-entrypoint-init.d/00-cron_create.sh
COPY --chown=nobody:nobody docker/image/cron-run /etc/service/cron/run
COPY --chown=nobody:nobody docker/image/nginx.conf /etc/nginx/nginx.conf
COPY --chown=nobody:nobody docker/image/www.conf /etc/php84/php-fpm.d/www.conf
COPY --chown=nobody:nobody docker/image/custom.ini.tpl /etc/php84/conf.d/custom.ini.tpl

# Stop the build if a module is missing. Without xsl, for example, no e-mail can be sent.
RUN rm /docker-entrypoint-init.d/01-uname.sh \
    && chown nobody:nobody /etc/service/cron \
    && for module in curl dom gd intl mbstring pcntl pdo_mysql posix sockets sodium xmlwriter xsl zip "zend opcache"; do \
        php -m | grep -ix "$module" > /dev/null || { echo "Missing PHP module: $module"; exit 1; }; \
    done

RUN echo "# Docker Cron Jobs" > /var/crontab \
    && echo "SHELL=/bin/sh" >> /var/crontab \
    && echo "0 9 * * 1-5 /bin/sh /distributed_cron.sh 'data/cron_log' 'php /var/www/html/bin/console app:cron'" >> /var/crontab \
    && echo "" >> /var/crontab \
    && chown nobody:nobody /var/crontab

RUN echo "#!/bin/sh" > /docker-entrypoint-init.d/01-symfony.sh \
    && echo "php bin/console cache:clear" >> /docker-entrypoint-init.d/01-symfony.sh \
    && echo "php bin/console doc:mig:mig --no-interaction" >> /docker-entrypoint-init.d/01-symfony.sh \
    && echo "php bin/console cache:clear" >> /docker-entrypoint-init.d/01-symfony.sh \
    && chmod +x /docker-entrypoint-init.d/01-symfony.sh

USER nobody

COPY --from=builder /artifact.tgz artifact.tgz

RUN tar -zxvf artifact.tgz \
    && mkdir data \
    && mkdir -p var/log \
    && mkdir -p var/cache \
    && rm artifact.tgz

ENV nginx_root_directory=/var/www/html/public \
    nginx_fastcgi_read_timeout=100 \
    pm_mode=dynamic \
    pm_start_servers=20 \
    pm_min_spare_servers=10 \
    pm_max_spare_servers=20 \
    pm_max_requests=1000 \
    date_timezone=Europe/Berlin \
    intl_default_locale=de_DE \
    upload_max_filesize=10M
