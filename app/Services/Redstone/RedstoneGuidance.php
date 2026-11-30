<?php

namespace App\Services\Redstone;

use App\Models\Payment;
use App\Support\MobileMoneyNumber;
use Illuminate\Support\Str;

/**
 * What to tell a customer whose mobile money payment did not go through, built
 * from what Redstone actually answered: the failure code, the network it went
 * to, and the number and amount it was for. The title is short enough for the
 * toast's headline; the message says what happened and what to do next.
 */
final readonly class RedstoneGuidance
{
    private const NOTHING_CHARGED = ' Nothing was charged.';

    public function __construct(
        public string $title,
        public string $message,
    ) {}

    /**
     * Guidance for a Redstone payment that failed or timed out, or null when
     * there is nothing to act on: it is still waiting, it was paid, or it was
     * replaced by a newer request the customer made themselves.
     */
    public static function forPayment(Payment $payment): ?self
    {
        if (! $payment->isRedstone() || ! in_array($payment->gateway_status, ['failed', 'expired'], true)) {
            return null;
        }

        $number = $payment->phone_number === null
            ? 'your number'
            : MobileMoneyNumber::local($payment->phone_number);

        if ($payment->redstone_reference === null) {
            return new self(
                'Could not start the payment',
                'The payment service did not accept the request, so nothing was sent to '.$number.'. Try again, or pay another way.'.self::NOTHING_CHARGED,
            );
        }

        if ($payment->gateway_status === 'expired') {
            return new self(
                'Request timed out',
                'We did not hear back about the request sent to '.$number.'. Tap Pay again and approve it when it pops up on your phone.'.self::NOTHING_CHARGED,
            );
        }

        /** @var array<string, mixed> $data */
        $data = (array) ($payment->gateway_response['data'] ?? []);

        return self::forDecline(
            RedstoneResult::failureCodeIn($data),
            self::network($data['operator'] ?? null),
            $number,
            self::amount($payment),
        );
    }

    /**
     * Guidance for a payment Redstone would not open, by how it answered. Bad
     * keys are this app's fault, not the customer's, so they are only told to
     * pay another way.
     */
    public static function forInitFailure(RedstoneException $exception): self
    {
        return match (true) {
            $exception->httpStatus === 0 => new self(
                'Could not reach mobile money',
                'The payment service did not respond. Wait a minute and try again, or pay another way.'.self::NOTHING_CHARGED,
            ),
            in_array($exception->httpStatus, [401, 403], true) => new self(
                'Mobile money is unavailable',
                'We cannot take mobile money payments right now. Pay another way below, or try again later.'.self::NOTHING_CHARGED,
            ),
            $exception->httpStatus >= 500 => new self(
                'Mobile money is having trouble',
                'The payment service is having problems on its side. Try again in a few minutes, or pay another way.'.self::NOTHING_CHARGED,
            ),
            default => new self(
                'Could not start the payment',
                'The payment service turned the request down before anything reached your phone. Try again, or pay another way.'.self::NOTHING_CHARGED,
            ),
        };
    }

    /**
     * One message per failure code Redstone documents. The docs spell two codes
     * "TRNASACTION", so both spellings land on the same message.
     */
    private static function forDecline(?string $code, string $network, string $number, string $amount): self
    {
        $code = str_replace('TRNASACTION', 'TRANSACTION', Str::upper((string) $code));
        $networkAtStart = Str::ucfirst($network);

        [$title, $message] = match ($code) {
            'INSUFFICIENT_FUNDS' => [
                'Not enough balance',
                "Your {$network} account on {$number} does not have {$amount}. Top up or use another number, then tap Pay again.",
            ],
            'INVALID_PIN' => [
                'Wrong PIN',
                "The PIN entered for {$number} was wrong. Tap Pay again and enter your {$network} PIN when the request pops up.",
            ],
            'ABANDONED_TRANSACTION' => [
                'Request not approved in time',
                "The request to {$number} was not approved in time. Keep your phone nearby, tap Pay again and enter your PIN when it pops up.",
            ],
            'DECLINED_TRANSACTION' => [
                'Payment declined',
                "{$networkAtStart} declined the payment from {$number}. Check that the account can make payments, or use another number.",
            ],
            'INVALID_NUMBER_FORMAT' => [
                'Number not recognised',
                "{$networkAtStart} did not recognise {$number}. Check the number and try again.",
            ],
            'TRANSACTION_LIMIT_EXCEEDED' => [
                'Over your account limit',
                "{$amount} is over the limit on {$number}. Use another number, or ask {$network} to raise your limit.",
            ],
            'ACCOUNT_NOT_FOUND' => [
                'No mobile money account',
                "{$number} is not registered for mobile money. Use a number with Airtel Money or MTN MoMo.",
            ],
            'ACCOUNT_BLOCKED' => [
                'Account locked',
                "The {$network} account on {$number} is locked or suspended. Contact {$network} to unlock it, or use another number.",
            ],
            'PROVIDER_TIMEOUT' => [
                'Network did not respond',
                "{$networkAtStart} did not answer in time. Wait a minute, then try again.",
            ],
            default => [
                'Payment did not go through',
                "{$networkAtStart} could not take the payment from {$number}. Check the number and your balance, then try again, or pay another way.",
            ],
        };

        return new self($title, $message.self::NOTHING_CHARGED);
    }

    /**
     * The wallet the prompt went to, by the operator Redstone picked from the
     * number. Test mode answers with its own "Lipila" operator, and a decline
     * on the prompt call names none, so anything else reads as mobile money.
     */
    private static function network(mixed $operator): string
    {
        $operator = Str::lower((string) $operator);

        return match (true) {
            str_contains($operator, 'airtel') => 'Airtel Money',
            str_contains($operator, 'mtn') => 'MTN MoMo',
            str_contains($operator, 'zamtel') => 'Zamtel Kwacha',
            default => 'mobile money',
        };
    }

    private static function amount(Payment $payment): string
    {
        $currency = $payment->charged_currency_code ?? $payment->currency_code;

        return $currency.' '.number_format((float) ($payment->charged_amount ?? $payment->amount), 2);
    }

    /**
     * @return array{title: string, message: string}
     */
    public function toArray(): array
    {
        return ['title' => $this->title, 'message' => $this->message];
    }
}
