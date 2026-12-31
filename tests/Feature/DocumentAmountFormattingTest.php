<?php

use App\Enums\DocumentType;
use App\Enums\TemplatePreset;
use App\Models\InvoiceTemplate;

/**
 * Every priced document on every template, so a new one of either cannot print
 * a bare figure.
 */
it('prints amounts with thousands separators', function (DocumentType $type, TemplatePreset $preset, string $mode) {
    $settings = ['preset' => $preset->value];

    $html = view('invoices.templates.default', [
        'company' => (object) ['name' => 'Nilo Labs Ltd', 'address' => 'Lusaka', 'email' => 'billing@example.com'],
        'client' => (object) ['name' => 'Test Client', 'email' => 'accounts@example.com'],
        'template' => new InvoiceTemplate(['settings' => $settings]),
        'currency' => (object) ['code' => 'ZMW', 'symbol' => 'K', 'precision' => 2],
        'invoice' => [
            'number' => 'DOC-000123',
            'issue_date' => '2026-01-03',
            'subtotal' => 1077586.21,
            'tax_total' => 172413.79,
            'total' => 1250000,
        ],
        'items' => [['description' => 'Setup', 'quantity' => 2500, 'unit_price' => 1500.5, 'line_total' => 3751250]],
        'settings' => $settings,
        'documentType' => $type,
        'mode' => $mode,
        'autoPrint' => false,
    ])->render();

    expect($html)
        ->toContain('1,250,000.00')
        ->toContain('1,077,586.21')
        ->toContain('172,413.79')
        ->toContain('1,500.50')
        ->toContain('3,751,250.00')
        ->toContain('2,500')
        ->not->toContain('1250000')
        ->not->toContain('1077586')
        ->not->toContain('3751250');
})->with(array_filter(DocumentType::cases(), fn (DocumentType $type) => $type->showsPrices()))
    ->with(TemplatePreset::cases())
    ->with(['preview', 'pdf']);
