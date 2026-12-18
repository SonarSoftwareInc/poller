<?php

namespace Poller\Pipelines;

use Poller\Models\Device;
use Poller\Models\MonitoringTemplate;
use Poller\Services\Log;

class DeviceFactory
{
    private array $devices;

    /**
     * DeviceFactory constructor.
     * @param object $data
     * @throws \Jawira\CaseConverter\CaseConverterException
     */
    public function __construct(object $data)
    {
        $monitoringTemplates = [];
        foreach ($data->monitoring_templates as $id => $monitoringTemplateJson) {
            $monitoringTemplates[$id] = new MonitoringTemplate($monitoringTemplateJson);
        }

        $devices = [];
        foreach ($data->hosts as $id => $host) {
            // Host addresses come from the Sonar instance and end up on fping and net-snmp command
            // lines. Only literal IP addresses are accepted, so a value can never be read as an
            // option, a hostname or a transport specifier by those tools.
            $ip = self::literalIp($host->ip ?? null);
            if ($ip === null) {
                (new Log())->error("Skipping host $id, it does not have a valid IP address.");
                continue;
            }
            $host->ip = $ip;
            $devices[$ip] = new Device($id, $host, clone $monitoringTemplates[$host->monitoring_template_id]);
        }

        $this->devices = $devices;
    }

    /**
     * @param mixed $value
     * @return string|null the trimmed address, or null if it is not a literal IPv4 or IPv6 address
     */
    public static function literalIp($value): ?string
    {
        if (!is_string($value)) {
            return null;
        }
        $ip = trim($value);
        return filter_var($ip, FILTER_VALIDATE_IP) === false ? null : $ip;
    }

    /**
     * @return array
     */
    public function getAllDevices():array
    {
        return $this->devices;
    }

    /**
     * @return array
     */
    public function getIcmpDevices():array
    {
        return array_filter($this->devices, function ($device) {
            return $device->getMonitoringTemplate()->getIcmp() === true;
        });
    }

    public function getSnmpDevices():array
    {
        return array_filter($this->devices, function ($device) {
            $template = $device->getMonitoringTemplate();
            return !empty($template->getSnmpCommunity());
        });
    }
}
