# Parche mínimo de logging cPanel — quinto incremento ya instalado

Corrige exclusivamente el instalador de la PR #86. Se aplica sobre el ZIP original `web-ensenada-iwinds-api-subdomain.zip`, SHA `7d1ae76b54e5406c77e3b4a3e5cadfd48cbc0b37c5b4b5d1742f4b46fa610e2e`, después de `install-private` y antes de completar `prepare-api`. No repetir install-private, transferencia, migraciones, rotaciones, respaldos de datos ni instalación Angular.

El parche sustituye únicamente `update.php` y `MANIFEST.json` dentro de la carpeta privada del quinto incremento y agrega `CpanelPhpConfiguration.php`. Conserva **UPDATE.json y su release id exactos**, por lo que usa el mismo journal y respaldo del instalador ya ejecutado. Todos los otros componentes originales se verifican y permanecen intactos. No modifica el backend privado, `.env`, claves, cachés, archivos web, Apache, usuarios ni SQL. La API debe seguir cerrada y el principal conservar el SHA `8cab6f723edbf0818f7bc1225b1ffa6926daa5431b184e62d3243ed5a1bc8b0e`.

## Alcance del validador

Solo admite las nuevas líneas `php_value error_log "/home/ensenada/logs/php.error.log"` y `php_flag log_errors On`, dentro de bloques php8_module/lsapi_module. Rechaza otros destinos, rutas públicas, traversal, variables, pipes, wrappers, directivas arbitrarias y logging desactivado. No acepta enlaces simbólicos en los componentes existentes del destino de log. No crea ni lee el contenido de logs. Los bloques cPanel originales se incorporan byte por byte, como en el quinto instalador.

Antes de modificar el entorno, revisa también `.user.ini` y `php.ini` **del nuevo DocumentRoot API**, si existen: sintaxis INI, logging escalar y sin duplicados/ámbitos condicionales, destino privado exacto y log_errors habilitado (On/1/true/yes). No amplía ni reescribe otras opciones INI existentes. `php.ini` se comprueba en modo lectura y permanece intacto; `.user.ini` conserva el ajuste mínimo local que ya hacía el quinto instalador, con respaldo reversible. Esta comprobación se limita al logging; no pretende auditar toda la configuración PHP ni demostrar sus valores efectivos en FPM. No se modifica PHP global.

No se suministraron copias reales completas de ambos INI para inspección local. `check` verifica los archivos existentes en el servidor sin modificarlos, antes de aplicar el parche. Un bloqueo debe revisarse; no eliminar las líneas ni desactivar el validador para forzar el paso. Los valores efectivos siguen comprobándose mediante el diagnóstico protegido ya previsto.

## Instalar en cPanel, sin abrir la API

Subir solo el ZIP del parche y su SHA a `/home/ensenada`, nunca public_html. Ejecutar cada comando y detenerse ante un error. Usar una carpeta nueva; si el quinto incremento fue extraído en otra carpeta privada, ajustar exclusivamente U a esa carpeta: se exige su manifiesto y UPDATE.json originales exactos.

```sh
umask 077
cd /home/ensenada
sha256sum -c web-ensenada-iwinds-cpanel-logging-patch.zip.sha256
test ! -e /home/ensenada/iwinds-cpanel-logging-patch
mkdir -m 700 /home/ensenada/iwinds-cpanel-logging-patch
unzip -n web-ensenada-iwinds-cpanel-logging-patch.zip -d /home/ensenada/iwinds-cpanel-logging-patch
PHP=/opt/cpanel/ea-php83/root/usr/bin/php
H=/home/ensenada/iwinds-cpanel-logging-patch
U=/home/ensenada/iwinds-api-subdomain
P=/home/ensenada/backend-laravel-produccion
sha256sum /home/ensenada/public_html/.htaccess
"$PHP" "$H/patch.php" check "$U"
"$PHP" "$H/patch.php" apply "$U"
"$PHP" "$H/patch.php" apply "$U"
"$PHP" "$U/update.php" prepare-api --authorize-api-topology
"$PHP" "$P/artisan" config:cache
"$PHP" "$P/artisan" route:cache
"$PHP" "$P/deploy/production/control.php" check
sha256sum /home/ensenada/public_html/.htaccess
```

La segunda aplicación es una comprobación idempotente **antes** de prepare-api. El segundo SHA principal debe ser idéntico al primero. No aplicar candidatos Apache, instalar Angular ni ejecutar activación como parte de este parche. Los controles posteriores siguen en la guía del quinto incremento. La aplicación exitosa del parche no aprueba producción.

`check` no escribe archivos. `apply` guarda el instalador/manifiesto originales en `.cpanel-logging-backup-*` con permisos privados y valida el paquete completo. No editar manualmente el manifiesto ni copiar solo update.php: su integridad incluye el helper nuevo. Una interrupción entre componentes bloquea el instalador; conservar los respaldos y revisar sin forzar hashes.

## Reversión del parche

Si prepare-api todavía no se completó, con la API y diagnóstico cerrados y el principal intacto:

```sh
"$PHP" "$H/patch.php" rollback "$U"
"$PHP" "$H/patch.php" rollback "$U"
```

Restaura exactamente el instalador/manifiesto originales y retira el helper al respaldo privado. El bloqueo original de logging vuelve a ser esperado. Si prepare-api ya se completó, no retirar el helper por separado: utilizar primero la reversión del quinto incremento según su guía, siempre sin restaurar SQL ni reactivar staging, y recién entonces revertir este parche. Cambios concurrentes o respaldos alterados bloquean la reversión.
