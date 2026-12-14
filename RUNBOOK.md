# Runbook Operativo y Rollback de Producción — SIGEM

Guía de respuesta rápida ante incidentes de despliegue, migraciones, caídas de servicio o corrupción de datos en producción (**Render + TiDB Cloud Serverless**, TecNM Campus Veracruz).

- **URL de producción:** `https://sigem-tecnm-veracruz-1.onrender.com`
- **Health check oficial:** `GET https://sigem-tecnm-veracruz-1.onrender.com/health` (valida aplicación + `DB::select('SELECT 1')`)
- **Rama productiva:** `deploy-render` (desarrollo: `refactor`)
- **Respaldos y restauración de BD:** ver [BACKUPS.md](BACKUPS.md)

> **Regla crítica:** En producción **NUNCA** ejecutar `php artisan migrate:fresh`, `php artisan migrate:reset` ni `DROP TABLE` manuales. Ante cualquier duda, restaurar primero a un clúster temporal o hacer rollback del deploy.

---

## Matriz rápida de incidentes

| Situación | Severidad | Acción primaria | Tiempo esperado |
|---|---|---|---|
| **1. Deploy falló (build error)** | Baja (sin downtime) | Revertir commit / redeploy del último build estable | **2 – 5 min** |
| **2. Migración falló en producción** | Media-Alta | Conservar deploy previo o revertir deploy + migración correctiva | **5 – 15 min** |
| **3. Aplicación caída (`HTTP 500`)** | Alta | Revisar Logs, `/health`, estado TiDB y reiniciar/rollback | **5 – 15 min** |
| **4. Datos corruptos / borrado masivo** | Crítica | Restaurar snapshot TiDB Cloud a nuevo clúster ([BACKUPS.md](BACKUPS.md)) | **1 – 4 horas** |

---

## Situación 1: Deploy falló (Render build error)

**Síntoma:** El build de Docker (`Dockerfile`) falla durante `composer install`, `php artisan filament:assets` o empaquetado de imagen. Render mantiene automáticamente arriba la versión anterior, pero el nuevo despliegue quedó en estado **Build Failed**. *(El CSS `public/css/sigem-theme.css` se compila localmente antes del push, no dentro de Docker).*

**Tiempo esperado:** 2 – 5 minutos.

### Procedimiento
1. Abrir **Render Dashboard → Web Service (`sigem-tecnm-veracruz`) → Events / Logs**.
2. Identificar el paso exacto que falló en el build log (dependencia Composer/NPM, error de sintaxis PHP/SCSS o timeout de red).
3. Si el servicio necesita redeploy limpio del último estado funcional:
   - En **Events**, ubicar el último deploy con estado **Live** previo al incidente.
   - Seleccionar **Rollback to this deploy** (o **Manual Deploy → Deploy latest commit** tras revertir en Git).
4. En Git, corregir o revertir el commit defectuoso en rama `refactor` antes de volver a integrar a `deploy-render`:
   ```bash
   git revert <commit-defectuoso>
   ```
5. Verificar que `GET https://sigem-tecnm-veracruz-1.onrender.com/health` responde `200 OK` y que `/admin/login` carga normalmente.

---

## Situación 2: Migración falló en producción

**Síntoma:** El build terminó, pero el paso `preDeployCommand: php artisan migrate --force` (definido en `render.yaml`) falló con un error SQL (por ejemplo, `Error 1553`, llave duplicada o restricción de FK) o una migración aplicada rompió compatibilidad con el código en ejecución.

**Tiempo esperado:** 5 – 15 minutos.

### Escenario 2A — `preDeployCommand` falló antes de activar la nueva versión
Render **aborta el switch de tráfico** y mantiene activa la versión anterior.
1. Inspeccionar el mensaje SQL exacto en **Render Dashboard → Logs** del deploy fallido.
2. Verificar en TiDB Cloud si la migración fallida dejó cambios parciales (las sentencias DDL en MySQL/TiDB hacen commit implícito; revisar `SELECT * FROM migrations ORDER BY id DESC LIMIT 10;`).
3. Si se requiere volver a desplegar el código anterior limpio, hacer **Rollback to this deploy** en Render (o `git revert` del commit que introdujo la migración).
4. Reproducir la migración localmente sobre MySQL (`sigem_test`) con `php artisan test` antes de reintentar el despliegue.

### Escenario 2B — La migración ya se registró en `migrations` y causó errores
> **Nota (Render Free):** El plan gratuito de Render **no ofrece acceso a consola interactiva**. El rollback se realiza desde Render Dashboard y/o con una migración correctiva aditiva en Git.

1. Ejecutar inmediatamente **Events → Rollback to this deploy** en **Render Dashboard** hacia el último deploy estable previo a la migración.
2. Si la migración fue aditiva (índices o columnas nuevas), el código anterior seguirá operando normalmente; posteriormente, preparar una migración correctiva en `refactor`, validarla en MySQL (`composer test:fast`) y desplegarla.
3. Verificar `GET /health` (`200 OK` con `{"status":"ok","db":"ok"}`), conteo de registros en `inventario` y acceso a `/admin` y `/servicio-social`.
4. Si la migración alteró datos inesperadamente sin reversión simple, escalar a **Situación 4 (Datos corruptos)**.

---

## Situación 3: Aplicación caída (`HTTP 500` o timeout)

**Síntoma:** Los usuarios reportan error `500`, pantalla blanca, timeouts al iniciar sesión o alertas de monitoreo.

