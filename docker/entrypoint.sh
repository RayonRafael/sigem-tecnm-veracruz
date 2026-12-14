#!/bin/sh
set -e

PORT="${PORT:-10000}"

# Configuración idempotente del puerto Apache (DEV-04)
cat > /etc/apache2/ports.conf <<EOF
Listen ${PORT}

<IfModule ssl_module>
    Listen 443
</IfModule>

<IfModule mod_gnutls.c>
    Listen 443
</IfModule>
EOF

sed -ri "s/<VirtualHost \*:[0-9]+>/<VirtualHost *:${PORT}>/g" /etc/apache2/sites-available/000-default.conf

# Generar cachés de producción en runtime (las migraciones corren en preDeployCommand)
php artisan config:cache
php artisan route:cache
php artisan view:cache
php artisan icons:cache

# Limpieza no bloqueante al arrancar contenedor (alternativa compatible con Render Free)
(
    php artisan activitylog:clean --no-interaction >/dev/null 2>&1 || true
    php artisan auth:clear-resets --no-interaction >/dev/null 2>&1 || true
    php artisan sigem:prune-db --no-interaction >/dev/null 2>&1 || true
    php artisan schedule:run --no-interaction >/dev/null 2>&1 || true
) &

exec apache2-foreground
