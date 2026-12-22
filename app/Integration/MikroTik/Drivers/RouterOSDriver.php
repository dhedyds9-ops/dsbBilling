<?php

namespace App\Integration\MikroTik\Drivers;

use App\Integration\MikroTik\Contracts\RouterOSDriverInterface;
use App\Integration\MikroTik\Exceptions\RouterOSConnectionException;
use RouterOS\Client;
use RouterOS\Query;
use Src\Domain\Integration\HealthCheckResult;
use Src\Domain\Integration\RetryEngine;
use Exception;

class RouterOSDriver implements RouterOSDriverInterface
{
    private ?Client $connection = null;
    private array $config;
    private RetryEngine $retryEngine;
    private array $clients = [];

    public function __construct(array $config, RetryEngine $retryEngine)
    {
        $this->config = $config;
        $this->retryEngine = $retryEngine;
    }

    public function connect(): bool
    {
        try {
            $this->connection = $this->retryEngine->execute(function () {
                return new Client([
                    'host' => $this->config['host'],
                    'user' => $this->config['username'],
                    'pass' => $this->config['password'],
                    'port' => $this->config['port'] ?? 8728,
                    'ssl' => $this->config['ssl'] ?? false,
                    'timeout' => $this->config['timeout'] ?? 30,
                ]);
            });

            return $this->connection !== null;
        } catch (Exception $e) {
            throw new RouterOSConnectionException('Failed to connect to router: ' . $e->getMessage(), 0, $e);
        }
    }

    public function disconnect(): void
    {
        $this->connection = null;
    }

    private function ensureConnected(): void
    {
        if (!$this->connection || !$this->isConnected()) {
            $this->connect();
        }
    }

    private function isConnected(): bool
    {
        if (!$this->connection) {
            return false;
        }

        try {
            $this->connection->query(new Query('/system/resource/print'))->read();
            return true;
        } catch (Exception $e) {
            return false;
        }
    }

    public function ping(): bool
    {
        try {
            $this->ensureConnected();
            $this->connection->query(new Query('/system/resource/print'))->read();
            return true;
        } catch (Exception $e) {
            return false;
        }
    }

    public function query($query): array
    {
        try {
            $this->ensureConnected();
            if (is_string($query)) {
                $query = new Query($query);
            }
            return $this->connection->query($query)->read() ?: [];
        } catch (\Throwable $e) {
            return [];
        }
    }

    public function getSystemInfo(): array
    {
        try {
            $this->ensureConnected();
            $resources = $this->connection->query(new Query('/system/resource/print'))->read();
            $identity = $this->connection->query(new Query('/system/identity/print'))->read();

            $res = !empty($resources[0]) ? $resources[0] : (is_array($resources) && isset($resources['version']) ? $resources : []);
            $ident = !empty($identity[0]['name']) ? $identity[0]['name'] : (is_array($identity) && isset($identity['name']) ? $identity['name'] : (!empty($identity[0]) && is_string($identity[0]) ? $identity[0] : 'unknown'));

            if (!empty($res)) {
                return [
                    'identity' => $ident,
                    'version' => $res['version'] ?? 'unknown',
                    'cpu' => $res['cpu'] ?? 'unknown',
                    'cpu_load' => $res['cpu-load'] ?? 0,
                    'free_memory' => $res['free-memory'] ?? 0,
                    'total_memory' => $res['total-memory'] ?? 0,
                    'free_hdd_space' => $res['free-hdd-space'] ?? 0,
                    'total_hdd_space' => $res['total-hdd-space'] ?? 0,
                    'uptime' => $res['uptime'] ?? 'unknown',
                    'board_name' => $res['board-name'] ?? ($res['platform'] ?? '-'),
                    'architecture_name' => $res['architecture-name'] ?? '-',
                ];
            }

            return [
                'identity' => $ident,
                'version' => 'unknown',
                'cpu' => 'unknown',
                'cpu_load' => 0,
                'free_memory' => 0,
                'total_memory' => 0,
                'uptime' => 'unknown',
                'board_name' => '-',
                'architecture_name' => '-',
            ];
        } catch (Exception $e) {
            return [
                'identity' => 'unknown',
                'version' => 'unknown',
                'cpu' => 'unknown',
                'cpu_load' => 0,
                'free_memory' => 0,
                'total_memory' => 0,
                'uptime' => 'unknown',
                'board_name' => '-',
                'architecture_name' => '-',
                'error' => $e->getMessage(),
            ];
        }
    }

