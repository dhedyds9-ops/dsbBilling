<?php

namespace App\Services\Adapters\Provisioning\Support;

use Exception;
use phpseclib3\Net\SSH2;

class TelnetSshClient
{
    protected SSH2|SimpleTelnet|null $connection = null;
    protected string $mode;
    protected string $host;
    protected int $port;
    protected string $username;
    protected string $password;
    protected string $enableSecret;
    protected int $timeout;

    public function connect(string $host, ?string $username, ?string $password, string $mode = 'telnet', int $port = 0, ?string $enableSecret = '', int $timeout = 25): static
    {
        $this->host     = $host;
        $this->username = $username ?? '';
        $this->password = $password ?? '';
        $this->mode     = $port === 22 ? 'ssh' : $mode;
        $this->enableSecret = $enableSecret ?? '';
        $this->timeout  = $timeout;

        if ($mode === 'ssh') {
            if ($port === 0) {
                $port = 22;
            }
            if (!class_exists(SSH2::class)) {
                throw new Exception('phpseclib3 SSH2 not installed. Run: composer require phpseclib/phpseclib');
            }
            $ssh = new SSH2($host, $port, $timeout);
            if (!$ssh->login($username, $password)) {
                throw new Exception('SSH Login failed');
            }
            $this->connection = $ssh;
        } else {
            if ($port === 0) {
                $port = 23;
            }
            $telnet = new SimpleTelnet($host, $port, $timeout);
            $telnet->login($username, $password);
            $this->connection = $telnet;
        }

        if ($this->enableSecret !== '' || $mode === 'telnet') {
            $this->enterEnableMode();
        }

        return $this;
    }

    protected bool $pagerDisabled = false;

    public function execute(string $command, bool $disablePager = true, string $endMarker = null): string
    {
        if ($this->connection === null) {
            throw new Exception('Connection not established');
        }
        if ($disablePager && !$this->pagerDisabled) {
            $this->disablePager();
            $this->pagerDisabled = true;
        }
        if ($this->mode === 'ssh') {
            $output = $this->connection->exec($command . "\n");
            return $output !== false ? (string)$output : '';
        }
        $output = '';
        $this->connection->write($command . "\r\n");
        if ($endMarker) {
            $output = $this->connection->read($endMarker);
        } else {
            $output = $this->connection->read('/[>#]/');
        }
        return $output;
    }

    protected function disablePager(): void
    {
        try {
            if ($this->mode === 'ssh') {
                $this->connection->exec("terminal length 0\n");
            } else {
                $this->connection->write("terminal length 0\r\n");
                // Tolerate if OLT doesn't support terminal length 0
                @$this->connection->read('/[>#]/');
            }
        } catch (\Throwable $e) {
            // Ignore pager disable errors on OLTs that don't support it (e.g. C-Data / BDCOM)
        }
    }

    protected function enterEnableMode(): void
    {
        if ($this->mode === 'ssh') {
            $this->connection->write("enable\n");
            if ($this->enableSecret !== '') {
                $this->connection->write($this->enableSecret . "\n");
            }
        } else {
            $this->connection->write("enable\r\n");
            $out = $this->connection->read('/(password|#|>)/i');
            if (str_contains(strtolower($out), 'password')) {
                $enablePass = !empty($this->enableSecret) ? $this->enableSecret : (!empty($this->password) ? $this->password : 'admin');
                $this->connection->write($enablePass . "\r\n");
                $this->connection->read('/#/');
            }
        }
    }

    public function disconnect(): void
    {
        if ($this->connection !== null) {
            try {
                $this->connection->disconnect();
            } catch (\Exception $e) { \Illuminate\Support\Facades\Log::error("Swallowed exception caught: " . $e->getMessage());
        }
            $this->connection = null;
        }
    }

    public function __destruct()
    {
        $this->disconnect();
    }
}

class SimpleTelnet
{
    protected $socket;
    protected $host;
    protected $port;
    protected $timeout;

    public function __construct(string $host, int $port = 23, int $timeout = 25)
    {
        $this->host = $host;
        $this->port = $port;
        $this->timeout = $timeout;
        $this->socket = @fsockopen($host, $port, $errno, $errstr, $timeout);
        if (!$this->socket) {
            throw new Exception("Cannot connect to $host:$port - $errstr ($errno)");
        }
        stream_set_timeout($this->socket, max(1, min(1, $timeout)));
    }

