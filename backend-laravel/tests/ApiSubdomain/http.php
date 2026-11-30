<?php

require '/source/tests/SharedDatabase/common.php';
require '/source/tests/Fixtures/HaciendaDocuments.php';
require '/source/tests/Fixtures/ProviderDocuments.php';
use App\Auth\JwtSessions;
use App\Support\ProductionTransport;
use App\Support\SharedDatabaseAudit;
use App\Support\SharedDatabaseLease as Lease;
use App\Support\WebLimits;
use GuzzleHttp\Client;
use GuzzleHttp\Cookie\CookieJar;
use Psr\Http\Message\ResponseInterface;
use Tests\Fixtures\HaciendaDocuments;
use Tests\Fixtures\ProviderDocuments;

final class ApiTestClient extends Client
{
    public function __construct()
    {
        parent::__construct(['base_uri' => ProductionTransport::API, 'verify' => '/tmp/cert.pem', 'proxy' => '',
            'http_errors' => false, 'allow_redirects' => false, 'cookies' => new CookieJar,
            'headers' => ['Origin' => ProductionTransport::FRONTEND, 'Sec-Fetch-Site' => 'same-site', 'Sec-Fetch-Mode' => 'cors', 'Sec-Fetch-Dest' => 'empty']]);
    }

    public function request(string $method, $uri = '', array $options = []): ResponseInterface
    {
        $skip = $options['_skip_csrf'] ?? false;
        unset($options['_skip_csrf']);
        if (! $skip && ! in_array(strtoupper($method), ['GET', 'HEAD', 'OPTIONS'], true)) {
            $csrf = parent::request('GET', '/api/auth/csrf');
            if ($csrf->getStatusCode() !== 200) {
                throw new RuntimeException('Bootstrap CSRF no disponible: '.$csrf->getStatusCode());
            }
            $token = json_decode((string) $csrf->getBody(), true, flags: JSON_THROW_ON_ERROR)['csrfToken'];
            $options['headers']['X-CSRF-TOKEN'] = $token;
        }

        return parent::request($method, $uri, $options);
    }
}
function apiStatus($response, int $status, string $label): void
{
    ok($response->getStatusCode() === $status, "$label HTTP ".$response->getStatusCode().' esperado '.$status.' body='.substr((string) $response->getBody(), 0, 100));
}
function apiJson($response): array
{
    return json_decode((string) $response->getBody(), true, flags: JSON_THROW_ON_ERROR);
}
function apiLogin(string $role): ApiTestClient
{
    $client = new ApiTestClient;
    $response = $client->post('/api/auth/login', ['json' => ['email' => "$role@example.test", 'password' => 'Synthetic-Production-Test-123!']]);
    apiStatus($response, 200, 'login '.$role);
    ok(apiJson($response)['token'] === '', 'JWT no expuesto en JSON');
    foreach ($response->getHeader('Set-Cookie') as $cookie) {
        ok(str_contains($cookie, 'secure') && str_contains($cookie, 'httponly') && str_contains($cookie, 'samesite=strict') && ! str_contains(strtolower($cookie), 'domain='), 'cookies API host-only seguras');
    }

    return $client;
}

