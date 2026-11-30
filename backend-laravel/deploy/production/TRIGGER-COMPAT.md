# Incremento 3 — compatibilidad del trigger iWinds

Fecha: 30/11/2026. Base obligatoria: segundo incremento SHA-256
`c7ee7bf235ce366f320e0839bec74830abb9cef43056c015bc800c5652f0f29a`.

No habilita producción, modifica Apache, ejecuta migraciones ni cambia tablas,
claves, vendor, credenciales, datos persistentes o archivos históricos.
Solo se instala con propietario staging, fase legacy y producción cerrada.
El perfil predeterminado sigue siendo per-table; cpanel-dml sigue requiriendo
la aceptación institucional firmada y todos los controles del segundo incremento.

## Instalación privada en cPanel

Subir el ZIP, su SHA-256 y manifiesto a `/home/ensenada/`, fuera del sitio web.
Verificar el SHA publicado con la entrega antes de extraer. Usar un directorio nuevo:

```sh
cd /home/ensenada
sha256sum -c web-ensenada-iwinds-trigger-compat.zip.sha256
umask 077
mkdir iwinds-trigger-compat
unzip web-ensenada-iwinds-trigger-compat.zip -d iwinds-trigger-compat
cd /home/ensenada/iwinds-trigger-compat
/opt/cpanel/ea-php83/root/usr/bin/php update.php install-private
/opt/cpanel/ea-php83/root/usr/bin/php update.php install-private
cd /home/ensenada/backend-laravel-produccion
/opt/cpanel/ea-php83/root/usr/bin/php deploy/production/handover.php status
/opt/cpanel/ea-php83/root/usr/bin/php deploy/production/handover.php audit-live --schema-config=/home/ensenada/respaldos_privados/schema.cnf --out=/home/ensenada/respaldos_privados/audit-trigger-03.json
```

El archivo schema.cnf es el archivo privado existente del operador, modo 0600;
no incorporarlo al ZIP ni publicar su contenido. Ajustar su ruta si es diferente.
No ejecutar prepare-web. El instalador valida todos los componentes anteriores,
incluido vendor, conserva .env byte por byte y guarda copias del código reemplazado.
Una instalación distinta se bloquea en vez de sobrescribirse.
No es necesario regenerar claves ni cachés: no cambian rutas ni configuración.

## Alcance de la equivalencia

Se compara el cuerpo completo, evento UPDATE, momento BEFORE, tabla usuarios,
orden 1 y ausencia de condición adicional en SHOW CREATE e INFORMATION_SCHEMA.
Solo se admiten identificadores sin esquema o con `ensenada_web` exacto,
comillas equivalentes, espacios y un terminador final opcional. También se valida
auth_sessions si su nombre está calificado dentro del cuerpo. No se omiten
comentarios, instrucciones, funciones, predicados ni controles de revocación.
Las 12 tablas conservan su comparación anterior y schema-reference.json no cambia.

Se admiten los DEFINER locales ensenada y ensenada_web_schema, no cuentas arbitrarias.
Se valida el sql_mode de cuatro opciones observado, el contexto de creación
utf8mb3_general_ci (incluido su alias utf8) o los contextos utf8mb4 ya ensayados,
y Database Collation utf8mb4_unicode_520_ci. No se altera el DEFINER real.
audit-live es de lectura: reconocer estos metadatos **no acredita permisos efectivos**.

## Comprobación autorizada antes de activar

Mantener todo el procedimiento de SHARED-DATABASE.md y CPANEL-DML.md: aceptación
del perfil si corresponde, revisión de datos, aislamiento exclusivo, pausa y
rotación de la credencial de ejecución, copia verificada y respaldo recuperable.
Este incremento agrega una comprobación obligatoria **después de cerrar ambos
backends**, con propietario production y fase prepared, antes de activar:

```sh
cd /home/ensenada/backend-laravel-produccion
/opt/cpanel/ea-php83/root/usr/bin/php deploy/production/handover.php verify-trigger --schema-config=/home/ensenada/respaldos_privados/schema.cnf --out=/home/ensenada/respaldos_privados/trigger-live-03.json --authorize-trigger-transaction
```

Este comando requiere autorización consciente del operador: bloquea una cuenta
activa existente y prueba cuatro casos dentro de una transacción: cambio sin
revocación, contraseña, mayúsculas del correo y desactivación. Inserta un hash de
sesión sintético sin token utilizable y revierte cada caso y toda la transacción.
No conserva cambios de contraseñas, usuarios ni sesiones. Compara las 12 tablas
antes y después. Si falta el DEFINER o cualquiera de sus permisos necesarios,
falla sin emitir la constancia y la activación continúa bloqueada. No intenta
otorgar permisos ni crear/reemplazar el trigger en iWinds. Los privilegios
innecesarios del DEFINER no pueden descartarse solo mediante esta prueba funcional.