    public function login(string $username, string $password): void
    {
        // Jangan kirim \r\n sebelum membaca prompt awal: pada OLT C-Data, banner & "User name:"
        // langsung dikirim saat connect sehingga \r\n prematur dianggap submit username kosong
        // ("Please entry username!"). read() otomatis mengirim wake-up \r\n bila 2 detik sunyi.
        $prompt = $this->read('/(User\s*name|Username|Login|login|user|account):|Please\s+entry\s+username!?/i');
        if (stripos($prompt, 'Please entry username') !== false) {
            $this->read('/(User\s*name|Username|Login|login|user|account):/i');
        }
        usleep(150000);
        $this->write(trim($username) . "\r");

        $afterUser = $this->read('/(Password|password|pass|word):|Please\s+entry\s+username!?/i');
        if (stripos($afterUser, 'Please entry username') !== false) {
            $this->read('/(User\s*name|Username|Login|login|user|account):/i');
            usleep(150000);
            $this->write(trim($username) . "\r");
            $this->read('/(Password|password|pass|word):/i');
        }
        usleep(150000);
        $this->write(trim($password) . "\r");

        $postLogin = $this->read('/[>#]|Authentication\s+fail|Login\s+failed|Invalid\s+(?:username|password)|Password\s+incorrect|Access\s+denied/i');
        if (preg_match('/Authentication\s+fail|Login\s+failed|Invalid\s+(?:username|password)|Password\s+incorrect|Access\s+denied/i', $postLogin)) {
            throw new Exception('Telnet authentication failed: invalid username or password');
        }
    }

    public function write(string $buffer): void
    {
        if ($this->socket) {
            fwrite($this->socket, $buffer);
        }
    }

    public function read(string $pattern): string
    {
        if (!$this->socket) {
            return '';
        }
        $result = '';
        $start = time();
        $lastDataTime = time();
        $lastWakeup = time();

        $maxWallTime = max($this->timeout * 3, 30);

        while (!feof($this->socket)) {
            if (time() - $start >= $maxWallTime) {
                \Illuminate\Support\Facades\Log::warning("Telnet Timeout Debug", ["pattern" => $pattern, "buffer" => substr($result, -500)]);
                throw new Exception("Timeout waiting for pattern: $pattern");
            }

            // Jika 2 detik tidak ada respon/data sama sekali, kirim \r\n untuk wake-up OLT terminal
            if (time() - $lastDataTime >= 2 && time() - $lastWakeup >= 2 && !preg_match($pattern, $result)) {
                $this->write("\r\n");
                $lastWakeup = time();
            }

            $c = fgetc($this->socket);
            if ($c === false) {
                // Timeout berlaku jika socket berhenti mengirim data selama timeout detik
                if (time() - $lastDataTime >= $this->timeout) {
                    \Illuminate\Support\Facades\Log::warning("Telnet Timeout Debug", ["pattern" => $pattern, "buffer" => substr($result, -500)]);
                    throw new Exception("Timeout waiting for pattern: $pattern");
                }
                usleep(10000);
                continue;
            }

            $lastDataTime = time();

            // Telnet negotiation: IAC (255)
            if (ord($c) === 255) {
                $verb = fgetc($this->socket);
                if ($verb === false) continue;
                $verbOrd = ord($verb);

                // Subnegotiation SB (250): lewati sampai SE (240)
                if ($verbOrd === 250) {
                    while (!feof($this->socket)) {
                        $sub = fgetc($this->socket);
                        if ($sub === false) break;
                        if (ord($sub) === 255) {
                            $subEnd = fgetc($this->socket);
                            if ($subEnd !== false && ord($subEnd) === 240) break;
                        }
                    }
                    continue;
                }

                $opt = fgetc($this->socket);
                if ($opt === false) continue;

                if ($verbOrd === 253) { // DO -> WONT
                    $this->write(chr(255) . chr(252) . $opt);
                } elseif ($verbOrd === 251) { // WILL -> DONT
                    $this->write(chr(255) . chr(254) . $opt);
                } elseif ($verbOrd === 254) { // DONT -> WONT
                    $this->write(chr(255) . chr(252) . $opt);
                } elseif ($verbOrd === 252) { // WONT -> DONT
                    $this->write(chr(255) . chr(254) . $opt);
                }
                continue;
            }

            $result .= $c;
            
            // Handle pagination "More" prompt for various OLTs (C-Data, ZTE, GBN/HiFocus, BDCOM, Huawei)
            // Supports: --More--, --More ( 14% )--, ---- More ----, More (xx%), Press any key, Press 'Q' to break
            if (preg_match('/(?:--+\s*More\b.*?--+|----\s*More\b.*?----+|\bMore\b\s*\([^\)]*?\)|Press\s+any\s+key\s+to\s+continue|Press\s*\'?Q\'?\s*to\s*break)/i', substr($result, -150), $m)) {
                $this->write(" "); // Send space to continue streaming full page
                $lastDataTime = time();
                $lastWakeup = time();
                $result = preg_replace('/' . preg_quote($m[0], '/') . '[\s\x08]*$/i', '', $result);
                usleep(30000); // 30ms pause to let OLT stream next chunk
            }

            if (preg_match($pattern, $result)) {
                return $result;
            }
        }
        return $result;
    }

    public function disconnect(): void
    {
        if ($this->socket) {
            @fclose($this->socket);
            $this->socket = null;
        }
    }

    public function __destruct()
    {
        $this->disconnect();
    }
}













