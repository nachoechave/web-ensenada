# Cierre de aceptación — 30/11/2026

Incremento para el estado ya preparado sobre fba162d, sin reiniciar la migración.
No hubo acceso remoto, despliegue, activación, cambios de credenciales ni datos reales.

Paquete: web-ensenada-iwinds-final-acceptance.zip, 303149 bytes, 12 entradas,
8 componentes privados. SHA-256:
`fafe2fce92b65c8ee63a4fed5610aadd6e634f8640418956a669373306ccdfd3`.
Dos generaciones independientes dieron los mismos bytes; la regresión final
per-table ejecutó exactamente ese ZIP. Sin .env, vendor, Angular, Apache ni datos.

## Resultado implementado

- acceptance.php permite --allow-empty-hacienda exclusivamente si ambas tablas
  contienen cero filas, incluyendo borradores, archivadas y archivos. Rechaza la
  combinación con --hacienda y conserva el modo completo anterior.
- El modo vacío exige HTTP 200 con el JSON [] exacto, 404 de publicación/documento
  inexistentes, administración 401, staging 503 y ausencia de registros al terminar.
  No crea fixtures. Conserva Noticias, CMS, Proveedores, autenticación, archivos,
  TLS, perfil SQL, trigger y las comprobaciones existentes.
- Instalador privado para owner production / phase prepared, API cerrada. Valida
  todo el baseline anterior, respalda código, admite repetición y rollback y conserva
  estado firmado/aprobaciones/restauración, .env, claves, vendor, cachés y frontend.
- Comprobación temporal de PHP web: Basic existente + IP exacta + HTTPS + host
  exacto + GET sin parámetros, estado firmado y cinco minutos de vigencia. Sin
  phpinfo, Laravel, entorno o consultas SQL. Restaura el .htaccess de web-produccion
  exactamente y retira el PHP. No toca el .htaccess principal ni abre la API.
- Comparación de 45 dominios con inventario cPanel completo. Reconoce las seis
  incidencias previas como NO VERIFICABLES, no como aprobadas; el reconocimiento
  explícito no permite pasar cambios nuevos. Cualquier nuevo fallo retorna 1;
  incidencias previas sin reconocimiento retornan 2.

## Evidencia real revisada, solo lectura

Se leyeron completos htaccess-original, candidate.htaccess, el TSV pre-corte y
dominios.json de la carpeta suministrada. No se redistribuyen en el paquete.

Original: 92f9accd1628abc84d97a6a8d72d097ded426bba0eb3b9dac074de7bceb1bb25.
Candidato: e7d92aa7480d2189d232b88d9fbf76cacd823ca9938dc230b85b74930c74f1c1.

La generación local desde el original produjo exactamente el candidato recibido.
El bloque nuevo está después de Veterinaria y antes de WordPress. WordPress,
HTTP_AUTHORIZATION, bloques INI y handler global ea-php82 permanecen intactos.
Cada reescritura nueva y DirectorySlash están limitados a principal/www. El handler
ea-php83 sigue limitado al directorio web-produccion. No cambia root.fragment.

El inventario tiene 45 hosts únicos: principal, www, staging y 42 adicionales.
produccion, qrsprensa, sd3 y transporteurbano tenían 503; r2 y rafam2, 000.
No se conectó a ellos. Su situación actual y causa no fueron verificadas por el agente.

## Pruebas ejecutadas

| Grupo | Resultado |
|---|---|
| Laravel / SQLite / PHP 8.3.36 | 262 tests, 639 assertions |
| Protección del período de staging | 3 tests, 31 assertions |
| Nuevos casos unitarios de esta entrega | 24 incluidos en los 262 |
| MariaDB 10.11.20 per-table | 890 comprobaciones aprobadas |
| MariaDB 10.11.20 cpanel-dml | 921 comprobaciones aprobadas |
| Instalador preparado, respaldos y PHP web temporal | 34 por perfil, incluidos arriba |
| 45 hosts y herencia Apache | 301 por perfil, incluidos arriba |
| Hacienda vacía HTTPS | 130 de aceptación + 12 de preparación/negativas por perfil |
| Aceptación completa HTTPS | 120 por perfil, conservadas |
| Regresión HTTP de módulos | 132 por perfil |
| Chromium HTTPS / cookies / formularios | 18 por perfil, sin errores JavaScript |
| Imágenes, orientación, transparencia y galería | 22 por perfil |
| Angular | 74 tests y build aprobados; main-5AVB2EQE.js |

