<?php

namespace Poller\Services;

use Poller\Exceptions\SnmpException;
use Poller\Services\Log;
use Poller\Models\SnmpResponse;

class SnmpClient
{
    private array $options;

    public function __construct(array $options)
    {
        $this->options = $options;
    }

    private const OID_PATTERN = '/\A\.?\d+(?:\.\d+)*\z/';

    /**
     * Only numeric OIDs are accepted. Quoting protects the shell, but net-snmp would still read
     * a value starting with a dash as one of its own options.
     */
    public static function isValidOid($oid): bool
    {
        return is_string($oid) && preg_match(self::OID_PATTERN, $oid) === 1;
    }

    /**
     * @throws SnmpException if the host is not a literal IP address
     */
    private function host(): string
    {
        $host = $this->options['host'] ?? null;
        if (!is_string($host) || filter_var($host, FILTER_VALIDATE_IP) === false) {
            throw new SnmpException('The SNMP host is not a valid IP address.');
        }
        return escapeshellarg($host);
    }

    public function walk(string $oid):SnmpResponse
    {
        if (!self::isValidOid($oid)) {
            throw new SnmpException('Invalid OID.');
        }
        $host = $this->host();

        //bulkwalk if v2/v3, regular if v1
        if ((int)$this->options['version'] === 1) {
            $cmd = '/usr/bin/snmpwalk '
                . implode(' ', $this->buildSnmpOptions(5))
                . ' '
                . $host
                . ' '
                . escapeshellarg($oid);
        } else {
            $cmd = '/usr/bin/snmpbulkwalk '
                . implode(' ', $this->buildSnmpOptions())
                . ' '
                . $host
                . ' '
                . escapeshellarg($oid);
        }

        exec($cmd . ' 2>&1', $output, $returnVar);
        if ($returnVar === 0) {
            return new SnmpResponse($output);
        } else {
            throw new SnmpException(implode(', ', $output));
        }
    }

    public function get($oids):SnmpResponse
    {
        $host = $this->host();
        $requested = is_array($oids) ? $oids : [$oids];
        $valid = array_values(array_filter($requested, [self::class, 'isValidOid']));
        if (count($valid) !== count($requested)) {
            (new Log())->error(
                'Ignoring ' . (count($requested) - count($valid)) . ' invalid OID(s) for ' . $this->options['host']
            );
        }
        if (count($valid) === 0) {
            throw new SnmpException('No valid OIDs to query.');
        }
        $oidString = implode(' ', array_map('escapeshellarg', $valid));

        $cmd = '/usr/bin/snmpget -Cf '
            . implode(' ', $this->buildSnmpOptions())
            . ' '
            . $host
            . ' '
            . $oidString;

        exec($cmd . ' 2>&1', $output, $returnVar);
        if ((int)$returnVar === 0) {
            return new SnmpResponse($output);
        } else {
            throw new SnmpException(implode(', ', $output));
        }
    }

    private function buildSnmpOptions(int $timeout = 2)
    {
        $options = [
            '-v' . $this->convertVersion(),
            '-r0',
            '-t' . $timeout,
            '-Oe',
            '-On',
            '-Ot',
            '-OU',
            '-O0',
            '-Lo',
            '--hexOutputLength=0',
        ];

        if ($this->options['version'] !== 3) {
            $options[] = '-c' . escapeshellarg($this->options['community']);
        } else {
            $options[] = '-l' . escapeshellarg($this->convertSecLevel());
            if (isset($options['context_name'])) {
                $options[] = '-n' . escapeshellarg($this->options['context_name']);
            }
            $options[] = '-a' . escapeshellarg($this->options['auth_mech']);
            $options[] = '-A' . escapeshellarg($this->options['auth_pwd']);
            if (isset($options['engine_id'])) {
                $options[] = '-E' . escapeshellarg($options['engine_id']);
            }
            $options[] = '-x' . escapeshellarg($this->options['priv_mech']);
            $options[] = '-X' . escapeshellarg($this->options['priv_pwd']);
            $options[] = '-u' . escapeshellarg($this->options['user']);

        }

        return $options;
    }

    private function convertSecLevel():string
    {
        switch ($this->options['sec_level']) {
            case 'NO_AUTH_NO_PRIV':
                return 'noAuthNoPriv';
            case 'AUTH_NO_PRIV':
                return 'authNoPriv';
            default:
                return 'authPriv';
        }

    }

    private function convertVersion():string
    {
        switch ($this->options['version']) {
            case 1:
                return 1;
            case 3:
                return 3;
            case 2:
            default:
                return '2c';
        }
    }
}
