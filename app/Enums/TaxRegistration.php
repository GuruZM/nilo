<?php

namespace App\Enums;

/**
 * Which sales tax a Zambian business is registered for. It is one or the
 * other: a VAT registered business charges VAT to its clients, while one on
 * turnover tax pays that itself and may not put VAT on a document.
 */
enum TaxRegistration: string
{
    case Vat = 'vat';
    case Tot = 'tot';

    public function label(): string
    {
        return match ($this) {
            self::Vat => 'VAT registered',
            self::Tot => 'TOT registered',
        };
    }
}
