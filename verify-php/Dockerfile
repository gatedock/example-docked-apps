FROM php:8.3-cli-alpine
WORKDIR /app
COPY index.php /app/index.php
COPY src /app/src
EXPOSE 8094
CMD ["php", "-S", "0.0.0.0:8094", "index.php"]