$anon = new ApiTestClient;
command([P.'/deploy/production/control.php', 'close']);
command(['-d', 'curl.cainfo=/tmp/cert.pem', '/source/tests/ApiSubdomain/domains.php', 'closed']);
$dataBefore = SharedDatabaseAudit::fullDigest(schema(), Lease::key());
apiStatus($anon->get('/api/site-content'), 503, 'API instalada cerrada');
apiStatus($anon->request('OPTIONS', '/api/auth/login', ['headers' => ['Access-Control-Request-Method' => 'POST', 'Access-Control-Request-Headers' => 'content-type,x-csrf-token']]), 503, 'preflight no abre API');
$diagnostic = P.'/deploy/production/web-check.php';
command([$diagnostic, 'prepare', '--ip=127.0.0.1', '--basic-file=/home/ensenada/basic.htpasswd', '--authorize-temporary-web-check']);
$record = WebLimits::record();
$url = ProductionTransport::API.'/'.$record['name'];
$plain = new Client(['verify' => '/tmp/cert.pem', 'http_errors' => false, 'proxy' => '', 'allow_redirects' => false]);
ok($plain->get($url)->getStatusCode() !== 200, 'diagnóstico exige Basic');
$result = $plain->get($url, ['auth' => ['staging', 'synthetic-basic-only']]);
apiStatus($result, 200, 'diagnóstico protegido');
$facts = apiJson($result);
ok($facts['php'] === '8.3' && $facts['sapi'] === 'fpm-fcgi' && $facts['passed'] === true && $facts['gd_webp'] === true, 'PHP83 FPM efectivo y límites/GD medidos por HTTPS');
ok($facts['limits']['memory_limit'] >= 268435456 && $facts['limits']['upload_max_filesize'] >= 33554432 && $facts['limits']['post_max_size'] >= 41943040, 'límites efectivos requeridos');
command([$diagnostic, 'close']);
ok($plain->get($url)->getStatusCode() !== 200, 'diagnóstico retirado');
ok(SharedDatabaseAudit::fullDigest(schema(), Lease::key()) === $dataBefore, 'diagnóstico y preflight cerrados no escriben SQL');
$marker = P.'/.iwinds-production-enabled';
file_put_contents($marker, 'production-v1 '.Lease::fingerprint(SharedDatabaseAudit::env(P))."\n");
chmod($marker, 0600);
apiStatus($anon->get('/api/site-content'), 503, 'marcador legacy no abre nuevo origen');
unlink($marker);
hand('activate', ['--schema-config='.C, '--authorize-production', '--authorize-session-revocation']);
command(['-d', 'curl.cainfo=/tmp/cert.pem', '/source/tests/ApiSubdomain/domains.php', 'active']);
$sameSite = ['Access-Control-Request-Method' => 'POST', 'Access-Control-Request-Headers' => 'content-type,x-csrf-token'];
$response = $anon->request('OPTIONS', '/api/auth/login', ['headers' => $sameSite]);
apiStatus($response, 204, 'preflight autorizado sin sesión');
ok($response->getHeaderLine('Access-Control-Allow-Origin') === ProductionTransport::FRONTEND && $response->getHeaderLine('Access-Control-Allow-Credentials') === 'true', 'CORS exacto con credenciales');
foreach (['https://prueba.ensenada.gov.ar', 'https://pagos.ensenada.gov.ar', 'null', 'https://www.ensenada.gov.ar.evil.test'] as $origin) {
    apiStatus($anon->request('OPTIONS', '/api/auth/login', ['headers' => [...$sameSite, 'Origin' => $origin]]), 404, 'origen ajeno bloqueado');
}
foreach (['Authorization', 'X-Forwarded-Host'] as $header) {
    apiStatus($anon->request('OPTIONS', '/api/auth/login', ['headers' => ['Access-Control-Request-Method' => 'POST', 'Access-Control-Request-Headers' => $header]]), 404, 'header no permitido');
}
apiStatus($anon->post('/api/auth/login', ['_skip_csrf' => true, 'json' => ['email' => 'admin@example.test', 'password' => 'Synthetic-Production-Test-123!']]), 403, 'login sin CSRF');
foreach (['/ensenada-production.php', '/.env', '/vendor/autoload.php', '/storage/private', '/api/%61dmin/usuarios'] as $path) {
    ok(in_array($plain->get(ProductionTransport::API.$path)->getStatusCode(), [403, 404], true), 'entrada alternativa bloqueada '.$path);
}
schema()->exec('DELETE FROM auth_login_windows');
schema()->exec("UPDATE usuarios SET activo=1 WHERE email IN ('admin@example.test','prensa@example.test','hacienda@example.test')");
$admin = apiLogin('admin');
$prensa = apiLogin('prensa');
$hacienda = apiLogin('hacienda');
apiStatus($prensa->get('/api/admin/noticias', ['headers' => ['Authorization' => 'Bearer forged']]), 404, 'Bearer rechazado incluso con cookie válida');
foreach (['/api/admin/usuarios', '/api/admin/noticias', '/api/admin/site-content', '/api/admin/hacienda', '/api/admin/proveedores/documentos'] as $path) {
    apiStatus($anon->get($path), 401, 'anónimo no administra');
}
apiStatus($prensa->get('/api/admin/usuarios'), 403, 'PRENSA no usuarios');
apiStatus($hacienda->get('/api/admin/noticias'), 403, 'HACIENDA no noticias');
apiStatus($prensa->get('/api/admin/hacienda'), 403, 'PRENSA no Hacienda');
apiStatus($prensa->put('/api/admin/site-content', ['json' => new stdClass]), 403, 'PRENSA no CMS');
$response = $anon->get('/api/auth/me');
apiStatus($response, 401, 'error 401 legible');
ok($response->getHeaderLine('Access-Control-Allow-Origin') === ProductionTransport::FRONTEND, 'CORS también en errores');
$news = ['titulo' => 'Noticia sintética entre orígenes', 'bajada' => 'Prueba local', 'contenido' => 'Contenido sintético para comprobar el contrato.',
    'imagen' => '/assets/ensenada-hero.jpg', 'imagenes' => ['/assets/ensenada-hero.jpg'], 'categoria' => 'Actualidad', 'fechaPublicacion' => '2026-11-30', 'estado' => 'BORRADOR', 'destacada' => true];
