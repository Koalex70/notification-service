#!/bin/sh
set -e

cd /var/www/html

if [ ! -f .env ]; then
    cp .env.example .env
fi

# Host-mounted .env often has localhost values; sync Docker Compose env into .env.
sync_env_var() {
    var_name="$1"
    var_value=$(printenv "$var_name" 2>/dev/null || true)

    if [ -z "$var_value" ]; then
        return 0
    fi

    if grep -q "^${var_name}=" .env 2>/dev/null; then
        sed -i "s|^${var_name}=.*|${var_name}=${var_value}|" .env
    else
        printf '%s=%s\n' "$var_name" "$var_value" >> .env
    fi
}

for var in \
    DB_CONNECTION DB_HOST DB_PORT DB_DATABASE DB_USERNAME DB_PASSWORD \
    REDIS_HOST REDIS_PORT CACHE_STORE QUEUE_CONNECTION IDEMPOTENCY_CACHE_STORE \
    RABBITMQ_HOST RABBITMQ_PORT RABBITMQ_USER RABBITMQ_PASSWORD RABBITMQ_VHOST RABBITMQ_QUEUE
do
    sync_env_var "$var"
done

if ! grep -q '^APP_KEY=base64:' .env 2>/dev/null; then
    php artisan key:generate --force --no-interaction
fi

echo "Waiting for PostgreSQL..."
until php -r "
    try {
        new PDO(
            'pgsql:host=' . getenv('DB_HOST') . ';port=' . getenv('DB_PORT') . ';dbname=' . getenv('DB_DATABASE'),
            getenv('DB_USERNAME'),
            getenv('DB_PASSWORD')
        );
        exit(0);
    } catch (Throwable \$e) {
        exit(1);
    }
" 2>/dev/null; do
    sleep 2
done

composer install --no-interaction --prefer-dist

php artisan config:clear --no-interaction

if [ "${RUN_MIGRATIONS:-true}" = "true" ]; then
    php artisan migrate --force --no-interaction
fi

exec "$@"
