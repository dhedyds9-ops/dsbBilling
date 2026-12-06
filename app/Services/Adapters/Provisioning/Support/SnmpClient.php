<?php

namespace App\Services\Adapters\Provisioning\Support;

use Exception;

class SnmpClient
{
    protected string $host;
    protected string $community;
    protected string $version;
    protected int $timeout;
    protected int $retries;

    protected static ?bool $extSnmpAvailable = null;
    protected static ?bool $cliSnmpAvailable = null;

    public function __construct(string $host, string $community = 'public', string $version = '2c', int $timeout = 5, int $retries = 2, int $port = 161)
    {
        if ($host === '' || $host === '0') {
            throw new Exception("Host SNMP tidak valid (empty).");
        }
        if (!in_array($version, ['1', '2c', '3'], true)) {
            throw new Exception("SNMP version tidak valid: {$version}. Hanya '1', '2c', atau '3' yang didukung.");
        }
        $this->host = $port === 161 ? $host : $host . ':' . $port;
        $this->community = $community;
        $this->version = $version;
        $this->timeout = max(1, $timeout) * 1000000;
        $this->retries = max(0, $retries);

        $this->ensureBackendAvailable();
    }

    protected function ensureBackendAvailable(): void
    {
        if (self::$extSnmpAvailable === null) {
            self::$extSnmpAvailable = function_exists('snmpget');
        }
        if (self::$extSnmpAvailable) {
            return;
        }

        if (self::$cliSnmpAvailable === null) {
            self::$cliSnmpAvailable = $this->detectCliSnmp();
        }

        if (!self::$extSnmpAvailable && !self::$cliSnmpAvailable) {
            throw new Exception($this->buildUnavailableMessage());
        }
    }

    protected function detectCliSnmp(): bool
    {
        try {
            if (PHP_OS_FAMILY === 'Windows') {
                $where = @shell_exec('where snmpget 2>nul');
                if ($where !== null && trim($where) !== '' && !str_contains($where, 'Could not find files')) {
                    return true;
                }
                return false;
            }
            $which = @shell_exec('command -v snmpget 2>/dev/null');
            return $which !== null && trim($which) !== '';
        } catch (Exception) {
            return false;
        }
    }

    protected function buildUnavailableMessage(): string
    {
        $windowsFix = PHP_OS_FAMILY === 'Windows'
            ? ' [WINDOWS FIX:] Buka php.ini lalu hapus tanda ";" di baris: ;extension=snmp  =>  jadi: extension=snmp.dll  (kemudian restart Apache/Nginx/Laragon). Jika tetap gagal, install Net-SNMP Windows binary dari net-snmp.org dan tambahkan ke PATH.'
            : ' [LINUX/MAC FIX:] sudo apt-get install php-snmp net-snmp / sudo dnf install php-snmp net-snmp-utils, lalu restart web server.';

        return "TIDAK ADA BACKEND SNMP YANG TERSEDIA. PHP SNMP extension (fungsi snmpget) tidak aktif, dan binary CLI `snmpget` tidak ditemukan di PATH." . $windowsFix;
    }

    public function get(string $oid): string|bool
    {
        if ($oid === '') {
            return false;
        }
        if (self::$extSnmpAvailable) {
            // Set SNMP options agar tidak error MIB
            @snmp_set_oid_numeric_print(true);
            @snmp_set_quick_print(true);
            @snmp_set_valueretrieval(SNMP_VALUE_PLAIN);

            @error_clear_last();
            if ($this->version === '2c' && function_exists('snmp2_get')) {
                $result = @snmp2_get($this->host, $this->community, $oid, $this->timeout, $this->retries);
            } else {
                $result = @snmpget($this->host, $this->community, $oid, $this->timeout, $this->retries);
            }
            if ($result !== false) {
                return $this->parseValue($result);
            }

            // Jangan ulangi dengan CLI snmpget jika sudah timeout/tidak ada respons jaringan (menghindari 2x waktu tunggu).
            $lastErr = strtolower((string)(error_get_last()['message'] ?? ''));
            if (str_contains($lastErr, 'timeout') || str_contains($lastErr, 'no response')) {
                return false;
            }
            if (str_contains($lastErr, 'no such')) {
                return false;
            }
        }
        return $this->fallbackSnmpGet($oid);
    }

