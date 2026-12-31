<?php

namespace App\Enums;

/**
 * Which sales tax a Zambian business is registered for. A VAT registered
 * business charges VAT to its clients. One on turnover tax pays that itself,
 * and one registered for neither has none to pay, so neither may put VAT on a
 * document. None is an answer: a company that has not been asked holds null.
 */
enum TaxRegistration: string
{
    case Tot = 'tot';
    case Vat = 'vat';
    case None = 'none';

    public function label(): string
    {
        return match ($this) {
            self::Tot => 'TOT registered',
            self::Vat => 'VAT registered',
            self::None => 'Not registered for either',
        };
    }
}
