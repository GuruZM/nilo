import { motion } from 'framer-motion';
import * as React from 'react';

import {
    visibleColumns,
    type ItemColumn,
    type ItemColumnType,
} from '@/lib/item-columns';
import { formatQuantity } from '@/lib/money';
import { cn } from '@/lib/utils';

/** A saved line as the detail pages receive it. */
export type DocumentItemRow = {
    id: number;
    description: string;
    unit?: string | null;
    quantity: number;
    unit_price: number;
    discount: number;
    tax: number;
    line_total: number;
    custom_fields?: Record<string, string> | null;
};

const cellClass = cn(
    'bg-muted/40 px-3 py-3 align-middle transition dark:bg-white/5',
    'group-hover:bg-brand-50/70 dark:group-hover:bg-brand-500/10',
);

const NUMERIC: ItemColumnType[] = ['quantity', 'unit_price', 'amount'];

/**
 * A saved document's lines in the columns its template prints, so the detail
 * page reads the same as the sheet: the template's headings, no quantity or
 * unit price where it leaves them off, and its custom columns.
 */
export function DocumentItemsTable({
    items,
    columns,
    money,
}: {
    items: DocumentItemRow[];
    columns: ItemColumn[];
    money: (n: number) => React.ReactNode;
}) {
    const shown = visibleColumns(columns);
    const last = shown.length - 1;

    const cell = (column: ItemColumn, item: DocumentItemRow) => {
        switch (column.type) {
            case 'description':
                return (
                    <div className="min-w-0">
                        <div className="truncate font-medium">
                            {item.description}
                        </div>
                        {item.unit ? (
                            <div className="mt-0.5 text-xs text-muted-foreground">
                                Unit: {item.unit}
                            </div>
                        ) : null}
                    </div>
                );
            case 'quantity':
                return formatQuantity(item.quantity);
            case 'unit_price':
                return money(Number(item.unit_price));
            case 'amount':
                return money(Number(item.line_total));
            default:
                return item.custom_fields?.[column.key] || '—';
        }
    };

    return (
        <div className="-mx-1 mt-5 overflow-x-auto px-1">
            <table className="w-full min-w-[34rem] border-separate border-spacing-y-1.5 text-sm">
                <thead>
                    <tr className="text-left text-xs text-muted-foreground">
                        {shown.map((column) => (
                            <th
                                key={column.key}
                                className={cn(
                                    'px-3 pb-1 font-medium',
                                    NUMERIC.includes(column.type) &&
                                        'text-right',
                                )}
                            >
                                {column.label}
                            </th>
                        ))}
                    </tr>
                </thead>

                <tbody>
                    {items.map((item, index) => (
                        <motion.tr
                            key={item.id}
                            initial={{ opacity: 0, y: 8 }}
                            animate={{ opacity: 1, y: 0 }}
                            transition={{
                                duration: 0.22,
                                delay: Math.min(0.03 * index, 0.18),
                            }}
                            className="group"
                        >
                            {shown.map((column, ci) => (
                                <td
                                    key={column.key}
                                    className={cn(
                                        cellClass,
                                        ci === 0 && 'rounded-l-2xl',
                                        ci === last && 'rounded-r-2xl',
                                        NUMERIC.includes(column.type) &&
                                            'text-right tabular-nums',
                                        column.type === 'amount' &&
                                            'font-semibold',
                                    )}
                                >
                                    {cell(column, item)}
                                </td>
                            ))}
                        </motion.tr>
                    ))}
                </tbody>
            </table>
        </div>
    );
}
