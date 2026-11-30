<?php

namespace App\Support;

use PDO;
use RuntimeException;

/** A deliberately closed grammar for the one audited trigger, not a general SQL normalizer. */
final class RevocationTrigger
{
    public const MODE = 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_AUTO_CREATE_USER,NO_ENGINE_SUBSTITUTION';

    public const DEFINERS = ['ensenada@localhost', 'ensenada_web_schema@localhost'];

    private static function reference(): string
    {
        return json_decode(file_get_contents(dirname(__DIR__, 2).'/deploy/production/schema-reference.json'), true, flags: JSON_THROW_ON_ERROR)['trigger:revoke_auth_sessions'];
    }

    private static function tokens(string $sql): array
    {
        $tokens = [];
        $offset = 0;
        while ($offset < strlen($sql)) {
            if (! preg_match('/\G(?:\s+|`([A-Za-z_][A-Za-z0-9_]*)`|\x27([A-Za-z_][A-Za-z0-9_]*)\x27|([A-Za-z_][A-Za-z0-9_]*)|([0-9]+)|(<=>|[=.,@();+]))/A', $sql, $match, 0, $offset)) {
                throw new RuntimeException('Sintaxis de trigger fuera de la representación verificada.');
            }
            $offset += strlen($match[0]);
            if (trim($match[0]) === '') {
                continue;
            }
            $kind = isset($match[1]) && $match[1] !== '' ? 'quoted' : (isset($match[2]) && $match[2] !== '' ? 'string' : 'bare');
            $value = $kind === 'quoted' ? $match[1] : ($kind === 'string' ? $match[2] : $match[0]);
            $tokens[] = ['value' => $value, 'kind' => $kind];
        }

        return $tokens;
    }

    private static function expect(array $tokens, int &$at, string $word): void
    {
        $token = $tokens[$at++] ?? [];
        if (($token['kind'] ?? '') !== 'bare' || strtoupper($token['value'] ?? '') !== $word) {
            throw new RuntimeException('Cabecera de trigger alterada.');
        }
    }

    private static function physical(array $tokens, int &$at, string $name): void
    {
        $first = $tokens[$at++] ?? [];
        if (($first['kind'] ?? '') === 'string') {
            throw new RuntimeException('Identificador SQL inválido.');
        }
        if (($tokens[$at]['value'] ?? null) === '.') {
            if (($first['value'] ?? '') !== 'ensenada_web') {
                throw new RuntimeException('Esquema explícito ajeno al portal.');
            }
            $at++;
            $first = $tokens[$at++] ?? [];
        }
        if (($first['value'] ?? '') !== $name || ($first['kind'] ?? '') === 'string') {
            throw new RuntimeException('Nombre físico de trigger/tabla no permitido.');
        }
    }

    private static function body(array $tokens): array
    {
        if (($tokens[count($tokens) - 1]['value'] ?? '') === ';') {
            array_pop($tokens);
        }
        $values = [];
        for ($i = 0; $i < count($tokens); $i++) {
            $t = $tokens[$i];
            $word = strtoupper($t['value']);
            if ($word === 'DELETE' && $t['kind'] === 'bare') {
                $values[] = 'DELETE';
                $i++;
                self::expect($tokens, $i, 'FROM');
                $values[] = 'FROM';
                self::physical($tokens, $i, 'auth_sessions');
                $values[] = 'AUTH_SESSIONS';
                $i--;

                continue;
            }
            if ($t['kind'] === 'string' || ($t['kind'] === 'quoted' && ! in_array($word, ['OLD', 'NEW', 'PASSWORD', 'EMAIL', 'ACTIVO', 'TOKEN_VERSION', 'USUARIO_ID', 'ID'], true))) {
                throw new RuntimeException('Literal o identificador no verificado en el cuerpo.');
            }
            $values[] = $word;
        }

        return $values;
    }

    private static function parse(string $sql, bool $reference = false): array
    {
        $tokens = self::tokens($sql);
        $at = 0;
        foreach (['CREATE', 'DEFINER', '='] as $word) {
            self::expect($tokens, $at, $word);
        }
        if ($reference && ($tokens[$at]['value'] ?? '') === 'CURRENT_USER') {
            $definer = 'CURRENT_USER';
            $at++;
        } else {
            $user = $tokens[$at++] ?? [];
            self::expect($tokens, $at, '@');
            $host = $tokens[$at++] ?? [];
            $definer = ($user['value'] ?? '').'@'.($host['value'] ?? '');
            if (! in_array($definer, self::DEFINERS, true)) {
                throw new RuntimeException('DEFINER no contemplado; no se asumen sus privilegios.');
            }
        }
        self::expect($tokens, $at, 'TRIGGER');
        self::physical($tokens, $at, 'revoke_auth_sessions');
        foreach (['BEFORE', 'UPDATE', 'ON'] as $word) {
            self::expect($tokens, $at, $word);
        }
        self::physical($tokens, $at, 'usuarios');
        foreach (['FOR', 'EACH', 'ROW'] as $word) {
            self::expect($tokens, $at, $word);
        }

        return ['definer' => $definer, 'body' => self::body(array_slice($tokens, $at))];
    }

