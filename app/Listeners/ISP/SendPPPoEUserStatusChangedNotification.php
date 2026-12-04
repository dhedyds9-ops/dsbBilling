<?php

namespace App\Listeners\ISP;

use App\Events\ISP\PPPoEUserStatusChangedEvent;
use App\Services\Notifications\WhatsApp\WhatsAppNotificationService;
use Illuminate\Support\Facades\Log;

class SendPPPoEUserStatusChangedNotification
{
    public function __construct(
        protected WhatsAppNotificationService $whatsApp,
    ) {}

    public function handle(PPPoEUserStatusChangedEvent $event): void
    {
        try {
            $pppoeUser = $event->pppoeUser;
            $customerService = $pppoeUser->customerService;
            $customer = $customerService?->customer;

            if (!$customer || !$customer->phone) {
                Log::warning('Customer or phone not found for PPPoE user: ' . $pppoeUser->username);
                return;
            }

            $message = $this->getMessage($event);

            // SSOT: kirim via WhatsAppNotificationService (kanal notifikasi kanonik).
            $this->whatsApp->dispatchSend($customer->phone, $message, category: 'info', priorityHigh: true);
        } catch (\Exception $e) {
            Log::error('Failed to send PPPoE user status changed notification', ['exception' => $e]);
        }
    }

    protected function getMessage(PPPoEUserStatusChangedEvent $event): string
    {
        $pppoeUser = $event->pppoeUser;
        $newStatus = $event->newStatus;

        $statusText = match ($newStatus) {
            'active' => 'diaktifkan',
            'suspended' => 'disuspensi / diisolir',
            'terminated' => 'dibatasi',
            default => $newStatus,
        };

        return "Halo, status layanan internet Anda (Username: {$pppoeUser->username}) telah {$statusText}.\n\n" .
            "Jika ada pertanyaan, silakan hubungi layanan pelanggan kami.\n\n" .
            "Terima kasih.";
    }
}
