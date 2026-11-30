# API productiva en subdominio independiente

Este incremento conserva PHP 8.2/FPM del principal, WordPress, los 43 subdominios anteriores, `ensenada_web`, sus datos/IDs, claves, auditorías, permisos y almacenamiento. Instala sobre el cuarto ZIP `fafe2fce92b65c8ee63a4fed5610aadd6e634f8640418956a669373306ccdfd3`. No reinstalar el backend, importar SQL, ejecutar migraciones, aprovisionar usuarios ni regenerar APP_KEY/JWT. La API permanece cerrada hasta autorización posterior.

El nuevo vhost confirmado es `api.ensenada.gov.ar`, raíz `/home/ensenada/public_html/api.ensenada.gov.ar`, PHP83/FPM propio y TLS válido. El backend sigue en `/home/ensenada/backend-laravel-produccion`; la raíz pública contiene únicamente el puente/protecciones, nunca `vendor`, `.env` o storage. Angular continúa en `web-produccion`, publicado selectivamente como `www`.

## Antes de instalar

Conservar los respaldos de datos/documentos ya restaurados y su custodia externa. No se repiten. El instalador crea un complemento privado con código/configuración y Angular anteriores; no modifica la propiedad de la base ni consulta/escribe filas. Las futuras copias completas incluyen `api-web.tar`; el restaurador acepta tanto el formato anterior como ese anexo.

Verificar SHA del ZIP descargado y su MANIFEST. Extraer en una carpeta privada NUEVA, fuera de public_html; los comandos usan `/home/ensenada/iwinds-api-subdomain`. Mantener cerrados todos los marcadores de aplicación y cerrar cualquier diagnóstico anterior. No ejecutar los comandos de activación durante la instalación.

```sh
umask 077
cd /home/ensenada
sha256sum -c web-ensenada-iwinds-api-subdomain.zip.sha256
test ! -e /home/ensenada/iwinds-api-subdomain && mkdir -m 700 /home/ensenada/iwinds-api-subdomain
unzip -n web-ensenada-iwinds-api-subdomain.zip -d /home/ensenada/iwinds-api-subdomain
```

Detenerse ante cualquier fallo de los comandos; no reutilizar ni mezclar una carpeta de otro incremento. `update.php` comprueba todos los componentes contra MANIFEST antes de escribir. Subir solamente este ZIP y su `.sha256`, sin copiar manualmente archivos sobre el backend ni extraer dentro de public_html.

```sh
PHP=/opt/cpanel/ea-php83/root/usr/bin/php
P=/home/ensenada/backend-laravel-produccion
U=/home/ensenada/iwinds-api-subdomain
S=/home/ensenada/respaldos_privados/schema.cnf
sha256sum /home/ensenada/public_html/.htaccess
"$PHP" "$P/deploy/production/control.php" status
"$PHP" "$P/deploy/production/web-check.php" close
"$PHP" "$U/update.php" install-private
"$PHP" "$U/update.php" install-private
```

El original principal debe dar exactamente `8cab6f723edbf0818f7bc1225b1ffa6926daa5431b184e62d3243ed5a1bc8b0e`. Ante cualquier diferencia, detenerse; no sustituir el SHA a mano. El instalador exige el baseline privado, vendor de producción y API cerrada; rechaza enlaces y archivos modificados. No altera `.htaccess` principal, staging ni configuración global. La PR #85 ya estaba integrada; este trabajo se revisa como continuación.

## Preparar exclusivamente el nuevo vhost, sin abrirlo

```sh
"$PHP" "$U/update.php" prepare-api --authorize-api-topology
"$PHP" "$P/artisan" config:cache
"$PHP" "$P/artisan" route:cache
"$PHP" "$P/deploy/production/control.php" check
"$PHP" "$U/update.php" install-angular
```

