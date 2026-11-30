/**
 * The columns a template prints in its items table. Mirrors
 * App\Support\ItemColumns: the builder edits them, the document forms ask for
 * exactly the fields they name, and the sheet prints them.
 *
 * Description and amount are always there. Quantity and unit price can be
 * renamed or switched off, and up to three free-text columns can be added.
 * Custom columns only describe a line; they never enter the money.
 */

export type ItemColumnType =
    | 'description'
    | 'quantity'
    | 'unit_price'
    | 'amount'
    | 'text';

export type ItemColumn = {
    key: string;
    type: ItemColumnType;
    label: string;
    visible: boolean;
};

export const MAX_CUSTOM_COLUMNS = 3;
export const MAX_COLUMN_LABEL = 40;
export const MAX_CUSTOM_VALUE = 255;

const BUILT_IN: ItemColumnType[] = [
    'description',
    'quantity',
    'unit_price',
    'amount',
];

const column = (type: ItemColumnType, label: string): ItemColumn => ({
    key: type,
    type,
    label,
    visible: true,
});

/** Each preset's headings and order before anyone edits them. */
export function defaultColumns(preset?: string | null): ItemColumn[] {
    if (preset === 'meridian') {
        return [
            column('description', 'Item description'),
            column('quantity', 'Qty'),
            column('unit_price', 'Unit price'),
            column('amount', 'Amount'),
        ];
    }

    return [
        column('description', 'Item Description'),
        column('unit_price', 'Price'),
        column('quantity', 'Qty'),
        column('amount', 'Total'),
    ];
}

export function isBuiltIn(type: ItemColumnType): boolean {
    return BUILT_IN.includes(type);
}

/** Description and amount carry the line; the rest can be switched off. */
export function canHide(type: ItemColumnType): boolean {
    return type === 'quantity' || type === 'unit_price';
}

export function sameColumns(a: ItemColumn[], b: ItemColumn[]): boolean {
    return JSON.stringify(a) === JSON.stringify(b);
}

export function customColumns(columns: ItemColumn[]): ItemColumn[] {
    return columns.filter((c) => c.type === 'text');
}

export function findColumn(
    columns: ItemColumn[],
    type: ItemColumnType,
): ItemColumn | undefined {
    return columns.find((c) => c.type === type);
}

export function isShown(columns: ItemColumn[], type: ItemColumnType): boolean {
    return findColumn(columns, type)?.visible ?? true;
}

export function columnLabel(
    columns: ItemColumn[],
    type: ItemColumnType,
    fallback: string,
): string {
    return findColumn(columns, type)?.label || fallback;
}

/** The columns the sheet prints, in order. */
export function visibleColumns(columns: ItemColumn[]): ItemColumn[] {
    return columns.filter((c) => c.visible);
}

/**
 * A key for a new custom column, derived from its heading so the same heading
 * on an invoice template and a quotation template shares a key, and a billed
 * quotation keeps its values. Fixed once made, so renaming keeps the values.
 */
export function customColumnKey(label: string, existing: ItemColumn[]): string {
    const base =
        label
            .toLowerCase()
            .replace(/[^a-z0-9]+/g, '_')
            .replace(/^[^a-z]+|_+$/g, '')
            .slice(0, 32) || 'field';

    const taken = new Set(existing.map((c) => c.key));
    if (!taken.has(base) && !BUILT_IN.includes(base as ItemColumnType)) {
        return base;
    }

    let n = 2;
    while (taken.has(`${base}_${n}`)) n++;
    return `${base}_${n}`;
}

/**
 * Starting points for common ways of billing. Each sets the built-in columns
 * and keeps whatever custom columns the template already has.
 */