El respaldo nuevo incluye el DEFINER y sus metadatos. Descargarlo por un canal
seguro y ejecutar en una PC local con Docker, código y vendor confiables:

```powershell
./deploy/production/restore-local.ps1 -Backup C:/respaldo/corte-03 -Proof C:/respaldo/proof-03.json
```

La restauración usa MariaDB 10.11.20 descartable, sin puertos publicados, conserva
el SQL original y crea una cuenta local bloqueada ensenada@localhost con los
permisos mínimos del trigger. No copia su contraseña ni sustituye el DEFINER.
El actor de la prueba carece de privilegios de administración. Se verifican datos,
archivos, contexto del trigger y rollback de los cuatro casos antes de emitir prueba.
Los respaldos anteriores sin descriptor deben renovarse; no se autoaprueban.

Para aceptación y schema-check de producción agregar el archivo privado existente:

```sh
/opt/cpanel/ea-php83/root/usr/bin/php deploy/iwinds/schema-check.php --schema-config=/home/ensenada/respaldos_privados/schema.cnf
```

Con cpanel-dml agregar `--privilege-profile=cpanel-dml` al schema-check y conservar
`--accept-cpanel-dml-production-risk` en activate, recover-stage y acceptance.
Agregar `--schema-config=...` a acceptance.php y recover-stage. No ejecutar activate
solo para probar este incremento. La constancia está ligada a la época de corte,
la definición y el contexto; pause-production la invalida. Antes de una recuperación
controlada repetir verify-trigger en fase paused con una salida nueva y conservar
el respaldo más reciente, sin restaurar un dump viejo sobre datos de producción.

## Reversión del código antes del corte

Con propietario staging, fase legacy, API cerrada y perfil per-table:

```sh
cd /home/ensenada/iwinds-trigger-compat
/opt/cpanel/ea-php83/root/usr/bin/php update.php rollback-code
```

Si se había elegido cpanel-dml, volver primero al perfil per-table mediante el
procedimiento existente, sin cambiar grants ni habilitar APIs. Se restaura exactamente
el segundo incremento, sin tocar .env, vendor, archivos, base o protecciones web.
Después del corte usar la recuperación exclusiva existente, no rollback-code:
pausar producción, nueva prueba reversible del trigger, respaldo actualizado,
recuperación explícitamente autorizada con datos y archivos actuales.

## Bloqueos que permanecen

Este ZIP no acredita permisos efectivos del servidor ni acepta el riesgo cpanel-dml.
La aceptación institucional, revisión de contenidos oficiales, respaldo real con
restauración aislada, transferencia exclusiva y aceptación HTTPS siguen pendientes
hasta ejecutarse por el operador. No se aprueba producción por pasar pruebas locales.

## Regresión local ejecutada

- PHP 8.3.36: 238 tests / 583 assertions, incluidos 45 casos del trigger y sus metadatos.
- Staging prolongado: 3 tests / 31 assertions.
- MariaDB 10.11.20: 409 comprobaciones per-table y 440 cpanel-dml.
- Cada perfil incluye 132 comprobaciones HTTP reales, 18 Chromium HTTPS sin
  errores JavaScript, 22 de imágenes y 120 de aceptación con certificado TLS.
- DEFINER ausente y sin DELETE rechazados; las pruebas fallidas y exitosas
  conservan todas las filas y sesiones. Restauración real del respaldo sintético
  en un segundo MariaDB y ensayo independiente del comando restore-local.ps1.
- Angular: 74 tests y build aprobados. Permanecen las advertencias previas de
  presupuesto JS/CSS; no se modificó su código ni el backend Spring Boot.

Reproducir desde backend-laravel en un entorno local con las imágenes de pruebas
existentes: `tests/SharedDatabase/run.ps1 -Profile per-table` y luego
`tests/SharedDatabase/run.ps1 -Profile cpanel-dml`. No ejecutarlos en iWinds.
Los logs y respaldos de estas pruebas son sintéticos y quedan fuera del paquete.

Referencias: [SHOW CREATE TRIGGER](https://mariadb.com/docs/server/reference/sql-statements/administrative-sql-statements/show/show-create-trigger),
[CREATE TRIGGER y privilegios](https://mariadb.com/docs/server/server-usage/triggers-events/triggers/create-trigger),
[INFORMATION_SCHEMA.TRIGGERS](https://mariadb.com/docs/server/reference/system-tables/information-schema/information-schema-tables/information-schema-triggers-table).
