<?php

namespace App\Services;

use App\Models\Invoice;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/**
 * The alerts behind the bell in the top bar, worked out on each request rather
 * than stored: an invoice that is paid or a plan that is renewed drops out on
 * its own, with nothing to mark as read.
 *
 * Covers the active company's overdue invoices, its invoices falling due in
 * the next week, and a paid plan falling due. Store-billed plans are left out
 * because the App Store and Play Store renew them and send their own notices.
 */
class NotificationFeed
{
    /** How many alerts the dropdown lists; the count still covers them all. */
    public const LIMIT = 8;

    public const DUE_SOON_DAYS = 7;

    private const STORE_PAYMENT_METHODS = ['app_store', 'play_store'];

    /**
     * The phone passes the company from its `X-Company-Id` header; the web
     * falls back to the one stored on the account.
     *
     * @return array{count: int, items: list<array{key: string, tone: string, title: string, body: string, href: string, target: array{type: string, id: int|null}}>}
     */
    public function for(User $user, ?int $companyId = null): array
    {
        $today = Carbon::today();
        $items = [];
        $count = 0;

        if ($subscriptionAlert = $this->subscriptionAlert($user, $today)) {
            $items[] = $subscriptionAlert;
            $count++;
        }

        $companyId ??= (int) $user->current_company_id;

        if ($companyId) {
            $overdue = $this->outstanding($companyId)
                ->whereDate('due_date', '<', $today)
                ->orderBy('due_date');

            $dueSoon = $this->outstanding($companyId)
                ->whereDate('due_date', '>=', $today)
                ->whereDate('due_date', '<=', $today->copy()->addDays(self::DUE_SOON_DAYS))
                ->orderBy('due_date');

            $count += (clone $overdue)->count() + (clone $dueSoon)->count();

            foreach ($overdue->limit(self::LIMIT)->get() as $invoice) {
                $days = (int) $invoice->due_date->diffInDays($today);

                $items[] = $this->invoiceAlert(
                    $invoice,
                    "invoice-overdue-{$invoice->id}",
                    'danger',
                    'is overdue',
                    $days === 1 ? '1 day late' : "{$days} days late",
                );
            }

            foreach ($dueSoon->limit(self::LIMIT)->get() as $invoice) {
                $days = (int) $today->diffInDays($invoice->due_date);

                $items[] = $this->invoiceAlert(
                    $invoice,
                    "invoice-due-{$invoice->id}",
                    'warning',
                    'is due soon',
                    match ($days) {
                        0 => 'due today',
                        1 => 'due tomorrow',
                        default => "due in {$days} days",
                    },
                );
            }
        }

        return [
            'count' => $count,
            'items' => array_slice($items, 0, self::LIMIT),
        ];
    }

    /** @return Builder<Invoice> */
    private function outstanding(int $companyId): Builder
    {
        return Invoice::query()
            ->where('company_id', $companyId)
            ->outstanding()
            ->whereNotNull('due_date')
            ->with('client:id,name');
    }

    /**
     * @return array{key: string, tone: string, title: string, body: string, href: string, target: array{type: string, id: int|null}}
     */
    private function invoiceAlert(Invoice $invoice, string $key, string $tone, string $state, string $when): array
    {
        $number = $invoice->number ?: "Invoice #{$invoice->id}";
        $client = $invoice->client?->name;

        return [
            'key' => $key,
            'tone' => $tone,
            'title' => "{$number} {$state}",
            'body' => $client ? "{$client} · {$when}" : ucfirst($when),
            'href' => "/invoices/{$invoice->id}",
            /** Where the phone opens it; `href` is a web path. */
            'target' => ['type' => 'invoice', 'id' => $invoice->id],
        ];
    }

    /**
     * @return array{key: string, tone: string, title: string, body: string, href: string, target: array{type: string, id: int|null}}|null
     */
    private function subscriptionAlert(User $user, Carbon $today): ?array
    {
        $subscription = $user->activeSubscription;

        if (! $subscription?->ends_at || in_array($subscription->payment_method, self::STORE_PAYMENT_METHODS, true)) {
            return null;
        }

        if ($subscription->ends_at->greaterThan($today->copy()->addDays(self::DUE_SOON_DAYS)->endOfDay())) {
            return null;
        }

        $plan = $subscription->plan?->name ?? 'Your plan';

        return [
            'key' => 'subscription-due',
            'tone' => 'info',
            'title' => "{$plan} renewal is due",
            'body' => 'Pay by '.$subscription->ends_at->format('j M Y').' to keep access',
            'href' => '/subscription',
            'target' => ['type' => 'subscription', 'id' => null],
        ];
    }
}
