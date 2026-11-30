<?php

namespace App\Services\Redstone;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * A thin client over Redstone's REST API (api.redstonepgs.com), the mobile
 * money gateway used for subscription checkout. One base URL serves test and
 * live; the keys decide which.
 *
 * Amounts are handed over in major units — the same decimal the payments
 * ledger stores — so nothing in this app ever has to round-trip money through
 * ngwee. Redstone takes them as a JSON number.
 *
 * Outcomes are only ever taken from GET v1/payment/{reference}. Redstone does
 * not document how its webhooks are signed, so a webhook only says which
 * payment to look up, and the prompt call's own answer is never trusted.
 */
class RedstoneClient
{
    public function __construct(
        private readonly string $secretKey,
        private readonly string $publicKey,
        private readonly string $baseUrl = 'https://api.redstonepgs.com/',
        private readonly string $country = 'ZM',
        private readonly string $currency = 'ZMW',
        private readonly int $timeout = 15,
    ) {}

    public function isConfigured(): bool
    {
        return $this->secretKey !== '' && $this->publicKey !== '';
    }

    public function currency(): string
    {
        return $this->currency;
    }

    public function country(): string
    {
        return $this->country;
    }

    /**
     * Open a mobile money payment. Nothing reaches the customer's phone yet;
     * that takes {@see payWithMobileMoney()} with the reference returned here.
     *
     * @param  array{name?: string|null, email?: string|null, phone?: string|null}  $customer
     * @return array{reference: string, payment_link: string|null, payment_id: string|null, raw: array<string, mixed>}
     *
     * @throws RedstoneException
     */
    public function initiate(
        string|float|int $amount,
        string $narration,
        string $webhookUrl,
        string $redirectUrl,
        array $customer = [],
    ): array {
        $response = $this->send(fn (PendingRequest $http): Response => $http->post('v1/payment/init', [
            'currency' => $this->currency,
            'country' => $this->country,
            'narration' => $narration,
            'method' => 'mobilemoney',
            'amount' => $this->toWireAmount($amount),
            'webhook_url' => $webhookUrl,
            'redirect_url' => $redirectUrl,
            ...$this->customer($customer),
        ]), 'init');

        $reference = $response->json('data.reference');

        if ($response->failed() || ! is_string($reference) || $reference === '') {
            throw RedstoneException::fromResponse('init', $this->body($response), $response->status());
        }

        return [
            'reference' => $reference,
            'payment_link' => $response->json('data.payment_link') ?: null,
            'payment_id' => $response->json('data.payment_id') ?: null,
            'raw' => $this->body($response),
        ];
    }

    /**
     * Push the approval prompt to the handset. Redstone picks the operator
     * from the number.
     *
     * Deliberately never retried: no idempotency key is documented, so a retry
     * can ring the phone twice. When the outcome of the call is unknown — the
     * connection dropped, or Redstone answered 5xx — the payment is reported
     * PENDING rather than failed, because the prompt may already be on the
     * phone. The status page, the webhook or the sweep settles it. A 4xx is a
     * real decline and is reported as a failure with Redstone's reason.
     *
     * @param  array{name?: string|null, email?: string|null}  $customer
     */
    public function payWithMobileMoney(string $reference, string|float|int $amount, string $msisdn, array $customer = []): RedstoneResult
    {
        $msisdn = $this->digits($msisdn);

        try {
            $response = $this->send(fn (PendingRequest $http): Response => $http->post('v1/payment/pay/'.rawurlencode($reference), [
                'amount' => $this->toWireAmount($amount),
                'account_number' => $msisdn,
                'method' => 'mobilemoney',
                ...$this->customer([...$customer, 'phone' => $msisdn]),
            ]), 'pay');
        } catch (RedstoneException $exception) {
            report($exception);

            return new RedstoneResult(RedstoneResult::PENDING, $reference, raw: $exception->response);
        }

        if ($response->serverError()) {
            report(RedstoneException::fromResponse('pay', $this->body($response), $response->status()));

            return new RedstoneResult(RedstoneResult::PENDING, $reference, raw: $this->body($response));
        }

        if ($response->failed()) {
            return new RedstoneResult(
                RedstoneResult::FAILED,
                $reference,
                $this->explain($this->failureCode((array) $response->json('data'))),
                $this->body($response),
            );
        }

        return $this->toResult($reference, (array) $response->json('data'), $this->body($response));
    }