    public function getInterfaceStats(): array
    {
        try {
            $this->ensureConnected();
            $interfaces = $this->connection->query(new Query('/interface/print'))->read();

            $names = [];
            foreach ($interfaces as $interface) {
                if (!in_array($interface['type'] ?? '', ['pppoe-in', 'hotspot'])) {
                    $names[] = $interface['name'];
                }
            }

            $trafficMap = [];
            if (!empty($names)) {
                $q = new Query('/interface/monitor-traffic');
                $q->equal('interface', implode(',', $names));
                $q->equal('once', '');
                $traffic = $this->connection->query($q)->read();

                if (is_array($traffic)) {
                    foreach ($traffic as $t) {
                        if (isset($t['name'])) {
                            $trafficMap[$t['name']] = $t;
                        }
                    }
                }
            }

            $stats = [];
            foreach ($interfaces as $interface) {
                $name = $interface['name'] ?? 'unknown';
                $txBps = $trafficMap[$name]['tx-bits-per-second'] ?? 0;
                $rxBps = $trafficMap[$name]['rx-bits-per-second'] ?? 0;

                $stats[] = [
                    'name' => $name,
                    'type' => $interface['type'] ?? 'unknown',
                    'status' => ($interface['running'] ?? 'false') === 'true' ? 'link-up' : 'link-down',
                    'tx-byte' => $interface['tx-byte'] ?? 0,
                    'rx-byte' => $interface['rx-byte'] ?? 0,
                    'tx-bps' => $txBps,
                    'rx-bps' => $rxBps,
                ];
            }

            return $stats;
        } catch (Exception $e) {
            return [];
        }
    }

    public function getTrafficStats(string $interface = ''): array
    {
        try {
            $this->ensureConnected();
            if (empty($interface)) {
                return [];
            }
            
            $query = new Query('/interface/monitor-traffic');
            $query->equal('interface', $interface);
            $query->equal('once', '');
            
            $result = $this->connection->query($query)->read();
            
            if (!empty($result) && isset($result[0])) {
                return [
                    'rx-bits-per-second' => $result[0]['rx-bits-per-second'] ?? 0,
                    'tx-bits-per-second' => $result[0]['tx-bits-per-second'] ?? 0,
                ];
            }
            
            return [];
        } catch (Exception $e) {
            return [];
        }
    }

    public function getPPPActive(): array
    {
        try {
            $this->ensureConnected();
            $active = $this->connection->query(new Query('/ppp/active/print'))->read();

            $stats = [];
            foreach ($active as $session) {
                $stats[] = [
                    'name' => $session['name'] ?? 'unknown',
                    'service' => $session['service'] ?? 'unknown',
                    'caller_id' => $session['caller-id'] ?? ($session['caller_id'] ?? null),
                    'caller-id' => $session['caller-id'] ?? ($session['caller_id'] ?? null),
                    'mac_address' => $session['caller-id'] ?? ($session['caller_id'] ?? null),
                    'address' => $session['address'] ?? 'unknown',
                    'uptime' => $session['uptime'] ?? 'unknown',
                    'bytes_in' => $session['bytes-in'] ?? 0,
                    'bytes_out' => $session['bytes-out'] ?? 0,
                    'packets_in' => $session['packets-in'] ?? 0,
                    'packets_out' => $session['packets-out'] ?? 0,
                    'rate_up' => $session['rate-up'] ?? null,
                    'rate_down' => $session['rate-down'] ?? null,
                ];
            }

            return $stats;
        } catch (Exception $e) {
            return [];
        }
    }