`prepare-api` modifica solo APP_URL a `https://api.ensenada.gov.ar` y agrega `PRODUCTION_TRANSPORT=api-subdomain`, conservando el resto del entorno y sus claves. Retira las cachés anteriores a su respaldo privado para permitir regenerarlas. Guarda un comprobante firmado de la topología independiente del fingerprint histórico de propiedad. No crea marcador de activación ni revoca sesiones. Una cookie anterior de www no se comparte con api: el usuario inicia sesión normalmente, sin cambio de contraseña.

Las cookies nuevas son `__Host-`, Secure/HttpOnly/SameSite Strict, sin Domain y con Path `/`, exclusivas de api. Angular obtiene un nonce CSRF firmado mediante GET `/api/auth/csrf`, vinculado a la cookie JWT; no guarda JWT en JavaScript ni comparte cookies con WordPress. Las escrituras exigen Origin www exacto, Fetch Metadata same-site/cors/empty y X-CSRF-TOKEN, también en multipart. El preflight no conecta a SQL y solo funciona si la API está autorizada. CORS se emite una sola vez en el puente verificado, incluidos errores, evitando duplicación entre PHP-FPM y Laravel. No se permiten Bearer, otros subdominios ni cabeceras de reescritura del cliente.

Los DTO y valores persistidos conservan sus rutas relativas/históricas. Angular resuelve únicamente al mostrarlas los medios aprobados hacia api; no reescribe contenidos almacenados. Las vistas previas administrativas usan peticiones de imagen con credenciales y autorización del servidor; una imagen de borrador sigue inaccesible para visitantes. No cambia el diseño/Hero ni los límites del optimizador. Se mantienen los artefactos SSR del build para usos futuros; el paquete incremental conserva la modalidad de publicación del Angular ya instalado, sin agregar un servidor Node.

Preserva el bloque PHP83/INI existente del `.htaccess` API si pertenece a la lista permitida; ante reglas desconocidas bloquea antes de sobrescribirlas. Instala las protecciones del puente y ajustes mínimos locales en `.user.ini`: 256M/32M/40M/120s, errores fuera de pantalla y logs habilitados, conservando valores numéricos superiores ya existentes. No cambia PHP global ni el FPM del principal. Los límites FPM efectivos aún deben medirse: escribir INI no demuestra su aplicación.

El resto del frontend permanece idéntico visualmente: solo API/CSRF y resolución de medios. El instalador publica los archivos nuevos y conserva los chunks antiguos para revertir. Si los archivos existentes difieren del baseline Angular V13, detenerse y revisar; no forzar otra huella. La API devuelve 503 para tráfico de aplicación mientras esté cerrada; raíz/puente directo/rutas desconocidas responden 404/403 sin acceder a DB. ACME permanece limitado a GET/HEAD de archivos reales del desafío para no impedir renovación TLS.

## Diagnóstico temporal de PHP web

Usar el AuthUserFile privado existente, sin copiar ni cambiar credenciales. Autorizar la IP realmente observada para la consulta a **api**, no una cabecera X-Forwarded-For. La prueba vence a los cinco minutos, usa Basic/IP/HTTPS y no carga Laravel ni DB.

```sh
read -r -p 'IP observada para la consulta a api: ' CHECK_IP
read -r -p 'AuthUserFile privado existente: ' BASIC_FILE
"$PHP" "$P/deploy/production/web-check.php" prepare --ip="$CHECK_IP" --basic-file="$BASIC_FILE" --authorize-temporary-web-check
read -r -p 'URL temporal exacta emitida: ' CHECK_URL
curl --proto '=https' --tlsv1.2 --connect-timeout 10 --max-time 30 --basic --user stagingadmin --include "$CHECK_URL"
"$PHP" "$P/deploy/production/web-check.php" close
```

Exigir 200, `php=8.3`, `sapi=fpm-fcgi`, `passed=true`, GD WebP y los límites mínimos. Ni `phpinfo`, ni credenciales en parámetros, ni `-k`. No habilitar la API para medir PHP. El cierre restaura exactamente la protección API; si detecta cambios concurrentes, no forzar. Confirmar además WordPress ejecutándose en PHP82 y sin fallos nuevos, sin actualizar ni reconfigurar sus plugins.

