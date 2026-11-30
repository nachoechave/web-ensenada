# Resultado del parche de logging cPanel

Corrección limitada al instalador de la PR #86. No hay cambios en Angular, Spring Boot, Laravel de ejecución, esquema, datos, credenciales, marcadores ni candidatos Apache. No se contactó iWinds.

## Artefacto y compatibilidad

- `web-ensenada-iwinds-cpanel-logging-patch.zip`: **14125 bytes**, siete entradas.
- SHA-256: `9c661cfbea98107815ba9fd1a8a6296875fe06aea89b1e440bf10a9f3267322e`.
- Se reconstruyó dos veces con idéntico SHA.
- Exige el quinto ZIP original `7d1ae76b54e5406c77e3b4a3e5cadfd48cbc0b37c5b4b5d1742f4b46fa610e2e` y su UPDATE.json exacto. Ese ZIP no se modificó ni se reemplaza.
- Solo cambia el `update.php` y `MANIFEST.json` extraídos en la carpeta privada del quinto incremento y agrega `CpanelPhpConfiguration.php`. UPDATE.json/release id/journal y todos los otros componentes se conservan. El backend previamente instalado por install-private no se vuelve a instalar.

## Validación ejecutada

| Prueba | Resultado |
| --- | --- |
| PHPUnit / PHP 8.3.36 / SQLite descartable | **308 tests, 737 aserciones**, aprobados; 36 casos nuevos |
| Nuevo test CI sin Laravel ni base | **16 comprobaciones** sobre configuración cPanel/INI, lectura sin modificaciones y rechazos; imagen PHP 8.3.36, contenedor sin red |
| MariaDB 10.11.20 / cuenta cpanel-dml | Aprobado; base sintética en Docker interno, sin puertos publicados |
| Quinto incremento ya instalado + parche | **57 comprobaciones**, aprobadas: rechazo original reproducido; patch check/apply repetido/rollback repetido/reaplicación; UPDATE y archivos protegidos idénticos; prepare-api repetible; bloques originales preservados |
| Rechazos antes de cambiar entorno | Rutas públicas en cada INI, INI enlazado y log enlazado; configuración administrativa desconocida conservada como bloqueo |
| HTTPS PHP-FPM/API | **148 comprobaciones**, aprobadas |
| Chromium entre www/api | **40 comprobaciones**, aprobadas |
| Reversión con ambos INI e instalador originales | **22 comprobaciones**, aprobadas; restaura herramienta/manifiesto originales y conserva datos, claves, sesiones y archivos |
| Recuperación exclusiva anterior | **28 comprobaciones**, aprobadas |
| Regresiones anteriores | 132 HTTP, 18 Chromium, 22 imágenes, aceptación pública completa 120, Hacienda vacía 130 + 12 y restauración SQL/archivos/trigger; aprobadas |

La regresión de Chromium detectó una carrera del propio test: al navegar cancelaba una consulta de refresco de Proveedores todavía pendiente. El test ahora espera que finalicen las consultas antes de abandonar la vista; sigue rechazando los fetch abortados de /api y los errores reales. Los streams del visor PDF público se registran por separado si se cancelan al abandonar la página, únicamente tras una respuesta PDF 200/206; no se utilizan como sustituto de las pruebas de descarga completa. No se modificó Proveedores ni su contrato. Se repitió el circuito después de esta corrección.

Las pruebas de integración utilizaron **el quinto ZIP original intacto y el ZIP mínimo final**. Se verificaron los hashes del entorno, caché existente, vendor, estado/clave de transferencia, Apache principal y los tres archivos de configuración antes/después del parche: no cambiaron. La preparación posterior conserva el sufijo cPanel byte por byte y deja php.ini intacto. La reversión recupera ambos INI originales. No se suman comprobaciones HTTP como si fueran tests PHPUnit.

## Restricciones conservadas

Solo se admiten `php_value error_log` con `/home/ensenada/logs/php.error.log` y `php_flag log_errors On` dentro de php8_module/lsapi_module. Continúa la lista cerrada anterior para otras directivas. Se rechazan desactivación, rutas ajenas/públicas, traversal, variables, wrappers, pipes, enlaces y valores agregados. Los INI se analizan sin expansión de variables; logging debe ser escalar, no duplicado, sin ámbito condicional y habilitado. No se leen los contenidos de los logs.

El parche verifica todos los componentes/manifiestos y exige API/diagnóstico cerrados, prepare-api pendiente, propiedad exclusiva de producción y el Apache principal postrollback exacto `8cab6f723edbf0818f7bc1225b1ffa6926daa5431b184e62d3243ed5a1bc8b0e`. No modifica .htaccess ni INI durante su instalación; únicamente el quinto prepare-api, ejecutado separadamente por el operador, continúa su operación existente.

No se recibieron copias reales de .user.ini/php.ini para inspección local. Por eso `patch.php check` valida en modo lectura los archivos que existan en el DocumentRoot API antes de aplicar el parche. No se afirma haber inspeccionado archivos remotos ni valores efectivos de PHP web. Si sus valores difieren de los permitidos, se bloquea sin corregirlos automáticamente. La revisión de otras opciones INI y el diagnóstico FPM existentes no se eliminan.

## Archivos

- Producción/instalador: `update-api.php`, nuevo `CpanelPhpConfiguration.php`; `build-api-update.php` incorpora el helper en futuras reconstrucciones.
- Parche mínimo: `patch-cpanel-logging.php`, `build-cpanel-logging-patch.php`, `CPANEL-LOGGING-PATCH.md`.
- Pruebas: fixture cPanel, `CpanelPhpConfigurationTest.php`, `logging-ci.php`, integración prepare/finish, runner y su flag optativo.
- CI: job `deployment-logging` en `.github/workflows/ci.yml`, manteniendo los jobs anteriores.

Comandos completos y reversión en [CPANEL-LOGGING-PATCH.md](CPANEL-LOGGING-PATCH.md), también como README dentro del ZIP. No repetir install-private, migración, datos o Angular. No ejecutar activación ni aplicar el candidato principal como parte de este parche.
