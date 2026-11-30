# Validación local del subdominio API — 2026-11-30

Implementación de la arquitectura autorizada: Angular en www, Laravel privado servido exclusivamente por api con PHP-FPM 8.3.36 y principal sintético en otro proceso PHP-FPM 8.2. No se contactó iWinds, no se activó producción, no se modificaron staging real, WordPress, otras aplicaciones, esquema, claves ni datos municipales. PR #85 estaba integrada en main (23daba6); rama de continuación `codex/iwinds-api-subdomain`.

## Artefacto comprobado

- `web-ensenada-iwinds-api-subdomain.zip`: **525161 bytes**, 36 entradas, 27 componentes privados y dos artefactos Angular (`index.html`, `main-EVC7O2V7.js`).
- SHA-256: `7d1ae76b54e5406c77e3b4a3e5cadfd48cbc0b37c5b4b5d1742f4b46fa610e2e`.
- Baseline cuarto incremento: `fafe2fce92b65c8ee63a4fed5610aadd6e634f8640418956a669373306ccdfd3`.
- Apache original postrollback, comprobado desde la copia real: `8cab6f723edbf0818f7bc1225b1ffa6926daa5431b184e62d3243ed5a1bc8b0e`.
- Nuevo candidato: `5eacad60a0c6bf2946de8094fe66b260faad124418978c2d1fef2d068379cb61`.
- Dos reconstrucciones idénticas; todos los componentes privados del ZIP coinciden con las fuentes. Fechas/permisos ZIP fijados. Quitando únicamente los dos bloques añadidos al candidato se recupera el original exacto: PHP82/INI, WordPress, Veterinaria y reglas heredadas preservados.
- Sin `.env`, vendor, SQL, migraciones, logs, credenciales, documentos, almacenamiento ni marcadores de activación. MANIFEST por componente incluido. CSS compilado idéntico (`styles-5MXFBPYB.css`, SHA `e911286fa64f99b50d9d79877926fe32302bfc2196bea3a50d8414bc0bc6305f`). No hay cambios de diseño.

## Pruebas ejecutadas

| Comprobación | Resultado real |
| --- | --- |
| PHP 8.3.36 / SQLite, PHPUnit | **272 tests, 696 aserciones**, aprobados |
| Angular | **79 tests**, 10 archivos, aprobados |
| Build Angular de producción y SSR | Aprobado; advertencias previas de tamaño JS/CSS conservadas |
| MariaDB 10.11.20, perfil per-table | Aprobado con cuentas de ejecución sin DDL ni delegación |
| MariaDB 10.11.20, perfil cpanel-dml | Aprobado con DML exacto y aceptación sintética explícita; no equivale a aceptación institucional real |
| HTTPS API/FPM/CSRF/roles/sesiones/archivos | **148 comprobaciones por perfil**, aprobadas |
| Chromium real www ↔ api | **40 comprobaciones por perfil**, aprobadas; capturas 1920/1366/390 |
| Aceptación pública y aislamiento | **120 comprobaciones por perfil**, aprobadas con TLS verificado |
| Instalación repetida, cachés y conservación | **30 comprobaciones por perfil**, aprobadas |
| Reversión del incremento | **11 comprobaciones por perfil** y siete adicionales en cpanel-dml (18 en la corrida final), aprobadas; SQL, sesiones, claves, documentos e imágenes nuevos conservados |
| Recuperación exclusiva anterior | **28 comprobaciones por perfil**, aprobadas sin perder escrituras posteriores |
| Monitor 45 anteriores + api | Tres rondas/46 hosts en API cerrada y activa por perfil; fallo real sintético 503→200 bloquea aunque se recupere |
| Regresiones previas conservadas | 132 HTTP, 18 Chromium, 22 imágenes, aceptación Hacienda vacía (130 + 12), contratos, instalación anterior, 301 controles Apache/45 hosts por perfil |
| Restauración SQL/documentos | 12 tablas, esquema y trigger idénticos, DEFINER y permisos efectivos comprobados, prueba reversible; todo en Docker |
| Estilo e integridad | Pint 34 PHP y `git diff --check` aprobados |

Los números HTTP/Chromium son comprobaciones funcionales, no tests PHPUnit adicionales. No se suman como si fueran pruebas unitarias independientes. Las suites usan redes Docker internas, sin puertos publicados, nombres municipales resueltos a loopback y respuestas/datos sintéticos. TLS de las solicitudes HTTP se verifica con una CA local; Chromium acepta únicamente el certificado de prueba en su contexto desechable. No se probaron los plugins reales de WordPress ni los sistemas municipales reales.

Se probaron login/logout, expiración, usuarios desactivados, roles reales, restablecimiento/revocación, no resurrección de sesiones, rechazo Bearer aun con cookie válida, CSRF vinculado al JWT antes/después de login, nonce falsificado, multipart sin CSRF, otros orígenes, cabeceras no permitidas, rutas alternativas y errores 401/403/413/429 legibles. Los GET/OPTIONS cerrados no modifican SQL. El diagnóstico Basic/IP mide SAPI, PHP83, GD WebP y 256M/32M/40M por HTTPS; se retira al cerrar. Se comprobó además API cerrada y diagnóstico PHP83/FPM con el Apache principal postrollback intacto, sin aplicar el candidato: siete comprobaciones adicionales en la corrida final del ZIP exacto bajo cpanel-dml.