    public function getHotspotActive(): array
    {
        try {
            $this->ensureConnected();
            $active = $this->connection->query(new Query('/ip/hotspot/active/print'))->read();

            $stats = [];
            foreach ($active as $session) {
                $mac = $session['mac-address'] ?? ($session['mac_address'] ?? ($session['mac'] ?? null));
                $stats[] = [
                    'user' => $session['user'] ?? ($session['name'] ?? 'unknown'),
                    'mac_address' => $mac,
                    'mac-address' => $mac,
                    'mac' => $mac,
                    'address' => $session['address'] ?? ($session['ip'] ?? 'unknown'),
                    'server' => $session['server'] ?? '-',
                    'login_by' => $session['login-by'] ?? ($session['login_by'] ?? '-'),
                    'login-by' => $session['login-by'] ?? ($session['login_by'] ?? '-'),
                    'uptime' => $session['uptime'] ?? '-',
                    'bytes_in' => $session['bytes-in'] ?? ($session['bytes_in'] ?? 0),
                    'bytes-in' => $session['bytes-in'] ?? ($session['bytes_in'] ?? 0),
                    'bytes_out' => $session['bytes-out'] ?? ($session['bytes_out'] ?? 0),
                    'bytes-out' => $session['bytes-out'] ?? ($session['bytes_out'] ?? 0),
                ];
            }

            return $stats;
        } catch (Exception $e) {
            return [];
        }
    }

    public function getQueueStats(): array
    {
        try {
            $this->ensureConnected();
            $queues = $this->connection->query(new Query('/queue/simple/print'))->read();

            $stats = [];
            foreach ($queues as $queue) {
                $stats[] = [
                    'queue_name' => $queue['name'] ?? 'unknown',
                    'target' => $queue['target'] ?? 'unknown',
                    'max_limit' => $queue['max-limit'] ?? null,
                    'burst_limit' => $queue['burst-limit'] ?? null,
                    'limit_at' => $queue['limit-at'] ?? null,
                    'bytes_in' => $queue['bytes-in'] ?? 0,
                    'bytes_out' => $queue['bytes-out'] ?? 0,
                    'packets_in' => $queue['packets-in'] ?? 0,
                    'packets_out' => $queue['packets-out'] ?? 0,
                    'rate_up' => $queue['rate-up'] ?? null,
                    'rate_down' => $queue['rate-down'] ?? null,
                ];
            }

            return $stats;
        } catch (Exception $e) {
            return [];
        }
    }

    public function addPPPoESecret(string $username, string $password, string $profile, string $remoteAddress = null): bool
    {
        try {
            return $this->retryEngine->execute(function () use ($username, $password, $profile, $remoteAddress) {
                $this->ensureConnected();

                $query = (new Query('/ppp/secret/add'))
                    ->equal('name', $username)
                    ->equal('password', $password)
                    ->equal('profile', $profile);

                if ($remoteAddress) {
                    $query->equal('remote-address', $remoteAddress);
                }

                $this->connection->query($query)->read();

                return true;
            });
        } catch (Exception $e) {
            return false;
        }
    }

    public function updatePPPoEServerUser(string $username, string $password, string $profile): bool
    {
        try {
            return $this->retryEngine->execute(function () use ($username, $password, $profile) {
                $this->ensureConnected();

                // Check if secret exists
                $query = new Query('/ppp/secret/print');
                $query->where('name', $username);
                $secrets = $this->connection->query($query)->read();

                if (!empty($secrets[0]['.id'])) {
                    // Update existing secret
                    $updateQuery = (new Query('/ppp/secret/set'))
                        ->equal('.id', $secrets[0]['.id'])
                        ->equal('password', $password)
                        ->equal('profile', $profile);
                    $this->connection->query($updateQuery)->read();
                } else {
                    // Add new secret if not exists
                    $this->addPPPoESecret($username, $password, $profile);
                }

                return true;
            });
        } catch (Exception $e) {
            return false;
        }
    }

    public function removePPPoEServerUser(string $username): bool
    {
        return $this->removePPPoESecret($username);
    }