Los totales de comprobaciones son los registrados por los scripts, incluyendo las
verificaciones de procesos hijos; no equivalen a 1811 tests PHPUnit distintos.
Las pruebas nativas usan cuentas sin DDL/delegación, datos sintéticos y tmpfs.
La base sintética se restauró nuevamente en otro MariaDB local aislado.

Apache local utilizó los dos archivos reales sin modificar y 45 VirtualHost/nombres
simulados. Se compararon siete rutas por cada uno de los otros 42 dominios: raíz,
API pública, administración, Hacienda, documento, turnos y WordPress. Se preservaron
estado, redirección y cuerpo. Un fallo nuevo simulado bloqueó aun reconociendo las
incidencias anteriores. Las seis respuestas fallidas son simulaciones del baseline,
no pruebas de salud remota. TLS se verificó con un certificado local de pruebas.

La imagen utiliza PHP 8.3 y emula la selección de handlers ea-php82/83; no ejecuta
un PHP 8.2 real ni verifica LSAPI/FPM de iWinds. La prueba web efectiva debe hacerse
en el hosting. La disponibilidad GD/WebP es informativa: el optimizador existente
utiliza también ImageMagick y pasó sus pruebas reales de imágenes en el contenedor.

Fallos corregidos durante la validación: cURL puede devolver NULL cuando no hay
Location; ahora se normaliza a cadena vacía. El primer ensayo lo detectó y los dos
perfiles completos pasaron tras corregirlo. Permanecen advertencias anteriores de
presupuesto JS/CSS y scrollTo de JSDOM; no impidieron tests ni build.

## Archivos del incremento privado (8)

- app/Support/AcceptanceHacienda.php
- app/Support/DomainAcceptance.php
- app/Support/WebLimits.php
- deploy/production/acceptance.php
- deploy/production/compare-domains.php
- deploy/production/web-check.php
- deploy/production/web-limits-template.php
- deploy/production/FINAL-ACCEPTANCE.md

Además: generadores build-prepared-update.php y update-prepared.php; pruebas
PreparedAcceptance y FinalAcceptanceTest; adaptación de compose/setup y del runner
de regresión para instalar el incremento desde el tercer ZIP inmutable.
No se modifican Angular, Spring Boot, esquema, migraciones, política cpanel-dml,
contratos API ni los mecanismos existentes de activación y revocación.

## Bloqueos para la publicación real

1. Medir PHP web en el directorio correcto; .user.ini por sí solo no lo demuestra.
2. Conservar el respaldo aceptado y verificar un complemento de Angular/.user.ini
   si son posteriores. Su huella de datos permanece válida; su TAR no incorpora
   automáticamente esos archivos nuevos. Se probó creación/comparación/extracción
   del complemento en el entorno sintético, sin ejecutar PHP restaurado.
3. Ejecutar las comparaciones reales antes/después y los flujos funcionales de
   los servicios municipales con sus responsables. Las seis incidencias previas
   requieren reconocimiento documentado y no pueden marcarse como saludables.
4. Tras la autorización humana del corte, ejecutar aceptación HTTPS y administrativa
   real, incluyendo cargas grandes. Si Hacienda deja de estar vacía, usar modo completo.

El paquete prepara esas acciones; no las ejecuta remotamente ni aprueba producción.
Rollback inmediato del .htaccess ante impacto ajeno, cierre de API, WordPress
restaurado y base conservada bajo producción. No recuperar staging ni importar
respaldos viejos sobre nuevas escrituras. Comandos en FINAL-ACCEPTANCE.md.
