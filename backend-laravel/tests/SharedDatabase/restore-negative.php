<?php

use App\Support\RevocationTrigger;
use App\Support\RevocationTriggerProbe;
use App\Support\SharedDatabaseAudit;

// Only the disposable restore runner invokes this; no account/DDL operation here.
if (! is_file('/.dockerenv') || getenv('ENSENADA_ISOLATED_RESTORE') !== 'authorized-disposable') {
    exit(1);
}
require '/source/vendor/autoload.php';
$schema = new PDO('mysql:host=127.0.0.1;dbname=ensenada_web;charset=utf8mb4', 'ensenada_web_schema', getenv('RESTORE_SCHEMA_PASSWORD'), [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$actor = new PDO('mysql:host=127.0.0.1;dbname=ensenada_web;charset=utf8mb4', 'ensenada_web_app', getenv('RESTORE_APP_PASSWORD'), [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$before = SharedDatabaseAudit::fullDigest($schema, 'synthetic-local-test-digest-key');
RevocationTrigger::describe($schema);
try {
    RevocationTriggerProbe::prove($actor, $schema);
    throw new RuntimeException('DEFINER inexistente recibió aprobación.');
} catch (PDOException $e) {
    if ((int) ($e->errorInfo[1] ?? 0) !== 1449) {
        throw $e;
    }
}
if ($actor->inTransaction() || SharedDatabaseAudit::fullDigest($schema, 'synthetic-local-test-digest-key') !== $before) {
    throw new RuntimeException('Datos modificados por comprobación fallida.');
}
echo "OK 3 comprobaciones: DEFINER ausente rechazado, rollback y datos íntegros\n";