    public function removePPPoESecret(string $username): bool
    {
        try {
            return $this->retryEngine->execute(function () use ($username) {
                $this->ensureConnected();

                $query = new Query('/ppp/secret/print');
                $query->where('name', $username);
                $secrets = $this->connection->query($query)->read();

                if (!empty($secrets[0]['.id'])) {
                    $removeQuery = (new Query('/ppp/secret/remove'))
                        ->equal('.id', $secrets[0]['.id']);
                    $this->connection->query($removeQuery)->read();
                }

                return true;
            });
        } catch (Exception $e) {
            return false;
        }
    }

    public function addQueue(string $name, string $target, int $downloadLimit, int $uploadLimit): bool
    {
        try {
            return $this->retryEngine->execute(function () use ($name, $target, $downloadLimit, $uploadLimit) {
                $this->ensureConnected();

                $query = (new Query('/queue/simple/add'))
                    ->equal('name', $name)
                    ->equal('target', $target)
                    ->equal('max-limit', $uploadLimit . 'k/' . $downloadLimit . 'k');

                $this->connection->query($query)->read();

                return true;
            });
        } catch (Exception $e) {
            return false;
        }
    }

    public function removeQueue(string $name): bool
    {
        try {
            return $this->retryEngine->execute(function () use ($name) {
                $this->ensureConnected();

                $query = new Query('/queue/simple/print');
                $query->where('name', $name);
                $queues = $this->connection->query($query)->read();

                if (!empty($queues[0]['.id'])) {
                    $removeQuery = (new Query('/queue/simple/remove'))
                        ->equal('.id', $queues[0]['.id']);
                    $this->connection->query($removeQuery)->read();
                }

                return true;
            });
        } catch (Exception $e) {
            return false;
        }
    }

    public function getStatus(): array
    {
        try {
            $this->ensureConnected();
            $resources = $this->connection->query(new Query('/system/resource/print'))->read();

            if (!empty($resources[0])) {
                return [
                    'connected' => true,
                    'uptime' => $resources[0]['uptime'] ?? null,
                    'cpu_usage' => $resources[0]['cpu-load'] ?? null,
                    'memory_usage' => $resources[0]['free-memory'] && $resources[0]['total-memory']
                        ? round((($resources[0]['total-memory'] - $resources[0]['free-memory']) / $resources[0]['total-memory']) * 100)
                        : null,
                ];
            }

            return [
                'connected' => true,
                'uptime' => null,
                'cpu_usage' => null,
                'memory_usage' => null,
            ];
        } catch (Exception $e) {
            return [
                'connected' => false,
                'uptime' => null,
                'cpu_usage' => null,
                'memory_usage' => null,
            ];
        }
    }

    public function getHealth(): array
    {
        $start = microtime(true);
        $healthy = $this->ping();
        $end = microtime(true);

        return (new HealthCheckResult(
            $healthy,
            $healthy ? 'MikroTik Router healthy' : 'MikroTik Router unhealthy',
            ['host' => $this->config['host']],
            ($end - $start) * 1000
        ))->toArray();
    }

    public function updateHotspotUser(string $username, string $password, string $profile = 'default'): bool
    {
        try {
            return $this->retryEngine->execute(function () use ($username, $password, $profile) {
                $this->ensureConnected();

                // Check if hotspot user exists
                $query = new Query('/ip/hotspot/user/print');
                $query->where('name', $username);
                $users = $this->connection->query($query)->read();

                if (!empty($users[0]['.id'])) {
                    // Update existing user
                    $updateQuery = (new Query('/ip/hotspot/user/set'))
                        ->equal('.id', $users[0]['.id'])
                        ->equal('password', $password);
                    if ($profile) {
                        $updateQuery->equal('profile', $profile);
                    }
                    $this->connection->query($updateQuery)->read();
                } else {
                    // Add new user if not exists (though this shouldn't happen for existing customers)
                    $addQuery = (new Query('/ip/hotspot/user/add'))
                        ->equal('name', $username)
                        ->equal('password', $password);
                    if ($profile) {
                        $addQuery->equal('profile', $profile);
                    }
                    $this->connection->query($addQuery)->read();
                }

                return true;
            });
        } catch (Exception $e) {
            return false;
        }
    }

