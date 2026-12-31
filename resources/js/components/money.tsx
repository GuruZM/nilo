import { formatAmount } from '@/lib/money';
import { cn } from '@/lib/utils';
import { usePage } from '@inertiajs/react';
import * as React from 'react';

export interface CurrencyLike {
    code: string;
    symbol?: string | null;
    precision?: number | null;
}

const FALLBACK_CURRENCY: CurrencyLike = { code: 'ZMW', precision: 2 };

function useSharedCurrencies() {
    return usePage<{
        currencies?: {
            all?: CurrencyLike[];
            current?: CurrencyLike | null;
        } | null;
    }>().props.currencies;
}

/**
 * The active currency from the shared Inertia `currencies` prop. Guests and
 * pages rendered before a currency is chosen fall back to ZMW.
 */
export function useActiveCurrency(): CurrencyLike {
    return useSharedCurrencies()?.current ?? FALLBACK_CURRENCY;
}

/**
 * The currency a document was raised in, so its amounts keep that currency's
 * decimals even when the user is viewing totals in another one.
 */
export function useCurrency(
    code?: string | null,
    fallback?: CurrencyLike | null,
): CurrencyLike {
    const shared = useSharedCurrencies();
    const base = fallback ?? shared?.current ?? FALLBACK_CURRENCY;

    if (!code || code === base.code) {
        return base;
    }

    return (
        shared?.all?.find((currency) => currency.code === code) ?? {
            ...base,
            code,
        }
    );
}

function resolvePrecision(currency: CurrencyLike): number {
    return currency.precision ?? 2;
}

/**
 * Plain-string form of a money value, for places that cannot take markup —
 * chart tooltips rendered into SVG, `title` attributes, toast copy.
 */
export function formatMoneyText(
    amount: number,
    currency: CurrencyLike = FALLBACK_CURRENCY,
): string {
    return `${currency.code} ${formatAmount(amount, resolvePrecision(currency))}`;
}

/**
 * A money value with the currency code trailing the figure as a small
 * superscript. The figure stays unbolded so amounts read quietly and the code
 * never competes with the number itself.
 *
 * Defaults to the active currency; pass `code` for a document's own currency
 * (per-row currencies) or `currency` to set the precision yourself.
 */
export function Money({
    amount,
    code,
    currency,
    className,
    codeClassName,
}: {
    amount: number;
    code?: string | null;
    currency?: CurrencyLike | null;
    className?: string;
    codeClassName?: string;
}) {
    const resolved = useCurrency(code, currency);

    return (
        <span className={cn('whitespace-nowrap tabular-nums', className)}>
            {formatAmount(amount, resolvePrecision(resolved))}
            <sup
                className={cn(
                    'ml-0.5 text-[0.6em] font-medium tracking-wide text-muted-foreground',
                    codeClassName,
                )}
            >
                {resolved.code}
            </sup>
        </span>
    );
}

/**
 * Curried `Money` bound to one currency, for lists that render many amounts in
 * the same currency without repeating the prop.
 */
export function useMoney(currency?: CurrencyLike | null) {
    const active = useActiveCurrency();
    const resolved = currency ?? active;

    return React.useCallback(
        (amount: number, code?: string | null): React.ReactNode => (
            <Money amount={amount} code={code} currency={resolved} />
        ),
        [resolved],
    );
}