    public function walk(string $oid): array
    {
        if ($oid === '') {
            return [];
        }
        if (self::$extSnmpAvailable) {
            if (defined('SNMP_OID_OUTPUT_NUMERIC')) {
                @snmp_set_oid_output_format(SNMP_OID_OUTPUT_NUMERIC);
            }
            @snmp_set_oid_numeric_print(true);
            @snmp_set_quick_print(true);
            @snmp_set_valueretrieval(SNMP_VALUE_PLAIN);

            @error_clear_last();
            if ($this->version === '2c' && function_exists('snmp2_real_walk')) {
                $result = @snmp2_real_walk($this->host, $this->community, $oid, $this->timeout, $this->retries);
            } else {
                $result = @snmprealwalk($this->host, $this->community, $oid, $this->timeout, $this->retries);
            }
            if ($result === false) {
                $lastErr = strtolower((string)(error_get_last()['message'] ?? ''));
                if (str_contains($lastErr, 'timeout') || str_contains($lastErr, 'no response') || str_contains($lastErr, 'no such')) {
                    return [];
                }
                return $this->fallbackSnmpWalk($oid);
            }
            $parsed = [];
            $normBase = ltrim($oid, '.');
            foreach ($result as $key => $value) {
                $valParsed = $this->parseValue($value);
                if ($this->isCliErrorMessage($valParsed) || $valParsed === '') {
                    continue;
                }
                $cleanKey = (string)$key;
                $cleanKey = preg_replace('/^SNMPv2-SMI::enterprises\./i', '1.3.6.1.4.1.', $cleanKey);
                $cleanKey = preg_replace('/^iso\./i', '1.', $cleanKey);
                $cleanKey = ltrim($cleanKey, '.');

                $suffix = preg_replace('/^' . preg_quote($normBase, '/') . '\./', '', $cleanKey);
                $parsed[$suffix] = $valParsed;
            }
            return $parsed;
        }
        return $this->fallbackSnmpWalk($oid);
    }

    public function set(string $oid, string $type, mixed $value): bool
    {
        if (self::$extSnmpAvailable && function_exists('snmpset')) {
            return @snmpset($this->host, $this->community, $oid, $type, $value, $this->timeout, $this->retries);
        }
        return false;
    }

    protected function parseValue(string $raw): string
    {
        $raw = trim($raw);
        if ($raw === '') {
            return '';
        }
        if (preg_match('/^(Hex-STRING|STRING|Counter\d*|Gauge\d*|Integer|OctetString|Hex-?)\s*:?\s*(.*)$/is', $raw, $m)) {
            $value = trim($m[2]);
            if (strcasecmp($m[1], 'Hex-STRING') === 0 || strcasecmp($m[1], 'Hex') === 0 || str_starts_with(strtoupper($value), '0X')) {
                return $this->hexToAscii($value);
            }
            if ($m[1] === 'STRING' && str_starts_with($value, '"') && str_ends_with($value, '"')) {
                return trim($value, '"');
            }
            return $value;
        }
        if (str_starts_with(strtoupper($raw), '0X')) {
            return $this->hexToAscii($raw);
        }
        return $raw;
    }

    protected function hexToAscii(string $hex): string
    {
        $hexClean = preg_replace('/^0x/i', '', trim($hex));
        $hexOnly = strtoupper(preg_replace('/[^0-9A-Fa-f]/', '', $hexClean));
        if ($hexOnly === '') {
            return '';
        }

        // 1. 8-byte GPON Serial Number (16 hex chars)
        // Check if first 4 bytes (8 hex chars) are ASCII vendor (HWTC, ZTEG, FHTT, ALCL, CIOT, CDAT, VSOL)
        if (strlen($hexOnly) === 16) {
            $vendor = @hex2bin(substr($hexOnly, 0, 8));
            if ($vendor !== false && preg_match('/^[A-Za-z0-9]{4}$/', $vendor)) {
                return strtoupper($vendor) . substr($hexOnly, 8);
            }
        }

        // 2. Check if ALL bytes are printable ASCII (e.g. sysDescr / sysName / text encoded as Hex-STRING)
        $chars = str_split($hexOnly, 2);
        $allPrintable = true;
        $ascii = '';
        foreach ($chars as $c) {
            $dec = hexdec($c);
            if ($dec < 32 || $dec > 126) {
                $allPrintable = false;
                break;
            }
            $ascii .= chr($dec);
        }
        if ($allPrintable && count($chars) > 0) {
            return trim($ascii);
        }

        // 3. 6-byte MAC address (12 hex chars) -> formatted MAC e.g. 00:11:22:33:44:55
        if (strlen($hexOnly) === 12) {
            return implode(':', str_split($hexOnly, 2));
        }

        // 4. Default: return clean uppercase hex string without stripping any bytes
        return $hexOnly;
    }