    public function disconnectHotspotUser(string $username, ?string $mac = null): bool
    {
        try {
            return $this->retryEngine->execute(function () use ($username, $mac) {
                $this->ensureConnected();

                // Find active sessions for this user (filter by MAC if specified)
                $query = new Query('/ip/hotspot/active/print');
                $query->where('user', $username);
                if (!empty($mac)) {
                    $query->where('mac-address', strtoupper(trim($mac)));
                }
                $sessions = $this->connection->query($query)->read();

                // Disconnect each active session and count how many were actually removed
                $removed = 0;
                foreach ($sessions as $session) {
                    if (!empty($session['.id'])) {
                        $removeQuery = (new Query('/ip/hotspot/active/remove'))
                            ->equal('.id', $session['.id']);
                        $this->connection->query($removeQuery)->read();
                        $removed++;
                    }
                }

                // Akurasi: hanya sukses bila ada sesi aktif yang benar-benar diputus
                return $removed > 0;
            });
        } catch (Exception $e) {
            return false;
        }
    }

    public function disconnectPppoeUser(string $username): bool
    {
        try {
            return $this->retryEngine->execute(function () use ($username) {
                $this->ensureConnected();

                $query = new Query('/ppp/active/print');
                $query->where('name', $username);
                $sessions = $this->connection->query($query)->read();

                $removed = 0;
                foreach ($sessions as $session) {
                    if (!empty($session['.id'])) {
                        $removeQuery = (new Query('/ppp/active/remove'))
                            ->equal('.id', $session['.id']);
                        $this->connection->query($removeQuery)->read();
                        $removed++;
                    }
                }

                // Akurasi: hanya sukses bila ada sesi aktif yang benar-benar diputus
                return $removed > 0;
            });
        } catch (Exception $e) {
            return false;
        }
    }

    // ============================================================
    // IP POOL (/ip/pool)
    // ============================================================
    public function getPools(): array
    {
        try {
            $this->ensureConnected();
            return $this->connection->query(new Query('/ip/pool/print'))->read() ?: [];
        } catch (Exception $e) {
            return [];
        }
    }

    public function addIpPool(string $name, string $ranges, ?string $comment = null, ?string $nextPool = null): bool
    {
        try {
            return $this->retryEngine->execute(function () use ($name, $ranges, $comment, $nextPool) {
                $this->ensureConnected();
                $q = (new Query('/ip/pool/add'))
                    ->equal('name', $name)
                    ->equal('ranges', $ranges);
                if ($comment) $q->equal('comment', $comment);
                if ($nextPool) $q->equal('next-pool', $nextPool);
                $this->connection->query($q)->read();
                return true;
            });
        } catch (Exception $e) {
            return false;
        }
    }

    public function updateIpPool(string $name, string $ranges, ?string $comment = null, ?string $nextPool = null): bool
    {
        try {
            return $this->retryEngine->execute(function () use ($name, $ranges, $comment, $nextPool) {
                $this->ensureConnected();
                $find = (new Query('/ip/pool/print'));
                $find->where('name', $name);
                $rows = $this->connection->query($find)->read();
                if (empty($rows[0]['.id'])) {
                    return $this->addIpPool($name, $ranges, $comment, $nextPool);
                }
                $q = (new Query('/ip/pool/set'))
                    ->equal('.id', $rows[0]['.id'])
                    ->equal('ranges', $ranges);
                if ($comment !== null) $q->equal('comment', $comment);
                if ($nextPool !== null) $q->equal('next-pool', $nextPool);
                $this->connection->query($q)->read();
                return true;
            });
        } catch (Exception $e) {
            return false;
        }
    }

    public function removeIpPool(string $name): bool
    {
        try {
            return $this->retryEngine->execute(function () use ($name) {
                $this->ensureConnected();
                $find = new Query('/ip/pool/print');
                $find->where('name', $name);
                $rows = $this->connection->query($find)->read();
                if (!empty($rows[0]['.id'])) {
                    $this->connection->query((new Query('/ip/pool/remove'))->equal('.id', $rows[0]['.id']))->read();
                }
                return true;
            });
        } catch (Exception $e) {
            return false;
        }
    }

