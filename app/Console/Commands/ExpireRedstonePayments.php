<?php

namespace App\Console\Commands;

use App\Models\Payment;
use App\Services\Redstone\RedstoneReconciler;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Gives up on payments nobody finished: a prompt ignored on the phone, a page
 * closed before the answer came back. Redstone is asked first, because a
 * webhook can go missing and a payment the customer did make must still be
 * honoured — and a payment it still reports pending is only expired here,
 * never guessed at.
 */
class ExpireRedstonePayments extends Command
{
    protected RedstoneReconciler $reconciler;

    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'redstone:expire-pending
        {--minutes= : How long a payment may stay pending; defaults to the configured window}
        {--limit=200 : The most payments to check in one run}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Settle or expire Redstone payments whose customer never answered the prompt';

    /**
     * Execute the console command.
     *
     * The reconciler is injected here rather than in the constructor: Artisan
     * instantiates every command whenever it starts, and building the Redstone
     * client that early freezes whatever keys were configured at boot.
     */
    public function handle(RedstoneReconciler $reconciler): int
    {
        $this->reconciler = $reconciler;

        $minutes = (int) ($this->option('minutes') ?? config('services.redstone.pending_minutes', 10));

        $payments = Payment::query()
            ->where('payment_method', Payment::METHOD_REDSTONE)
            ->where('status', 'pending')
            ->where('created_at', '<=', now()->subMinutes($minutes))
            ->with(['plan', 'subscription'])
            ->oldest('id')
            ->limit((int) $this->option('limit'))
            ->get();

        $activated = $expired = $errors = 0;

        foreach ($payments as $payment) {
            if ($payment->redstone_reference !== null) {
                try {
                    $payment = $this->reconciler->reconcileOne($payment);
                } catch (Throwable $exception) {
                    // Unknown is not unpaid: leave it for the next run rather
                    // than expire a payment that may have gone through.
                    $errors++;

                    Log::error('Redstone sweep could not check a payment', [
                        'payment_id' => $payment->id,
                        'error' => $exception->getMessage(),
                    ]);

                    continue;
                }
            }

            if ($payment->isConfirmed()) {
                $activated++;

                continue;
            }

            if ($payment->isPending()) {
                $this->reconciler->expire($payment);
                $expired++;
            }
        }

        $this->info("Checked {$payments->count()}, activated {$activated}, expired {$expired}, errors {$errors}.");

        if ($errors > 0) {
            $this->warn('Some payments could not be checked; see the log for details.');
        }

        return self::SUCCESS;
    }
}
