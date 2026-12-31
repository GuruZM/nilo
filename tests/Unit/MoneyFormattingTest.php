<?php

use Symfony\Component\Process\Process;

/**
 * Amounts are formatted in the browser, so the helper is run in Node, the same
 * code the screens ship, and the screens are read for figures that bypass it.
 */
function runMoneyHelper(string $expression): mixed
{
    $script = "import * as money from './resources/js/lib/money.ts';"
        ."console.log(JSON.stringify({$expression}));";

    $process = new Process(
        ['node', '--experimental-strip-types', '--no-warnings', '--input-type=module', '--eval', $script],
        dirname(__DIR__, 2),
    );
    $process->mustRun();

    return json_decode($process->getOutput(), true, flags: JSON_THROW_ON_ERROR);
}

it('writes amounts with thousands separators and the currency\'s decimals', function (string $expression, string $expected) {
    expect(runMoneyHelper($expression))->toBe($expected);
})->with([
    'the figure that prompted this' => ['money.formatAmount(125000)', '125,000.00'],
    'below a thousand' => ['money.formatAmount(999.5)', '999.50'],
    'exactly a thousand' => ['money.formatAmount(1000)', '1,000.00'],
    'millions, from a decimal column' => ["money.formatAmount('1234567.89')", '1,234,567.89'],
    'a currency without decimals' => ['money.formatAmount(1250000, 0)', '1,250,000'],
    'a currency with three' => ['money.formatAmount(1250.5, 3)', '1,250.500'],
    'a negative' => ['money.formatAmount(-1250.5)', '-1,250.50'],
    'a rounding crumb is not minus zero' => ['money.formatAmount(-0.001)', '0.00'],
    'nothing yet' => ['money.formatAmount(null)', '0.00'],
    'not a number' => ['money.formatAmount(NaN)', '0.00'],
    'a quantity' => ['money.formatQuantity(12500)', '12,500.00'],
    'a count on a card' => ['money.formatCount(12500)', '12,500'],
    'a count of nothing yet' => ['money.formatCount(undefined)', '0'],
    'kwacha on the billing screens' => ["money.formatMoney('1250')", 'K1,250.00'],
    'dollars' => ["money.formatMoney(1250.5, 'usd')", '$1,250.50'],
    'yen' => ["money.formatMoney(125000, 'JPY')", '¥125,000'],
    'a currency with no symbol of its own' => ["money.formatMoney(1250, 'MWK')", 'MWK 1,250.00'],
    'a refund' => ['money.formatMoney(-1250)', '-K1,250.00'],
    'a whole price tag' => ["money.formatPrice('1250.00')", 'K1,250'],
    'a price tag with ngwee' => ["money.formatPrice('249.50')", 'K249.50'],
]);

it('reads what someone types or pastes as a plain number', function (string $input, ?string $expected) {
    $argument = json_encode($input, JSON_THROW_ON_ERROR);

    expect(runMoneyHelper("money.parseAmount({$argument})?.value ?? null"))->toBe($expected);
})->with([
    'plain' => ['1250.5', '1250.5'],
    'with separators' => ['1,250.50', '1250.50'],
    'with a symbol' => ['K1,250.50', '1250.50'],
    'with a code' => ['ZMW 1,250.50', '1250.50'],
    'with spaces around it' => [' 125 000.00 ', '125000.00'],
    'a digit removed mid-edit' => ['12,000.00', '12000.00'],
    'a comma left behind mid-edit' => ['1,25', '125'],
    'a point still being typed' => ['1250.', '1250'],
    'cleared' => ['', ''],
    'more decimals than money has' => ['1.005', null],
    'a decimal comma' => ['1.250,50', null],
    'two points' => ['1.250.500', null],
    'a negative' => ['-5', null],
    'words' => ['abc', null],
]);

it('refuses a pasted figure whose comma is a decimal point', function (string $input, bool $accepted) {
    expect(runMoneyHelper("money.hasThousandsCommas('{$input}')"))->toBe($accepted);
})->with([
    ['1250.50', true],
    ['1,250.50', true],
    ['K1,234,567', true],
    ['1250,50', false],
    ['12,50', false],
    ['1.250,50', false],
]);

