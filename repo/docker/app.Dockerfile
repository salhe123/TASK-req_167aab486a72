FROM php:8.4-fpm-bookworm

ARG WWW_UID=33
ARG WWW_GID=33

RUN apt-get update && apt-get install -y --no-install-recommends \
      git \
      unzip \
      zip \
      curl \
      ca-certificates \
      libpq-dev \
      libzip-dev \
      libicu-dev \
      libonig-dev \
      libpng-dev \
      libjpeg-dev \
      libfreetype6-dev \
      libwebp-dev \
      gnupg \
 && rm -rf /var/lib/apt/lists/*

# The db image runs Postgres 16; bookworm's default postgresql-client is 15,
# which refuses to pg_dump a 16 server (version mismatch). Pull the real
# postgresql-client-16 from the PGDG apt repo so dump/restore match.
RUN install -d /usr/share/postgresql-common/pgdg \
 && curl -fsSL https://www.postgresql.org/media/keys/ACCC4CF8.asc \
      -o /usr/share/postgresql-common/pgdg/apt.postgresql.org.asc \
 && . /etc/os-release \
 && echo "deb [signed-by=/usr/share/postgresql-common/pgdg/apt.postgresql.org.asc] https://apt.postgresql.org/pub/repos/apt ${VERSION_CODENAME}-pgdg main" \
      > /etc/apt/sources.list.d/pgdg.list \
 && apt-get update \
 && apt-get install -y --no-install-recommends postgresql-client-16 \
 && rm -rf /var/lib/apt/lists/*

RUN docker-php-ext-configure gd --with-freetype --with-jpeg --with-webp \
 && docker-php-ext-install -j$(nproc) \
      pdo_pgsql \
      pgsql \
      zip \
      intl \
      gd \
      bcmath \
      opcache

RUN pecl install redis && docker-php-ext-enable redis \
 && pecl install pcov && docker-php-ext-enable pcov

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

RUN curl -fsSL https://deb.nodesource.com/setup_20.x | bash - \
 && apt-get install -y --no-install-recommends nodejs \
 && rm -rf /var/lib/apt/lists/*

RUN groupmod -o -g ${WWW_GID} www-data \
 && usermod  -o -u ${WWW_UID} -g www-data www-data

WORKDIR /var/www/html

COPY docker/php/php.ini /usr/local/etc/php/conf.d/zz-lexroute.ini

RUN chown -R www-data:www-data /var/www/html

USER www-data

EXPOSE 9000

CMD ["php-fpm", "-F"]
