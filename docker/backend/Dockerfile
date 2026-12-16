FROM php:8.4-cli

RUN apt-get update \
    && apt-get install -y --no-install-recommends git unzip libzip-dev libicu-dev curl \
    && docker-php-ext-install zip intl opcache \
    && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

RUN curl -sS https://get.symfony.com/cli/installer | bash \
    && mv /root/.config/symfony-cli/bin/symfony /usr/local/bin/symfony

WORKDIR /app

EXPOSE 8000

# Install deps on start (vendor lives in the bind mount), then run the Symfony local server.
CMD ["sh", "-c", "composer install --no-interaction && symfony server:start --no-tls --port=8000 --listen-ip=0.0.0.0 --allow-all-ip"]
