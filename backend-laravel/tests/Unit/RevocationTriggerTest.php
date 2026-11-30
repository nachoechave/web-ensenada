<?php

namespace Tests\Unit;

use App\Support\RevocationTrigger;
use App\Support\SharedDatabaseAudit;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class RevocationTriggerTest extends TestCase
{
    private static function sql(): string
    {
        return 'CREATE DEFINER=`ensenada`@`localhost` TRIGGER `ensenada_web`.`revoke_auth_sessions` BEFORE UPDATE ON `ensenada_web`.`usuarios` FOR EACH ROW BEGIN
    IF NOT (CAST(OLD.password AS BINARY) <=> CAST(NEW.password AS BINARY))
        OR NOT (CAST(OLD.email AS BINARY) <=> CAST(NEW.email AS BINARY))
        OR (OLD.activo = 1 AND NEW.activo = 0) THEN
        SET NEW.token_version = GREATEST(NEW.token_version, OLD.token_version + 1);
        DELETE FROM auth_sessions WHERE usuario_id = OLD.id;
    END IF;
END';
    }

    private static function context(): array
    {
        $body = substr(self::sql(), strpos(self::sql(), 'BEGIN'));

        return [
            ['Trigger' => 'revoke_auth_sessions', 'SQL Original Statement' => self::sql(), 'sql_mode' => RevocationTrigger::MODE,
                'character_set_client' => 'utf8mb3', 'collation_connection' => 'utf8mb3_general_ci', 'Database Collation' => 'utf8mb4_unicode_520_ci'],
            ['TRIGGER_SCHEMA' => 'ensenada_web', 'TRIGGER_NAME' => 'revoke_auth_sessions', 'EVENT_OBJECT_SCHEMA' => 'ensenada_web', 'EVENT_OBJECT_TABLE' => 'usuarios',
                'EVENT_MANIPULATION' => 'UPDATE', 'ACTION_TIMING' => 'BEFORE', 'ACTION_ORIENTATION' => 'ROW', 'DATABASE_COLLATION' => 'utf8mb4_unicode_520_ci',
                'DEFINER' => 'ensenada@localhost', 'ACTION_ORDER' => 1, 'ACTION_CONDITION' => null, 'ACTION_STATEMENT' => $body,
                'SQL_MODE' => RevocationTrigger::MODE, 'CHARACTER_SET_CLIENT' => 'utf8mb3', 'COLLATION_CONNECTION' => 'utf8mb3_general_ci']];
    }

    public static function representations(): iterable
    {
        yield 'exact iWinds' => [self::sql()];
        yield 'unqualified' => [str_replace('`ensenada_web`.', '', self::sql())];
        yield 'unquoted' => [str_replace('`', '', self::sql())];
        yield 'quoted account' => [str_replace('`ensenada`@`localhost`', "'ensenada'@'localhost'", self::sql())];
        yield 'qualified body' => [str_replace('DELETE FROM auth_sessions', 'DELETE FROM `ensenada_web`.`auth_sessions`', self::sql())];
        yield 'quoted aliases' => [str_replace(['OLD.email', 'NEW.email'], ['`OLD`.`email`', '`NEW`.`email`'], self::sql())];
        yield 'trailing delimiter' => [self::sql().';'];
        yield 'whitespace' => [str_replace(' ', "\n\t", self::sql())];
        yield 'schema account' => [str_replace('`ensenada`@', '`ensenada_web_schema`@', self::sql())];
    }

    #[DataProvider('representations')]
    public function test_only_equivalent_representations_preserve_reference(string $sql): void
    {
        $reference = json_decode(file_get_contents(__DIR__.'/../../deploy/production/schema-reference.json'), true)['trigger:revoke_auth_sessions'];
        self::assertSame($reference, SharedDatabaseAudit::normalizeDdl($sql));
    }

    public static function altered(): iterable
    {
        foreach ([
            'foreign trigger schema' => ['`ensenada_web`.`revoke', '`other`.`revoke'],
            'foreign table schema' => ['ON `ensenada_web`.`usuarios`', 'ON `other`.`usuarios`'],
            'foreign body schema' => ['FROM auth_sessions', 'FROM `other`.`auth_sessions`'],
            'lookalike schema' => ['`ensenada_web`.', '`ensenadaXweb`.'],
            'upper schema' => ['`ensenada_web`.', '`ENSENADA_WEB`.'],
            'other table' => ['`usuarios`', '`usuario_roles`'],
            'event' => ['BEFORE UPDATE', 'BEFORE INSERT'],
            'timing' => ['BEFORE UPDATE', 'AFTER UPDATE'],
            'other definer' => ['`ensenada`@', '`root`@'],
            'remote definer' => ['@`localhost`', '@`external`'],
            'missing binary' => ['CAST(OLD.email AS BINARY)', 'OLD.email'],
            'missing email branch' => ['OR NOT (CAST(OLD.email AS BINARY) <=> CAST(NEW.email AS BINARY))', ''],
            'changed predicate' => ['OLD.activo = 1', 'OLD.activo = 0'],
            'changed target' => ['WHERE usuario_id = OLD.id', 'WHERE usuario_id = NEW.id'],
            'version regression' => ['OLD.token_version + 1', 'OLD.token_version + 0'],
            'changed comparison' => ['<=>', '='],
            'quoted function' => ['GREATEST', '`GREATEST`'],
            'comments' => ['BEGIN', 'BEGIN /* hidden */'],
            'extra statement' => ['END IF;', 'END IF; DELETE FROM usuarios;'],
        ] as $name => [$from,$to]) {
            yield $name => [str_replace($from, $to, self::sql())];
        }
        yield 'stacked SQL' => [self::sql().'; SELECT 1;'];
        yield 'double delimiter' => [self::sql().';;'];
    }

    #[DataProvider('altered')]
    public function test_behavioral_changes_and_foreign_schemas_are_rejected(string $sql): void
    {
        $this->expectException(RuntimeException::class);
        RevocationTrigger::canonicalSql($sql);
    }

    public function test_exact_real_metadata_and_utf8_aliases(): void
    {
        [$show,$info] = self::context();
        $actual = RevocationTrigger::inspect($show, $info);
        self::assertSame('ensenada@localhost', $actual['metadata']['definer']);
        $show['character_set_client'] = 'utf8';
        $show['collation_connection'] = 'utf8_general_ci';
        $info['SQL_MODE'] = implode(',', array_reverse(explode(',', RevocationTrigger::MODE)));
        self::assertSame($actual, RevocationTrigger::inspect($show, $info));
    }

    public static function invalidMetadata(): iterable
    {
        foreach (['TRIGGER_SCHEMA' => 'other', 'EVENT_OBJECT_SCHEMA' => 'other', 'EVENT_OBJECT_TABLE' => 'noticias', 'EVENT_MANIPULATION' => 'DELETE', 'ACTION_TIMING' => 'AFTER',
            'ACTION_ORIENTATION' => 'STATEMENT', 'DEFINER' => 'root@localhost', 'ACTION_ORDER' => 2, 'ACTION_CONDITION' => '1',
            'DATABASE_COLLATION' => 'utf8mb4_general_ci', 'SQL_MODE' => 'ANSI_QUOTES', 'CHARACTER_SET_CLIENT' => 'latin1', 'ACTION_STATEMENT' => 'BEGIN END'] as $key => $value) {
            yield $key => [$key, $value];
        }
    }

    #[DataProvider('invalidMetadata')]
    public function test_metadata_must_agree_with_full_ddl(string $key, mixed $value): void
    {
        [$show,$info] = self::context();
        $info[$key] = $value;
        $this->expectException(RuntimeException::class);
        RevocationTrigger::inspect($show, $info);
    }

    public function test_tables_still_require_exact_definitions(): void
    {
        self::assertSame('CREATE TABLE usuarios (id bigint NOT NULL)', SharedDatabaseAudit::normalizeDdl('CREATE TABLE usuarios (id bigint NOT NULL) AUTO_INCREMENT=50'));
        self::assertNotSame(SharedDatabaseAudit::normalizeDdl('CREATE TABLE usuarios (id bigint)'), SharedDatabaseAudit::normalizeDdl('CREATE TABLE usuarios (id int)'));
    }
}
