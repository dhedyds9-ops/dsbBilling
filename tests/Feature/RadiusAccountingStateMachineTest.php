<?php

namespace Tests\Feature;

use App\Services\ISP\Accounting\RadiusAccountingStateMachine;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RadiusAccountingStateMachineTest extends TestCase
{
    use RefreshDatabase;

    public function test_interim_update_and_stop_update_existing_session_without_duplicate_entry_error(): void
    {
        $machine = app(RadiusAccountingStateMachine::class);

        $start = $machine->ingest([
            'acct_session_id' => '8140f4d3',
            'acct_status_type' => 'Start',
            'username' => 'Edy',
            'nas_ip_address' => '157.20.128.237',
            'acct_input_octets' => 1000,
            'acct_output_octets' => 2000,
        ]);

        $this->assertSame('start', $start->acct_status_type);

        $interim = $machine->ingest([
            'acct_session_id' => '8140f4d3',
            'acct_status_type' => 'Interim-Update',
            'username' => 'Edy',
            'nas_ip_address' => '157.20.128.237',
            'acct_input_octets' => 74896876,
            'acct_output_octets' => 784651119,
        ]);

        $this->assertSame($start->id, $interim->id);
        $this->assertSame('interim', $interim->acct_status_type);
        $this->assertSame(74896876, (int) $interim->acct_input_octets);
        $this->assertDatabaseCount('radius_accounting', 1);

        $stop = $machine->ingest([
            'acct_session_id' => '8140f4d3',
            'acct_status_type' => 'Stop',
            'username' => 'Edy',
            'nas_ip_address' => '157.20.128.237',
            'acct_input_octets' => 80000000,
            'acct_output_octets' => 800000000,
        ]);

        $this->assertSame($start->id, $stop->id);
        $this->assertSame('stop', $stop->acct_status_type);
        $this->assertNotNull($stop->acct_stop_time);
        $this->assertDatabaseCount('radius_accounting', 1);
    }
}