    // ============================================================
    // PPP PROFILE (/ppp/profile)
    // ============================================================
    public function getPppProfiles(): array
    {
        try {
            $this->ensureConnected();
            return $this->connection->query(new Query('/ppp/profile/print'))->read() ?: [];
        } catch (Exception $e) {
            return [];
        }
    }

    public function addPppProfile(string $name, array $options = []): bool
    {
        try {
            return $this->retryEngine->execute(function () use ($name, $options) {
                $this->ensureConnected();
                $q = (new Query('/ppp/profile/add'))->equal('name', $name);
                foreach ($options as $k => $v) {
                    if ($v !== null && $v !== '') $q->equal($k, $v);
                }
                $this->connection->query($q)->read();
                return true;
            });
        } catch (Exception $e) {
            return false;
        }
    }

    public function updatePppProfile(string $name, array $options = []): bool
    {
        try {
            return $this->retryEngine->execute(function () use ($name, $options) {
                $this->ensureConnected();
                $find = new Query('/ppp/profile/print');
                $find->where('name', $name);
                $rows = $this->connection->query($find)->read();
                if (empty($rows[0]['.id'])) {
                    return $this->addPppProfile($name, $options);
                }
                $q = (new Query('/ppp/profile/set'))->equal('.id', $rows[0]['.id']);
                foreach ($options as $k => $v) {
                    if ($v !== null && $v !== '') $q->equal($k, $v);
                }
                $this->connection->query($q)->read();
                return true;
            });
        } catch (Exception $e) {
            return false;
        }
    }

    public function removePppProfile(string $name): bool
    {
        try {
            return $this->retryEngine->execute(function () use ($name) {
                $this->ensureConnected();
                $find = new Query('/ppp/profile/print');
                $find->where('name', $name);
                $rows = $this->connection->query($find)->read();
                if (!empty($rows[0]['.id'])) {
                    $this->connection->query((new Query('/ppp/profile/remove'))->equal('.id', $rows[0]['.id']))->read();
                }
                return true;
            });
        } catch (Exception $e) {
            return false;
        }
    }

    public function disablePppSecret(string $username): bool
    {
        try {
            return $this->retryEngine->execute(function () use ($username) {
                $this->ensureConnected();
                $find = new Query('/ppp/secret/print');
                $find->where('name', $username);
                $rows = $this->connection->query($find)->read();
                if (!empty($rows[0]['.id'])) {
                    $q = (new Query('/ppp/secret/set'))
                        ->equal('.id', $rows[0]['.id'])
                        ->equal('disabled', 'yes');
                    $this->connection->query($q)->read();
                }
                return true;
            });
        } catch (Exception $e) {
            return false;
        }
    }

    public function enablePppSecret(string $username): bool
    {
        try {
            return $this->retryEngine->execute(function () use ($username) {
                $this->ensureConnected();
                $find = new Query('/ppp/secret/print');
                $find->where('name', $username);
                $rows = $this->connection->query($find)->read();
                if (!empty($rows[0]['.id'])) {
                    $q = (new Query('/ppp/secret/set'))
                        ->equal('.id', $rows[0]['.id'])
                        ->equal('disabled', 'no');
                    $this->connection->query($q)->read();
                }
                return true;
            });
        } catch (Exception $e) {
            return false;
        }
    }

    public function setPppSecretProfile(string $username, string $profile): bool
    {
        try {
            return $this->retryEngine->execute(function () use ($username, $profile) {
                $this->ensureConnected();
                $find = new Query('/ppp/secret/print');
                $find->where('name', $username);
                $rows = $this->connection->query($find)->read();
                if (!empty($rows[0]['.id'])) {
                    $q = (new Query('/ppp/secret/set'))
                        ->equal('.id', $rows[0]['.id'])
                        ->equal('profile', $profile)
                        ->equal('disabled', 'no');
                    $this->connection->query($q)->read();
                }
                return true;
            });
        } catch (Exception $e) {
            return false;
        }
    }

