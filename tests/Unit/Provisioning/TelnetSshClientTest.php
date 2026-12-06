<?php

namespace Tests\Unit\Provisioning;

use App\Services\Adapters\Provisioning\Support\SimpleTelnet;
use App\Services\Adapters\Provisioning\Support\TelnetSshClient;
use Tests\TestCase;

class TelnetSshClientTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        class_exists(TelnetSshClient::class);
    }
    public function test_simple_telnet_login_does_not_send_premature_newline_before_reading_prompt(): void
    {
        $fakeTelnet = new class extends SimpleTelnet {
            public array $writes = [];
            private array $responses = [
                '>>User name:',
                '>>User password:',
                'OLT>',
            ];

            public function __construct()
            {
            }

            public function write(string $buffer): void
            {
                $this->writes[] = $buffer;
            }

            public function read(string $pattern): string
            {
                return array_shift($this->responses) ?? '';
            }
        };

        $fakeTelnet->login('admin', 'secret123');

        $this->assertSame(["admin\r", "secret123\r"], $fakeTelnet->writes);
    }

    public function test_simple_telnet_login_recovers_if_olt_replies_please_entry_username(): void
    {
        $fakeTelnet = new class extends SimpleTelnet {
            public array $writes = [];
            private array $responses = [
                '>>User name:',
                'Please entry username!',
                '>>User name:',
                '>>User password:',
                'OLT#',
            ];

            public function __construct()
            {
            }

            public function write(string $buffer): void
            {
                $this->writes[] = $buffer;
            }

            public function read(string $pattern): string
            {
                return array_shift($this->responses) ?? '';
            }
        };

        $fakeTelnet->login('admin', 'secret123');

        $this->assertSame(["admin\r", "admin\r", "secret123\r"], $fakeTelnet->writes);
    }

    public function test_olt_mikrotik_firewall_templates_exclude_billing_ip_from_drop_rules_and_use_place_before(): void
    {
        $oltIndexBlade = file_get_contents(resource_path('views/livewire/isp/olt/index.blade.php'));
        $oltGuideBlade = file_get_contents(resource_path('views/partials/enterprise/olt-integration-guide.blade.php'));

        $this->assertNotFalse($oltIndexBlade);
        $this->assertNotFalse($oltGuideBlade);

        foreach ([$oltIndexBlade, $oltGuideBlade] as $blade) {
            $this->assertStringContainsString('place-before=0', $blade);
            $this->assertStringContainsString('src-address=!{{ $serverIp }}', $blade);
            $this->assertStringNotContainsString('src-address!={{ $serverIp }}', $blade);
            $this->assertStringNotContainsString('OLT Drop Public SNMP"] 0', $blade);
            $this->assertStringNotContainsString('Multi-OLT Drop Public SNMP"] 0', $blade);
        }
    }
}