it('gives back exactly the number it showed', function (string $amount) {
    expect(runMoneyHelper("money.parseAmount(money.formatAmount('{$amount}')).value"))->toBe($amount);
})->with(['0.01', '999.99', '1000.00', '125000.00', '99999999999.99']);

/**
 * Every figure without separators came from a page formatting it by hand.
 */
it('leaves formatting amounts to the shared helper', function (string $page) {
    $source = file_get_contents(__DIR__.'/../../resources/js/pages/'.$page);

    expect($source)
        ->not->toContain('.toFixed(')
        ->not->toContain('NumberFormat(');
})->with([
    'Invoices/Create.tsx',
    'Invoices/Index.tsx',
    'Invoices/show.tsx',
    'Quotations/Create.tsx',
    'Quotations/Index.tsx',
    'Quotations/show.tsx',
    'CreditNotes/Create.tsx',
    'CreditNotes/Index.tsx',
    'CreditNotes/show.tsx',
    'PurchaseOrders/Create.tsx',
    'PurchaseOrders/Index.tsx',
    'PurchaseOrders/show.tsx',
    'Receipts/Create.tsx',
    'Receipts/Index.tsx',
    'Receipts/show.tsx',
    'admin/dashboard.tsx',
    'admin/plans/index.tsx',
    'subscription/select.tsx',
    'settings/invoicetemplates/builder.tsx',
]);

/**
 * A card shows a count through the helper too, so the client tile and the
 * revenue tile beside it are written the same way.
 */
it('puts separators on every stat card', function (string $page) {
    $source = file_get_contents(__DIR__.'/../../resources/js/pages/'.$page);

    expect($source)
        ->toContain('<StatTile')
        ->toContain('formatCount(')
        ->not->toMatch('/\$\{(?:\w+\.length|(?:totals|activeTotals|allTotals)\.\w+|stats\?\.\w+ \?\? 0)\}/')
        ->not->toMatch('/\bvalue: stats\.\w+,/');
})->with([
    'dashboard.tsx',
    'admin/dashboard.tsx',
    'Companies/Index.tsx',
    'Clients/Index.tsx',
    'Suppliers/Index.tsx',
    'Invoices/Index.tsx',
    'Quotations/Index.tsx',
    'CreditNotes/Index.tsx',
    'PurchaseOrders/Index.tsx',
    'DeliveryNotes/Index.tsx',
    'Receipts/Index.tsx',
]);

it('puts separators on the company cards', function () {
    expect(file_get_contents(__DIR__.'/../../resources/js/pages/Companies/Index.tsx'))
        ->toContain('<Money amount={Number(company.paid_revenue ?? 0)} />')
        ->toContain('<Money amount={Number(company.pending_revenue ?? 0)} />')
        ->toContain('{formatCount(company.clients_count)}')
        ->toContain('{formatCount(company.total_invoices)}');
});

it('puts separators on the dashboard chart\'s axis', function () {
    expect(file_get_contents(__DIR__.'/../../resources/js/pages/dashboard.tsx'))
        ->toMatch('/<YAxis(?:(?!\/>).)*tickFormatter=\{axisAmount\}/s');
});

it('takes every typed amount through the amount field', function (string $file, array $fields) {
    $source = file_get_contents(__DIR__.'/../../resources/js/'.$file);

    foreach ($fields as $field) {
        expect($source)->toMatch('/<MoneyInput(?:(?!\/>).)*'.preg_quote($field, '/').'/s');
    }
})->with([
    ['components/documents/line-item-fields.tsx', ['value={value}']],
    ['pages/Invoices/Create.tsx', ['invoice_discount']],
    ['pages/Quotations/Create.tsx', ['quotation_discount']],
    ['pages/CreditNotes/Create.tsx', ['it.unit_price', 'it.discount', 'credit_note_discount']],
    ['pages/PurchaseOrders/Create.tsx', ['it.unit_price', 'it.discount', 'purchase_order_discount']],
    ['pages/Receipts/Create.tsx', ['form.data.amount']],
    ['pages/Invoices/show.tsx', ['name="amount"']],
]);
