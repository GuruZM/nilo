<?php

namespace App\Services;

use App\Enums\DocumentType;
use App\Models\InvoiceTemplate;

/**
 * Resolves the template a document should print through, creating a default
 * when the company has none.
 *
 * Invoices and quotations gate on a template existing, so every company is
 * handed a default for those the moment it is created ({@see defaultsFor()}).
 * The derived documents provision themselves on first use instead: making
 * somebody build a delivery note template before they can dispatch goods is a
 * wall, not a feature. Either way the company starts on the house default and
 * can restyle it later through the existing builder.
 */
class TemplateProvisioner
{
    /**
     * Resolves the template, creating one as a side effect when the company has
     * none of this type yet. Callers always get a persisted template back.
     */
    public function forCompany(int $companyId, DocumentType $type, ?int $templateId = null): InvoiceTemplate
    {
        if ($templateId) {
            $chosen = InvoiceTemplate::query()
                ->where('id', $templateId)
                ->where('company_id', $companyId)
                ->where('type', $type->value)
                ->first();

            if ($chosen) {
                return $chosen;
            }
        }

        $existing = InvoiceTemplate::query()
            ->where('company_id', $companyId)
            ->where('type', $type->value)
            ->orderByDesc('is_default')
            ->orderByDesc('id')
            ->first();

        if ($existing) {
            return $existing;
        }

        return InvoiceTemplate::query()->create([
            'company_id' => $companyId,
            'name' => 'Default '.$type->label(),
            'type' => $type->value,
            'is_default' => true,
            'settings' => [],
        ]);
    }

    /**
     * The types a company is gated on before it can issue a document. Every
     * other type provisions itself the first time it is used.
     *
     * @return list<DocumentType>
     */
    public static function gatedTypes(): array
    {
        return [DocumentType::Invoice, DocumentType::Quotation];
    }

    /**
     * Gives a company a default template for every gated type it lacks, so a
     * new company can issue its first invoice without designing one. Types it
     * already has a template for are left alone.
     *
     * @return list<InvoiceTemplate>
     */
    public function defaultsFor(int $companyId): array
    {
        return array_map(
            fn (DocumentType $type): InvoiceTemplate => $this->forCompany($companyId, $type),
            self::gatedTypes(),
        );
    }
}
