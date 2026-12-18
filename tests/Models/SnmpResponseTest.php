<?php

namespace Poller\Tests\Models;

use PHPUnit\Framework\TestCase;
use Poller\Exceptions\SnmpException;
use Poller\Models\SnmpResponse;

class SnmpResponseTest extends TestCase
{
    public function testParsesTypedValues(): void
    {
        $response = new SnmpResponse([
            '.1.3.6.1.2.1.1.5.0 = STRING: "fake-device"',
            '.1.3.6.1.2.1.1.2.0 = OID: .1.3.6.1.4.1.8072.3.2.10',
            '.1.3.6.1.2.1.2.2.1.8.1 = INTEGER: 1',
        ]);

        $this->assertSame('fake-device', $response->get('1.3.6.1.2.1.1.5.0'));
        $this->assertSame('.1.3.6.1.4.1.8072.3.2.10', $response->get('.1.3.6.1.2.1.1.2.0'));
        $this->assertSame('1', $response->get('1.3.6.1.2.1.2.2.1.8.1'));
    }

    public function testSeparatesCountersFromOtherValues(): void
    {
        $response = new SnmpResponse([
            '.1.3.6.1.2.1.31.1.1.1.6.1 = Counter64: 123456789',
            '.1.3.6.1.2.1.2.2.1.10.1 = Counter32: 42',
            '.1.3.6.1.2.1.1.5.0 = STRING: "fake-device"',
        ]);

        $this->assertSame(
            [
                '1.3.6.1.2.1.31.1.1.1.6.1' => '123456789',
                '1.3.6.1.2.1.2.2.1.10.1' => '42',
            ],
            $response->getCounters()
        );
        $this->assertSame(['1.3.6.1.2.1.1.5.0' => 'fake-device'], $response->getOthers());
        $this->assertSame('42', $response->get('1.3.6.1.2.1.2.2.1.10.1'));
    }

    public function testStopsAtEndOfMib(): void
    {
        $response = new SnmpResponse([
            '.1.3.6.1.2.1.1.5.0 = STRING: "fake-device"',
            'End of MIB',
            '.1.3.6.1.2.1.1.6.0 = STRING: "ignored"',
        ]);

        $this->assertCount(1, $response->getAll());
    }

    public function testDropsMissingObjects(): void
    {
        $response = new SnmpResponse([
            '.1.3.6.1.2.1.1.9.0 = No Such Object available on this agent at this OID',
            '.1.3.6.1.2.1.1.5.0 = STRING: "fake-device"',
        ]);

        $this->assertSame(['1.3.6.1.2.1.1.5.0' => 'fake-device'], $response->getAll());
    }

    public function testMergeCombinesResponses(): void
    {
        $response = new SnmpResponse(['.1.3.6.1.2.1.1.5.0 = STRING: "a"']);
        $response->merge(new SnmpResponse(['.1.3.6.1.2.1.2.2.1.10.1 = Counter32: 5']));

        $this->assertSame('a', $response->get('1.3.6.1.2.1.1.5.0'));
        $this->assertSame('5', $response->get('1.3.6.1.2.1.2.2.1.10.1'));
    }

    public function testGetThrowsForUnknownOid(): void
    {
        $response = new SnmpResponse([]);

        $this->expectException(SnmpException::class);
        $response->get('1.3.6.1.2.1.1.5.0');
    }
}
