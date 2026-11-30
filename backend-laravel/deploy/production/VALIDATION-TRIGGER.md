# Incremento 3: resultados y archivos

30/11/2026. Rama feat/iwinds-production-cutover, base 1c2f6c6.
Instalación incremental sobre el segundo ZIP c7ee7bf235ce366f320e0839bec74830abb9cef43056c015bc800c5652f0f29a.

Paquete final: web-ensenada-iwinds-trigger-compat.zip, 322624 bytes, 16 entradas.
SHA-256: `d69de378923c60e654d159a3c2be470bbb8cb762d3b73c14e50e42288f161d10`.
Dos generaciones independientes produjeron exactamente esos bytes.

## Cambio verificable

El SHOW CREATE TRIGGER calificado de iWinds se reconoce mediante una gramática
cerrada. No se reemplazan esquemas por expresiones generales ni se elimina el
cuerpo. Solo ensenada_web es aceptable como esquema explícito, incluso en DELETE.
Se cotejan SHOW CREATE y INFORMATION_SCHEMA y se conserva íntegramente la
referencia de las 12 tablas. schema-reference.json y CPANEL-DML-RISK.md no cambian.

La lectura audit-live ahora distingue compatibilidad y privilegios efectivos
pendientes. La activación exige una comprobación explícita, reversible y ligada
a la época del corte con el usuario runtime; los permisos del DEFINER no se
infieren de su nombre ni de los permisos del actor. La restauración conserva el
DEFINER y su contexto y ejecuta los mismos cuatro casos, sin permisos administrativos
en el actor. El esquema se verifica también en aceptación y schema-check.

## Componentes privados entregados (12)

| Archivo | Cambio |
|---|---|
| app/Support/RevocationTrigger.php | Gramática cerrada y metadatos |
| app/Support/RevocationTriggerProbe.php | Comprobación reversible |
| app/Support/SharedDatabaseAudit.php | Referencia estricta y diagnóstico |
| app/Support/SharedDatabaseTransfer.php | Prueba autorizada, respaldo, activación y recuperación |
| deploy/production/handover.php | CLI verify-trigger |
| deploy/production/control.php | Constancia requerida |
| deploy/production/acceptance.php | Referencia y constancia actuales |
| deploy/production/verify-restore.php | DEFINER preservado y actor runtime |
| deploy/production/restore-local.ps1 | MariaDB 10.11.20 descartable y cuentas locales |
| deploy/production/restore-definer-grants.sql | Permisos locales del ensayo, guardia de hostname/root |
| deploy/iwinds/schema-check.php | Comprobación completa con archivo schema privado |
| deploy/production/TRIGGER-COMPAT.md | Instalación, verificación y reversión |

El ZIP agrega update.php, README.md, UPDATE.json y MANIFEST.json. No lleva payload
Apache ni Angular, vendor, .env, documentos o filas. El instalador valida el
baseline íntegro, preserva control.key y no permite prepare-web en este incremento.

También se actualizan los generadores build-shared-update.php y update-shared.php,
las pruebas SharedDatabase (bootstrap, installer, pre/post aceptación, rollback,
run.ps1 y fixtures de restauración), el compose/fixture Production para MariaDB
10.11.20 y las pruebas unitarias SharedDatabaseReviewTest y RevocationTriggerTest.
No se modifican migraciones ni componentes externos a Laravel.

## Resultados ejecutados

| Grupo | Resultado |
|---|---|
| PHPUnit SQLite / PHP 8.3.36 | 238 tests, 583 assertions |
| Protección de staging prolongado | 3 tests, 31 assertions |
| Nuevos casos unitarios de trigger | 45 incluidos en los 238 |
| MariaDB 10.11.20 per-table | 409 comprobaciones |
| MariaDB 10.11.20 cpanel-dml | 440 comprobaciones |
| HTTP de todos los módulos | 132 por perfil, incluidos arriba |
| Chromium HTTPS, formularios y cookies | 18 por perfil, sin errores JavaScript |
| Imágenes, orientación y transparencia | 22 por perfil |
| Aceptación HTTPS con certificado válido | 120 por perfil |
| Angular | 74 tests y build aprobados |
| ZIP final sin red ni base de datos | 51 comprobaciones de instalación, repetición, reversión y SHA |

Las pruebas nativas rechazaron al DEFINER real sin DELETE y al DEFINER ausente.
Las pruebas unitarias rechazaron esquemas ajenos en los tres identificadores,
cuentas no previstas, cambios en comparación binaria, condiciones, actualización
de versión, tabla, evento, momento, instrucciones extra y metadatos incompatibles.
Se verificaron las formas exactas de iWinds, comillas/espacios equivalentes y
contexto utf8mb3 con alias utf8. Fallos y éxito dejan las doce tablas idénticas.

El ensayo independiente restore-local.ps1 restauró SQL y TAR sintéticos, verificó
las huellas completas y los cuatro casos reversibles y emitió su comprobante.
Las cuentas de runtime no tienen DDL ni delegación; la cuenta del DEFINER del
ensayo está bloqueada para login y tiene permisos mínimos del trigger.

Permanecen las advertencias existentes de tamaño JS/CSS del build. El primer
intento no pudo descargar Google Fonts; el build posterior con red aprobó.
No se realizaron comprobaciones remotas, cambios de hosting, migraciones,
operaciones sobre datos reales, activaciones ni cambios de credenciales reales.

## Límites de aprobación

El resultado local no verifica los privilegios actuales de ensenada@localhost
en iWinds ni que no tenga permisos innecesarios. La prueba autorizada comprueba
las acciones necesarias en ese momento; cambios posteriores de grants requieren
revalidación operativa. El usuario de esquema y el UID siguen siendo fronteras
de confianza. La aceptación de cpanel-dml, custodia externa, revisión oficial de
datos, restauración del respaldo real y aceptación completa del operador siguen
siendo requisitos independientes. Ningún marcador se crea automáticamente.
