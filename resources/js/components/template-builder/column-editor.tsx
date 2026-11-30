import { ChevronDown, ChevronUp, Plus, Trash2 } from 'lucide-react';
import * as React from 'react';

import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Switch } from '@/components/ui/switch';
import {
    applyColumnLayout,
    canHide,
    COLUMN_LAYOUTS,
    customColumnKey,
    customColumns,
    MAX_COLUMN_LABEL,
    MAX_CUSTOM_COLUMNS,
    type ItemColumn,
} from '@/lib/item-columns';
import { cn } from '@/lib/utils';

/**
 * Edits the columns of the items table: rename any heading, switch quantity
 * and unit price off, reorder, and add or remove up to three columns of the
 * business's own (a serial number, a vehicle, a period).
 */
export function ColumnEditor({
    columns,
    onChange,
}: {
    columns: ItemColumn[];
    onChange: (columns: ItemColumn[]) => void;
}) {
    const [newLabel, setNewLabel] = React.useState('');
    const customCount = customColumns(columns).length;
    const atLimit = customCount >= MAX_CUSTOM_COLUMNS;

    const update = (key: string, patch: Partial<ItemColumn>) =>
        onChange(columns.map((c) => (c.key === key ? { ...c, ...patch } : c)));

    const move = (index: number, by: -1 | 1) => {
        const target = index + by;
        if (target < 0 || target >= columns.length) return;
        const next = [...columns];
        [next[index], next[target]] = [next[target], next[index]];
        onChange(next);
    };

    const add = () => {
        const label = newLabel.trim().slice(0, MAX_COLUMN_LABEL);
        if (label === '' || atLimit) return;

        onChange([
            ...columns,
            {
                key: customColumnKey(label, columns),
                type: 'text',
                label,
                visible: true,
            },
        ]);
        setNewLabel('');
    };

    return (
        <div className="space-y-2">
            <div className="space-y-1.5">
                <div className="text-sm font-semibold">Table columns</div>
                <div className="flex flex-wrap gap-1">
                    {COLUMN_LAYOUTS.map((layout) => (
                        <button
                            key={layout.id}
                            type="button"
                            title={layout.hint}
                            onClick={() =>
                                onChange(applyColumnLayout(columns, layout.id))
                            }
                            className="rounded-full border px-2 py-0.5 text-[11px] transition hover:bg-muted/60"
                        >
                            {layout.name}
                        </button>
                    ))}
                </div>
            </div>

            <ol className="space-y-1">
                {columns.map((column, index) => (
                    <li key={column.key} className="flex items-center gap-1.5">
                        <div className="flex shrink-0 flex-col">
                            <button
                                type="button"
                                className="text-muted-foreground hover:text-foreground disabled:opacity-30"
                                disabled={index === 0}
                                aria-label={`Move ${column.label} left`}
                                onClick={() => move(index, -1)}
                            >
                                <ChevronUp className="h-3.5 w-3.5" />
                            </button>
                            <button
                                type="button"
                                className="text-muted-foreground hover:text-foreground disabled:opacity-30"
                                disabled={index === columns.length - 1}
                                aria-label={`Move ${column.label} right`}
                                onClick={() => move(index, 1)}
                            >
                                <ChevronDown className="h-3.5 w-3.5" />
                            </button>
                        </div>

                        <Input
                            value={column.label}
                            maxLength={MAX_COLUMN_LABEL}
                            aria-label={`Heading for column ${index + 1}`}
                            onChange={(e) =>
                                update(column.key, { label: e.target.value })
                            }
                            className={cn(
                                'h-8 rounded-lg text-sm',
                                !column.visible &&
                                    'text-muted-foreground line-through',
                            )}
                        />

                        <div className="flex w-9 shrink-0 justify-end">
                            {canHide(column.type) && (
                                <Switch
                                    checked={column.visible}
                                    aria-label={`Print ${column.label || 'this column'}`}
                                    onCheckedChange={(v) =>
                                        update(column.key, { visible: !!v })
                                    }
                                />
                            )}

                            {column.type === 'text' && (
                                <button
                                    type="button"
                                    className="text-muted-foreground hover:text-destructive"
                                    aria-label={`Remove ${column.label}`}
                                    onClick={() =>
                                        onChange(
                                            columns.filter(
                                                (c) => c.key !== column.key,
                                            ),
                                        )
                                    }
                                >
                                    <Trash2 className="h-4 w-4" />
                                </button>
                            )}
                        </div>
                    </li>
                ))}
            </ol>

            {!atLimit && (
                <div className="flex gap-1.5 pl-5">
                    <Input
                        value={newLabel}
                        maxLength={MAX_COLUMN_LABEL}
                        placeholder="Add a column"
                        aria-label="New column heading"
                        onChange={(e) => setNewLabel(e.target.value)}
                        onKeyDown={(e) => {
                            if (e.key === 'Enter') {
                                e.preventDefault();
                                add();
                            }
                        }}
                        className="h-8 rounded-lg text-sm"
                    />
                    <Button
                        type="button"
                        variant="outline"
                        size="icon"
                        className="h-8 w-9 shrink-0 rounded-lg"
                        disabled={newLabel.trim() === ''}
                        aria-label="Add column"
                        onClick={add}
                    >
                        <Plus className="h-4 w-4" />
                    </Button>
                </div>
            )}
        </div>
    );
}