**Tiempo esperado:** 5 – 15 minutos.

### Procedimiento de diagnóstico y recuperación
1. **Verificar endpoint de salud (`/health`):**
   ```bash
   curl -i https://sigem-tecnm-veracruz-1.onrender.com/health
   ```
   - `200 OK` con `{"status":"ok","db":"ok"}`: aplicación y BD responden; el fallo es puntual en una vista/controlador.
   - `500` / `503`: fallo de conexión a TiDB Cloud, caché corrupta o variables de entorno faltantes.
   - `502` / `504`: contenedor reiniciándose, cold-start del plan free de Render o agotamiento de memoria.
2. **Revisar logs en Render Dashboard y Sentry:**
   - Abrir **Render Dashboard → Logs** (canal `stderr`, nivel `warning`/`error`) y el panel de **Sentry** (si `SENTRY_DSN` está configurado) para ver el stack trace y el usuario afectado.
   - Buscar la excepción PHP exacta (`SQLSTATE`, `ViewException`, `Undefined`, `Memory exhausted`).
3. **Verificar conexión y estado de TiDB Cloud:**
   - Entrar a [TiDB Cloud Console](https://tidbcloud.com/) y comprobar que el clúster esté **Available** (sin pausa por cuota/inactividad ni error TLS/CA).
   - Validar en **Render Dashboard → Environment** que sigan intactas `APP_KEY`, `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` y `MYSQL_ATTR_SSL_CA`.
4. **Limpiar cachés o reiniciar servicio en Render:**
   - Usar **Manual Deploy → Clear build cache & deploy** o **Restart service** en Render Dashboard.
   - Si el error inició inmediatamente después de un deploy reciente, ejecutar **Events → Rollback to this deploy** sin esperar al diagnóstico profundo.
5. **Validar recuperación:** probar login en `/admin/login`, `/servicio-social/login`, dashboard principal y una tabla de inventario.

---

## Situación 4: Datos corruptos o pérdida accidental

**Síntoma:** Registros borrados masivamente, actualización incorrecta sin reversión posible o inconsistencia severa en `inventario`, `solicitud`, `mantenimiento` o `historial_estados`.

**Tiempo estimado:** 1 – 4 horas.

### Procedimiento
1. **Contener el daño inmediatamente:** suspender operaciones de escritura (notificar a administradores y servicio social; en Render Dashboard usar **Settings → Suspend Web Service** o escalar temporalmente a 0 instancias mientras se restaura).
2. **Ejecutar restauración segura en clúster nuevo** siguiendo paso a paso la **Sección 3 (Opción A — Restore to a new cluster)** de [BACKUPS.md](BACKUPS.md).
3. **Validar integridad en el clúster restaurado** antes de conmutar producción:
   ```sql
   SELECT COUNT(*) AS total_equipos FROM inventario WHERE deleted_at IS NULL;
   SELECT COUNT(*) AS total_usuarios FROM users WHERE activo = 1;
   SELECT COUNT(*) AS total_solicitudes FROM solicitud;
   SELECT COUNT(*) AS total_mantenimientos FROM mantenimiento;
   SELECT MAX(created_at) AS ultimo_registro FROM inventario;
   ```
4. **Conmutar producción:** actualizar variables `DB_*` en **Render Dashboard → Environment** apuntando al clúster restaurado y realizar redeploy.
5. **Confirmar operación normal** en `/health`, dashboard, inventario y reportes, y conservar el clúster dañado al menos 48 horas para auditoría forense antes de eliminarlo.

---

## Contactos y responsables

| Rol | Responsabilidad | Canal / Acceso |
|---|---|---|
| **Responsable Técnico / Desarrollador SIGEM** | Diagnóstico de logs, rollback en Render, hotfixes en Git y validación de migraciones | Repositorio GitHub (`RayonRafael/sigem-tecnm-veracruz`), Render Dashboard, TiDB Cloud Console |
| **Administrador Institucional SIGEM (TecNM Veracruz)** | Validación funcional de inventario (550+ equipos), comunicación con usuarios y autorización de ventana de restauración | Panel `/admin`, correo institucional TecNM |
| **Soporte de Infraestructura (Proveedores)** | Estado de plataforma externa | [Render Status](https://status.render.com/) · [TiDB Cloud Status](https://status.tidbcloud.com/) |

---

## Checklist post-incidente

Completar dentro de las siguientes 24 horas después de resolver cualquier incidente de severidad Media, Alta o Crítica:

- [ ] Confirmar `GET /health` en `200 OK` y ausencia de errores nuevos en **Render Logs** durante al menos 30 minutos.
- [ ] Verificar integridad de contadores principales (equipos registrados, disponibles, mantenimientos, solicitudes y usuarios activos).
- [ ] Verificar en TiDB Cloud que las tablas `activity_log`, `sessions` y `cache` mantienen tamaño saludable (limpieza automática al arrancar contenedor vía `docker/entrypoint.sh` + retención de 30 días en `config/activitylog.php`).
- [ ] Documentar causa raíz, línea de tiempo (detección → mitigación → resolución) y commit involucrado.
- [ ] Agregar al menos **1 test automatizado** en la suite MySQL (`php artisan test`) que reproduzca el fallo para evitar regresión.
- [ ] Si se ejecutó una restauración de respaldo, registrar el evento en la bitácora de [BACKUPS.md](BACKUPS.md).