    // ============================================================
    // HOTSPOT USER PROFILE (/ip/hotspot/user/profile)
    // ============================================================
    public function getHotspotUserProfiles(): array
    {
        try {
            $this->ensureConnected();
            return $this->connection->query(new Query('/ip/hotspot/user/profile/print'))->read() ?: [];
        } catch (Exception $e) {
            return [];
        }
    }

    public function addHotspotUserProfile(string $name, array $options = []): bool
    {
        try {
            return $this->retryEngine->execute(function () use ($name, $options) {
                $this->ensureConnected();
                $q = (new Query('/ip/hotspot/user/profile/add'))->equal('name', $name);
                foreach ($options as $k => $v) {
                    if ($v !== null && $v !== '') $q->equal($k, $v);
                }
                $this->connection->query($q)->read();
                return true;
            });
        } catch (Exception $e) {
            return false;
        }
    }

    public function updateHotspotUserProfile(string $name, array $options = []): bool
    {
        try {
            return $this->retryEngine->execute(function () use ($name, $options) {
                $this->ensureConnected();
                $find = new Query('/ip/hotspot/user/profile/print');
                $find->where('name', $name);
                $rows = $this->connection->query($find)->read();
                if (empty($rows[0]['.id'])) {
                    return $this->addHotspotUserProfile($name, $options);
                }
                $q = (new Query('/ip/hotspot/user/profile/set'))->equal('.id', $rows[0]['.id']);
                foreach ($options as $k => $v) {
                    if ($v !== null && $v !== '') $q->equal($k, $v);
                }
                $this->connection->query($q)->read();
                return true;
            });
        } catch (Exception $e) {
            return false;
        }
    }

    public function removeHotspotUserProfile(string $name): bool
    {
        try {
            return $this->retryEngine->execute(function () use ($name) {
                $this->ensureConnected();
                $find = new Query('/ip/hotspot/user/profile/print');
                $find->where('name', $name);
                $rows = $this->connection->query($find)->read();
                if (!empty($rows[0]['.id'])) {
                    $this->connection->query((new Query('/ip/hotspot/user/profile/remove'))->equal('.id', $rows[0]['.id']))->read();
                }
                return true;
            });
        } catch (Exception $e) {
            return false;
        }
    }

    public function addHotspotUser(string $username, string $password, string $profile = 'default', ?array $options = null): bool
    {
        try {
            return $this->retryEngine->execute(function () use ($username, $password, $profile, $options) {
                $this->ensureConnected();
                $q = (new Query('/ip/hotspot/user/add'))
                    ->equal('name', $username)
                    ->equal('password', $password)
                    ->equal('profile', $profile);
                if (is_array($options)) {
                    foreach ($options as $k => $v) {
                        if ($v !== null && $v !== '') $q->equal($k, $v);
                    }
                }
                $this->connection->query($q)->read();
                return true;
            });
        } catch (Exception $e) {
            return false;
        }
    }

    public function disableHotspotUser(string $username): bool
    {
        try {
            return $this->retryEngine->execute(function () use ($username) {
                $this->ensureConnected();
                $find = new Query('/ip/hotspot/user/print');
                $find->where('name', $username);
                $rows = $this->connection->query($find)->read();
                if (!empty($rows[0]['.id'])) {
                    $q = (new Query('/ip/hotspot/user/set'))
                        ->equal('.id', $rows[0]['.id'])
                        ->equal('disabled', 'yes');
                    $this->connection->query($q)->read();
                }
                return true;
            });
        } catch (Exception $e) {
            return false;
        }
    }

    public function enableHotspotUser(string $username): bool
    {
        try {
            return $this->retryEngine->execute(function () use ($username) {
                $this->ensureConnected();
                $find = new Query('/ip/hotspot/user/print');
                $find->where('name', $username);
                $rows = $this->connection->query($find)->read();
                if (!empty($rows[0]['.id'])) {
                    $q = (new Query('/ip/hotspot/user/set'))
                        ->equal('.id', $rows[0]['.id'])
                        ->equal('disabled', 'no');
                    $this->connection->query($q)->read();
                }
                return true;
            });
        } catch (Exception $e) {
            return false;
        }
    }

