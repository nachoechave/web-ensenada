<?php

require __DIR__.'/common.php';
use App\Support\RevocationTrigger;
use App\Support\SharedDatabaseAudit as Audit;
use App\Support\SharedDatabaseLease as Lease;
use App\Support\SharedDatabaseTransfer;

$success = ($argv[1] ?? '') === 'positive';
$before = Audit::fullDigest(schema(), Lease::key());
$descriptor = RevocationTrigger::describe(schema());
ok($descriptor['metadata']['definer'] === 'ensenada@localhost', 'DEFINER real conservado');
ok($descriptor['metadata']['charset'] === ['utf8mb3', 'utf8mb3_general_ci'], 'contexto real utf8mb3 conservado');
hand('verify-trigger', ['--schema-config='.C, '--out=/home/ensenada/respaldos_privados/trigger-without-authorization.json'], false);
hand('verify-trigger', ['--schema-config='.C, '--out=/home/ensenada/respaldos_privados/trigger-live.json', '--authorize-trigger-transaction'], $success);
ok(Audit::fullDigest(schema(), Lease::key()) === $before, 'prueba no modifica usuarios ni sesiones ni datos');
if (! $success) {
    ok(! file_exists('/home/ensenada/respaldos_privados/trigger-live.json'), 'DEFINER sin DELETE no recibe atestación');
} else {
    $proof = json_decode(file_get_contents('/home/ensenada/respaldos_privados/trigger-live.json'), true);
    ok($proof['cases'] === ['unchanged', 'password', 'email_case', 'deactivation'] && $proof['rollback_verified'], 'cuatro casos con rollback');
    ok(str_starts_with($proof['actor'], 'ensenada_web_app@'), 'ejecutor de prueba sin privilegios de administración');
    SharedDatabaseTransfer::requireTriggerProof(schema());
}
echo "OK $checks comprobaciones de permisos efectivos ($argv[1])\n";