## 45 hosts anteriores y nuevo api: intermitencias

Generar/validar una base de los 45 hosts en el estado recuperado antes del corte. No reutilizar un estado de error transitorio como normal ni modificar el inventario para ocultar un host. El comparador nuevo fija los 45 nombres originales y suma la API; hace tres rondas secuenciales, registra timestamps, IP, duración, estado, destino de redirección, tipo, error curl y verificación TLS. Un fallo en una sola muestra BLOQUEA aunque las posteriores den 200. No es un test funcional de los sistemas ajenos: sus responsables deben realizar consultas normales sin escrituras.

```sh
E=/home/ensenada/respaldos_privados/evidencias-corte
"$PHP" "$P/deploy/production/compare-api-domains.php" check "$E/baseline-45-recuperado.json" "$E/api-cerrada-46-nuevo.json" --api-expected=503
```

Si solo permanecen las seis indisponibilidades históricas, documentar el reconocimiento del responsable y repetir en un archivo nuevo con `--acknowledge-preexisting-outages`. Siguen siendo NO VERIFICABLES; el flag no permite diferencias nuevas. No interpretar ocho errores intermitentes como benignos por una recuperación posterior. Conservar el reporte completo sin publicar cuerpos, cookies ni credenciales.

## Candidato Apache nuevo: revisar, no aplicar todavía

El ZIP incluye `apache/main-original.htaccess`, `main-candidate.htaccess` y su receipt, generados desde el original postrollback exacto. Conserva los bloques PHP82/INI, WordPress y Veterinaria. Solo agrega ámbito del nuevo host, frontend selectivo de www, bloqueo del puente viejo y redirección GET/HEAD de uploads históricos al controlador API; nunca redirige escrituras de autenticación/administración.

```sh
sha256sum "$U/apache/main-original.htaccess" "$U/apache/main-candidate.htaccess"
diff -u "$U/apache/main-original.htaccess" "$U/apache/main-candidate.htaccess"
```

La excepción de host API permite que su raíz propia procese sus rutas sin heredar reescrituras WordPress. No extiende la selección PHP83 a otros vhosts. Si cPanel vuelve a modificar el principal, regenerar/revisar un candidato desde ese archivo real con un incremento aprobado; el candidato empaquetado debe rechazar la base distinta.

