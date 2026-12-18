<?php

namespace Poller\Tests\Tasks;

use PHPUnit\Framework\TestCase;
use Poller\Models\PingResult;
use Poller\Tasks\PingHosts;
use ReflectionClass;

class PingHostsTest extends TestCase
{
    /**
     * @param array<string,int> $ips IP => inventory item ID
     * @param string[] $fpingOutput
     * @return PingResult[]
     */
    private function format(array $ips, array $fpingOutput): array
    {
        $task = new PingHosts([]);
        $reflection = new ReflectionClass($task);
        $reflection->getProperty('ips')->setValue($task, $ips);
        return $reflection->getMethod('formatResults')->invoke($task, $fpingOutput);
    }

    public function testParsesRoundTripTimes(): void
    {
        $results = $this->format(
            ['10.0.0.1' => 42],
            ['10.0.0.1 : 1.00 3.00 2.00 4.00']
        );

        $this->assertCount(1, $results);
        $this->assertSame(42, $results[0]->getID());
        $this->assertSame(0.0, $results[0]->getLoss());
        $this->assertSame(1.0, $results[0]->getLow());
        $this->assertSame(4.0, $results[0]->getHigh());
        $this->assertSame(2.5, $results[0]->getMedian());
    }

    public function testCountsDashesAsLoss(): void
    {
        $results = $this->format(
            ['10.0.0.1' => 42],
            ['10.0.0.1 : 1.50 - 2.50 -']
        );

        $this->assertSame(50.0, $results[0]->getLoss());
        $this->assertSame(1.5, $results[0]->getLow());
        $this->assertSame(2.5, $results[0]->getHigh());
        $this->assertSame(2.0, $results[0]->getMedian());
    }

    public function testFullLossReportsZeroTimes(): void
    {
        $results = $this->format(
            ['10.0.0.1' => 42],
            ['10.0.0.1 : - - - -']
        );

        $this->assertSame(100.0, $results[0]->getLoss());
        $this->assertSame(0.0, $results[0]->getLow());
        $this->assertSame(0.0, $results[0]->getHigh());
        $this->assertSame(0.0, $results[0]->getMedian());
    }

    public function testSkipsLinesThatDoNotStartWithAnIp(): void
    {
        $results = $this->format(
            ['10.0.0.1' => 42],
            [
                'fping: timeout (-t) value larger than period (-p) produces unexpected results',
                '10.0.0.1 : 1.00',
            ]
        );

        $this->assertCount(1, $results);
        $this->assertSame(42, $results[0]->getID());
    }

    public function testHandlesIpv6(): void
    {
        $results = $this->format(
            ['2001:db8::1' => 7],
            ['2001:db8::1 : 0.50 0.70']
        );

        $this->assertCount(1, $results);
        $this->assertSame(7, $results[0]->getID());
    }

    public function testCommandQuotesEveryAddress(): void
    {
        $task = new PingHosts([], 2, 10);
        $command = (new ReflectionClass($task))
            ->getMethod('buildCommand')
            ->invoke($task, ['10.0.0.1', '2001:db8::1'], ['-q']);

        $this->assertSame(
            "/usr/local/sbin/fping -C 10 -t 2000 -q '10.0.0.1' '2001:db8::1' 2>&1",
            $command
        );
    }

    public function testInvalidAddressesNeverReachTheCommandLine(): void
    {
        $marker = sys_get_temp_dir() . '/poller-injection-' . bin2hex(random_bytes(6));
        $devices = [
            $this->deviceWithIp('127.0.0.1; touch ' . $marker, 1),
            $this->deviceWithIp('$(touch ' . $marker . ')', 2),
            $this->deviceWithIp('`touch ' . $marker . '`', 3),
            $this->deviceWithIp('-h', 4),
        ];

        $task = new PingHosts($devices);
        $results = $task->run($this->createStub(\Amp\Parallel\Worker\Environment::class));

        $this->assertSame([], $results);
        $this->assertFileDoesNotExist($marker);
    }

    private function deviceWithIp(string $ip, int $id): \Poller\Models\Device
    {
        $device = $this->createStub(\Poller\Models\Device::class);
        $device->method('getIp')->willReturn($ip);
        $device->method('getInventoryItemID')->willReturn($id);
        return $device;
    }
}
