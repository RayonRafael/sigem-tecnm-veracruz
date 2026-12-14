<p align="center">
  <img src="public/images/sigem-logo.svg" alt="SIGEM Logo" width="280">
</p>

# SIGEM — Sistema de Gestión de Equipos y Materiales

![CI](https://github.com/RayonRafael/sigem-tecnm-veracruz/actions/workflows/ci.yml/badge.svg)

Sistema integral para el control de inventario, gestión de préstamos, rentas y seguimiento de mantenimiento para el equipamiento del **TecNM Campus Veracruz**. El sistema centraliza la operación de activos y proporciona interfaces distintas para administradores y prestadores de servicio social.

- **Estado del proyecto:** Producción (TecNM Campus Veracruz — 550+ equipos activos)
- **Producción:** [https://sigem-tecnm-veracruz-1.onrender.com](https://sigem-tecnm-veracruz-1.onrender.com)
- **Ramas del repositorio:** `main` / `deploy-render` (producción), `refactor` (desarrollo)
- **Guía de despliegue:** ver [DEPLOY.md](DEPLOY.md)
- **Respaldos y recuperación:** ver [BACKUPS.md](BACKUPS.md)
- **Runbook de rollback e incidentes:** ver [RUNBOOK.md](RUNBOOK.md)

---

## Stack Tecnológico

- **Framework:** Laravel 12 (PHP 8.2+)
- **Panel Administrativo:** Filament v3.3
- **Roles y Permisos:** Spatie Laravel Permission
- **Auditoría y Bitácora:** Spatie ActivityLog
- **Frontend y Diseño:** Blade + SCSS modular + Tailwind CSS
- **Bases de Datos:** TiDB Cloud / MySQL 8+ (Producción y Testing automatizado) / SQLite (Desarrollo local y fallback rápido de tests)
- **Contenedor y Despliegue:** Docker en Render (Apache + PHP 8.4)

---

## Requisitos Previos

- PHP 8.2 o superior (con extensiones `pdo_mysql`, `pdo_sqlite`, `zip`, `intl`, `gd`)
- Composer 2+
- Node.js 18+ y npm
- MySQL 8 o SQLite

---

## Instalación y Configuración Local

1. **Clonar el repositorio:**
   ```bash
   git clone <url-del-repositorio>
   cd sigem-tecnm-veracruz
   ```

2. **Instalar dependencias de PHP:**
   ```bash
   composer install
   ```

3. **Configurar el entorno:**
   ```bash
   cp .env.example .env
   php artisan key:generate
   ```

4. **Configurar la base de datos en `.env`:**
   Para SQLite:
   ```env
   DB_CONNECTION=sqlite
   ```
   O para MySQL:
   ```env
   DB_CONNECTION=mysql
   DB_HOST=127.0.0.1
   DB_PORT=3306
   DB_DATABASE=sigem_db
   DB_USERNAME=tu_usuario
   DB_PASSWORD=tu_password
   ```

5. **Ejecutar migraciones y sembrar base de datos:**
   ```bash
   php artisan migrate --seed
   ```

6. **Instalar dependencias y compilar assets:**
   ```bash
   npm install
   npm run build:css
   ```

7. **Iniciar servidor local:**
   ```bash
   php artisan serve
   ```

---

## Suite de Pruebas Automatizadas

El proyecto cuenta con una cobertura integral de pruebas de integración, seguridad, arquitectura y regresión visual:
- **787+ tests automatizados (6,412+ assertions)** ejecutados por defecto sobre **MySQL** (`sigem_test`, mismo motor compatible con TiDB Cloud en producción, y servicio `mysql:8.0` en GitHub Actions CI) con `BCRYPT_ROUNDS=4` en `phpunit.xml`.
- **Sistema auditado integralmente:** 7 auditorías técnicas + auditoría visual completadas (**123+ hallazgos corregidos** en seguridad, flujos E2E, integridad referencial, rendimiento, PDFs oficiales y UX).
- **Formatos PDF oficiales:** 5 formatos institucionales del TecNM Campus Veracruz (Acta de Entrega, Orden de Trabajo, Lista de Verificación, Trámite de Baja y Cambio de Área).
- **44 capturas de regresión visual BackstopJS** (22 escenarios × escritorio `1366×900` y móvil `390×844`).
- Cobertura de flujos críticos:
  - Autenticación, políticas granulares y aislamiento de paneles (Admin vs Servicio Social).
  - Seguridad (XSS, CSV Formula Injection, bloqueo de usuarios inactivos, políticas globales de contraseñas).
  - Flujo de bajas y reactivación de inventario con historial atómico.
  - Flujo de cambios de área (solicitud por servicio social, aprobación/rechazo por administrador).
  - Registro masivo (`MultiRegistro`) con generación única de códigos transaccional con reintentos.
  - Autorización y ciclo de vida de Solicitudes y Mantenimientos.
  - 29 Nuevos Reportes + 6 Reportes Principales + Formatos Institucionales PDF + exportación XLSX/CSV.
  - Paleta de comandos con tolerancia a acentos y navegación rápida.
  - Catálogos en modo solo lectura para roles restringidos.

#### Preparación y ejecución en MySQL (default)
1. Asegúrate de tener MySQL corriendo localmente (por ejemplo con DBngin en `127.0.0.1:3306`) y crea una base dedicada **separada** de desarrollo (una sola vez):
   ```sql
   CREATE DATABASE sigem_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
   ```
2. Ejecuta toda la suite de pruebas PHP sobre MySQL:
   ```bash
   # Ejecución secuencial estándar
   php artisan test

   # Ejecución paralela rápida con ParaTest (4 procesos con bases aisladas sigem_test_test_1..4)
   composer test:fast
   ```

#### Fallback rápido en SQLite (sin MySQL local)
Si necesitas ejecutar pruebas en un entorno sin servidor MySQL activo, puedes sobrescribir las variables de conexión en tiempo de ejecución:
```bash
# Linux / macOS / Git Bash
DB_CONNECTION=sqlite DB_DATABASE=:memory: php artisan test
```
```powershell
# Windows PowerShell
$env:DB_CONNECTION='sqlite'; $env:DB_DATABASE=':memory:'; php artisan test
```

Para ejecutar las pruebas de regresión visual (con el servidor local activo en `127.0.0.1:8010`):
```bash
npx backstop test
```

Para el procedimiento oficial de respaldos y pruebas mensuales de restauración en TiDB Cloud, consulta [BACKUPS.md](BACKUPS.md).

---

## Usuarios de Prueba (Seeders)

El sistema cuenta con dos paneles aislados con autenticación nativa de Filament:

| Rol | URL de Acceso | Correo | Contraseña |
|---|---|---|---|
| **Administrador** | `/admin/login` | `admin@tecnm.edu.mx` | `admin123` |
| **Servicio Social** | `/servicio-social/login` | `servicio@tecnm.edu.mx` | `servicio123` |

---

## Estructura del Proyecto

| Directorio | Descripción |
|---|---|
| `app/Models/` | Modelos Eloquent con transacciones atómicas de base de datos (`DB::transaction`). |
| `app/Enums/` | `RoleEnum`, `EstadoInventario`, `EstadoRegistroInventario`, `EstadoMantenimiento`, `EstadoSolicitud` (valores canónicos y `normalize()`). |
| `app/Policies/` | Políticas de acceso basadas en permisos granulares de Spatie. |
| `app/Filament/Resources/` | Resources y Schemas modulares del Panel Admin (acceso total). |
| `app/Filament/ServicioSocial/` | Resources y páginas del Panel Servicio Social (supervisión y lectura). |
| `app/Filament/Concerns/` | Traits compartidos (`ConSlideOver`, `ConModalesBajaCambio`, `ConCatalogoSoloLectura`). |
| `app/Observers/` | Observers de inventario y mantenimientos con control atómico de stock y estados. |
| `app/Support/` | Helpers desacoplados (`UbicacionHelper`, `SigemReportExporter`, `SigemExcelExporter`, `SigemPdfGenerator`). |
| `resources/views/` | Vistas Blade para Landing Page (optimizada WebP y Google Fonts asíncrono) y errores. |
| `public/css/` | SCSS modular (`sigem-theme.scss`) compilado a `sigem-theme.css`. |
| `database/migrations/` | Migraciones con índices de optimización (`tipo_propiedad`, `id_usuario_baja`, compuestos). |

---

## Roles y Autorización (Spatie)

- Verificaciones basadas en permisos específicos (`hasPermissionTo()`) en combinación con `RoleEnum`, sembrados mediante `RolesAndPermissionsSeeder`.
- **Administrador:** Cuenta con permisos totales y el permiso global de panel `access_admin_panel`. Autoriza solicitudes, aprueba bajas, traslados y administra usuarios.
- **Servicio Social:** Cuenta con `access_servicio_social_panel`. Permisos enfocados en registro rápido, visualización controlada y solicitud de bajas/traslados sujetas a aprobación.
- Toda la actividad administrativa y operativa se registra de forma transparente mediante **Spatie ActivityLog**.

---

## Despliegue en Producción (Render)

El despliegue está configurado mediante `Dockerfile` sobre Apache + PHP 8.4:
- Extensiones instaladas: `pdo_sqlite`, `pdo_mysql`, `zip`, `intl`, `gd`, `opcache`.
- Cachés generadas en tiempo de arranque (runtime CMD):
  - `php artisan config:cache`
  - `php artisan route:cache`
  - `php artisan view:cache`
  - `php artisan icons:cache`
- Variables de entorno configuradas en Render Dashboard:
  - `APP_ENV=production`
  - `APP_KEY=base64:...`
  - `APP_URL=https://sigem-tecnm-veracruz-1.onrender.com`
  - `DB_CONNECTION=mysql` (TiDB Cloud Serverless)
  - `PORT=10000` (Apache se ajusta automáticamente al puerto asignado)
- **Cabeceras de seguridad HTTP verificadas activas en producción** (`public/.htaccess` + `docker/apache-security.conf`):
  - `X-Frame-Options: SAMEORIGIN`
  - `X-Content-Type-Options: nosniff`
  - `Referrer-Policy: strict-origin-when-cross-origin`
  - `Permissions-Policy: camera=(), microphone=(), geolocation=()`
  - `Strict-Transport-Security: max-age=31536000; includeSubDomains`
  - `ServerTokens Prod` / `ServerSignature Off` / `expose_php = Off`
- **Monitoreo de errores (Sentry):** integrado vía `sentry/sentry-laravel` (`config/sentry.php` y `bootstrap/app.php`); se activa automáticamente al configurar `SENTRY_DSN` en Render y es inactivo en local cuando está vacío.
- **Limpieza periódica de BD (`docker/entrypoint.sh` + `routes/console.php`)**: en Render Free (sin Cron Jobs dedicados), el contenedor ejecuta de forma no bloqueante al arrancar `activitylog:clean` (retención 30 días), `auth:clear-resets`, `sigem:prune-db` (poda de `sessions` y `cache` expirados) y `schedule:run`.
- **Recuperación de contraseña (`passwordReset()`)**: desactivada mientras no existan credenciales SMTP en Render (ver instrucciones de activación en [BACKUPS.md](BACKUPS.md)).

---

## Convenciones de Base de Datos y Mantenimiento (BD-07 / BD-08)

### Convención de llaves primarias y foráneas (`id_*` vs `*_id`)
El esquema histórico de SIGEM convive con dos estilos de nombrado que **NO deben renombrarse en producción** para preservar compatibilidad con datos reales en TiDB/MySQL y migraciones ya ejecutadas:
- **Esquema legado / principal (`id_*`)**: tablas originales como `inventario.id_inventario`, `departamento.id_departamento`, `area.id_area`, `material.id_producto`, `receptor.id_receptor`, `proveedor.id_proveedor`, `solicitud.id_solicitud`, `mantenimiento.id_mantenimiento` y sus llaves foráneas iniciales (`id_producto`, `id_usuario`, `id_receptor`, `id_proveedor`, `id_departamento`, `id_area`, `id_usuario_baja`).
- **Esquema extendido Laravel (`*_id`)**: tablas y columnas agregadas posteriormente siguiendo convención estándar de Laravel (`users.id`, `salones.id`, `inventario.departamento_id`, `inventario.area_id`, `inventario.salon_id`, `salones.area_id`).
- **Regla para nuevas tablas/columnas**: usar convención estándar Laravel (`id` como PK y `<entidad>_id` como FK), sin alterar nombres históricos existentes.

### Buenas prácticas para futuras migraciones de datos
- Al migrar o transformar registros masivamente en producción (550+ equipos), procesar siempre en lotes con `chunkById(200)` dentro de transacciones acotadas para evitar picos de memoria y bloqueos prolongados en TiDB.
- El análisis estático (`phpstan.neon`) mantiene supresiones puntuales heredadas de macros de Filament/Livewire; cualquier retiro futuro debe validarse módulo por módulo.
