<?php

namespace Tests\Unit;

use App\Support\AcceptanceHacienda;
use App\Support\DomainAcceptance;
use App\Support\WebLimits;
use PDO;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class FinalAcceptanceTest extends TestCase
{
    private function db(int $publications = 0, int $documents = 0): PDO
    {
        $pdo = new PDO('sqlite::memory:');
        $pdo->exec('CREATE TABLE publicaciones_hacienda(id INT); CREATE TABLE archivos_hacienda(id INT)');
        if ($publications) {
            $pdo->exec('INSERT INTO publicaciones_hacienda VALUES(1)');
        }if ($documents) {
            $pdo->exec('INSERT INTO archivos_hacienda VALUES(1)');
        }

        return $pdo;
    }

    public function test_empty_mode_is_explicit_and_does_not_write(): void
    {
        $pdo = $this->db();
        self::assertTrue(AcceptanceHacienda::mode(['allow-empty-hacienda' => false], $pdo));
        self::assertFalse(AcceptanceHacienda::mode(['hacienda' => '123'], $pdo));
        self::assertSame(0, (int) $pdo->query('SELECT COUNT(*) FROM publicaciones_hacienda')->fetchColumn());
    }

    public static function invalidEmpty(): iterable
    {
        yield 'publication' => [['allow-empty-hacienda' => false], 1, 0];
        yield 'orphan file' => [['allow-empty-hacienda' => false], 0, 1];
        yield 'mixed modes' => [['allow-empty-hacienda' => false, 'hacienda' => '1'], 0, 0];
        yield 'no mode' => [[], 0, 0];
        yield 'value instead of flag' => [['allow-empty-hacienda' => 'yes'], 0, 0];
    }

    #[DataProvider('invalidEmpty')]
    public function test_rejects_false_emptiness_or_implicit_mode(array $options, int $p, int $d): void
    {
        $this->expectException(RuntimeException::class);
        AcceptanceHacienda::mode($options, $this->db($p, $d));
    }

    public static function invalidLists(): iterable
    {
        foreach (['{}', '{"data":[]}', 'null', '[{}]', 'false', '[]junk', '"[]"'] as $body) {
            yield [$body];
        }
    }

    #[DataProvider('invalidLists')]
    public function test_empty_json_contract_is_exact(string $body): void
    {
        self::assertFalse(AcceptanceHacienda::emptyList($body));
        self::assertTrue(AcceptanceHacienda::emptyList(" []\n"));
    }

    private static function hosts(): array
    {
        return ['ensenada.gov.ar', 'www.ensenada.gov.ar', 'prueba.ensenada.gov.ar', ...array_map(fn ($id) => "fixture-$id.ensenada.gov.ar", range(1, 42))];
    }

    public function test_domain_inventory_is_complete_and_preserves_known_outages(): void
    {
        $hosts = self::hosts();
        $tsv = implode("\n", array_map(fn ($h) => $h."\t".($h === $hosts[3] ? '503' : '200')."\t", $hosts));
        $input = json_encode(['result' => ['data' => ['main_domain' => 'ensenada.gov.ar', 'sub_domains' => array_values(array_diff($hosts, ['ensenada.gov.ar', 'www.ensenada.gov.ar']))]]]);
        $baseline = DomainAcceptance::import($tsv, $input);
        $records = DomainAcceptance::baseline($baseline);
        self::assertCount(45, $records);
        self::assertTrue(DomainAcceptance::unavailable($records[$hosts[3]]));
        self::assertSame(hash('sha256', $tsv), $baseline['source_sha256']);
        $before = $records[$hosts[3]];
        self::assertTrue(DomainAcceptance::matches($before, $before, false));
        $after = [...$before, 'status' => 200];
        self::assertFalse(DomainAcceptance::matches($before, $after, true));
        $before = $records[$hosts[4]];
        $after = [...$before, 'status' => 503];
        self::assertFalse(DomainAcceptance::matches($before, $after, true));
    }

    public static function badInventory(): iterable
    {
        $good = implode("\n", self::hosts());
        yield 'missing' => [implode("\n", array_slice(self::hosts(), 1))];
        yield 'duplicate' => [$good."\nensenada.gov.ar"];
        foreach (['evil.test', 'http://ensenada.gov.ar', 'ensenada.gov.ar:443', 'ensenada.gov.ar/secret', 'ensenada.gov.ar@evil.test'] as $bad) {
            yield $bad => [str_replace('fixture-1.ensenada.gov.ar', $bad, $good)];
        }
    }

    #[DataProvider('badInventory')]
    public function test_incomplete_or_unsafe_inventory_is_rejected(string $text): void
    {
        $this->expectException(RuntimeException::class);
        DomainAcceptance::inventory($text);
    }

    public function test_only_the_two_explicit_target_hosts_may_change(): void
    {
        $before = ['url' => 'https://ensenada.gov.ar/', 'status' => 301, 'location' => 'https://www.ensenada.gov.ar/', 'content_type' => null];
        self::assertTrue(DomainAcceptance::matches($before, [...$before, 'status' => 302], true));
        self::assertFalse(DomainAcceptance::matches($before, [...$before, 'status' => 302], false));
        self::assertFalse(DomainAcceptance::matches($before, [...$before, 'status' => 302, 'location' => 'https://other.test/'], true));
    }

    public function test_web_limits_never_confuse_cli_and_web(): void
    {
        $ini = ['memory_limit' => '256M', 'upload_max_filesize' => '32M', 'post_max_size' => '40M', 'max_execution_time' => '120'];
        self::assertTrue(WebLimits::measure($ini, 'fpm-fcgi', 80336, false)['passed']);
        self::assertTrue(WebLimits::measure($ini, 'litespeed', 80336, false)['passed']);
        self::assertFalse(WebLimits::measure($ini, 'cli', 80336, true)['passed']);
        foreach (['memory_limit' => '128M', 'upload_max_filesize' => '2M', 'post_max_size' => '8M', 'max_execution_time' => '30'] as $key => $bad) {
            self::assertFalse(WebLimits::measure([...$ini, $key => $bad], 'fpm-fcgi', 80336, true)['passed']);
        }
    }

    public function test_temporary_check_requires_all_security_conditions(): void
    {
        $record = ['name' => 'test.php', 'ip' => '192.0.2.1', 'expires_at' => 1100];
        $server = ['HTTPS' => 'on', 'HTTP_HOST' => 'www.ensenada.gov.ar', 'REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/web-produccion/test.php', 'REMOTE_ADDR' => '192.0.2.1', 'REMOTE_USER' => 'operator', 'AUTH_TYPE' => 'Basic'];
        self::assertTrue(WebLimits::allowed($server, $record, 1000));
        self::assertFalse(WebLimits::allowed($server, $record, 1100));
        foreach (['REMOTE_USER' => '', 'AUTH_TYPE' => 'Bearer', 'REMOTE_ADDR' => '192.0.2.2', 'HTTPS' => 'off', 'HTTP_HOST' => 'prueba.ensenada.gov.ar', 'REQUEST_METHOD' => 'POST', 'REQUEST_URI' => '/web-produccion/test.php?bypass=1', 'HTTP_X_FORWARDED_FOR' => '192.0.2.1', 'HTTP_ORIGIN' => 'https://evil.test'] as $key => $bad) {
            self::assertFalse(WebLimits::allowed([...$server, $key => $bad], $record, 1000));
        }
    }
}