    public static function canonicalSql(string $sql): string
    {
        $reference = self::reference();
        $expected = self::parse($reference, true);
        $actual = self::parse($sql, $sql === $reference);
        if ($actual['body'] !== $expected['body']) {
            throw new RuntimeException('El cuerpo completo del trigger no coincide.');
        }

        return $reference;
    }

    private static function mode(string $mode): array
    {
        $parts = explode(',', $mode);
        sort($parts);
        $expected = explode(',', self::MODE);
        sort($expected);
        if ($parts !== $expected) {
            throw new RuntimeException('sql_mode de creación del trigger fuera del perfil verificado.');
        }

        return $parts;
    }

    private static function charset(string $charset, string $collation): array
    {
        $charset = $charset === 'utf8' ? 'utf8mb3' : $charset;
        $collation = $collation === 'utf8_general_ci' ? 'utf8mb3_general_ci' : $collation;
        if (! in_array([$charset, $collation], [['utf8mb3', 'utf8mb3_general_ci'], ['utf8mb4', 'utf8mb4_general_ci'], ['utf8mb4', 'utf8mb4_unicode_520_ci']], true)) {
            throw new RuntimeException('Contexto de caracteres del trigger no verificado.');
        }

        return [$charset, $collation];
    }

    public static function inspect(array $show, array $info): array
    {
        $canonical = self::canonicalSql($show['SQL Original Statement'] ?? '');
        $parsed = self::parse($show['SQL Original Statement']);
        foreach (['TRIGGER_SCHEMA' => 'ensenada_web', 'TRIGGER_NAME' => 'revoke_auth_sessions', 'EVENT_OBJECT_SCHEMA' => 'ensenada_web', 'EVENT_OBJECT_TABLE' => 'usuarios',
            'EVENT_MANIPULATION' => 'UPDATE', 'ACTION_TIMING' => 'BEFORE', 'ACTION_ORIENTATION' => 'ROW', 'DATABASE_COLLATION' => 'utf8mb4_unicode_520_ci'] as $key => $value) {
            if (($info[$key] ?? null) !== $value) {
                throw new RuntimeException('Metadatos del trigger incompatibles: '.$key);
            }
        }
        if (($show['Trigger'] ?? '') !== 'revoke_auth_sessions' || ($show['Database Collation'] ?? '') !== 'utf8mb4_unicode_520_ci'
            || ($info['DEFINER'] ?? '') !== $parsed['definer'] || (string) ($info['ACTION_ORDER'] ?? '') !== '1') {
            throw new RuntimeException('Contexto o DEFINER del trigger no coincide.');
        }
        // ACTION_CONDITION must be present and NULL; ?? cannot distinguish that value.
        if (! array_key_exists('ACTION_CONDITION', $info) || $info['ACTION_CONDITION'] !== null) {
            throw new RuntimeException('Condición del trigger inesperada.');
        }
        if (self::mode($show['sql_mode'] ?? '') !== self::mode($info['SQL_MODE'] ?? '')
            || self::charset($show['character_set_client'] ?? '', $show['collation_connection'] ?? '') !== self::charset($info['CHARACTER_SET_CLIENT'] ?? '', $info['COLLATION_CONNECTION'] ?? '')
            || self::body(self::tokens($info['ACTION_STATEMENT'] ?? '')) !== $parsed['body']) {
            throw new RuntimeException('SHOW CREATE e INFORMATION_SCHEMA no coinciden.');
        }
        $metadata = ['definer' => $parsed['definer'], 'sql_mode' => self::mode($show['sql_mode']), 'charset' => self::charset($show['character_set_client'], $show['collation_connection']),
            'database_collation' => 'utf8mb4_unicode_520_ci', 'canonical_sha256' => hash('sha256', $canonical)];

        return ['canonical' => $canonical, 'metadata' => $metadata, 'descriptor_sha256' => hash('sha256', json_encode($metadata, JSON_THROW_ON_ERROR))];
    }

    public static function describe(PDO $pdo): array
    {
        $show = $pdo->query('SHOW CREATE TRIGGER revoke_auth_sessions')->fetch(PDO::FETCH_ASSOC);
        $rows = $pdo->query("SELECT * FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA=DATABASE() AND TRIGGER_NAME='revoke_auth_sessions'")->fetchAll(PDO::FETCH_ASSOC);
        if (! $show || count($rows) !== 1) {
            throw new RuntimeException('Trigger ausente o metadatos no visibles.');
        }

        return self::inspect($show, $rows[0]);
    }
}
