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
            // Coba dengan fungsi bawaan PHP
            // Set SNMP options agar tidak error MIB
            @snmp_set_oid_numeric_print(true);
            @snmp_set_quick_print(true);
            @snmp_set_valueretrieval(SNMP_VALUE_PLAIN);
            
            $result = @snmpget($this->host, $this->community, $oid, $this->timeout, $this->retries);
            if ($result !== false) {
                return $this->parseValue($result);
            }
            // Jika gagal (mungkin karena MIB), JANGAN langsung false, tapi fallback ke CLI!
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

            $result = @snmprealwalk($this->host, $this->community, $oid, $this->timeout, $this->retries);
            if ($result === false) {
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
        if (preg_match('/^(Hex-STRING|STRING|Counter\d*|Gauge\d*|Integer|OctetString|Hex)\s*:?\s*(.*)$/is', $raw, $m)) {
            $type = strtoupper($m[1]);
            $value = trim($m[2]);
            if ($type === 'HEX-STRING' || $type === 'HEX' || str_starts_with(strtoupper($value), '0X')) {
                return $this->parseHexValue($value);
            }
            if ($type === 'STRING' && str_starts_with($value, '"') && str_ends_with($value, '"')) {
                return trim($value, '"');
            }
            return $value;
        }
        if (str_starts_with(strtoupper($raw), '0X')) {
            return $this->parseHexValue($raw);
        }
        return $raw;
    }

    protected function parseHexValue(string $rawHex): string
    {
        $hex = preg_replace('/^0x/i', '', trim($rawHex));
        $hexClean = strtoupper(preg_replace('/[^0-9A-Fa-f]/', '', $hex));
        if ($hexClean === '') {
            return '';
        }

        // 1. 6-byte (12 hex chars) -> MAC Address standard format XX:XX:XX:XX:XX:XX
        if (strlen($hexClean) === 12) {
            return implode(':', str_split($hexClean, 2));
        }

        // 2. 8-byte (16 hex chars) -> GPON Serial Number (4 bytes ASCII vendor + 4 bytes hex)
        if (strlen($hexClean) === 16) {
            $vendor = @hex2bin(substr($hexClean, 0, 8));
            if ($vendor !== false && preg_match('/^[A-Z0-9]{4}$/i', $vendor)) {
                return strtoupper($vendor) . substr($hexClean, 8, 8);
            }
            return $hexClean;
        }

        // 3. Check if all characters are valid printable ASCII text (e.g. system model/description strings)
        $chars = str_split($hexClean, 2);
        $allPrintable = true;
        $ascii = '';
        foreach ($chars as $char) {
            if (ctype_xdigit($char)) {
                $dec = hexdec($char);
                if ($dec >= 32 && $dec <= 126) {
                    $ascii .= chr($dec);
                } else {
                    $allPrintable = false;
                    break;
                }
            } else {
                $allPrintable = false;
                break;
            }
        }

        if ($allPrintable && strlen($ascii) >= 3) {
            return trim($ascii);
        }

        // Fallback: kembalikan hex murni yang bersih
        return $hexClean;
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
                'snmpwalk -O n -v %s -c %s -t %d -r %d %s %s 2>/dev/null',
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
                    $oidSuffix = str_replace($oid . '.', '', $key);
                    $parsed[$oidSuffix] = $parsedVal;
                }
            }
            return $parsed;
        } catch (Exception) {
            return [];
        }
    }
}


