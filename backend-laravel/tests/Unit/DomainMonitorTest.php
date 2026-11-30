<?php

namespace Tests\Unit;

use App\Support\DomainMonitor;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class DomainMonitorTest extends TestCase
{
    private function fixture(): array
    {
        $hosts = ['ensenada.gov.ar', 'www.ensenada.gov.ar', 'prueba.ensenada.gov.ar', ...array_map(fn ($id) => "fixture-$id.ensenada.gov.ar", range(1, 42))];
        $base = ['version' => 2, 'domains' => array_map(fn ($host) => ['url' => "https://$host/", 'status' => 200, 'location' => '', 'content_type' => 'text/html'], $hosts)];
        $samples = [];
        foreach (DomainMonitor::targets($base) as $host => $url) {
            $samples[$host] = array_fill(0, 3, ['url' => $url, 'status' => $host === 'api.ensenada.gov.ar' ? 503 : 200, 'location' => '', 'content_type' => 'text/html', 'curl_errno' => 0]);
        }

        return [$base, $samples];
    }

    public function test_all_original_hosts_and_closed_api_must_match_every_sample(): void
    {
        [$base, $samples] = $this->fixture();
        self::assertCount(46, DomainMonitor::evaluate($base, $samples, 503));
        $samples['fixture-1.ensenada.gov.ar'][1]['status'] = 503;
        $result = DomainMonitor::evaluate($base, $samples, 503);
        self::assertFalse($result['fixture-1.ensenada.gov.ar']['ok']);
        self::assertTrue($result['fixture-1.ensenada.gov.ar']['intermittent']);
        self::assertTrue($result['fixture-2.ensenada.gov.ar']['ok']);
    }

    public function test_transient_network_failure_is_not_hidden_by_recovery(): void
    {
        [$base, $samples] = $this->fixture();
        $samples['fixture-1.ensenada.gov.ar'][0]['status'] = 0;
        $samples['fixture-1.ensenada.gov.ar'][0]['curl_errno'] = 28;
        $row = DomainMonitor::evaluate($base, $samples, 503)['fixture-1.ensenada.gov.ar'];
        self::assertFalse($row['ok']);
        self::assertSame([28], $row['curl_errors']);
    }

    public function test_partial_inventory_is_never_accepted(): void
    {
        [$base, $samples] = $this->fixture();
        unset($samples['fixture-1.ensenada.gov.ar']);
        $this->expectException(RuntimeException::class);
        DomainMonitor::evaluate($base, $samples, 503);
    }

    public function test_historical_outage_is_distinguished_from_health(): void
    {
        [$base, $samples] = $this->fixture();
        $host = 'fixture-1.ensenada.gov.ar';
        foreach ($base['domains'] as &$row) {
            if ($row['url'] === "https://$host/") {
                $row['status'] = 503;
            }
        }
        foreach ($samples[$host] as &$row) {
            $row['status'] = 503;
        }
        $row = DomainMonitor::evaluate($base, $samples, 503)[$host];
        self::assertTrue($row['ok']);
        self::assertTrue($row['historical_unavailable']);
    }
}
