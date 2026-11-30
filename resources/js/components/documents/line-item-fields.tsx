import { fieldInputClass, FormField } from '@/components/dashboard/primitives';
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
    showUnit = false,
}: {
    item: LineItemDraft;
    columns: ItemColumn[];
    onChange: (patch: Partial<LineItemDraft>) => void;
    /** Quotations also record a free-text unit (pcs, days) against each line. */
    showUnit?: boolean;
}) {
    const showQuantity = isShown(columns, 'quantity');
    const showPrice = isShown(columns, 'unit_price');
    const custom = customColumns(columns);

    const numberField = (
        label: string,
        value: number,
        min: number,
        patch: (value: number) => Partial<LineItemDraft>,
    ) => (
        <FormField label={label}>
            <Input
                className={fieldInputClass}
                type="number"
                min={min}
                step={0.01}
                value={value}
                onChange={(e) => onChange(patch(Number(e.target.value)))}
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

                {showQuantity &&
                    numberField(
                        `${columnLabel(columns, 'quantity', 'Qty')} *`,
                        item.quantity,
                        0.01,
                        (quantity) => ({ quantity }),
                    )}

                {showPrice
                    ? numberField(
                          `${columnLabel(columns, 'unit_price', 'Unit price')} *`,
                          item.unit_price,
                          0,
                          (unit_price) => ({ unit_price }),
                      )
                    : numberField(
                          `${columnLabel(columns, 'amount', 'Amount')} *`,
                          item.amount,
                          0,
                          (amount) => ({ amount }),
                      )}

                {numberField('Discount', item.discount, 0, (discount) => ({
                    discount,
                }))}
            </div>
        </>
    );
}
