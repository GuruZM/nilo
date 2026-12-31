import { Input } from '@/components/ui/input';
import { formatAmount, hasThousandsCommas, parseAmount } from '@/lib/money';
import { cn } from '@/lib/utils';
import * as React from 'react';

/**
 * An amount someone types. At rest it reads like every other amount on the
 * page, 125,000.00; while it is being edited it is left exactly as typed, so
 * the cursor never jumps. `onValueChange` only ever hears a plain number.
 */
export function MoneyInput({
    value,
    onValueChange,
    precision = 2,
    className,
    onFocus,
    onBlur,
    ...props
}: Omit<
    React.ComponentProps<'input'>,
    'value' | 'defaultValue' | 'onChange' | 'type'
> & {
    value: number | string;
    onValueChange: (value: string) => void;
    /** The currency's own decimals. */
    precision?: number;
}) {
    const [draft, setDraft] = React.useState<string | null>(null);

    const amount = Number(value);
    const isBlank = value === '' || !Number.isFinite(amount);
    const isWhole = Number.isInteger(amount);

    /** Cents already on the value are shown even where the currency has none. */
    const places = isWhole ? precision : Math.max(precision, 2);
    const resting = isBlank ? '' : formatAmount(amount, places);

    return (
        <Input
            {...props}
            type="text"
            inputMode="decimal"
            autoComplete="off"
            className={cn('tabular-nums', className)}
            value={draft ?? resting}
            onFocus={(event) => {
                setDraft(
                    isBlank || amount === 0
                        ? ''
                        : formatAmount(amount, isWhole ? 0 : places),
                );
                onFocus?.(event);
            }}
            onChange={(event) => {
                const parsed = parseAmount(
                    event.target.value,
                    Math.max(precision, 2),
                );

                if (parsed) {
                    setDraft(parsed.text);
                    onValueChange(parsed.value);
                }
            }}
            onPaste={(event) => {
                if (!hasThousandsCommas(event.clipboardData.getData('text'))) {
                    event.preventDefault();
                }
            }}
            onBlur={(event) => {
                setDraft(null);
                onBlur?.(event);
            }}
        />
    );
}
