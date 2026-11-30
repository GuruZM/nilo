<?php

namespace App\Support;

use App\Enums\TemplatePreset;

/**
 * The columns a template prints in its items table, stored in the template's
 * `settings.columns` and shared by the builder, the document forms and every
 * sheet.
 *
 * Businesses do not all bill by quantity and unit price, so a template can
 * rename any column (Qty → Hours, Unit price → Rate), switch quantity and unit
 * price off, and add a few free-text columns of its own (Serial no., Vehicle).
 *
 * Description and amount cannot be removed: a line needs to say what it is and
 * what it costs for the totals to mean anything. Custom columns only describe
 * a line; they never enter the money.
 */
class ItemColumns
{
    public const MAX_CUSTOM = 3;

    public const MAX_LABEL = 40;

    public const MAX_VALUE = 255;

    /**
     * Built-in column types, keyed by themselves. Custom columns are `text`.
     *
     * @var list<string>
     */
    public const BUILT_IN = ['description', 'quantity', 'unit_price', 'amount'];

    public const KEY_PATTERN = '/^[a-z][a-z0-9_]{0,39}$/';

    /**
     * The columns a template prints before anyone edits them. Each preset keeps
     * the headings and order it printed before columns were configurable, so
     * existing documents look exactly as they did.
     *
     * @return list<array{key: string, type: string, label: string, visible: bool}>
     */
    public static function defaults(?string $preset = null): array
    {
        $column = fn (string $type, string $label): array => [
            'key' => $type,
            'type' => $type,
            'label' => $label,
            'visible' => true,
        ];

        if ($preset === TemplatePreset::Meridian->value) {
            return [
                $column('description', 'Item description'),
                $column('quantity', 'Qty'),
                $column('unit_price', 'Unit price'),
                $column('amount', 'Amount'),
            ];
        }

        return [
            $column('description', 'Item Description'),
            $column('unit_price', 'Price'),
            $column('quantity', 'Qty'),
            $column('amount', 'Total'),
        ];
    }

    /**
     * A clean column list from whatever was saved or submitted: every built-in
     * present exactly once, description and amount always shown, at most
     * {@see MAX_CUSTOM} well-formed custom columns, in the order given.
     *
     * @return list<array{key: string, type: string, label: string, visible: bool}>
     */
    public static function normalize(mixed $columns, ?string $preset = null): array
    {
        $defaults = collect(self::defaults($preset))->keyBy('type');

        if (! is_array($columns) || $columns === []) {
            return $defaults->values()->all();
        }

        $seen = [];
        $customCount = 0;
        $result = [];

        foreach ($columns as $column) {
            if (! is_array($column)) {
                continue;
            }

            $type = (string) ($column['type'] ?? '');
            $key = in_array($type, self::BUILT_IN, true) ? $type : (string) ($column['key'] ?? '');

            if (isset($seen[$key])) {
                continue;
            }

            $label = self::label($column['label'] ?? null);

            if (in_array($type, self::BUILT_IN, true)) {
                $result[] = [
                    'key' => $type,
                    'type' => $type,
                    'label' => $label !== '' ? $label : $defaults[$type]['label'],
                    'visible' => in_array($type, ['description', 'amount'], true)
                        || filter_var($column['visible'] ?? true, FILTER_VALIDATE_BOOLEAN),
                ];
                $seen[$key] = true;

                continue;
            }

            if ($type !== 'text' || $label === '' || ! self::isCustomKey($key) || $customCount >= self::MAX_CUSTOM) {
                continue;
            }

            $result[] = ['key' => $key, 'type' => 'text', 'label' => $label, 'visible' => true];
            $seen[$key] = true;
            $customCount++;
        }

        foreach (self::BUILT_IN as $type) {
            if (isset($seen[$type])) {
                continue;
            }

            /** A list missing its description would print lines with no name, so it leads. */
            if ($type === 'description') {
                array_unshift($result, $defaults[$type]);
            } else {
                $result[] = $defaults[$type];
            }
        }

        return $result;
    }

    /**
     * The columns to print, in order. A sheet that carries no money (a
     * delivery note) drops price and amount and always keeps the quantity,
     * since quantity is the whole point of that document.
     *
     * @param  list<array{key: string, type: string, label: string, visible: bool}>  $columns
     * @return list<array{key: string, type: string, label: string, visible: bool}>
     */
    public static function printable(array $columns, bool $showPrices): array
    {
        return array_values(array_filter(
            $columns,
            fn (array $column): bool => $showPrices
                ? $column['visible']
                : ! in_array($column['type'], ['unit_price', 'amount'], true)
                    && ($column['visible'] || $column['type'] === 'quantity'),
        ));
    }

    /**
     * The custom values a line was entered with: known-shaped keys only,
     * trimmed, blanks dropped. Null when nothing is left, so most lines store
     * nothing at all.
     *
     * @return array<string, string>|null
     */
    public static function cleanValues(mixed $values): ?array
    {
        if (! is_array($values)) {
            return null;
        }

        $clean = [];

        foreach ($values as $key => $value) {
            if (! is_string($key) || ! self::isCustomKey($key) || ! is_scalar($value)) {
                continue;
            }

            $value = mb_substr(trim((string) $value), 0, self::MAX_VALUE);

            if ($value !== '') {
                $clean[$key] = $value;
            }
        }

        return $clean === [] ? null : $clean;
    }

    /**
     * Validation for `settings.columns` on a template save.
     *
     * @return array<string, array<int, mixed>>
     */
    public static function templateRules(): array
    {
        return [
            'settings.columns' => [
                'sometimes',
                'array',
                'max:'.(count(self::BUILT_IN) + self::MAX_CUSTOM),
                function (string $attribute, mixed $value, \Closure $fail): void {
                    $custom = collect(is_array($value) ? $value : [])
                        ->filter(fn ($column) => is_array($column) && ($column['type'] ?? null) === 'text')
                        ->count();

                    if ($custom > self::MAX_CUSTOM) {
                        $fail('A template can have at most '.self::MAX_CUSTOM.' custom columns.');
                    }
                },
            ],
            'settings.columns.*.key' => ['required', 'string', 'regex:'.self::KEY_PATTERN, 'distinct'],
            'settings.columns.*.type' => ['required', 'string', 'in:'.implode(',', [...self::BUILT_IN, 'text'])],
            'settings.columns.*.label' => ['required', 'string', 'max:'.self::MAX_LABEL],
            'settings.columns.*.visible' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function templateMessages(): array
    {
        return [
            'settings.columns.*.label.required' => 'Every column needs a heading.',
            'settings.columns.*.label.max' => 'Keep column headings under :max characters.',
            'settings.columns.*.key.distinct' => 'Two columns share the same name. Rename one of them.',
            'settings.columns.max' => 'A template can have at most :max columns.',
        ];
    }

    /**
     * Validation for the custom values on submitted line items.
     *
     * @return array<string, array<int, mixed>>
     */
    public static function itemRules(): array
    {
        return [
            'items.*.custom_fields' => ['nullable', 'array'],
            'items.*.custom_fields.*' => ['nullable', 'string', 'max:'.self::MAX_VALUE],
        ];
    }

    private static function isCustomKey(string $key): bool
    {
        return preg_match(self::KEY_PATTERN, $key) === 1 && ! in_array($key, self::BUILT_IN, true);
    }

    private static function label(mixed $label): string
    {
        return is_scalar($label) ? mb_substr(trim((string) $label), 0, self::MAX_LABEL) : '';
    }
}
