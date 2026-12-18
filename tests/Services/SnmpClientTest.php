<?php

namespace Poller\Tests\Services;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Poller\Exceptions\SnmpException;
use Poller\Services\SnmpClient;

class SnmpClientTest extends TestCase
{
    private const OPTIONS = ['host' => '127.0.0.1', 'version' => 2, 'community' => 'public'];

    public function testAcceptsNumericOids(): void
    {
        $this->assertTrue(SnmpClient::isValidOid('1.3.6.1.2.1.1.5.0'));
        $this->assertTrue(SnmpClient::isValidOid('.1.3.6.1.2.1.1.5.0'));
        $this->assertTrue(SnmpClient::isValidOid('1'));
    }

    /**
     * @return array<string,array{mixed}>
     */
    public static function hostileOids(): array
    {
        return [
            'option' => ['-V'],
            'log to file option' => ['-Lf'],
            'long option' => ['--defSecurityName=x'],
            'shell command' => ['1.3.6.1; touch /tmp/x'],
            'textual' => ['SNMPv2-MIB::sysName.0'],
            'trailing dot' => ['1.3.6.'],
            'trailing newline' => ["1.3.6\n"],
            'empty' => [''],
            'not a string' => [['1.3.6']],
        ];
    }

    #[DataProvider('hostileOids')]
    public function testRejectsAnythingElse($oid): void
    {
        $this->assertFalse(SnmpClient::isValidOid($oid));
    }

    public function testGetRefusesAnOptionAsOid(): void
    {
        $this->expectException(SnmpException::class);
        $this->expectExceptionMessage('No valid OIDs to query.');
        (new SnmpClient(self::OPTIONS))->get('-V');
    }

    public function testWalkRefusesAnOptionAsOid(): void
    {
        $this->expectException(SnmpException::class);
        $this->expectExceptionMessage('Invalid OID.');
        (new SnmpClient(self::OPTIONS))->walk('-V');
    }

    /**
     * @return array<string,array{mixed}>
     */
    public static function hostileHosts(): array
    {
        return [
            'option' => ['-V'],
            'transport specifier' => ['tcp:127.0.0.1'],
            'hostname' => ['device.example'],
            'address with port' => ['127.0.0.1:161'],
            'shell command' => ['127.0.0.1; touch /tmp/x'],
            'missing' => [null],
        ];
    }

    #[DataProvider('hostileHosts')]
    public function testGetRefusesAHostThatIsNotALiteralIp($host): void
    {
        $this->expectException(SnmpException::class);
        $this->expectExceptionMessage('The SNMP host is not a valid IP address.');
        (new SnmpClient(['host' => $host] + self::OPTIONS))->get('1.3.6.1.2.1.1.5.0');
    }

    #[DataProvider('hostileHosts')]
    public function testWalkRefusesAHostThatIsNotALiteralIp($host): void
    {
        $this->expectException(SnmpException::class);
        $this->expectExceptionMessage('The SNMP host is not a valid IP address.');
        (new SnmpClient(['host' => $host] + self::OPTIONS))->walk('1.3.6.1.2.1.1');
    }
}