    /**
     * The source of truth for a payment's outcome.
     *
     * @throws RedstoneException
     */
    public function payment(string $reference): RedstoneResult
    {
        $response = $this->send(
            fn (PendingRequest $http): Response => $http->retry(2, 200, throw: false)->get('v1/payment/'.rawurlencode($reference)),
            'payment',
        );

        if ($response->failed()) {
            throw RedstoneException::fromResponse('payment', $this->body($response), $response->status());
        }

        return $this->toResult($reference, (array) $response->json('data'), $this->body($response));
    }

    /**
     * Partial or full refund of a settled payment. Track it with {@see transaction()}.
     *
     * The docs list three fields but their own example sends more; both sets
     * are sent.
     *
     * @return array{reference: string|null, status: string|null}
     *
     * @throws RedstoneException
     */
    public function refund(string $paymentReference, string|float|int $amount, string $reason, ?string $msisdn = null, ?string $webhookUrl = null): array
    {
        $response = $this->send(fn (PendingRequest $http): Response => $http->post('v1/payment/refunds/process', array_filter([
            'payment_reference' => $paymentReference,
            'amount' => $this->toWireAmount($amount),
            'reason' => $reason,
            'narration' => $reason,
            'currency' => $this->currency,
            'transfer_to' => $msisdn === null ? null : 'mobile_number',
            'momo_phone_number' => $msisdn === null ? null : $this->digits($msisdn),
            'webhook_url' => $webhookUrl,
        ], fn (mixed $value): bool => $value !== null)), 'refund');

        if ($response->failed()) {
            throw RedstoneException::fromResponse('refund', $this->body($response), $response->status());
        }

        return ['reference' => $response->json('data.reference'), 'status' => $response->json('data.status')];
    }

    /**
     * Pay money out of the Redstone wallet. `$countryId` is Redstone's country
     * UUID, not an ISO code. Omit `$msisdn` to pay the merchant's own account.
     *
     * @return array{reference: string|null, status: string|null}
     *
     * @throws RedstoneException
     */
    public function payout(string|float|int $amount, string $countryId, ?string $msisdn = null, ?string $narration = null, ?string $webhookUrl = null): array
    {
        $response = $this->send(fn (PendingRequest $http): Response => $http->post('v1/payment/payouts/process', array_filter([
            'amount' => $this->toWireAmount($amount),
            'countryId' => $countryId,
            'momo_phone_number' => $msisdn === null ? null : $this->digits($msisdn),
            'narration' => $narration,
            'webhook_url' => $webhookUrl,
        ], fn (mixed $value): bool => $value !== null)), 'payout');

        if ($response->failed()) {
            throw RedstoneException::fromResponse('payout', $this->body($response), $response->status());
        }

        return ['reference' => $response->json('data.reference'), 'status' => $response->json('data.status')];
    }

    /**
     * Status of a refund or payout. Payments use {@see payment()}.
     *
     * @throws RedstoneException
     */
    public function transaction(string $reference): RedstoneResult
    {
        $response = $this->send(
            fn (PendingRequest $http): Response => $http->retry(2, 200, throw: false)->get('v1/payment/transactions/'.rawurlencode($reference).'/check'),
            'transaction',
        );

        if ($response->failed()) {
            throw RedstoneException::fromResponse('transaction', $this->body($response), $response->status());
        }

        return $this->toResult($reference, (array) $response->json('data'), $this->body($response));
    }

