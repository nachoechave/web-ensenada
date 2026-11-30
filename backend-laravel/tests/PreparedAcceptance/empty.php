<?php

require '/source/tests/SharedDatabase/common.php';
require '/source/tests/Fixtures/HaciendaDocuments.php';
require '/source/tests/Fixtures/ProviderDocuments.php';
use App\Support\SharedDatabaseAudit as Audit;
use App\Support\SharedDatabaseLease as Lease;
use Tests\Fixtures\HaciendaDocuments;
use Tests\Fixtures\ProviderDocuments;

$admin = http();
ok($admin->post('/api/auth/login', ['json' => ['email' => 'admin@example.test', 'password' => 'Synthetic-Production-Test-123!']])->getStatusCode() === 200, 'sesión sintética para preparar recursos de otros módulos');
$im = imagecreatetruecolor(32, 18);
ob_start();
imagejpeg($im);
$jpeg = ob_get_clean();
imagedestroy($im);
$r = $admin->post('/api/admin/archivos/noticias', ['multipart' => [['name' => 'archivo', 'contents' => $jpeg, 'filename' => 'synthetic.jpg']]]);
ok($r->getStatusCode() === 200, 'imagen real de noticia para aceptación');
$image = json_decode((string) $r->getBody(), true)['url'];
$payload = ['titulo' => 'Noticia sintética con Hacienda vacía', 'bajada' => 'Prueba aislada', 'contenido' => 'Sin datos municipales reales', 'imagen' => $image, 'imagenes' => [$image], 'categoria' => 'Prueba', 'fechaPublicacion' => '2026-11-30', 'estado' => 'PUBLICADA', 'destacada' => true];
$r = $admin->post('/api/admin/noticias', ['json' => $payload]);
ok($r->getStatusCode() === 201, 'noticia aprobada solo en fixture');
$news = json_decode((string) $r->getBody(), true);
$r = $admin->post('/api/admin/proveedores/documentos', ProviderDocuments::upload(HaciendaDocuments::pdf()));
ok($r->getStatusCode() === 201, 'proveedor para aceptación');
$provider = json_decode((string) $r->getBody(), true);
$basic = '/home/ensenada/respaldos_privados/staging-basic-empty.txt';
file_put_contents($basic, 'staging:synthetic-basic-only');
chmod($basic, 0600);
$args = ['-d', 'curl.cainfo=/tmp/cert.pem', P.'/deploy/production/acceptance.php', '--schema-config='.C, '--news='.$news['slug'], '--image='.$image, '--provider='.$provider['url'], '--staging-basic-file='.$basic,
    ...(getenv('ENSENADA_TEST_DATABASE_PROFILE') === 'cpanel-dml' ? ['--accept-cpanel-dml-production-risk'] : [])];
command($args, false);
command([...$args, '--allow-empty-hacienda', '--hacienda=1'], false);
$before = Audit::fullDigest(schema(), Lease::key());
$p = command([...$args, '--allow-empty-hacienda']);
echo $p->getOutput();
ok(Audit::fullDigest(schema(), Lease::key()) === $before, 'aceptación vacía no crea registros, usuarios, sesiones ni fixtures');
ok((int) schema()->query('SELECT COUNT(*) FROM publicaciones_hacienda')->fetchColumn() === 0 && (int) schema()->query('SELECT COUNT(*) FROM archivos_hacienda')->fetchColumn() === 0, 'ambas tablas de Hacienda siguen vacías');
$r = $admin->post('/api/admin/hacienda', ['json' => ['titulo' => 'Solo borrador sintético', 'descripcion' => 'Solo Docker', 'tipo' => 'PRESUPUESTO', 'fechaPublicacion' => '2026-11-30', 'estado' => 'BORRADOR']]);
ok($r->getStatusCode() === 201, 'borrador para prueba negativa, no se publica');
$p = command([...$args, '--allow-empty-hacienda'], false);
ok((int) schema()->query('SELECT COUNT(*) FROM publicaciones_hacienda')->fetchColumn() === 1, 'modo vacío rechaza incluso un borrador sin borrarlo');
echo "OK $checks comprobaciones de Hacienda vacía, contratos y ausencia de escrituras\n";