El `.htaccess` exclusivo de api también rechaza Authorization no Basic antes de PHP-FPM y usa `CGIPassAuth On`, porque FPM puede recibir las cabeceras de autenticación de forma distinta de mod_php. La prueba negativa exige 404 incluso con una cookie válida y un Bearer agregado. Basic no inicia sesiones Laravel ni sustituye los permisos individuales. Si Apache no admite alguna directiva local, el diagnóstico/aceptación debe bloquear; no retirar el control para forzar la publicación. [Referencia Apache](https://httpd.apache.org/docs/2.4/mod/core.html#cgipassauth).

## Activación posterior: aprobación humana independiente

REQUISITOS: diagnóstico cerrado y aprobado; 46 hosts sin diferencias nuevas; usuarios y contenido aprobados; SQL mínimo o aceptación institucional cpanel-dml vigente; respaldo restaurado/custodia/checkpoint vigentes; pruebas de navegador y descargas privadas; diff y hashes revisados. El modo nuevo no acepta el marcador antiguo para abrir api.

Solo una vez otorgada esa aprobación, el operador puede ejecutar los comandos existentes de handover para activar y luego publicar las reglas selectivas. Se conservan sus comprobaciones de datos/trigger/backup y autorización de revocación del corte (si ya figura realizada, no la repite). No volver a ejecutar pausa, rotación, copia, importación o aprovisionamiento.

```sh
"$PHP" "$P/deploy/production/handover.php" activate --schema-config="$S" --authorize-session-revocation --authorize-production --accept-cpanel-dml-production-risk
"$PHP" "$P/deploy/production/cutover.php" apply /home/ensenada/public_html/.htaccess "$U/apache/main-candidate.htaccess" 8cab6f723edbf0818f7bc1225b1ffa6926daa5431b184e62d3243ed5a1bc8b0e --authorized
```

El último flag DML se utiliza solo para el perfil alternativo con aceptación documentada; per-table conserva su política. La separación de PHP no soluciona el riesgo DML, compartir usuario Unix ni el código WordPress que permanece bajo el origen www confiado. CORS no autoriza otros subdominios, pero tampoco protege contra un www comprometido. No se declara aprobado para producción por pruebas locales.

Repetir aceptación existente contra API y comparación de 46 con `--api-expected=200 --after-cutover`. En Chromium: login individual, roles, expiración/logout/revocación; noticia con seis imágenes/portada, JPEG/PNG/WebP y foto grande optimizada; hero/galerías; Hacienda/Proveedores, documentos públicos y privados; Usuarios y CMS. Comprobar CORS, CSRF multipart, 401/403/413/429 legibles, sin errores JS. Mantener API pública de borradores/archivadas/inactivos en 404.

```sh
"$PHP" "$P/deploy/production/compare-api-domains.php" check "$E/baseline-45-recuperado.json" "$E/api-activa-46-nuevo.json" --api-expected=200 --after-cutover
# Sustituir únicamente estas URLs/IDs por contenido aprobado ya existente; no crear fixtures reales.
"$PHP" "$P/deploy/production/acceptance.php" --schema-config="$S" --news=SLUG_APROBADO --hacienda=ID_APROBADO --image=/uploads/noticias/IMAGEN_APROBADA.webp --provider=/uploads/proveedores/UUID_APROBADO.pdf --private-document=/uploads/hacienda/UUID_PRIVADO.pdf --staging-basic-file=/home/ensenada/respaldos_privados/staging-basic.txt --accept-cpanel-dml-production-risk
```

El archivo Basic privado ya previsto por el procedimiento anterior debe tener modo 0600 y formato usuario:contraseña; no imprimirlo, versionarlo ni compartirlo. Omitir el flag DML en per-table. Si Hacienda sigue vacía, usar el modo existente `--allow-empty-hacienda` y omitir `--hacienda`/`--private-document`; no inventar registros para pasar aceptación. Los chequeos no reemplazan el circuito manual con los usuarios existentes. Todo fallo de TLS, CORS, PHP efectivo, permisos, descargas privadas o monitor bloquea el corte. Los 000/503 históricos requieren reconocimiento explícito y siguen sin ser verificables.

## Reversión, sin perder escrituras

Cerrar primero la API. Si el candidato se aplicó, restaurar la base postrollback con su journal/receipt antes de revertir código. Obtener el SHA del candidato empaquetado; no pasar el SHA actual para saltar una modificación posterior.

```sh
"$PHP" "$P/deploy/production/control.php" close
APPLIED_SHA=$(sha256sum "$U/apache/main-candidate.htaccess" | cut -d ' ' -f 1)
# Solo si se había aplicado el candidato:
"$PHP" "$P/deploy/production/cutover.php" rollback /home/ensenada/public_html/.htaccess "$U/apache/main-original.htaccess" "$APPLIED_SHA" --authorized
"$PHP" "$U/update.php" rollback
```

Si no se aplicó el candidato, omitir únicamente ese comando de rollback Apache. `update.php rollback` valida componentes, restaura código, entorno y frontend previos y retira la topología/puente nuevo a custodia privada. No restaura SQL ni documentos, no modifica cuentas ni devuelve DB a staging. Los datos y archivos nuevos permanecen en producción; API cerrada. Los cambios concurrentes bloquean el rollback, sin sobreescribirlos. Repetir las comprobaciones de 45 hosts y confirmar que api no sirve aplicación. Conservar el dominio nuevo cerrado; no borrarlo ni alterar PHP principal.
