/**
 * The one place Nilo turns a number into an amount someone reads.
 *
 * Separators are written here rather than asked of the browser, so 125000 reads
 * "125,000.00" for everyone and matches the PDFs and emails, whatever language
 * the device is set to. Nothing here changes a value: formatting is for the
 * screen, and `parseAmount` turns what someone typed back into a plain number.
 */

/**
 * Symbols the billing screens say differently to how ICU does. Anything not
 * listed falls through to the usual symbol, which is right for USD.
 */
const SYMBOL_OVERRIDES: Record<string, string> = {
    ZMW: 'K',
};

type Numeric = number | string | null | undefined;

function toNumber(amount: Numeric): number {
    const value =
        typeof amount === 'string' ? parseFloat(amount) : (amount ?? 0);

    return Number.isFinite(value) ? value : 0;
}

function groupThousands(digits: string): string {
    return digits.replace(/\B(?=(\d{3})+(?!\d))/g, ',');
}

/** Fixed-decimal figure without any currency marker: 125,000.00 */
export function formatAmount(amount: Numeric, precision = 2): string {
    const [whole, decimals] = toNumber(amount).toFixed(precision).split('.');
    const figure = decimals
        ? `${groupThousands(whole)}.${decimals}`
        : groupThousands(whole);

    return /[1-9]/.test(figure) ? figure : figure.replace('-', '');
}

/** How many of something, to the two decimals the printed sheets use. */
export function formatQuantity(quantity: Numeric): string {
    return formatAmount(quantity, 2);
}

/** A plain count, whole and with separators: 1,250 */
export function formatCount(count: Numeric): string {
    return formatAmount(count, 0);
}

function currencyParts(code: string): { symbol: string; precision: number } {
    const intl = new Intl.NumberFormat('en-US', {
        style: 'currency',
        currency: code,
    });
    const symbol =
        intl.formatToParts(0).find((part) => part.type === 'currency')?.value ??
        code;

    return {
        symbol:
            SYMBOL_OVERRIDES[code] ?? (symbol === code ? `${code} ` : symbol),
        precision: intl.resolvedOptions().maximumFractionDigits ?? 2,
    };
}

function withSymbol(amount: Numeric, symbol: string, precision: number) {
    const figure = formatAmount(amount, precision);

    return figure.startsWith('-')
        ? `-${symbol}${figure.slice(1)}`
        : `${symbol}${figure}`;
}

/** An amount on the billing screens, with its symbol: K1,250.00 */
export function formatMoney(amount: Numeric, currency = 'ZMW'): string {
    const { symbol, precision } = currencyParts(currency.toUpperCase());

    return withSymbol(amount, symbol, precision);
}

/** A plan's price tag, which drops the decimals when there are none: K1,250 */
export function formatPrice(amount: Numeric, currency = 'ZMW'): string {
    const { symbol, precision } = currencyParts(currency.toUpperCase());

    return withSymbol(
        amount,
        symbol,
        Number.isInteger(toNumber(amount)) ? 0 : precision,
    );
}

/**
 * Whether a pasted figure uses commas the way Nilo does, between thousands.
 * "1250,50" does not: its comma is a decimal point, and dropping it would turn
 * twelve hundred into a hundred and twenty-five thousand.
 */
export function hasThousandsCommas(input: string): boolean {
    return (
        !input.includes(',') ||
        /(?:^|\D)\d{1,3}(?:,\d{3})+(?![\d,])/.test(input)
    );
}

/**
 * What someone typed or pasted, as the plain number the server expects.
 *
 * Takes "1250.5", "1,250.50" and "K 1,250.50". Returns null for anything that
 * is not an amount, including "1.250,50", where guessing which mark is the
 * decimal point could change the figure a thousandfold.
 */
export function parseAmount(
    input: string,
    decimals = 2,
): { text: string; value: string } | null {
    const text = input
        .replace(/\s/g, '')
        .replace(/^(?:[A-Za-z]{1,3})?[^\d.,-]?(?=[\d.])/, '');

    if (!/^[\d,]*(?:\.\d*)?$/.test(text)) {
        return null;
    }

    if ((text.split('.')[1]?.length ?? 0) > decimals) {
        return null;
    }

    return {
        text,
        value: text.replace(/,/g, '').replace(/\.$/, ''),
    };
}