$response = $prensa->post('/api/admin/noticias', ['json' => $news]);
apiStatus($response, 201, 'crear noticia');
$id = apiJson($response)['id'];
apiStatus($anon->get('/api/noticias/'.$id), 404, 'borrador inaccesible');
$images = [];
foreach (['jpeg', 'png', 'webp'] as $format) {
    $image = imagecreatetruecolor(4000, 2250);
    ob_start();
    match ($format) {
        'jpeg' => imagejpeg($image), 'png' => imagepng($image), 'webp' => imagewebp($image)
    };
    $bytes = ob_get_clean();
    imagedestroy($image);
    // CLI Apache fixture GD also supports WebP; image processor executes in the separate FPM pool.
    $response = $prensa->post('/api/admin/archivos/noticias', ['multipart' => [['name' => 'archivo', 'contents' => $bytes, 'filename' => 'original.'.$format]]]);
    apiStatus($response, 200, 'upload '.$format);
    $imageUrl = apiJson($response)['url'];
    $images[] = $imageUrl;
    apiStatus($anon->get($imageUrl), 404, 'imagen sin publicar privada');
    $download = $prensa->get($imageUrl, ['headers' => ['Sec-Fetch-Dest' => 'image', 'Sec-Fetch-Mode' => 'cors']]);
    apiStatus($download, 200, 'preview con cookie API y Origin');
    $info = getimagesizefromstring((string) $download->getBody());
    ok(max($info[0], $info[1]) === 1920 && $info['mime'] === 'image/webp', 'optimización 1920px WebP');
    apiStatus($hacienda->get($imageUrl, ['headers' => ['Sec-Fetch-Dest' => 'image', 'Sec-Fetch-Mode' => 'cors']]), 404, 'HACIENDA no preview PRENSA');
}
foreach (['<script>bad</script>', '<svg xmlns="http://www.w3.org/2000/svg"/>'] as $bad) {
    apiStatus($prensa->post('/api/admin/archivos/noticias', ['multipart' => [['name' => 'archivo', 'contents' => $bad, 'filename' => 'foto.jpg']]]), 400, 'archivo falso/corrupto');
}
$large = tmpfile();
ftruncate($large, 30 * 1024 * 1024 + 1);
$tooLarge = $prensa->post('/api/admin/archivos/noticias', ['multipart' => [['name' => 'archivo', 'contents' => $large, 'filename' => 'large.jpg']]]);
apiStatus($tooLarge, 413, 'más de 30 MiB rechazado antes de decodificar');
ok($tooLarge->getHeaderLine('Access-Control-Allow-Origin') === ProductionTransport::FRONTEND, 'error 413 legible desde Angular');
if (is_resource($large)) {
    fclose($large);
}
apiStatus($prensa->post('/api/admin/archivos/noticias', ['_skip_csrf' => true, 'multipart' => [['name' => 'archivo', 'contents' => 'bad', 'filename' => 'x.jpg']]]), 403, 'multipart sin CSRF');
$news['imagen'] = $images[0];
$news['imagenes'] = $images;
$news['estado'] = 'PUBLICADA';
$response = $prensa->put('/api/admin/noticias/'.$id, ['json' => $news]);
apiStatus($response, 200, 'publicar noticia');
ok(apiJson($response)['imagen'] === $images[0], 'contrato conserva rutas relativas almacenadas');
apiStatus($anon->get($images[0]), 200, 'imagen pública sin cookie');
foreach ([ProductionTransport::FRONTEND, ProductionTransport::API, 'https://ensenada.gov.ar', 'https://prueba.ensenada.gov.ar'] as $historicOrigin) {
    $historic = $news;
    $historic['imagen'] = $historicOrigin.$images[0];
    $historic['imagenes'] = [$historicOrigin.$images[0]];
    $response = $prensa->put('/api/admin/noticias/'.$id, ['json' => $historic]);
    apiStatus($response, 200, 'referencia histórica preservada');
    ok(apiJson($response)['imagen'] === $historic['imagen'], 'no reescribir valor histórico almacenado');
    apiStatus($anon->get($images[0]), 200, 'controlador sirve referencia histórica publicada');
}
$news['estado'] = 'BORRADOR';
apiStatus($prensa->put('/api/admin/noticias/'.$id, ['json' => $news]), 200, 'despublicar noticia');
apiStatus($anon->get($images[0]), 404, 'imagen deja de ser pública');
$news['estado'] = 'PUBLICADA';
apiStatus($prensa->put('/api/admin/noticias/'.$id, ['json' => $news]), 200, 'recuperar publicación');
$cms = apiJson($admin->get('/api/admin/site-content'));
$cms['hero']['titulo'] = 'Portal sintético API';
$cms['hero']['imagen'] = $cms['hero']['imagenes'][0] ?? '/assets/ensenada-hero.jpg';
apiStatus($admin->put('/api/admin/site-content', ['json' => $cms]), 200, 'guardar CMS');
ok(apiJson($anon->get('/api/site-content'))['hero']['titulo'] === 'Portal sintético API', 'CMS persistente');
$publication = ['titulo' => 'Hacienda API sintética', 'descripcion' => 'Prueba', 'tipo' => 'PRESUPUESTO', 'fechaPublicacion' => '2026-11-30', 'estado' => 'BORRADOR'];
$response = $hacienda->post('/api/admin/hacienda', ['json' => $publication]);
apiStatus($response, 201, 'crear Hacienda');
$hid = apiJson($response)['id'];
$publication['estado'] = 'PUBLICADA';
apiStatus($hacienda->put('/api/admin/hacienda/'.$hid, ['json' => $publication]), 400, 'publicar sin documento');
$response = $hacienda->post('/api/admin/hacienda/'.$hid.'/archivos', HaciendaDocuments::options(HaciendaDocuments::pdf()));
apiStatus($response, 201, 'adjuntar PDF');
$doc = apiJson($response)['archivos'][0];
apiStatus($anon->get($doc['url']), 404, 'PDF privado público denegado');
apiStatus($hacienda->get('/api/admin/hacienda/'.$hid.'/archivos/'.$doc['id'].'/contenido'), 200, 'descarga administrativa');
apiStatus($hacienda->put('/api/admin/hacienda/'.$hid, ['json' => $publication]), 200, 'publicar Hacienda');
$response = $anon->get($doc['url'].'?descargar=true');
apiStatus($response, 200, 'PDF publicado');
ok(str_contains($response->getHeaderLine('Content-Disposition'), 'attachment') && str_contains($response->getHeaderLine('Cache-Control'), 'no-store'), 'cabeceras PDF seguras');
apiStatus($anon->get($doc['url'], ['headers' => ['Range' => 'bytes=0-4']]), 206, 'rangos preservados');
apiStatus($hacienda->delete('/api/admin/hacienda/'.$hid.'/archivos/'.$doc['id']), 400, 'último documento protegido');
apiStatus($hacienda->delete('/api/admin/hacienda/'.$hid), 204, 'archivar Hacienda');
apiStatus($anon->get($doc['url']), 404, 'archivado privado');
$response = $hacienda->post('/api/admin/proveedores/documentos', ProviderDocuments::upload(HaciendaDocuments::pdf()));
apiStatus($response, 201, 'crear Proveedores');
$provider = apiJson($response);
apiStatus($anon->get($provider['url']), 200, 'descarga Proveedores');
apiStatus($hacienda->put('/api/admin/proveedores/documentos/'.$provider['id'], ['json' => ['titulo' => 'Privado', 'descripcion' => '', 'activo' => false]]), 200, 'ocultar Proveedores');
apiStatus($anon->get($provider['url']), 404, 'proveedor inactivo privado');
$user = ['nombre' => 'Usuario operativo API', 'email' => 'api-user@example.test', 'password' => 'Synthetic-Operational-123!', 'roles' => ['PRENSA'], 'activo' => true];
$response = $admin->post('/api/admin/usuarios', ['json' => $user]);
apiStatus($response, 201, 'crear usuario');
$uid = apiJson($response)['id'];
$actor = new ApiTestClient;
apiStatus($actor->post('/api/auth/login', ['json' => ['email' => $user['email'], 'password' => $user['password']]]), 200, 'login operativo');
$preLogin = new ApiTestClient;
$oldToken = apiJson($preLogin->get('/api/auth/csrf'))['csrfToken'];
apiStatus($preLogin->post('/api/auth/login', ['json' => ['email' => $user['email'], 'password' => $user['password']]]), 200, 'login vincula CSRF a nueva sesión');
apiStatus($preLogin->post('/api/auth/logout', ['_skip_csrf' => true, 'headers' => ['X-CSRF-TOKEN' => $oldToken]]), 403, 'CSRF anterior al login no sirve tras login');
apiStatus($preLogin->post('/api/auth/logout', ['_skip_csrf' => true, 'headers' => ['X-CSRF-TOKEN' => 'v1.forged']]), 403, 'CSRF falsificado bloqueado');
apiStatus($preLogin->get('/api/auth/csrf', ['headers' => ['Origin' => 'https://pagos.ensenada.gov.ar']]), 404, 'subdominio ajeno no obtiene nonce');
apiStatus($admin->put('/api/admin/usuarios/'.$uid.'/roles', ['json' => ['roles' => ['HACIENDA']]]), 200, 'cambiar roles');
apiStatus($actor->get('/api/admin/noticias'), 403, 'roles reales consultados en DB');
apiStatus($admin->put('/api/admin/usuarios/'.$uid.'/activo', ['json' => ['activo' => false]]), 200, 'desactivar');
apiStatus($actor->get('/api/auth/me'), 401, 'sesión revocada');
apiStatus($actor->post('/api/auth/login', ['json' => ['email' => $user['email'], 'password' => $user['password']]]), 403, 'cuenta desactivada no inicia sesión');
apiStatus($admin->put('/api/admin/usuarios/'.$uid.'/activo', ['json' => ['activo' => true]]), 200, 'reactivar');
apiStatus($actor->get('/api/auth/me'), 401, 'reactivación no revive sesión');
apiStatus($admin->put('/api/admin/usuarios/'.$uid.'/password', ['json' => ['password' => 'Synthetic-New-Operational-123!']]), 204, 'restablecer contraseña');
apiStatus($actor->get('/api/auth/me'), 401, 'contraseña restablecida no revive sesión');
$expires = apiLogin('hacienda');
foreach ($expires->getConfig('cookies')->toArray() as $cookie) {
    if ($cookie['Name'] === JwtSessions::API_COOKIE) {
        $stmt = schema()->prepare('UPDATE auth_sessions SET expires_at=? WHERE token_hash=?');
        $stmt->execute([time() - 1, hash('sha256', $cookie['Value'])]);
    }
}
apiStatus($expires->get('/api/auth/me'), 401, 'sesión expirada rechazada');
$profile = apiJson($admin->get('/api/auth/me'));
ok(! str_contains(json_encode($profile), 'password') && ! str_contains(json_encode($profile), 'token_hash'), 'sin secretos');
apiStatus($prensa->post('/api/auth/logout'), 204, 'logout');
apiStatus($prensa->get('/api/auth/me'), 401, 'logout definitivo');
$wordpress = $plain->get('https://www.ensenada.gov.ar/index.php');
apiStatus($wordpress, 200, 'WordPress sigue disponible');
ok(str_starts_with($wordpress->getHeaderLine('X-Actual-PHP'), '8.2.'), 'WordPress ejecuta PHP82 FPM real');
schema()->exec('DELETE FROM auth_login_windows');
$limited = new ApiTestClient;
for ($attempt = 0; $attempt < 10; $attempt++) {
    apiStatus($limited->post('/api/auth/login', ['json' => ['email' => 'unknown@example.test', 'password' => 'Synthetic-Wrong-123!']]), 401, 'intento incorrecto limitado');
}
$blocked = $limited->post('/api/auth/login', ['json' => ['email' => 'unknown@example.test', 'password' => 'Synthetic-Wrong-123!']]);
apiStatus($blocked, 429, 'límite de intentos vigente entre orígenes');
ok((int) $blocked->getHeaderLine('Retry-After') > 0 && $blocked->getHeaderLine('Access-Control-Allow-Origin') === ProductionTransport::FRONTEND, '429 con espera y CORS');
schema()->exec('DELETE FROM auth_login_windows');
file_put_contents('/tmp/api-http-fixture.json', json_encode(['news' => $id, 'images' => $images, 'hacienda' => $hid, 'private' => $doc['url'], 'provider' => $provider['url']], JSON_THROW_ON_ERROR));
echo "OK $checks comprobaciones HTTPS API/PHP-FPM83/MariaDB/CSRF/roles/archivos; principal PHP82\n";
