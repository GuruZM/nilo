<?php

use App\Support\ItemColumns;

/**
 * @param  list<array{key: string, type: string, label: string, visible: bool}>  $columns
 * @return list<string>
 */
function columnKeys(array $columns): array
{
    return array_column($columns, 'key');
}

it('keeps each preset on the headings it printed before columns were configurable', function (?string $preset, array $keys, array $labels) {
    $columns = ItemColumns::normalize(null, $preset);

    expect(columnKeys($columns))->toBe($keys)
        ->and(array_column($columns, 'label'))->toBe($labels);
})->with([
    'wave premium' => ['wave_premium', ['description', 'unit_price', 'quantity', 'amount'], ['Item Description', 'Price', 'Qty', 'Total']],
    'meridian' => ['meridian', ['description', 'quantity', 'unit_price', 'amount'], ['Item description', 'Qty', 'Unit price', 'Amount']],
    'no preset' => [null, ['description', 'unit_price', 'quantity', 'amount'], ['Item Description', 'Price', 'Qty', 'Total']],
]);

it('keeps the order, headings and custom columns it is given', function () {
    $columns = ItemColumns::normalize([
        ['key' => 'description', 'type' => 'description', 'label' => 'Service', 'visible' => true],
        ['key' => 'vehicle', 'type' => 'text', 'label' => '  Vehicle reg  ', 'visible' => true],
        ['key' => 'quantity', 'type' => 'quantity', 'label' => 'Days', 'visible' => true],
        ['key' => 'unit_price', 'type' => 'unit_price', 'label' => 'Daily rate', 'visible' => true],
        ['key' => 'amount', 'type' => 'amount', 'label' => 'Fee', 'visible' => true],
    ]);

    expect(columnKeys($columns))->toBe(['description', 'vehicle', 'quantity', 'unit_price', 'amount'])
        ->and(array_column($columns, 'label'))->toBe(['Service', 'Vehicle reg', 'Days', 'Daily rate', 'Fee']);
});

it('never lets the description or the amount be switched off', function () {
    $columns = collect(ItemColumns::normalize([
        ['key' => 'description', 'type' => 'description', 'label' => 'Item', 'visible' => false],
        ['key' => 'quantity', 'type' => 'quantity', 'label' => 'Qty', 'visible' => false],
        ['key' => 'unit_price', 'type' => 'unit_price', 'label' => 'Price', 'visible' => false],
        ['key' => 'amount', 'type' => 'amount', 'label' => 'Amount', 'visible' => false],
    ]))->keyBy('key');

    expect($columns['description']['visible'])->toBeTrue()
        ->and($columns['amount']['visible'])->toBeTrue()
        ->and($columns['quantity']['visible'])->toBeFalse()
        ->and($columns['unit_price']['visible'])->toBeFalse();
});

it('puts back any built-in column that went missing, description first', function () {
    $columns = ItemColumns::normalize([
        ['key' => 'serial', 'type' => 'text', 'label' => 'Serial no.'],
        ['key' => 'amount', 'type' => 'amount', 'label' => 'Fee'],
    ]);

    expect(columnKeys($columns))->toBe(['description', 'serial', 'amount', 'quantity', 'unit_price']);
});

it('drops custom columns that are malformed, duplicated, unnamed or over the limit', function () {
    $columns = ItemColumns::normalize([
        ['key' => 'one', 'type' => 'text', 'label' => 'One'],
        ['key' => 'one', 'type' => 'text', 'label' => 'One again'],
        ['key' => 'Bad Key', 'type' => 'text', 'label' => 'Bad'],
        ['key' => 'quantity', 'type' => 'text', 'label' => 'Shadowing a built-in'],
        ['key' => 'blank', 'type' => 'text', 'label' => '   '],
        ['key' => 'formula', 'type' => 'formula', 'label' => 'Formula'],
        ['key' => 'two', 'type' => 'text', 'label' => 'Two'],
        ['key' => 'three', 'type' => 'text', 'label' => 'Three'],
        ['key' => 'four', 'type' => 'text', 'label' => 'Four'],
        'not a column',
    ]);

    $custom = array_values(array_filter($columns, fn (array $c) => $c['type'] === 'text'));

    expect(columnKeys($custom))->toBe(['one', 'two', 'three'])
        ->and($custom[0]['label'])->toBe('One');
});

it('falls back to the default heading when a built-in is left blank', function () {
    $columns = collect(ItemColumns::normalize([
        ['key' => 'quantity', 'type' => 'quantity', 'label' => ''],
    ], 'meridian'))->keyBy('key');

    expect($columns['quantity']['label'])->toBe('Qty');
});

it('prints only the visible columns on a priced document', function () {
    $columns = ItemColumns::normalize([
        ['key' => 'description', 'type' => 'description', 'label' => 'Item'],
        ['key' => 'quantity', 'type' => 'quantity', 'label' => 'Qty', 'visible' => false],
        ['key' => 'unit_price', 'type' => 'unit_price', 'label' => 'Price', 'visible' => false],
        ['key' => 'amount', 'type' => 'amount', 'label' => 'Amount'],
    ]);

    expect(columnKeys(ItemColumns::printable($columns, true)))->toBe(['description', 'amount']);
});

it('keeps the quantity and drops the money on a document without prices', function () {
    $columns = ItemColumns::normalize([
        ['key' => 'description', 'type' => 'description', 'label' => 'Item'],
        ['key' => 'quantity', 'type' => 'quantity', 'label' => 'Qty', 'visible' => false],
        ['key' => 'unit_price', 'type' => 'unit_price', 'label' => 'Price'],
        ['key' => 'amount', 'type' => 'amount', 'label' => 'Amount'],
    ]);

    expect(columnKeys(ItemColumns::printable($columns, false)))->toBe(['description', 'quantity']);
});

it('cleans the custom values a line was entered with', function () {
    expect(ItemColumns::cleanValues([
        'serial' => '  SN-001  ',
        'empty' => '   ',
        'Bad Key' => 'ignored',
        'quantity' => 'shadowing a built-in',
        'nested' => ['not', 'scalar'],
        'long' => str_repeat('x', 300),
    ]))->toBe([
        'serial' => 'SN-001',
        'long' => str_repeat('x', ItemColumns::MAX_VALUE),
    ]);
});

it('stores nothing for a line with no custom values', function (mixed $values) {
    expect(ItemColumns::cleanValues($values))->toBeNull();
})->with([
    'null' => [null],
    'empty' => [[]],
    'blanks only' => [['serial' => '  ']],
    'not an array' => ['SN-001'],
]);
