<?php

namespace App\Support;

/**
 * Mobile money numbers the way Redstone wants them: country code first, digits
 * only, no plus (260971234567).
 *
 * Checked before anything is sent, because a malformed number still reaches
 * the network. Live, a local 0960… number was accepted by the prompt call and
 * only failed afterwards as INVALID_NUMBER_FORMAT, and a number short of a
 * digit came back as a bare "provider service returned an error" with no code
 * to explain it. Either way the customer lost a try and got no useful reason.
 */
class MobileMoneyNumber
{
    /**
     * Dialling codes for the countries Redstone serves.
     *
     * @var array<string, string>
     */
    private const DIALLING_CODES = ['ZM' => '260', 'GH' => '233'];

    private const SUBSCRIBER_DIGITS = 9;

    /**
     * A local (0971234567) or international (+260 97 123 4567) number as
     * 260971234567, or null when it cannot be one.
     */
    public static function normalise(string $input, string $country): ?string
    {
        $code = self::DIALLING_CODES[strtoupper($country)] ?? null;
        $digits = (string) preg_replace('/\D+/', '', $input);

        if ($code === null) {
            return preg_match('/^\d{8,15}$/', $digits) === 1 ? $digits : null;
        }

        if (str_starts_with($digits, '0')) {
            $digits = $code.substr($digits, 1);
        } elseif (strlen($digits) === self::SUBSCRIBER_DIGITS) {
            $digits = $code.$digits;
        }

        return preg_match('/^'.$code.'\d{'.self::SUBSCRIBER_DIGITS.'}$/', $digits) === 1 ? $digits : null;
    }

    /**
     * The number as the customer would read it back: 0971234567.
     */
    public static function local(string $msisdn): string
    {
        foreach (self::DIALLING_CODES as $code) {
            if (str_starts_with($msisdn, $code)) {
                return '0'.substr($msisdn, strlen($code));
            }
        }

        return $msisdn;
    }
}
