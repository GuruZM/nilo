import AppLayout from '@/layouts/app-layout';
import { toast } from '@/lib/toast';
import { Head, Link } from '@inertiajs/react';
import { Building2, Download, IdCard, Printer, RotateCcw } from 'lucide-react';
import * as React from 'react';

import type { PageProps } from '../../types';

import {
    BusinessCard,
    CARD_HEIGHT,
    CARD_HEIGHT_MM,
    CARD_WIDTH,
    CARD_WIDTH_MM,
    type CardDetails,
    type CardLayout,
    type CardSide,
    normalizeHexColor,
} from '@/components/business-cards/business-card';
import {
    Chip,
    FormField,
    Panel,
    PanelHeader,
    PillButton,
    fieldInputClass,
    pillButtonClass,
} from '@/components/dashboard/primitives';
import { type BreadcrumbItem } from '@/types/index.d';

interface CardCompany {
    name: string;
    email?: string | null;
    phone?: string | null;
    address?: string | null;
    tpin?: string | null;
    logo_url?: string | null;
    primary_color?: string | null;
}

interface BusinessCardsIndexProps extends PageProps {
    company: CardCompany | null;
    holder: { name: string; email: string };
    hasActiveCompany: boolean;
}

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Business Cards', href: '/business-cards' },
];

const LAYOUTS: { value: CardLayout; label: string }[] = [
    { value: 'classic', label: 'Classic' },
    { value: 'band', label: 'Colour band' },
    { value: 'centered', label: 'Centred' },
];

/** Two columns of five fill an A4 sheet inside a 10 mm margin. */
const CARDS_PER_SHEET = 10;

/** PNG exports at 2× the SVG units, roughly 500 dpi at 85 × 55 mm. */
const PNG_SCALE = 2;

function detailsFromCompany(
    company: CardCompany | null,
    holder: { name: string; email: string },
): CardDetails {
    return {
        fullName: holder.name ?? '',
        jobTitle: '',
        companyName: company?.name ?? '',
        phone: company?.phone ?? '',
        email: company?.email || holder.email || '',
        website: '',
        address: company?.address ?? '',
        tagline: '',
        brandColor: normalizeHexColor(company?.primary_color),
        logoUrl: company?.logo_url ?? null,
    };
}

function absoluteUrl(url: string): string {
    return new URL(url, window.location.origin).toString();
}

async function toDataUrl(url: string): Promise<string> {
    const response = await fetch(url);

    if (!response.ok) {
        throw new Error(`Logo request failed with ${response.status}`);
    }

    const blob = await response.blob();

    return new Promise((resolve, reject) => {
        const reader = new FileReader();
        reader.onload = () => resolve(String(reader.result));
        reader.onerror = () => reject(reader.error);
        reader.readAsDataURL(blob);
    });
}

/**
 * A standalone copy of a rendered card. The logo `href` is swapped for
 * `logoHref` because a rasterised SVG may not load anything from outside
 * itself, and a print window needs an absolute URL.
 */
function serializeCard(
    svg: SVGSVGElement,
    logoHref: string | null,
    size?: { width: string; height: string },
): string {
    const clone = svg.cloneNode(true) as SVGSVGElement;
    clone.removeAttribute('class');
    clone.setAttribute('width', size?.width ?? String(CARD_WIDTH));
    clone.setAttribute('height', size?.height ?? String(CARD_HEIGHT));

    clone.querySelectorAll('[data-card-logo]').forEach((image) => {
        if (logoHref) {
            image.setAttribute('href', logoHref);
        } else {
            image.remove();
        }
    });

    return new XMLSerializer().serializeToString(clone);
}

async function svgToPngBlob(markup: string): Promise<Blob> {
    const url = URL.createObjectURL(
        new Blob([markup], { type: 'image/svg+xml;charset=utf-8' }),
    );

    try {
        const image = new Image();
        image.src = url;
        await image.decode();

        const canvas = document.createElement('canvas');
        canvas.width = CARD_WIDTH * PNG_SCALE;
        canvas.height = CARD_HEIGHT * PNG_SCALE;
        canvas
            .getContext('2d')
            ?.drawImage(image, 0, 0, canvas.width, canvas.height);

        return await new Promise((resolve, reject) =>
            canvas.toBlob(
                (blob) =>
                    blob ? resolve(blob) : reject(new Error('Empty canvas')),
                'image/png',
            ),
        );
    } finally {
        URL.revokeObjectURL(url);
    }
}

