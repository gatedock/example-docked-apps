FROM php:8.3-cli-alpine
RUN apk add --no-cache curl
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-interaction --prefer-dist --optimize-autoloader
COPY public /app/public
COPY src /app/src
ENV GATEDOCK_JWKS_CACHE=/tmp/gatedock-jwks.json
EXPOSE 8094
CMD ["php", "-S", "0.0.0.0:8094", "-t", "public", "public/index.php"]
