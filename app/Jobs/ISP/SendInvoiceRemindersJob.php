<?php

declare(strict_types=1);

namespace App\Jobs\ISP;

use App\Models\Billing\Invoice;
use App\Services\Notifications\WhatsApp\WhatsAppNotificationService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

/**
 * SSOT: Scheduler Job — scan invoice untuk reminder tagihan H-3 / H-1 / H+1.
 *
 * Dijalankan daily oleh Laravel Scheduler (routes/console.php).
 *   $schedule->job(new SendInvoiceRemindersJob())->dailyAt('08:00');
 *
 * Definisi invoice yang diingatkan mengikuti SSOT Invoice::OUTSTANDING_STATUSES
 * dan menghormati masa tenggang / Janji Bayar (Invoice::hasActiveGracePeriod),
 * selaras dengan engine isolir (BillingAutomationService).
 */
final class SendInvoiceRemindersJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 1;

    public function handle(WhatsAppNotificationService $wa): void
    {
        $today = now()->startOfDay();

        // stage => tanggal jatuh tempo target (H+1 = sudah lewat 1 hari,
        // H-1 = besok, H-3 = 3 hari lagi).
        $stages = [
            'h+1' => $today->copy()->subDay()->toDateString(),
            'h-1' => $today->copy()->addDay()->toDateString(),
            'h-3' => $today->copy()->addDays(3)->toDateString(),
        ];

        $counts = [];

        foreach ($stages as $stage => $targetDueDate) {
            $invoices = Invoice::query()
                ->whereRaw('(total_amount - paid_amount) > 0')
                ->whereDate('due_date', $targetDueDate)
                ->whereIn('status', Invoice::OUTSTANDING_STATUSES)
                ->limit(2000)
                ->get()
                // Hormati masa tenggang / Janji Bayar: jangan ingatkan (apalagi mengancam isolir)
                // invoice yang masih dalam grace period.
                ->reject(fn (Invoice $invoice) => $invoice->hasActiveGracePeriod());

            foreach ($invoices as $invoice) {
                try {
                    $wa->notifyInvoiceReminder($invoice, $stage);
                } catch (\Throwable $e) {
                    Log::warning("[WA-R-{$stage}] err invoice#{$invoice->id}: " . $e->getMessage());
                }
            }

            $counts[$stage] = $invoices->count();
        }

        Log::info('[WA-REMINDER] Scan reminder selesai.', $counts);
    }
}
