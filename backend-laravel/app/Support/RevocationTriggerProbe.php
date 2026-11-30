<?php

namespace App\Support;

use PDO;
use RuntimeException;

/** Transient DML only: explicit authorization at the CLI boundary; always rolls back. */
final class RevocationTriggerProbe
{
    public static function prove(PDO $actor, PDO $schema): array
    {
        SharedDatabaseAudit::schema($schema);
        $descriptor = RevocationTrigger::describe($schema);
        if ($actor->inTransaction()) {
            throw new RuntimeException('La prueba requiere una conexión sin transacción previa.');
        }
        $cases = ['unchanged' => false, 'password' => true, 'email_case' => true, 'deactivation' => true];
        $actor->beginTransaction();
        try {
            $user = $actor->query("SELECT * FROM usuarios WHERE activo=1 AND email REGEXP '[A-Za-z]' ORDER BY id LIMIT 1 FOR UPDATE")->fetch(PDO::FETCH_ASSOC);
            if (! $user) {
                throw new RuntimeException('Cuenta activa existente con correo ASCII requerida; no se crea ni sustituye.');
            }
            $sessions = $actor->prepare('SELECT * FROM auth_sessions WHERE usuario_id=? ORDER BY token_hash');
            $sessions->execute([$user['id']]);
            $beforeSessions = $sessions->fetchAll(PDO::FETCH_ASSOC);
            foreach ($cases as $name => $revokes) {
                $actor->exec('SAVEPOINT trigger_probe');
                $token = hash('sha256', random_bytes(32));
                $actor->prepare('INSERT INTO auth_sessions(token_hash,usuario_id,token_version,created_at,expires_at) VALUES(?,?,?,?,?)')->execute([$token, $user['id'], $user['token_version'], time(), time() + 60]);
                [$field,$value] = match ($name) {
                    'password' => ['password', (($user['password'][0] ?? '') === 'X' ? 'Y' : 'X').substr($user['password'], 1)],
                    'email_case' => ['email', self::otherCase($user['email'])],
                    'deactivation' => ['activo', 0],default => ['activo', 1]
                };
                $actor->prepare('UPDATE usuarios SET `'.$field.'`=? WHERE id=?')->execute([$value, $user['id']]);
                $q = $actor->prepare('SELECT token_version FROM usuarios WHERE id=?');
                $q->execute([$user['id']]);
                $version = (int) $q->fetchColumn();
                $q = $actor->prepare('SELECT COUNT(*) FROM auth_sessions WHERE token_hash=?');
                $q->execute([$token]);
                $remaining = (int) $q->fetchColumn();
                if ($version !== (int) $user['token_version'] + ($revokes ? 1 : 0) || $remaining !== ($revokes ? 0 : 1)) {
                    throw new RuntimeException('El trigger no cumple revocación/versión: '.$name);
                }
                $actor->exec('ROLLBACK TO SAVEPOINT trigger_probe');
            }
        } finally {
            if ($actor->inTransaction()) {
                $actor->rollBack();
            }
        }
        $query = $actor->prepare('SELECT * FROM usuarios WHERE id=?');
        $query->execute([$user['id']]);
        $sessions->execute([$user['id']]);
        if ($query->fetch(PDO::FETCH_ASSOC) !== $user || $sessions->fetchAll(PDO::FETCH_ASSOC) !== $beforeSessions) {
            throw new RuntimeException('No se pudo demostrar restauración exacta del usuario y sus sesiones.');
        }
        // Inspect again: do not attest a different definition after the transaction.
        if (RevocationTrigger::describe($schema) !== $descriptor) {
            throw new RuntimeException('El trigger cambió durante la prueba.');
        }

        return ['version' => 1, 'descriptor_sha256' => $descriptor['descriptor_sha256'], 'metadata' => $descriptor['metadata'],
            'actor' => $actor->query('SELECT CURRENT_USER()')->fetchColumn(), 'cases' => array_keys($cases), 'rollback_verified' => true];
    }

    private static function otherCase(string $email): string
    {
        if (! preg_match('/[A-Za-z]/', $email, $m, PREG_OFFSET_CAPTURE)) {
            throw new RuntimeException('Correo no apto para prueba reversible de mayúsculas.');
        }
        $char = $m[0][0];

        return substr_replace($email, ctype_upper($char) ? strtolower($char) : strtoupper($char), $m[0][1], 1);
    }
}
