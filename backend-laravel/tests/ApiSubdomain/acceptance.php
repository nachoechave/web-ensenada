<?php

require '/source/tests/SharedDatabase/common.php';
$news = schema()->query("SELECT slug,imagen FROM noticias WHERE estado='PUBLICADA' ORDER BY id DESC LIMIT 1")->fetch(PDO::FETCH_ASSOC);
$hid = schema()->query("SELECT id FROM publicaciones_hacienda WHERE estado='PUBLICADA' ORDER BY id DESC LIMIT 1")->fetchColumn();
$provider = schema()->query('SELECT nombre_almacenado FROM documentos_proveedores WHERE activo=1 ORDER BY id DESC LIMIT 1')->fetchColumn();
$private = schema()->query("SELECT a.nombre_almacenado FROM archivos_hacienda a JOIN publicaciones_hacienda p ON p.id=a.publicacion_hacienda_id WHERE p.estado='ARCHIVADA' ORDER BY a.id LIMIT 1")->fetchColumn();
$p = command(['-d', 'curl.cainfo=/tmp/cert.pem', P.'/deploy/production/acceptance.php', '--schema-config='.C, '--news='.$news['slug'], '--hacienda='.$hid,
    '--image='.$news['imagen'], '--provider=/uploads/proveedores/'.$provider, '--private-document=/uploads/hacienda/'.$private,
    '--staging-basic-file=/home/ensenada/respaldos_privados/staging-basic.txt',
    ...(getenv('ENSENADA_TEST_DATABASE_PROFILE') === 'cpanel-dml' ? ['--accept-cpanel-dml-production-risk'] : [])]);
echo $p->getOutput();
echo "OK $checks aceptación adaptada a Angular www/API independiente y staging aislado\n";