    /**
     * Redstone's status words in this app's terms. Unknown words stay pending,
     * so the sweep closes them rather than a guess.
     *
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $raw
     */
    private function toResult(string $reference, array $data, array $raw): RedstoneResult
    {
        $status = Str::lower((string) ($data['status'] ?? $data['payment_status'] ?? ''));

        return match ($status) {
            'successful', 'success', 'succeeded', 'completed', 'paid' => new RedstoneResult(RedstoneResult::PAID, $reference, null, $raw),
            'failed', 'declined', 'cancelled', 'canceled', 'abandoned', 'expired', 'reversed' => new RedstoneResult(
                RedstoneResult::FAILED,
                $reference,
                $this->explain($this->failureCode($data)),
                $raw,
            ),
            default => new RedstoneResult(RedstoneResult::PENDING, $reference, null, $raw),
        };
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function failureCode(array $data): ?string
    {
        return RedstoneResult::failureCodeIn($data);
    }

    /**
     * Redstone's failure codes in words a customer can act on. The docs spell
     * two codes "TRNASACTION", so both spellings are accepted.
     */
    private function explain(mixed $failureReason): string
    {
        $code = str_replace('TRNASACTION', 'TRANSACTION', Str::upper((string) $failureReason));

        return match ($code) {
            'ABANDONED_TRANSACTION' => 'The request on your phone was not approved in time. Nothing was charged.',
            'DECLINED_TRANSACTION' => 'The payment was declined. Nothing was charged.',
            'INSUFFICIENT_FUNDS' => 'There was not enough money in that mobile money account.',
            'INVALID_PIN' => 'The PIN entered was wrong. Nothing was charged.',
            'INVALID_NUMBER_FORMAT' => 'That mobile money number was not recognised. Nothing was charged.',
            'TRANSACTION_LIMIT_EXCEEDED' => 'That amount is over the limit for this mobile money account.',
            'ACCOUNT_NOT_FOUND' => 'That number does not have a mobile money account.',
            'ACCOUNT_BLOCKED' => 'That mobile money account is locked or suspended.',
            'PROVIDER_TIMEOUT' => 'The mobile money network did not answer. Nothing was charged.',
            default => 'The payment did not go through. Nothing was charged.',
        };
    }

    /**
     * @param  array{name?: string|null, email?: string|null, phone?: string|null}  $customer
     * @return array{email: string, customer_first_name: string, customer_last_name: string, phone_number: string}
     */
    private function customer(array $customer): array
    {
        $name = trim((string) ($customer['name'] ?? ''));

        return [
            'email' => (string) ($customer['email'] ?? ''),
            'customer_first_name' => Str::before($name, ' '),
            'customer_last_name' => str_contains($name, ' ') ? trim(Str::after($name, ' ')) : '',
            'phone_number' => $this->digits((string) ($customer['phone'] ?? '')),
        ];
    }

    /**
     * Redstone takes numbers like 260971234567: country code, no plus, no spaces.
     */
    private function digits(string $phone): string
    {
        return (string) preg_replace('/\D+/', '', $phone);
    }

    /**
     * @param  callable(PendingRequest): Response  $call
     *
     * @throws RedstoneException
     */
    private function send(callable $call, string $operation): Response
    {
        $http = Http::baseUrl($this->baseUrl)
            ->acceptJson()
            ->asJson()
            ->withHeaders(['secret-key' => $this->secretKey, 'public-key' => $this->publicKey])
            ->timeout($this->timeout);

        try {
            return $call($http);
        } catch (ConnectionException $exception) {
            // A timeout never sets a status code, so `failed()` would miss it
            // and the exception would escape past every caller that only
            // guards against RedstoneException.
            throw RedstoneException::fromResponse($operation, ['http_status' => 0, 'body' => $exception->getMessage()]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function body(Response $response): array
    {
        return is_array($response->json())
            ? $response->json()
            : ['http_status' => $response->status(), 'body' => $response->body()];
    }

    /**
     * A ledger decimal as the JSON number Redstone expects: 150.5, or 100000
     * rather than 100000.0 when there is nothing after the point.
     */
    private function toWireAmount(string|float|int $amount): float|int
    {
        $value = round((float) $amount, 2);

        return floor($value) === $value ? (int) $value : $value;
    }
}