    protected function isCliErrorMessage(string $output): bool
    {
        $lower = strtolower($output);
        return str_contains($lower, 'is not recognized')
            || str_contains($lower, 'not found')
            || str_contains($lower, 'no such file or directory')
            || str_contains($lower, 'no such object')
            || str_contains($lower, 'no such instance')
            || str_contains($lower, 'end of mib view')
            || str_contains($lower, 'nosuchobject')
            || str_contains($lower, 'nosuchinstance')
            || str_contains($lower, 'the term \'')
            || str_contains($lower, 'is not an internal or external command')
            || str_contains($lower, 'timeout:')
            || str_contains($lower, 'error response')
            || str_contains($lower, 'permission denied')
            || str_contains($lower, 'failed');
    }

    protected function fallbackSnmpGet(string $oid): string|bool
    {
        try {
            $cmd = sprintf(
                'snmpget -O qv -v %s -c %s -t %d -r %d %s %s 2>/dev/null',
                escapeshellarg($this->version),
                escapeshellarg($this->community),
                (int)($this->timeout / 1000000),
                $this->retries,
                escapeshellarg($this->host),
                escapeshellarg($oid)
            );
            $output = @shell_exec($cmd);
            if ($output === null) {
                return false;
            }
            $output = trim($output);
            if ($output === '' || $this->isCliErrorMessage($output)) {
                return false;
            }
            if (stripos($output, 'No Such Instance') !== false || stripos($output, 'No Such Object') !== false) {
                return false;
            }
            return $this->parseValue($output);
        } catch (Exception) {
            return false;
        }
    }

    protected function fallbackSnmpWalk(string $oid): array
    {
        try {
            $cmd = sprintf(
                'snmpwalk -O n -Cc -v %s -c %s -t %d -r %d %s %s 2>/dev/null',
                escapeshellarg($this->version),
                escapeshellarg($this->community),
                (int)($this->timeout / 1000000),
                $this->retries,
                escapeshellarg($this->host),
                escapeshellarg($oid)
            );
            $output = @shell_exec($cmd);
            if ($output === null) {
                return [];
            }
            $output = trim($output);
            if ($output === '' || $this->isCliErrorMessage($output)) {
                return [];
            }
            $normBase = ltrim($oid, '.');
            $lines = explode("\n", $output);
            $parsed = [];
            foreach ($lines as $line) {
                $parts = explode(' = ', $line, 2);
                if (count($parts) === 2) {
                    $key = trim($parts[0]);
                    $value = trim($parts[1]);
                    $parsedVal = $this->parseValue($value);
                    if ($this->isCliErrorMessage($value) || $this->isCliErrorMessage($parsedVal) || $parsedVal === '') {
                        continue;
                    }
                    $cleanKey = (string)$key;
                    $cleanKey = preg_replace('/^SNMPv2-SMI::enterprises\./i', '1.3.6.1.4.1.', $cleanKey);
                    $cleanKey = preg_replace('/^iso\./i', '1.', $cleanKey);
                    $cleanKey = ltrim($cleanKey, '.');

                    $suffix = preg_replace('/^' . preg_quote($normBase, '/') . '\./', '', $cleanKey);
                    $parsed[$suffix] = $parsedVal;
                }
            }
            return $parsed;
        } catch (Exception) {
            return [];
        }
    }
}