El navegador creó una noticia con seis JPEG/PNG/WebP, incluida fotografía 4000×2250, comprobó vistas previas privadas con Referrer deshabilitado, optimización a ≤1920 px, portada/galería, publicación y detalle responsive, canonical www e imagen OG api. También guardó hero/galería institucional, creó/ordenó/publicó/despublicó/retiró/archivó Hacienda, descargó el PDF administrativo mediante cookies, gestionó documentos Proveedores y creó un usuario desde los formularios reales. Sin errores JS/API ni fallos de red pendientes. Cancelaciones de imágenes duplicadas solo se aceptan si se observó otra descarga HTTP200 de esa misma URL; quedan registradas en el resultado. Las referencias históricas www/apex/api/staging se conservaron literalmente en DTO/DB y sus imágenes publicadas respondieron desde api.

Las primeras ejecuciones detectaron un defecto del cliente de pruebas al cerrar un stream ya cerrado por Guzzle y una espera de 30 segundos insuficiente para seis procesamientos consecutivos. Se corrigieron los tests y se repitieron todas las partes afectadas hasta completar ambos perfiles. La espera de galería es 60 segundos; no se incrementó memoria, tiempo, píxeles ni límites del procesamiento de imágenes.

## Correcciones y decisiones

1. CSRF explícito entre orígenes mediante nuevo GET `/api/auth/csrf`; el interceptor estándar de Angular no resuelve este caso. Nonce HttpOnly firmado, corto y vinculado al JWT; sin otra tabla ni secretos nuevos. Sin replay automático de escrituras.
2. Cookies `__Host-` exclusivas de api, Secure/HttpOnly/Strict, roles/activo/revocación consultados en DB. Preview privado con credenciales y origen comprobado. CORS exacto para www, emitido una sola vez en el puente, también para errores.
3. En el ensayo FPM no entregaba Authorization por defecto. Se añadió `CGIPassAuth On` solo en api y rechazo Apache previo de credenciales no Basic. No se acepta Bearer como sustituto de cookies; Basic no reemplaza autenticación individual. Referencia: https://httpd.apache.org/docs/2.4/mod/core.html#cgipassauth.
4. Los valores persistidos y contratos existentes no se transforman: solo resolución de medios en Angular. Nuevo candidato desde el original exacto posterior al rollback; URLs históricas de uploads redirigidas únicamente para GET/HEAD. El PHP principal no procesa Laravel.
5. Identidad/fingerprint y aprobaciones de la transferencia conservados. La nueva topología tiene autorización firmada aparte y su marcador específico no acepta el legacy. El instalador no modifica SQL ni revoca sesiones; valida todos los componentes anteriores, incluidas dependencias con nombres válidos que contienen `@`. Reversión comprueba también los respaldos públicos y del entorno antes de escribir.

## Reproducción

Desde `backend-laravel`, construir las imágenes locales de `tests/ApiSubdomain/Dockerfile.fpm` y `Dockerfile.apache` sobre las dependencias de los runners existentes. Usar el cuarto ZIP y las copias de evidencia cuyos hashes se indican arriba; no descargarlas del hosting durante las pruebas. El generador es `deploy/production/build-api-update.php SOURCE FOURTH_ZIP POSTROLLBACK NEW_ZIP`, ejecutado con PHP 8.3.36/ext-zip dentro de Docker.

```powershell
./tests/ApiSubdomain/run.ps1 -Profile per-table -ApiZip RUTA_AL_ZIP_FINAL
./tests/ApiSubdomain/run.ps1 -Profile cpanel-dml -ApiZip RUTA_AL_ZIP_FINAL
```

Los proyectos descartables tienen nombres distintos, base/volúmenes propios tmpfs y red interna. Ejecutar secuencialmente: las regresiones antiguas comparten su carpeta local de capturas. El runner termina al primer fallo y conserva contenedores únicamente con `-KeepContainers`. Capturas/resultados: `output/browser-api/{per-table,cpanel-dml}`. No ejecutar estos runners en cPanel.

## Límites y bloqueos reales

El ZIP queda preparado para **instalación controlada cerrada**, no aprobado para tráfico productivo. Faltan medición del PHP web/INI del nuevo vhost, carga representativa desde Internet, permisos locales Apache/FPM, CORS y cookies reales, aceptación administrativa y comparación de los 46 hosts en iWinds. Los seis 000/503 históricos permanecen no verificables; reconocerlos no autoriza ningún fallo nuevo.

Per-table sigue siendo preferido. Con cpanel-dml, una inyección SQL o robo de la cuenta de ejecución puede modificar usuarios, sesiones, auditoría y todos los datos de esta base: Laravel no puede garantizar auditoría inmutable frente al mismo usuario MySQL. Continúan obligatorios aceptación institucional explícita, checkpoints y custodia externa/restauración ya exigidos. Compartir usuario Unix y confiar en www mantiene riesgo ante un WordPress comprometido; CORS y cookies separadas no lo eliminan. No se aprueba producción artificialmente.

La instalación y reversión exactas están en [API-SUBDOMAIN.md](API-SUBDOMAIN.md), también como README dentro del ZIP. No repetir migración, importaciones, rotaciones o respaldos ya aceptados. No aplicar el candidato anterior ni cambiar PHP principal. Los comandos de activación del documento son para una autorización humana posterior; no se ejecutaron.
