# Development / test image only. Mirrors the packages setup.sh installs on Ubuntu 24.04.
# The repository is bind-mounted at /usr/share/sonar_poller by dev/docker-compose.yml,
# so the branch that is checked out on the host is the code that runs.
FROM ubuntu:24.04

ENV DEBIAN_FRONTEND=noninteractive

RUN apt-get update \
    && apt-get install -y --no-install-recommends \
        ca-certificates composer fping git libcap2-bin libev-dev nginx openssl \
        php-pear php8.3-cli php8.3-common php8.3-curl php8.3-dev php8.3-fpm \
        php8.3-gmp php8.3-mbstring php8.3-sqlite3 php8.3-xml php8.3-zip \
        snmp supervisor unzip make gcc \
    && pecl channel-update pecl.php.net \
    && printf "\n" | pecl install ev \
    && echo "extension=ev.so" > /etc/php/8.3/mods-available/ev.ini \
    && phpenmod ev \
    && setcap cap_net_raw+ep /usr/bin/fping \
    && ln -sf /usr/bin/fping /usr/local/sbin/fping \
    && mkdir -p /run/php /var/www/.composer /var/www/.cache \
    && chown -R www-data:www-data /var/www \
    && git config --system --add safe.directory /usr/share/sonar_poller \
    && rm -rf /var/lib/apt/lists/*

COPY nginx.conf /etc/nginx/sites-available/default
COPY supervisord.conf /etc/supervisor/conf.d/sonar_poller_dev.conf
COPY entrypoint.sh /usr/local/bin/entrypoint.sh
RUN chmod +x /usr/local/bin/entrypoint.sh

WORKDIR /usr/share/sonar_poller
EXPOSE 80 443

ENTRYPOINT ["/usr/local/bin/entrypoint.sh"]
