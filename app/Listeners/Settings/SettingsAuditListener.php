<?php

namespace App\Listeners\Settings;

use App\Models\AuditLog;
use App\Models\User;
use Src\Domain\Settings\Events\CompanySettingsUpdatedEvent;
use Src\Domain\Settings\Events\ConnectionTestedEvent;
use Src\Domain\Settings\Events\ConnectionUpdatedEvent;
use Src\Domain\Settings\Events\PaymentGatewayTestedEvent;
use Src\Domain\Settings\Events\PaymentGatewayUpdatedEvent;

class SettingsAuditListener
{
    /**
     * Catat seluruh perubahan/pengujian pengaturan ke audit log.
     * SSOT penulisan audit: App\Models\AuditLog (lihat AuditLog::record()).
     * Satu listener untuk semua event domain pengaturan agar tidak ada duplikasi.
     */
    public function handle(object $event): void
    {
        match (true) {
            $event instanceof CompanySettingsUpdatedEvent => $this->record(
                $event->userId,
                'settings.company.updated',
                'Perubahan pengaturan perusahaan',
                ['changed_keys' => $event->changedKeys, 'updated_at' => $event->updatedAt]
            ),
            $event instanceof ConnectionUpdatedEvent => $this->record(
                $event->userId,
                'settings.connection.updated',
                "Perubahan koneksi {$event->type} ({$event->action})",
                [
                    'type' => $event->type,
                    'connection_id' => $event->connectionId,
                    'action' => $event->action,
                    'updated_at' => $event->updatedAt,
                ]
            ),
            $event instanceof ConnectionTestedEvent => $this->record(
                $event->userId,
                'settings.connection.tested',
                "Uji koneksi {$event->type}: " . ($event->success ? 'BERHASIL' : 'GAGAL'),
                [
                    'type' => $event->type,
                    'connection_id' => $event->connectionId,
                    'success' => $event->success,
                    'message' => $event->message,
                    'tested_at' => $event->testedAt,
                ]
            ),
            $event instanceof PaymentGatewayUpdatedEvent => $this->record(
                $event->userId,
                'settings.payment_gateway.updated',
                "Perubahan payment gateway {$event->gatewayKey} ({$event->action})",
                [
                    'gateway_key' => $event->gatewayKey,
                    'action' => $event->action,
                    'updated_at' => $event->updatedAt,
                ]
            ),
            $event instanceof PaymentGatewayTestedEvent => $this->record(
                $event->userId,
                'settings.payment_gateway.tested',
                "Uji payment gateway {$event->gatewayKey}: " . ($event->success ? 'BERHASIL' : 'GAGAL'),
                [
                    'gateway_key' => $event->gatewayKey,
                    'success' => $event->success,
                    'message' => $event->message,
                    'tested_at' => $event->testedAt,
                ]
            ),
            default => null,
        };
    }

    protected function record(int $userId, string $event, string $notes, array $details): void
    {
        $user = User::find($userId);

        AuditLog::record($user ?? $userId, $event, $notes, $details, $user);
    }
}
