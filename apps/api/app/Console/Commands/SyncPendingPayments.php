<?php

namespace App\Console\Commands;

use App\Modules\Payment\Models\Payment;
use App\Modules\Payment\Services\PaymentGatewayManager;
use App\Modules\Payment\Services\PaymentNotificationService;
use Illuminate\Console\Command;

class SyncPendingPayments extends Command
{
    protected $signature = 'payments:sync-pending {--limit=100}';

    protected $description = 'Query pending provider payments and apply authoritative states.';

    public function handle(PaymentGatewayManager $gateways, PaymentNotificationService $notifications): int
    {
        Payment::query()
            ->whereIn('channel', ['wechat', 'saobei'])
            ->where('status', 'pending')
            ->orderBy('id')
            ->limit((int) $this->option('limit'))
            ->get()
            ->each(function (Payment $payment) use ($gateways, $notifications): void {
                try {
                    $notifications->process($gateways->for($payment->channel)->query($payment), ['source' => 'active_query']);
                } catch (\Throwable $exception) {
                    report($exception);
                }
            });

        return self::SUCCESS;
    }
}