export const COLUMN_LAYOUTS: Array<{
    id: string;
    name: string;
    hint: string;
    columns: Record<
        'description' | 'quantity' | 'unit_price' | 'amount',
        { label: string; visible: boolean }
    >;
}> = [
    {
        id: 'products',
        name: 'Products',
        hint: 'Qty × Unit price',
        columns: {
            description: { label: 'Item', visible: true },
            quantity: { label: 'Qty', visible: true },
            unit_price: { label: 'Unit price', visible: true },
            amount: { label: 'Amount', visible: true },
        },
    },
    {
        id: 'hours',
        name: 'Hourly',
        hint: 'Hours × Rate',
        columns: {
            description: { label: 'Service', visible: true },
            quantity: { label: 'Hours', visible: true },
            unit_price: { label: 'Rate', visible: true },
            amount: { label: 'Amount', visible: true },
        },
    },
    {
        id: 'fixed',
        name: 'Fixed fee',
        hint: 'Amount only',
        columns: {
            description: { label: 'Description', visible: true },
            quantity: { label: 'Qty', visible: false },
            unit_price: { label: 'Unit price', visible: false },
            amount: { label: 'Amount', visible: true },
        },
    },
];

export function applyColumnLayout(
    columns: ItemColumn[],
    layoutId: string,
): ItemColumn[] {
    const layout = COLUMN_LAYOUTS.find((l) => l.id === layoutId);
    if (!layout) return columns;

    const builtIn = (
        ['description', 'quantity', 'unit_price', 'amount'] as const
    ).map((type) => ({
        key: type,
        type,
        label: layout.columns[type].label,
        visible: layout.columns[type].visible,
    }));

    return [builtIn[0], ...customColumns(columns), ...builtIn.slice(1)];
}

/* -----------------------------------------
   Line items on a document form
------------------------------------------ */

export type LineItemDraft = {
    description: string;
    unit: string;
    quantity: number;
    unit_price: number;
    /** The line's amount, entered directly when the template hides unit price. */
    amount: number;
    discount: number;
    custom_fields: Record<string, string>;
};

export function blankLineItem(): LineItemDraft {
    return {
        description: '',
        unit: '',
        quantity: 1,
        unit_price: 0,
        amount: 0,
        discount: 0,
        custom_fields: {},
    };
}

/** A hidden quantity is one of whatever the line is. */
function effectiveQuantity(item: LineItemDraft, columns: ItemColumn[]): number {
    return isShown(columns, 'quantity') ? Number(item.quantity || 0) : 1;
}

/** What the line comes to before its own discount. */
export function lineGross(item: LineItemDraft, columns: ItemColumn[]): number {
    return isShown(columns, 'unit_price')
        ? effectiveQuantity(item, columns) * Number(item.unit_price || 0)
        : Number(item.amount || 0);
}

/**
 * The line as the server takes it. The server prices every line as quantity ×
 * unit price, so an amount entered directly becomes the unit price that
 * multiplies back to it; only the template's own custom columns are sent.
 */
export function linePayload(item: LineItemDraft, columns: ItemColumn[]) {
    const quantity = effectiveQuantity(item, columns);
    const amount = Number(item.amount || 0);

    const customFields: Record<string, string> = {};
    for (const c of customColumns(columns)) {
        const value = (item.custom_fields[c.key] ?? '').trim();
        if (value !== '') customFields[c.key] = value;
    }

    return {
        description: item.description,
        unit: item.unit,
        quantity,
        unit_price: isShown(columns, 'unit_price')
            ? Number(item.unit_price || 0)
            : quantity > 0
              ? amount / quantity
              : amount,
        discount: Number(item.discount || 0),
        custom_fields: customFields,
    };
}

/**
 * Moving a line to a template that prices it differently keeps what the line
 * comes to, so switching templates never silently changes the total.
 */
export function carryLineItems(
    items: LineItemDraft[],
    from: ItemColumn[],
    to: ItemColumn[],
): LineItemDraft[] {
    const samePricing = (['quantity', 'unit_price'] as const).every(
        (type) => isShown(from, type) === isShown(to, type),
    );
    if (samePricing) return items;

    return items.map((item) => {
        const gross = lineGross(item, from);
        const quantity = effectiveQuantity(item, to);

        return {
            ...item,
            amount: gross,
            unit_price: isShown(to, 'unit_price')
                ? quantity > 0
                    ? Math.round((gross / quantity) * 100) / 100
                    : item.unit_price
                : item.unit_price,
        };
    });
}
