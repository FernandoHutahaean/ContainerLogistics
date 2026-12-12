#!/usr/bin/env bash
set -e

export PORT="${PORT:-8080}"
envsubst '${PORT}' < /var/www/html/docker/nginx.conf.template > /etc/nginx/nginx.conf

mkdir -p /var/www/html/storage/app/public \
    /var/www/html/storage/framework/cache \
    /var/www/html/storage/framework/sessions \
    /var/www/html/storage/framework/views \
    /var/www/html/storage/logs \
    /var/www/html/bootstrap/cache

chown -R www-data:www-data /var/www/html/storage /var/www/html/bootstrap/cache

php /var/www/html/artisan storage:link --force || true
php /var/www/html/artisan package:discover --ansi || true
php /var/www/html/artisan migrate --force

# Seed initial operational accounts & Jawa-Sumatra corridor data only if database is empty
USER_COUNT=$(php -r '
require "/var/www/html/vendor/autoload.php";
$app = require "/var/www/html/bootstrap/app.php";
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
echo \App\Models\User::query()->count();
' 2>/dev/null || echo "0")

if [ "${USER_COUNT}" = "0" ]; then
    echo "Database empty — seeding initial PJL accounts & Jawa-Sumatra corridor demo..."
    php /var/www/html/artisan db:seed --force || true
    php /var/www/html/artisan db:seed --class=IndonesiaCorridorDemoSeeder --force || true
fi

php /var/www/html/artisan config:cache || true
php /var/www/html/artisan route:cache || true
php /var/www/html/artisan view:cache || true

exec /usr/bin/supervisord -c /etc/supervisor/conf.d/supervisord.conf