function downloadBlob(blob: Blob, filename: string): void {
    const url = URL.createObjectURL(blob);
    const link = document.createElement('a');
    link.href = url;
    link.download = filename;
    link.click();
    URL.revokeObjectURL(url);
}

function slugify(value: string): string {
    return (
        value
            .toLowerCase()
            .replace(/[^a-z0-9]+/g, '-')
            .replace(/^-+|-+$/g, '') || 'business-card'
    );
}

function printSheetHtml(cardMarkup: string, title: string): string {
    const cards = Array.from(
        { length: CARDS_PER_SHEET },
        () => `<div class="card">${cardMarkup}</div>`,
    ).join('');

    return `<!doctype html>
<html><head><meta charset="utf-8"><title>${title}</title>
<style>
@page { size: A4; margin: 10mm; }
* { margin: 0; padding: 0; box-sizing: border-box; }
body { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
.sheet { display: grid; grid-template-columns: repeat(2, ${CARD_WIDTH_MM}mm); justify-content: center; }
.card { width: ${CARD_WIDTH_MM}mm; height: ${CARD_HEIGHT_MM}mm; outline: 0.1mm dashed #cbd5e1; }
.card svg { display: block; }
</style></head>
<body><div class="sheet">${cards}</div>
<script>window.onload = function () { window.focus(); window.print(); };</script>
</body></html>`;
}

