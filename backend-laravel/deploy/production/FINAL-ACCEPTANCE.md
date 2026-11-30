# Incremento final de aceptación — instalación ya preparada

Aplicar únicamente sobre fba162d / tercer ZIP
`d69de378923c60e654d159a3c2be470bbb8cb762d3b73c14e50e42288f161d10`,
propietario production, fase prepared, API cerrada. No repetir transferencia,
rotaciones, respaldos ya aceptados ni aprovisionamiento. No se modifican datos,
.env, claves, vendor, cachés, Angular, WordPress ni reglas Apache durante la instalación.

## Instalar el incremento

Subir ZIP y SHA fuera de public_html; usar una carpeta nueva:

```sh
umask 077
cd /home/ensenada
sha256sum -c web-ensenada-iwinds-final-acceptance.zip.sha256
mkdir -m 700 iwinds-final-acceptance
unzip -q web-ensenada-iwinds-final-acceptance.zip -d iwinds-final-acceptance
PHP=/opt/cpanel/ea-php83/root/usr/bin/php
P=/home/ensenada/backend-laravel-produccion
H=$P/deploy/production/handover.php
S=/home/ensenada/respaldos_privados/schema.cnf
"$PHP" /home/ensenada/iwinds-final-acceptance/update.php install-private
"$PHP" "$H" status
"$PHP" "$P/deploy/production/control.php" check
"$PHP" "$P/deploy/iwinds/schema-check.php" --schema-config="$S" --privilege-profile=cpanel-dml
```

El instalador verifica el baseline privado completo y guarda el código reemplazado
en web-db-transfer/prepared-increment-ID. Preserva byte por byte el estado firmado,
sus aprobaciones, respaldo aceptado, claves y cachés. No crea marcadores ni cambia
el perfil cpanel-dml. Repetir install-private solo comprueba lo ya instalado.
No ejecutar los instaladores anteriores: exigen staging/legacy.

El respaldo aceptado sigue siendo válido para los bytes que contiene: ni .user.ini
ni Angular forman parte de la huella de datos/aprobación o de las claves de activación.
Si se actualizaron después de crear ese respaldo, su versión nueva **no está cubierta
por el TAR anterior**. Conservarlo y añadir este respaldo complementario, con API y
diagnóstico cerrados, sin volver a exportar la base ni invalidar su restauración:

```sh
E=/home/ensenada/respaldos_privados/evidencias-corte
test -d "$E" || mkdir -m 700 "$E"
test ! -e "$E/frontend-final-before-cut.tar" || exit 1
test -z "$(find /home/ensenada/public_html/web-produccion -type l -print -quit)" || exit 1
tar -cpf "$E/frontend-final-before-cut.tar" -C /home/ensenada/public_html .htaccess web-produccion
tar -df "$E/frontend-final-before-cut.tar" -C /home/ensenada/public_html
sha256sum "$E/frontend-final-before-cut.tar" > "$E/frontend-final-before-cut.tar.sha256"
```

Descargarlo por canal privado, comprobar el SHA, custodiarlo cifrado externamente
y extraerlo sin ejecutar PHP en un Docker local sin red/volumen persistente. Exigir
index.html, main-5AVB2EQE.js, .user.ini y .htaccess restaurados. No afirmar que el TAR
de 80 MB incluye cambios posteriores sin esta comprobación. El incremento guarda
además copias de los archivos privados que reemplaza; no toca el respaldo aceptado.

## Límites efectivos del PHP web, antes del corte