    public function setHotspotUserProfile(string $username, string $profile): bool
    {
        try {
            return $this->retryEngine->execute(function () use ($username, $profile) {
                $this->ensureConnected();
                $find = new Query('/ip/hotspot/user/print');
                $find->where('name', $username);
                $rows = $this->connection->query($find)->read();
                if (!empty($rows[0]['.id'])) {
                    $q = (new Query('/ip/hotspot/user/set'))
                        ->equal('.id', $rows[0]['.id'])
                        ->equal('profile', $profile)
                        ->equal('disabled', 'no');
                    $this->connection->query($q)->read();
                }
                return true;
            });
        } catch (Exception $e) {
            return false;
        }
    }

    public function removeHotspotUser(string $username): bool
    {
        try {
            return $this->retryEngine->execute(function () use ($username) {
                $this->ensureConnected();
                $find = new Query('/ip/hotspot/user/print');
                $find->where('name', $username);
                $rows = $this->connection->query($find)->read();
                if (!empty($rows[0]['.id'])) {
                    $this->connection->query((new Query('/ip/hotspot/user/remove'))->equal('.id', $rows[0]['.id']))->read();
                }
                return true;
            });
        } catch (Exception $e) {
            return false;
        }
    }

    public function getHotspotCookies(): array
    {
        $this->ensureConnected();

        try {
            return $this->retryEngine->execute(function () {
                $query = new Query('/ip/hotspot/cookie/print');
                return $this->connection->query($query)->read();
            });
        } catch (Exception $e) {
            \Illuminate\Support\Facades\Log::error('[RouterOS] Failed to get hotspot cookies: ' . $e->getMessage());
            return [];
        }
    }

    public function removeHotspotCookie(string $macAddress): bool
    {
        $this->ensureConnected();

        try {
            return $this->retryEngine->execute(function () use ($macAddress) {
                // Find cookie by MAC Address
                $query = (new Query('/ip/hotspot/cookie/print'))->where('mac-address', $macAddress);
                $cookies = $this->connection->query($query)->read();

                if (!empty($cookies) && isset($cookies[0]['.id'])) {
                    $removeQuery = (new Query('/ip/hotspot/cookie/remove'))->equal('.id', $cookies[0]['.id']);
                    $this->connection->query($removeQuery)->read();
                    return true;
                }
                
                return false;
            });
        } catch (Exception $e) {
            \Illuminate\Support\Facades\Log::error('[RouterOS] Failed to remove hotspot cookie for MAC ' . $macAddress . ': ' . $e->getMessage());
            return false;
        }
    }
    public function getDhcpServers(): array
    {
        try {
            return $this->retryEngine->execute(function () {
                return $this->connection->query('/ip/dhcp-server/print')->read();
            }) ?? [];
        } catch (\Throwable $e) {
            return [];
        }
    }

    public function getDhcpLeases(): array
    {
        try {
            return $this->retryEngine->execute(function () {
                return $this->connection->query('/ip/dhcp-server/lease/print')->read();
            }) ?? [];
        } catch (\Throwable $e) {
            return [];
        }
    }

    public function getFirewallFilters(): array
    {
        try {
            return $this->retryEngine->execute(function () {
                return $this->connection->query('/ip/firewall/filter/print')->read();
            }) ?? [];
        } catch (\Throwable $e) {
            return [];
        }
    }

    public function getFirewallNat(): array
    {
        try {
            return $this->retryEngine->execute(function () {
                return $this->connection->query('/ip/firewall/nat/print')->read();
            }) ?? [];
        } catch (\Throwable $e) {
            return [];
        }
    }

    public function getRoutes(): array
    {
        try {
            return $this->retryEngine->execute(function () {
                return $this->connection->query('/ip/route/print')->read();
            }) ?? [];
        } catch (\Throwable $e) {
            return [];
        }
    }
}
