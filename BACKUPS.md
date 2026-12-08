# Respaldos y Restauración de Base de Datos — SIGEM (TiDB Cloud)

Este documento describe el procedimiento oficial para consultar, descargar y probar la restauración de los respaldos automáticos de la base de datos en producción (**TiDB Cloud**, 550+ equipos institucionales).

> **Regla operativa:** Un respaldo que nunca se ha restaurado no es un respaldo confiable. Se recomienda ejecutar una **prueba de restauración mensual** siguiendo la sección 4.

---

## 1. Configuración actual de respaldos

| Parámetro | Valor actual |
|---|---|
| **Motor en producción** | TiDB Cloud Serverless (compatible con MySQL 8) |
| **Plan** | Plan gratuito (Free / Starter) |
| **Frecuencia automática** | Cada **24 horas** (gestionada por TiDB Cloud; fija en plan free) |
| **Retención** | Según la ventana vigente del plan gratuito de TiDB Cloud (consultar fecha del snapshot más antiguo en consola) |
| **Ubicación en consola** | `TiDB Cloud Console` → seleccionar proyecto/clúster SIGEM → **Data Service** / **Backups** |
| **Paridad de pruebas automatizadas** | Suite PHPUnit (482+ tests) ejecutada contra **MySQL** (`sigem_test` en local y servicio `mysql:8.0` en GitHub Actions CI), validando migraciones, restricciones FK y modo estricto sobre el mismo motor compatible con TiDB Cloud antes de cada despliegue |

---

## 2. Dónde encontrar los respaldos en TiDB Cloud

1. Inicia sesión en [TiDB Cloud Console](https://tidbcloud.com/).
2. Selecciona la organización y el clúster de producción de **SIGEM**.
3. En el menú lateral izquierdo del clúster, abre **Backups** (o **Data Service → Backups** según la versión de interfaz de TiDB Cloud).
4. Verifica que exista un respaldo con estado **Completed** generado dentro de las últimas 24 horas y anota:
   - Fecha y hora del snapshot (UTC y equivalente en `America/Mexico_City`).
   - Tamaño aproximado del respaldo.

---

## 3. Cómo restaurar un respaldo (emergencia en producción)

### Opción A — Restauración desde TiDB Cloud Console (recomendada)
1. En **TiDB Cloud Console → Backups**, localiza el respaldo íntegro más reciente previo al incidente.
2. Haz clic en **Restore** sobre el snapshot elegido.
3. **Importante:** Selecciona **Restore to a new cluster** (restaurar en un clúster nuevo) antes de sobrescribir el clúster actual, para validar integridad sin riesgo.
4. Una vez creado el clúster restaurado:
   - Obtén el nuevo `DB_HOST`, `DB_PORT`, `DB_USERNAME`, `DB_PASSWORD` y certificado CA.
   - Verifica el conteo de tablas críticas (`inventario`, `users`, `solicitud`, `mantenimiento`, `historial_estados`).
   - Actualiza las variables `DB_*` en **Render Dashboard → Environment** y realiza un redeploy.

### Opción B — Restauración manual desde dump SQL (local o de emergencia)
Si descargaste un respaldo `.sql` / `.sql.gz` (por ejemplo vía `mysqldump` o exportación de TiDB Cloud):

```bash
# 1. Crear base temporal
mysql -h <HOST> -P <PORT> -u <USER> -p -e "CREATE DATABASE sigem_restore_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"

# 2. Importar respaldo
mysql -h <HOST> -P <PORT> -u <USER> -p sigem_restore_test < backup_sigem_YYYY-MM-DD.sql
```

---

## 4. Prueba mensual de restauración (procedimiento obligatorio)

Ejecutar **una vez al mes** (preferentemente el primer lunes del mes):

1. **Descargar / obtener el último backup** desde TiDB Cloud Console (o generar una exportación de prueba desde un snapshot reciente).
2. **Restaurar en una BD temporal o local** (MySQL 8 local o clúster temporal en TiDB; **nunca** sobre la BD productiva).
3. **Verificar integridad mínima** ejecutando estas consultas:
   ```sql
   SELECT COUNT(*) AS total_equipos FROM inventario WHERE deleted_at IS NULL;
   SELECT COUNT(*) AS total_usuarios FROM users WHERE activo = 1;
   SELECT COUNT(*) AS total_solicitudes FROM solicitud;
   SELECT COUNT(*) AS total_mantenimientos FROM mantenimiento;
   SELECT MAX(created_at) AS ultimo_registro FROM inventario;
   ```
   Confirmar que los **550+ equipos** activos, usuarios y últimos registros están completos y legibles.
4. **Registrar el resultado** en la bitácora inferior (fecha, responsable, conteo de equipos y duración total del proceso).
5. **Eliminar la base temporal** al terminar la verificación.

### Bitácora de pruebas de restauración

| Fecha | Responsable | Equipos verificados | Tiempo total | Resultado / Notas |
|---|---|---:|---:|---|
| _Pendiente primera prueba_ | — | — | — | Ejecutar tras despliegue de `refactor` |

---

## 5. Runbook rápido ante incidente en despliegue (Render)

1. Revisar logs en **Render Dashboard → Logs** (nivel `warning`/`error` en `stderr`).
2. Si el deploy falla durante `preDeployCommand: php artisan migrate --force`, Render conserva la versión anterior en ejecución; revisar el error SQL antes de reintentar.
3. Si el deploy sube pero presenta un bug crítico, usar **Render Dashboard → Events → Rollback to this deploy** hacia el último commit estable.
4. Nunca ejecutar `migrate:fresh` ni `migrate:reset` en producción.

---

## 6. Decisión sobre recuperación de contraseña (`passwordReset()`) y SMTP

- En el estado actual de producción (`render.yaml`), **no hay credenciales SMTP (`MAIL_*`) configuradas**.
- Por seguridad y experiencia de usuario, `->passwordReset()` se mantiene **desactivado** en [ConPanelConfig.php](app/Providers/Filament/Concerns/ConPanelConfig.php) para evitar mostrar un enlace roto que no envía correos reales.
- **Cómo activarlo cuando se disponga de SMTP (Resend, Brevo o servidor institucional TecNM):**
  1. Configurar en Render Dashboard las variables `MAIL_MAILER=smtp`, `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_ENCRYPTION=tls`, `MAIL_FROM_ADDRESS` y `MAIL_FROM_NAME="SIGEM TecNM Veracruz"`.
  2. Confirmar que `APP_URL` en Render coincida exactamente con el dominio público activo.
  3. Descomentar `->passwordReset()` en `app/Providers/Filament/Concerns/ConPanelConfig.php`.
  4. Probar el envío real a una cuenta de prueba antes de anunciarlo a los usuarios.
