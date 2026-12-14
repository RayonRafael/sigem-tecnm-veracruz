# Guía de Despliegue — SIGEM TecNM Veracruz

Este documento describe el procedimiento oficial para desplegar **SIGEM** en producción (**Render + TiDB Cloud Serverless**) y configurar el entorno local de desarrollo (**Laravel Herd + MySQL**).

---

## 1. Despliegue en Producción (Render + TiDB Cloud)

SIGEM se despliega mediante contenedor Docker (**Apache + PHP 8.4**) utilizando el Blueprint definido en [`render.yaml`](render.yaml) y conectado a **TiDB Cloud Serverless** (compatible con MySQL 8).

### Opción A — Render Blueprint (Recomendado)
1. Asegúrate de tener los cambios probados e integrados en la rama de producción (`main` / `deploy-render`).
2. Inicia sesión en [Render Dashboard](https://dashboard.render.com/).
3. Haz clic en **New + → Blueprint** y conecta el repositorio `sigem-tecnm-veracruz`.
4. Render detectará automáticamente [`render.yaml`](render.yaml) con:
   - **Runtime:** `docker` (`Dockerfile` con Apache + PHP 8.4 + `mod_brotli` / `mod_deflate`)
   - **Pre-deploy:** `php artisan migrate --force`
   - **Health check:** `GET /health` (verifica aplicación + `DB::select('SELECT 1')`)
5. Completa las variables secretas (`sync: false`) en **Render Dashboard → Environment** y aplica el despliegue.

### Variables de Entorno Requeridas en Render

| Variable | Valor / Descripción |
|---|---|
| `APP_ENV` | `production` |
| `APP_DEBUG` | `false` |
| `APP_KEY` | Clave `base64:...` generada con `php artisan key:generate --show` |
| `APP_URL` | `https://sigem-tecnm-veracruz-1.onrender.com` |
| `APP_TIMEZONE` | `America/Mexico_City` |
| `APP_LOCALE` | `es` |
| `DB_CONNECTION` | `mysql` |
| `DB_HOST` | Host del clúster TiDB Cloud Serverless |
| `DB_PORT` | `4000` (TiDB Cloud) |
| `DB_DATABASE` | Nombre de la base productiva en TiDB |
| `DB_USERNAME` | Usuario del clúster TiDB |
| `DB_PASSWORD` | Contraseña del clúster TiDB |
| `MYSQL_ATTR_SSL_CA` | `/etc/ssl/certs/ca-certificates.crt` |
| `SESSION_DRIVER` | `database` |
| `SESSION_SECURE_COOKIE` | `true` |
| `SESSION_ENCRYPT` | `true` |
| `SESSION_LIFETIME` | `30` |
| `CACHE_STORE` | `database` |
| `QUEUE_CONNECTION` | `sync` |
| `LOG_CHANNEL` | `stderr` |
| `LOG_LEVEL` | `warning` |
| `SENTRY_DSN` | *(Opcional, recomendado)* DSN del proyecto Laravel en [sentry.io](https://sentry.io) |
| `SENTRY_TRACES_SAMPLE_RATE` | `0.0` |

> **Nota sobre Render Free:**
> - El sistema de archivos del contenedor es efímero; sesiones, caché y datos viven en TiDB Cloud.
> - Las instancias gratuitas entran en reposo tras 15 minutos sin tráfico (cold start de ~30–50 s).
> - Render Free no incluye Cron Jobs ni Render Shell; la limpieza periódica (`activitylog:clean`, `auth:clear-resets`, `sigem:prune-db`) corre de forma no bloqueante en `docker/entrypoint.sh` al arrancar el contenedor.

---

## 2. Entorno Local de Desarrollo (Laravel Herd + MySQL)

### Requisitos
- **Laravel Herd** (PHP 8.4+) y Composer 2+
- **MySQL 8 / 9** local (por ejemplo DBngin en `127.0.0.1:3306`)
- **Node.js 20+** y npm (solo para compilar SCSS)

### Instalación paso a paso
1. Clonar repositorio e instalar dependencias:
   ```bash
   git clone <url-del-repositorio>
   cd sigem-tecnm-veracruz
   composer install
   npm install
   npm run build:css
   ```
2. Configurar `.env` a partir de `.env.example` y generar clave:
   ```bash
   cp .env.example .env
   php artisan key:generate
   ```
3. Configurar conexión MySQL en `.env` (`DB_CONNECTION=mysql`, `DB_HOST=127.0.0.1`, `DB_PORT=3306`, `DB_DATABASE=sigem_tecnm`) y crear también la base de pruebas `sigem_test`:
   ```sql
   CREATE DATABASE sigem_tecnm CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
   CREATE DATABASE sigem_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
   ```
4. Ejecutar migraciones y seeders de desarrollo:
   ```bash
   php artisan migrate --seed
   ```
   - `DatabaseSeeder` invoca `RolesAndPermissionsSeeder` y los catálogos/usuarios de prueba.
   - En `APP_ENV=production`, `DatabaseSeeder` se bloquea automáticamente por seguridad.
   - Si deseas definir contraseñas iniciales en desarrollo/staging, usa `SEED_ADMIN_PASSWORD` y `SEED_SERVICIO_PASSWORD` en `.env`.

---

## 3. Migraciones y Reglas de Seguridad

- Las migraciones corren automáticamente en producción en `preDeployCommand: php artisan migrate --force`.
- **Nunca** ejecutar `migrate:fresh` ni `migrate:reset` en producción.
- Toda nueva migración debe ser aditiva y probada primero contra MySQL local (`composer test:fast`).

---

## 4. Verificación Post-Deploy

1. Confirmar endpoint de salud:
   ```bash
   curl -i https://sigem-tecnm-veracruz-1.onrender.com/health
   ```
   Debe responder `200 OK` con `{"status":"ok","db":"ok"}`.
2. Validar inicio de sesión en `/admin/login` y `/servicio-social/login`.
3. Verificar contadores del Dashboard, descarga de un formato PDF oficial y exportación Excel.
4. Revisar **Render Dashboard → Logs** (sin excepciones PHP) y confirmar eventos en **Sentry** si `SENTRY_DSN` está configurado.
5. Para respaldos y rollback ante incidentes, consultar [`BACKUPS.md`](BACKUPS.md) y [`RUNBOOK.md`](RUNBOOK.md).