export default function BusinessCardsIndex({
    company,
    holder,
    hasActiveCompany,
}: BusinessCardsIndexProps) {
    const initialDetails = React.useMemo(
        () => detailsFromCompany(company, holder),
        [company, holder],
    );

    const [details, setDetails] = React.useState<CardDetails>(initialDetails);
    const [layout, setLayout] = React.useState<CardLayout>('classic');
    const [exporting, setExporting] = React.useState(false);

    const frontRef = React.useRef<SVGSVGElement>(null);
    const backRef = React.useRef<SVGSVGElement>(null);

    // Switching company in the sidebar reloads the page props; the form
    // follows so the card never mixes two companies' details.
    React.useEffect(() => {
        setDetails(initialDetails);
    }, [initialDetails]);

    const update =
        (field: keyof CardDetails) =>
        (event: React.ChangeEvent<HTMLInputElement | HTMLTextAreaElement>) => {
            const { value } = event.target;
            setDetails((current) => ({ ...current, [field]: value }));
        };

    const filenameBase = slugify(
        [details.fullName, details.companyName].filter(Boolean).join(' '),
    );

    const sides: {
        side: CardSide;
        ref: React.RefObject<SVGSVGElement | null>;
    }[] = [
        { side: 'front', ref: frontRef },
        { side: 'back', ref: backRef },
    ];

    async function handleDownload(): Promise<void> {
        setExporting(true);

        try {
            let logoHref: string | null = null;

            if (details.logoUrl) {
                try {
                    logoHref = await toDataUrl(details.logoUrl);
                } catch {
                    toast.warning(
                        'The logo could not be embedded, so it was left off the download.',
                    );
                }
            }

            for (const { side, ref } of sides) {
                if (!ref.current) {
                    continue;
                }

                const blob = await svgToPngBlob(
                    serializeCard(ref.current, logoHref),
                );
                downloadBlob(blob, `${filenameBase}-${side}.png`);
            }

            toast.success('Front and back downloaded.');
        } catch {
            toast.error('The card could not be exported. Please try again.');
        } finally {
            setExporting(false);
        }
    }

    function handlePrint(side: CardSide): void {
        const svg = side === 'front' ? frontRef.current : backRef.current;

        if (!svg) {
            return;
        }

        const printWindow = window.open('', '_blank');

        if (!printWindow) {
            toast.error('Allow pop-ups for this site to print the sheet.');

            return;
        }

        const markup = serializeCard(
            svg,
            details.logoUrl ? absoluteUrl(details.logoUrl) : null,
            { width: `${CARD_WIDTH_MM}mm`, height: `${CARD_HEIGHT_MM}mm` },
        );

        printWindow.document.open();
        printWindow.document.write(
            printSheetHtml(markup, `${filenameBase}-${side}`),
        );
        printWindow.document.close();
    }

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Business Cards" />

            <div className="mx-auto w-full py-3">
                {!hasActiveCompany ? (
                    <Panel className="mb-6">
                        <div className="flex flex-col gap-3 sm:flex-row sm:items-center">
                            <span className="grid h-10 w-10 shrink-0 place-items-center rounded-2xl bg-brand-50 text-brand-600 dark:bg-brand-500/15 dark:text-brand-300">
                                <Building2 className="h-5 w-5" />
                            </span>
                            <div className="min-w-0 flex-1">
                                <div className="text-sm font-semibold">
                                    No active company
                                </div>
                                <p className="mt-0.5 text-sm text-muted-foreground">
                                    Cards fill themselves in from your company
                                    profile. You can still type the details in
                                    by hand.
                                </p>
                            </div>
                            <Link
                                href="/companies"
                                className={pillButtonClass(
                                    'solid',
                                    'sm',
                                    'shrink-0',
                                )}
                            >
                                Manage companies
                            </Link>
                        </div>
                    </Panel>
                ) : null}

                <div className="grid grid-cols-1 gap-6 lg:grid-cols-[minmax(0,400px)_minmax(0,1fr)]">
                    <Panel>
                        <PanelHeader
                            title="Card details"
                            subtitle={
                                company
                                    ? `Filled in from ${company.name}`
                                    : 'Type the details for the card'
                            }
                            icon={IdCard}
                            action={
                                <PillButton
                                    variant="ghost"
                                    size="sm"
                                    onClick={() => setDetails(initialDetails)}
                                >
                                    <RotateCcw className="h-3.5 w-3.5" />
                                    Reset
                                </PillButton>
                            }
                        />

                        <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <FormField
                                label="Full name"
                                htmlFor="card-full-name"
                                className="sm:col-span-2"
                            >
                                <input
                                    id="card-full-name"
                                    className={fieldInputClass}
                                    value={details.fullName}
                                    onChange={update('fullName')}
                                    maxLength={40}
                                />
                            </FormField>
                            <FormField
                                label="Job title"
                                htmlFor="card-job-title"
                                className="sm:col-span-2"
                            >
                                <input
                                    id="card-job-title"
                                    className={fieldInputClass}
                                    value={details.jobTitle}
                                    onChange={update('jobTitle')}
                                    placeholder="e.g. Managing Director"
                                    maxLength={40}
                                />
                            </FormField>
                            <FormField
                                label="Company name"
                                htmlFor="card-company-name"
                                className="sm:col-span-2"
                            >
                                <input
                                    id="card-company-name"
                                    className={fieldInputClass}
                                    value={details.companyName}
                                    onChange={update('companyName')}
                                    maxLength={60}
                                />
                            </FormField>
                            <FormField label="Phone" htmlFor="card-phone">
                                <input
                                    id="card-phone"
                                    className={fieldInputClass}
                                    value={details.phone}
                                    onChange={update('phone')}
                                    maxLength={30}
                                />
                            </FormField>
                            <FormField label="Email" htmlFor="card-email">
                                <input
                                    id="card-email"
                                    type="email"
                                    className={fieldInputClass}
                                    value={details.email}
                                    onChange={update('email')}
                                    maxLength={60}
                                />
                            </FormField>
                            <FormField
                                label="Website"
                                htmlFor="card-website"
                                className="sm:col-span-2"
                            >
                                <input
                                    id="card-website"
                                    className={fieldInputClass}
                                    value={details.website}
                                    onChange={update('website')}
                                    placeholder="www.example.com"
                                    maxLength={50}
                                />
                            </FormField>
                            <FormField
                                label="Address"
                                htmlFor="card-address"
                                className="sm:col-span-2"
                            >
                                <textarea
                                    id="card-address"
                                    rows={2}
                                    className={`${fieldInputClass} h-auto py-2`}
                                    value={details.address}
                                    onChange={update('address')}
                                    maxLength={120}
                                />
                            </FormField>
                            <FormField
                                label="Tagline (back)"
                                htmlFor="card-tagline"
                                className="sm:col-span-2"
                            >
                                <input
                                    id="card-tagline"
                                    className={fieldInputClass}
                                    value={details.tagline}
                                    onChange={update('tagline')}
                                    maxLength={80}
                                />
                            </FormField>
                            <FormField
                                label="Brand colour"
                                htmlFor="card-brand-color"
                                className="sm:col-span-2"
                            >
                                <div className="flex items-center gap-2">
                                    <input
                                        id="card-brand-color"
                                        type="color"
                                        className="h-10 w-12 shrink-0 cursor-pointer rounded-xl border border-border bg-transparent p-1"
                                        value={normalizeHexColor(
                                            details.brandColor,
                                        )}
                                        onChange={update('brandColor')}
                                    />
                                    <input
                                        aria-label="Brand colour hex"
                                        className={fieldInputClass}
                                        value={details.brandColor}
                                        onChange={update('brandColor')}
                                        maxLength={7}
                                    />
                                </div>
                            </FormField>
                        </div>

                        {!details.logoUrl ? (
                            <p className="mt-4 text-xs text-muted-foreground">
                                No logo on file, so the company name is used
                                instead. Upload one on the{' '}
                                <Link
                                    href="/companies"
                                    className="font-medium text-brand-600 underline-offset-2 hover:underline dark:text-brand-300"
                                >
                                    companies page
                                </Link>
                                .
                            </p>
                        ) : null}
                    </Panel>

                    <Panel>
                        <PanelHeader
                            title="Preview"
                            subtitle={`${CARD_WIDTH_MM} × ${CARD_HEIGHT_MM} mm, front and back`}
                            action={
                                <>
                                    <PillButton
                                        variant="ghost"
                                        size="sm"
                                        onClick={() => handlePrint('front')}
                                    >
                                        <Printer className="h-3.5 w-3.5" />
                                        Print fronts
                                    </PillButton>
                                    <PillButton
                                        variant="ghost"
                                        size="sm"
                                        onClick={() => handlePrint('back')}
                                    >
                                        <Printer className="h-3.5 w-3.5" />
                                        Print backs
                                    </PillButton>
                                    <PillButton
                                        size="sm"
                                        onClick={handleDownload}
                                        disabled={exporting}
                                    >
                                        <Download className="h-3.5 w-3.5" />
                                        {exporting
                                            ? 'Exporting…'
                                            : 'Download PNG'}
                                    </PillButton>
                                </>
                            }
                        />

                        <div className="mb-5 flex flex-wrap gap-2">
                            {LAYOUTS.map((option) => (
                                <Chip
                                    key={option.value}
                                    active={layout === option.value}
                                    onClick={() => setLayout(option.value)}
                                >
                                    {option.label}
                                </Chip>
                            ))}
                        </div>

                        <div className="mx-auto grid max-w-2xl grid-cols-1 gap-6">
                            {sides.map(({ side, ref }) => (
                                <div key={side} className="space-y-2">
                                    <div className="text-xs font-semibold tracking-wide text-muted-foreground uppercase">
                                        {side}
                                    </div>
                                    <div className="rounded-2xl bg-muted/50 p-4 dark:bg-white/5">
                                        <BusinessCard
                                            ref={ref}
                                            details={details}
                                            layout={layout}
                                            side={side}
                                            className="h-auto w-full rounded-lg shadow-[0_1px_2px_0_rgb(16_24_40/0.06),0_12px_28px_-12px_rgb(16_24_40/0.3)]"
                                        />
                                    </div>
                                </div>
                            ))}
                        </div>

                        <p className="mt-4 text-xs text-muted-foreground">
                            Print sheets hold {CARDS_PER_SHEET} cards on A4 with
                            cut guides. Print at 100% scale, not "fit to page".
                        </p>
                    </Panel>
                </div>
            </div>
        </AppLayout>
    );
}