No basta php -i ni haber creado .user.ini. Esperar el TTL de .user.ini (habitualmente
300 segundos) antes de medir; no cambiar PHP global ni ampliar límites a ciegas.
Su lectura depende del SAPI: PHP la procesa en CGI/FastCGI; mod_lsapi puede no
leerla por defecto. Medir los valores efectivos, sin asumir su aplicación.
Referencias: [PHP](https://www.php.net/manual/en/configuration.file.per-user.php),
[cPanel/mod_lsapi](https://support.cpanel.net/hc/en-us/articles/360056509874-MultiPHP-INI-Editor-not-working-with-Mod-LSAPI).
Usar la IP real del operador y el archivo AuthUserFile privado **ya existente** de
cPanel. No crear ni rotar contraseñas. La siguiente acción requiere autorización
expresa: agrega una excepción temporal solo para un PHP aleatorio en web-produccion,
con HTTPS, host www exacto, Basic válido, IP exacta y vencimiento de cinco minutos.
La API sigue cerrada. No modifica el .htaccess principal ni otros subdominios.

```sh
"$PHP" "$P/deploy/production/web-check.php" prepare --ip=IP_REAL_OPERADOR --basic-file=/home/ensenada/RUTA_PRIVADA_BASIC_EXISTENTE --authorize-temporary-web-check
```

Desde la PC del operador abrir la URL emitida o consultar con curl (la contraseña
se ingresa al ser solicitada, nunca en el comando):

```sh
curl --fail-with-body --user USUARIO_BASIC_EXISTENTE URL_TEMPORAL_EMITIDA
```

Exigir HTTP 200, passed=true y SAPI web, PHP 8.3, upload >=33554432,
post >=41943040, memory >=268435456 bytes y execution >=120 segundos. Solo muestra
estos límites y disponibilidad GD/WebP; no phpinfo, entorno, rutas ni credenciales.
GD/WebP es informativo: el optimizador existente también utiliza ImageMagick.
Guardar la respuesta privadamente. Si falla, no publicar; corregir únicamente la
configuración local ya autorizada y repetir. No ignorar 503 ni usar la lectura CLI
como sustituto. Cerrar **antes de aplicar el candidato**:

```sh
"$PHP" "$P/deploy/production/web-check.php" close
"$PHP" "$P/deploy/production/web-check.php" close
```

Restaura el .htaccess del directorio byte por byte y retira el PHP. Si detecta cambios
concurrentes no sobrescribe: detener y revisar. Al vencer, el PHP responde 404 aunque
falte ejecutar close. No publicar mientras exista deploy-state/web-check.json.

## Los 45 dominios y evidencias existentes

Conservar el inventario y los archivos reales fuera de public_html. Sus SHA deben ser:

- Original: 92f9accd1628abc84d97a6a8d72d097ded426bba0eb3b9dac074de7bceb1bb25.
- Candidato: e7d92aa7480d2189d232b88d9fbf76cacd823ca9938dc230b85b74930c74f1c1.

Se revisaron los archivos completos suministrados. Al quitar el bloque nuevo se
conservan WordPress, la regla /turnos -> Veterinaria y los bloques PHP 8.2/INI de
cPanel. Las reescrituras nuevas y DirectorySlash se limitan al dominio principal
y www. No se cambia DocumentRoot ni configuración de los otros 42 subdominios.
Las pruebas locales no verifican sus DocumentRoot reales ni su salud actual.

Hay seis fallos **anteriores** en la evidencia: produccion, qrsprensa, sd3 y
transporteurbano responden 503; r2 y rafam2 registran 000. No se presentan como
aprobados. La comparación los informa como NO VERIFICABLES y retorna código 2,
salvo reconocimiento explícito del operador con --acknowledge-preexisting-outages.
Ese reconocimiento jamás omite un cambio o fallo nuevo en otro servicio.
HTTP 000 no permite probar que la causa del fallo siga siendo la misma.

Usar las rutas reales de los archivos privados en E (no se incorporan al ZIP):
Copiar allí las cuatro evidencias suministradas antes de ejecutar import y diff.

```sh
E=/home/ensenada/respaldos_privados/evidencias-corte
"$PHP" "$P/deploy/production/compare-domains.php" import "$E/subdominios-pre-corte-20261130.txt" "$E/dominios.json" > "$E/baseline-45.json"
"$PHP" "$P/deploy/production/compare-domains.php" compare "$E/baseline-45.json" --acknowledge-preexisting-outages
sha256sum /home/ensenada/public_html/.htaccess "$E/htaccess-original" "$E/candidate.htaccess"
diff -u "$E/htaccess-original" "$E/candidate.htaccess"
```

El comparador comprueba 45 hosts únicos contra cPanel, rechaza inventarios parciales,
no sigue redirecciones y mantiene verificación TLS. Prueba estado y redirección HTTP;
no reemplaza pruebas funcionales autorizadas de cada sistema crítico. Revisar además
login/consulta normales de sistemas, pagos, haberes, turnos y Veterinaria sin efectuar
transacciones, y conservar evidencia antes/después con sus responsables.

## Activación y publicación: pasos separados del operador

Primero confirmar todos los controles anteriores, custodia AES-256 externa y
restauración aceptada del respaldo de 80 MB. Mantener staging aparcado. Verificar
que el único SYNTHETIC no pertenece al conjunto público ni a una cuenta activa;
la aprobación existente sigue aplicando y el incremento no reclasifica elementos.
No crear contenido Hacienda ficticio para satisfacer la aceptación.

```sh
"$PHP" "$H" activate --schema-config="$S" --authorize-session-revocation --authorize-production --accept-cpanel-dml-production-risk
"$PHP" "$P/deploy/production/control.php" check
```

Esto autoriza la revocación existente, no cambia contraseñas. No publica por sí solo:
el .htaccess principal sigue sirviendo WordPress. El candidato debe tener su receipt
ligado al SHA del original. Generar una salida nueva y exigir igualdad exacta con
el candidato revisado. Si esa salida ya existe, no sobrescribirla: comprobar su
SHA y receipt. Solo tras la aprobación humana del diff y de los servicios:

```sh
"$PHP" "$P/deploy/production/cutover.php" candidate /home/ensenada/public_html/.htaccess "$E/candidate-final.htaccess"
cmp -s "$E/candidate.htaccess" "$E/candidate-final.htaccess" || exit 1
sha256sum "$E/candidate-final.htaccess"
"$PHP" "$P/deploy/production/cutover.php" apply /home/ensenada/public_html/.htaccess "$E/candidate-final.htaccess" 92f9accd1628abc84d97a6a8d72d097ded426bba0eb3b9dac074de7bceb1bb25 --authorized
"$PHP" "$P/deploy/production/compare-domains.php" compare "$E/baseline-45.json" --after-cutover --acknowledge-preexisting-outages
```

Exigir SHA e7d92aa7480d2189d232b88d9fbf76cacd823ca9938dc230b85b74930c74f1c1.
No inventar ni editar un receipt manualmente ni usar un candidato de otro original.

## Aceptación HTTPS con Hacienda vacía

Usar slug y URLs **aprobados existentes**; no ejemplos ficticios ni IDs inventados.
B es el archivo privado 0600 existente con Basic de staging para comprobar su
aislamiento. El comando no escribe registros ni usa una sesión de administración.

```sh
B=/home/ensenada/respaldos_privados/staging-basic.txt
"$PHP" "$P/deploy/production/acceptance.php" --schema-config="$S" --accept-cpanel-dml-production-risk --allow-empty-hacienda --news=SLUG_APROBADO --image=/uploads/noticias/ARCHIVO_APROBADO --provider=/uploads/proveedores/ARCHIVO_APROBADO --staging-basic-file="$B"
```

El modo vacío exige ambas tablas sin filas, HTTP 200 con [], 404 para identificadores
y documentos inexistentes, 401 administrativos y staging 503; comprueba de nuevo
la ausencia al terminar. No se combina con --hacienda. Si hay un solo borrador o
archivo rechaza el modo vacío; usar entonces el modo completo existente con
--hacienda=ID_PUBLICADO y --private-document=/uploads/hacienda/DOCUMENTO_PRIVADO.

Comprobar ambos dominios, rutas profundas, descarga de main-5AVB2EQE.js con MIME
JavaScript (no el HTML de Angular), /turnos y /turnos/ruta, WordPress /wp-admin/,
PDF/documentos históricos, .well-known, API/archivos de staging 503 aun con Basic y
puente directo 404. En Chromium: login individual, roles, noticia con JPEG/PNG/WebP
de alta resolución, publicación, portada/galería, imagen institucional y descarga.
La documentación oficial de Hacienda se carga por el administrador autorizado
después de publicar; luego ejecutar la aceptación completa sin el modo vacío.

## Interrumpir y revertir inmediatamente

Cualquier nuevo 5xx/000, cambio de redirección, errores PHP, cambio de aplicación o
fallo funcional en un servicio ajeno: detener el corte y restaurar las reglas,
sin intentar reparar ese sistema desde esta migración. También bloquear por límites
web insuficientes, archivos privados públicos, aceptación fallida o diagnóstico sin cerrar.

```sh
"$PHP" "$P/deploy/production/cutover.php" rollback /home/ensenada/public_html/.htaccess "$E/htaccess-original" e7d92aa7480d2189d232b88d9fbf76cacd823ca9938dc230b85b74930c74f1c1 --authorized
"$PHP" "$P/deploy/production/control.php" close
"$PHP" "$P/deploy/production/compare-domains.php" compare "$E/baseline-45.json" --acknowledge-preexisting-outages
```

El SHA fijo bloquea si alguien cambió .htaccess después del corte: no forzar otro
hash sin revisar el cambio. Restaurar el original recupera WordPress; la base sigue
propiedad de producción y conserva todas las escrituras y documentos nuevos.
No recuperar staging ni importar un dump viejo. Si solo se requiere revertir este
incremento de herramientas, con API y diagnóstico cerrados:

```sh
"$PHP" /home/ensenada/iwinds-final-acceptance/update.php rollback-code
```

No publica, reactiva staging ni modifica la base. No se autoriza producción por
resultados locales: la lectura efectiva de PHP web, comprobación en los 45 hosts y
aceptación funcional real deben completarse por el operador.
