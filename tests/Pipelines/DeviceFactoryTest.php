<?php

namespace Poller\Tests\Pipelines;

use PHPUnit\Framework\TestCase;
use Poller\Pipelines\DeviceFactory;

class DeviceFactoryTest extends TestCase
{
    private function data(array $ips): object
    {
        $hosts = [];
        foreach ($ips as $id => $ip) {
            $hosts[$id] = (object)[
                'ip' => $ip,
                'type' => 'network_sites',
                'polling_priority' => 1,
                'monitoring_template_id' => 7,
                'snmp_overrides' => (object)[],
            ];
        }

        return (object)[
            'monitoring_templates' => (object)[7 => (object)[
                'icmp' => true,
                'snmp_version' => 2,
                'snmp_community' => 'public',
                'snmp3_sec_level' => null,
                'snmp3_auth_protocol' => null,
                'snmp3_auth_passphrase' => null,
                'snmp3_priv_protocol' => null,
                'snmp3_priv_passphrase' => null,
                'snmp3_context_name' => null,
                'snmp3_context_engine_id' => null,
                'oids' => [],
            ]],
            'hosts' => (object)$hosts,
        ];
    }

    public function testKeepsLiteralAddressesAndTheirIds(): void
    {
        $factory = new DeviceFactory($this->data([11 => '10.0.0.1', 12 => ' 10.0.0.2 ', 13 => '2001:db8::1']));

        $devices = $factory->getAllDevices();
        $this->assertSame(['10.0.0.1', '10.0.0.2', '2001:db8::1'], array_keys($devices));
        $this->assertSame(12, $devices['10.0.0.2']->getInventoryItemID());
        $this->assertSame('10.0.0.2', $devices['10.0.0.2']->getIp());
    }

    public function testDropsHostsWithoutALiteralAddress(): void
    {
        $factory = new DeviceFactory($this->data([
            1 => '-V',
            2 => 'tcp:10.0.0.1',
            3 => 'device.example',
            4 => '10.0.0.1; touch /tmp/x',
            5 => '',
            6 => null,
            7 => '10.0.0.7',
        ]));

        $devices = $factory->getAllDevices();
        $this->assertSame(['10.0.0.7'], array_keys($devices));
        $this->assertCount(1, $factory->getIcmpDevices());
        $this->assertCount(1, $factory->getSnmpDevices());
        $this->assertSame(7, $devices['10.0.0.7']->getInventoryItemID());
    }
}
