# syntax=docker/dockerfile:1
FROM docker.io/library/php:8.4.29-fpm-alpine3.24@sha256:b17790ec7569d9df9ce72528112213ddb2fb2ee7710b09d5b766e6e1a26fd1eb

# Use signed Alpine modules of the same PHP patch with the pinned FPM binary.
RUN apk add --no-cache unzip php84-intl=8.4.29-r0 php84-pdo_mysql=8.4.29-r0 \
    && extension_dir="$(php-config --extension-dir)" \
    && for extension in intl pdo_mysql; do \
         test -r "/usr/lib/php84/modules/${extension}.so" \
         && ln -s "/usr/lib/php84/modules/${extension}.so" "${extension_dir}/${extension}.so" \
         && printf 'extension=%s.so\n' "$extension" > "$PHP_INI_DIR/conf.d/zz-suscripciones-$extension.ini" || exit 1; \
       done \
    && php -r 'if (PHP_VERSION !== "8.4.29") exit(1); foreach (["intl","pdo_mysql","pdo_sqlite","Zend OPcache"] as $e) { if (!extension_loaded($e)) exit(2); }'

ADD --checksum=sha256:564e8ef1c09f08d3e3244b652e61379ee5153a8ea014debce0490ac9f81ec8de https://getcomposer.org/download/2.11.4/composer.phar /usr/local/bin/composer
RUN chmod 0755 /usr/local/bin/composer

WORKDIR /app
RUN mkdir -p vendor bootstrap/cache storage/app/private storage/app/public \
      storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs \
    && chown -R www-data:www-data vendor bootstrap/cache storage
