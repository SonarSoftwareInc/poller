#!/bin/bash
set -e

cd /usr/share/sonar_poller

# Same steps setup.sh performs after cloning.
cp ssl/self-signed.conf /etc/nginx/snippets/self-signed.conf
git describe --tags > version 2>/dev/null || echo "dev" > version
composer install --no-interaction --no-progress
touch permanent_config/database logs/poller.log
chmod -R a+rwX permanent_config logs

# Pass the rig's environment through to php-fpm so the web UI sees the same settings as the poller.
sed -i 's/^;\?clear_env.*/clear_env = no/' /etc/php/8.3/fpm/pool.d/www.conf

exec /usr/bin/supervisord -n -c /etc/supervisor/supervisord.conf
