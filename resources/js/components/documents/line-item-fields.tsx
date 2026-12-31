import { fieldInputClass, FormField } from '@/components/dashboard/primitives';
import { MoneyInput } from '@/components/money-input';
import { Input } from '@/components/ui/input';
import {
    columnLabel,
    customColumns,
    isShown,
    MAX_CUSTOM_VALUE,
    type ItemColumn,
    type LineItemDraft,
} from '@/lib/item-columns';
import { cn } from '@/lib/utils';

/**
 * The fields for one line item below its description, asked for in the terms
 * the chosen template prints: renamed headings, no quantity or unit price when
 * the template leaves them off, and its custom columns.
 */
export function LineItemFields({
    item,
    columns,
    onChange,
    precision,
    showUnit = false,
}: {
    item: LineItemDraft;
    columns: ItemColumn[];
    onChange: (patch: Partial<LineItemDraft>) => void;
    /** Decimals of the document's currency. */
    precision: number;
    /** Quotations also record a free-text unit (pcs, days) against each line. */
    showUnit?: boolean;
}) {
    const showQuantity = isShown(columns, 'quantity');
    const showPrice = isShown(columns, 'unit_price');
    const custom = customColumns(columns);

    const moneyField = (
        label: string,
        value: number,
        patch: (value: number) => Partial<LineItemDraft>,
    ) => (
        <FormField label={label}>
            <MoneyInput
                className={fieldInputClass}
                value={value}
                precision={precision}
                onValueChange={(typed) => onChange(patch(Number(typed)))}
            />
        </FormField>
    );

    return (
        <>
            {custom.length > 0 && (
                <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                    {custom.map((c) => (
                        <FormField key={c.key} label={c.label}>
                            <Input
                                className={fieldInputClass}
                                value={item.custom_fields[c.key] ?? ''}
                                maxLength={MAX_CUSTOM_VALUE}
                                onChange={(e) =>
                                    onChange({
                                        custom_fields: {
                                            ...item.custom_fields,
                                            [c.key]: e.target.value,
                                        },
                                    })
                                }
                            />
                        </FormField>
                    ))}
                </div>
            )}

            <div
                className={cn(
                    'grid grid-cols-2 gap-3',
                    showUnit ? 'sm:grid-cols-4' : 'sm:grid-cols-3',
                )}
            >
                {showUnit && (
                    <FormField label="Unit">
                        <Input
                            className={fieldInputClass}
                            value={item.unit}
                            onChange={(e) => onChange({ unit: e.target.value })}
                        />
                    </FormField>
                )}

                {showQuantity && (
                    <FormField
                        label={`${columnLabel(columns, 'quantity', 'Qty')} *`}
                    >
                        <Input
                            className={fieldInputClass}
                            type="number"
                            min={0.01}
                            step={0.01}
                            value={item.quantity}
                            onChange={(e) =>
                                onChange({ quantity: Number(e.target.value) })
                            }
                        />
                    </FormField>
                )}

                {showPrice
                    ? moneyField(
                          `${columnLabel(columns, 'unit_price', 'Unit price')} *`,
                          item.unit_price,
                          (unit_price) => ({ unit_price }),
                      )
                    : moneyField(
                          `${columnLabel(columns, 'amount', 'Amount')} *`,
                          item.amount,
                          (amount) => ({ amount }),
                      )}

                {moneyField('Discount', item.discount, (discount) => ({
                    discount,
                }))}
            </div>
        </>
    );
}
