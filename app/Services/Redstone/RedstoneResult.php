<?php

namespace App\Services\Redstone;

/**
 * What Redstone says about a payment, in the three words this app acts on.
 * The failure reason is already in plain language, ready to show the customer.
 */
final readonly class RedstoneResult
{
    public const PAID = 'paid';

    public const PENDING = 'pending';

    public const FAILED = 'failed';

    /**
     * @param  array<string, mixed>  $raw
     */
    public function __construct(
        public string $status,
        public string $reference,
        public ?string $failureReason = null,
        public array $raw = [],
    ) {}

    public function isPaid(): bool
    {
        return $this->status === self::PAID;
    }

    public function isPending(): bool
    {
        return $this->status === self::PENDING;
    }

    public function isFailed(): bool
    {
        return $this->status === self::FAILED;
    }

    /**
     * The failure code in a payment's data. The live API names the field
     * reason_for_failure (an empty string on success). The docs never name
     * it, so the plausible alternatives are kept as fallbacks.
     *
     * @param  array<string, mixed>  $data
     */
    public static function failureCodeIn(array $data): ?string
    {
        foreach (['reason_for_failure', 'failure_reason', 'reason'] as $key) {
            if (filled($data[$key] ?? null)) {
                return (string) $data[$key];
            }
        }

        return null;
    }
}
