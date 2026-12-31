// resources/js/Pages/Settings/InvoiceTemplates/Builder.tsx
import { toast } from '@/lib/toast';
import { Head, router, useForm, usePage } from '@inertiajs/react';
import { AnimatePresence, motion } from 'framer-motion';
import {
    ArrowLeft,
    Check,
    CheckCircle2,
    Eye,
    Hand,
    Palette,
    Save,
    Settings2,
    Sparkles,
    Type,
} from 'lucide-react';
import * as React from 'react';

import AppLayout from '@/layouts/app-layout';
import { type Auth, type BreadcrumbItem } from '@/types/index.d';

import { Panel } from '@/components/dashboard/primitives';
import NiloSpinner from '@/components/nilo-spinner';
import {
    BuilderNav,
    type BuilderNavStep,
} from '@/components/template-builder/builder-nav';
import { ColumnEditor } from '@/components/template-builder/column-editor';
import {
    PreviewGuide,
    type GuideCallout,
    type PreviewRegion,
} from '@/components/template-builder/preview-guide';
import {
    SheetEditable,
    SheetEditHint,
    SheetText,
    SheetToggle,
    useSheetEditable,
} from '@/components/template-builder/sheet-editing';
import { useIsMobile } from '@/hooks/use-mobile';
import {
    defaultColumns,
    sameColumns,
    visibleColumns,
    type ItemColumn,
} from '@/lib/item-columns';

// shadcn
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Separator } from '@/components/ui/separator';
import { Switch } from '@/components/ui/switch';
import { Textarea } from '@/components/ui/textarea';

import { formatAmount } from '@/lib/money';
import { cn } from '@/lib/utils';

type Mode = 'create' | 'edit';

type TemplateSettings = {
    preset: 'wave_premium' | 'meridian';
    brand: {
        primary: string;
        accent: string;
        header: string;
        font: 'Inter' | 'Roboto' | 'Arial';
    };
    layout: {
        header: 'split' | 'left' | 'center';
        table: 'striped' | 'lined' | 'clean';
        density: 'compact' | 'normal' | 'airy';
    };
    visibility: {
        show_logo: boolean;
        show_client_email: boolean;
        show_contact_person: boolean;
        show_terms: boolean;
        show_notes: boolean;
        show_bank_details: boolean;
        show_signature: boolean;
        show_qr: boolean;
    };
    content: {
        qr_url: string;
        tagline: string;
    };
    bank: {
        name: string;
        account_name: string;
        account_number: string;
        branch: string;
        swift_code: string;
    };
    /** The items table's columns, in print order. See App\Support\ItemColumns. */
    columns: ItemColumn[];
};

type TemplatePayload = {
    id?: number;
    name: string;
    is_default: boolean;
    settings: TemplateSettings;
    terms_html?: string | null;
    footer_html?: string | null;
};

type TemplateModule = {
    type: 'invoice' | 'quotation';
    singularTitle: string;
    pluralTitle: string;
    basePath: string;
    createPath: string;
};

type BuilderStep = 'preset' | 'style' | 'layout' | 'content' | 'review';

/** A preset this company may build on; `exclusive` when it holds the design alone. */
type PresetOption = {
    id: TemplateSettings['preset'];
    exclusive: boolean;
};

/** The active company, printed on the preview sheet in place of a sample one. */
type PreviewCompany = {
    name: string;
    address: string | null;
    phone: string | null;
    email: string | null;
    tpin: string | null;
    logo_url: string | null;
};

/** Phone and email on one line, however many of the two are filled in. */
function contactLine(company: PreviewCompany): string {
    return [company.phone, company.email].filter(Boolean).join(' • ');
}

type FlashBag = {
    success?: string | null;
    error?: string | null;
    info?: string | null;
};

type BuilderPageProps = {
    auth: Auth;
    flash?: FlashBag;
};

/**
 * The guide opens on its own only on a user's first visit to either builder;
 * after that it waits for "What does this change?". Kept in the browser, so a
 * new device or cleared storage shows it once more.
 */
const guideSeenKey = (userId: number): string =>
    `template-builder-guide-seen:${userId}`;

const hasSeenGuide = (userId: number): boolean => {
    try {
        return localStorage.getItem(guideSeenKey(userId)) === '1';
    } catch {
        return false;
    }
};

const markGuideSeen = (userId: number): void => {
    try {
        localStorage.setItem(guideSeenKey(userId), '1');
    } catch {
        // Storage blocked: the guide just shows again next visit.
    }
};

type FormData = {
    name: string;
    is_default: boolean;
    settings: TemplateSettings;
    terms_html: string;
    footer_html: string;
};

/** The setters a preview sheet calls when the user edits it in place. */
type SheetEdits = {
    setVisibility: (
        key: keyof TemplateSettings['visibility'],
        shown: boolean,
    ) => void;
    setBank: (key: keyof TemplateSettings['bank'], value: string) => void;
    setTagline: (value: string) => void;
    setTerms: (value: string) => void;
    setFooter: (value: string) => void;
};

const STEPS: BuilderNavStep<BuilderStep>[] = [
    {
        key: 'preset',
        title: 'Preset',
        icon: Sparkles,
    },
    {
        key: 'style',
        title: 'Style',
        icon: Palette,
    },
    {
        key: 'layout',
        title: 'Layout',
        icon: Settings2,
    },
    {
        key: 'content',
        title: 'Content',
        icon: Type,
    },
    {
        key: 'review',
        title: 'Review',
        icon: Eye,
    },
];

/**
 * What each section changes on the printed sheet, in the words the preview
 * callout uses, and the regions it outlines. Copy and regions take the preset
 * because Meridian ignores the header layout and colours its side panel where
 * Wave Premium colours a top band; saying so up front is what keeps the
 * question away from support.
 */
const STEP_GUIDE: Record<
    BuilderStep,
    {
        title: string;
        regions: (preset: TemplateSettings['preset']) => PreviewRegion[];
        body: (document: string, preset: TemplateSettings['preset']) => string;
        /** Added when the sheet takes edits in place (tablet and up). */
        sheetHint?: string;
    }
> = {
    preset: {
        title: 'Preset',
        regions: () => ['sheet'],
        body: (document) =>
            `The preset is the overall design of your ${document}: the header, the items table and where the totals sit. Pick one here, then use Style, Layout and Content to fine-tune it.`,
    },
    style: {
        title: 'Style',
        regions: (preset) =>
            preset === 'meridian'
                ? ['header', 'table']
                : ['header', 'table', 'totals'],
        body: (_document, preset) =>
            preset === 'meridian'
                ? 'Primary colours the main text, Header colours the side panel and the table header, and Accent picks out small details like the title dot and tagline. Font changes the typeface across the whole sheet.'
                : 'Primary colours the main text, Accent colours the table header and the totals box, and Header colours the band at the top. Font and Density change the typeface and spacing across the whole sheet.',
    },
    layout: {
        title: 'Layout',
        regions: (preset) =>
            preset === 'meridian'
                ? ['client', 'table']
                : ['header', 'client', 'table'],
        body: (_document, preset) =>
            preset === 'meridian'
                ? 'Table style decides how item rows are separated. Table columns names the item columns. The toggles choose whether the logo, client email and contact person print. Meridian keeps its side-panel header whichever header layout is picked.'
                : 'Header layout moves your logo and the title. Table style decides how item rows are separated. Table columns names the item columns. The toggles choose whether the logo, client email and contact person print.',
        sheetHint:
            'On the sheet, hover the logo, client email or contact person and press Hide to leave it off.',
    },
    content: {
        title: 'Content',
        regions: () => ['blocks', 'footer'],
        body: (document) =>
            `These blocks sit under the items table: notes, terms, bank details and signature, plus the footer line at the very bottom. Bank details print on every ${document} that uses this template.`,
        sheetHint:
            'Click the terms, bank details or footer on the sheet to type into them, and hover any block to hide it.',
    },
    review: {
        title: 'Review',
        regions: () => ['sheet'],
        body: () =>
            'Nothing on the sheet changes here. Check the summary matches the preview, then save the template.',
    },
};

const PRESETS: Array<{
    id: TemplateSettings['preset'];
    name: string;
    description: string;
    /** Plain-language account of the design, shown on the preview when picked. */
    explain: string;
    defaults: Partial<TemplateSettings>;
}> = [
    {
        id: 'wave_premium',
        name: 'Wave Premium',
        description: 'Bold header with wave + accent table + grand total.',
        explain:
            'A bold coloured header band with a wave edge, an accent-coloured items table and a grand total box at the top right. Suits a strong brand presence.',
        defaults: {
            brand: {
                primary: '#111827',
                accent: '#F59E0B',
                header: '#111827',
                font: 'Inter',
            },
            layout: { header: 'split', table: 'striped', density: 'normal' },
        },
    },
    {
        id: 'meridian',
        name: 'Meridian',
        description:
            'Side panel with a QR code, oversized title and a carded item table.',
        explain:
            'A coloured side panel carrying the dates and client details, an oversized title and a carded items table. The QR code and tagline are set in Content.',
        defaults: {
            brand: {
                primary: '#2B2D33',
                accent: '#5570A2',
                header: '#073F7A',
                font: 'Inter',
            },
            layout: { header: 'split', table: 'lined', density: 'normal' },
        },
    },
];

/**
 * The width the preview sheet takes on screen: 760px, drawn at 80% from the
 * lg breakpoint up. The heading above it shares the class so both line up.
 */
const SHEET_WIDTH = 'mx-auto w-full max-w-[760px] lg:max-w-[608px]';

const DEFAULT_SETTINGS: TemplateSettings = {
    preset: 'wave_premium',
    brand: {
        primary: '#111827',
        accent: '#F59E0B',
        header: '#111827',
        font: 'Inter',
    },
    layout: { header: 'split', table: 'striped', density: 'normal' },
    visibility: {
        show_logo: true,
        show_client_email: true,
        show_contact_person: true,
        show_terms: true,
        show_notes: true,
        show_bank_details: false,
        show_signature: false,
        show_qr: true,
    },
    content: { qr_url: '', tagline: '' },
    bank: {
        name: '',
        account_name: '',
        account_number: '',
        branch: '',
        swift_code: '',
    },
    columns: defaultColumns('wave_premium'),
};

/** Labels and limits match App\Support\BankDetails and the controller's rules. */
const BANK_FIELDS: Array<{
    key: keyof TemplateSettings['bank'];
    label: string;
    maxLength: number;
}> = [
    { key: 'name', label: 'Bank', maxLength: 120 },
    { key: 'account_name', label: 'Account name', maxLength: 120 },
    { key: 'account_number', label: 'Account number', maxLength: 60 },
    { key: 'branch', label: 'Branch', maxLength: 120 },
    { key: 'swift_code', label: 'SWIFT code', maxLength: 20 },
];

/** The filled bank fields, labelled, in the order the printed sheet lists them. */
function bankLines(bank: TemplateSettings['bank']) {
    return BANK_FIELDS.map((field) => ({
        label: field.label,
        value: (bank[field.key] ?? '').trim(),
    })).filter((line) => line.value !== '');
}

/**
 * Sample counterparty and line items for the preview sheet. The company is the
 * real one, passed in from the page, and bank details come from the template.
 */
const SAMPLE = {
    client: {
        name: 'Resonant Technologies',
        email: 'accounts@resonant.tech',
        contact_person: 'Charles Ngalasa',
        address: 'Ibex Hill, Lusaka',
    },
    document: {
        issue_date: '2026-01-03',
        due_date: '2026-01-10',
        notes: 'Thank you for your business. Kindly settle within due date.',
        items: [
            { desc: 'Prime POS Setup & Configuration', qty: 1, price: 2500 },
            { desc: 'ZRA Smart Tax Integration', qty: 1, price: 1800 },
            { desc: 'Training Session (2 hours)', qty: 1, price: 650 },
        ],
        signature: {
            name: 'Thomas Daney',
            title: 'Accounting Manager',
            label: 'Signature',
        },
    },
};

export default function InvoiceTemplateBuilder({
    mode,
    template,
    module,
    presets,
    company,
}: {
    mode: Mode;
    template: TemplatePayload | null;
    module: TemplateModule;
    presets: PresetOption[];
    company: PreviewCompany;
}) {
    const page = usePage<BuilderPageProps>();
    const singularLabel = module.singularTitle.toLowerCase();
    const documentTitle = module.type === 'quotation' ? 'QUOTATION' : 'INVOICE';
    const documentNumberLabel =
        module.type === 'quotation' ? 'Quote No' : 'Invoice No';
    const documentNumberValue =
        module.type === 'quotation' ? 'QUO-000123' : 'INV-000123';
    const sampleLabel =
        module.type === 'quotation' ? 'Sample quotation' : 'Sample invoice';

    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Settings', href: '/settings/profile' },
        { title: module.pluralTitle, href: module.basePath },
        { title: 'Builder', href: module.createPath },
    ];

    React.useEffect(() => {
        const s = page.props.flash?.success;
        const e = page.props.flash?.error;
        const i = page.props.flash?.info;
        if (s) toast.success(s);
        if (e) toast.error(e);
        if (i) toast.message(i);
    }, [
        page.props.flash?.success,
        page.props.flash?.error,
        page.props.flash?.info,
    ]);

    const [step, setStep] = React.useState<BuilderStep>('preset');

    const availablePresets = React.useMemo(
        () =>
            PRESETS.filter((p) => presets.some((option) => option.id === p.id)),
        [presets],
    );

    const isExclusive = (presetId: TemplateSettings['preset']) =>
        presets.some((option) => option.id === presetId && option.exclusive);

    const initialSettings: TemplateSettings = React.useMemo(() => {
        const s = template?.settings ?? null;
        if (!s) return DEFAULT_SETTINGS;

        const brand = { ...DEFAULT_SETTINGS.brand, ...(s.brand ?? {}) };
        const preset = presets.some((option) => option.id === s.preset)
            ? s.preset
            : DEFAULT_SETTINGS.preset;

        return {
            ...DEFAULT_SETTINGS,
            ...s,
            // A design that went exclusive to another company since this
            // template was saved prints on the default, so edit it as that.
            preset,
            brand: {
                ...brand,
                // Templates saved before the header color existed drew the
                // header band from the primary color.
                header: s.brand?.header ?? brand.primary,
            },
            layout: { ...DEFAULT_SETTINGS.layout, ...(s.layout ?? {}) },
            visibility: {
                ...DEFAULT_SETTINGS.visibility,
                ...(s.visibility ?? {}),
            },
            content: { ...DEFAULT_SETTINGS.content, ...(s.content ?? {}) },
            bank: { ...DEFAULT_SETTINGS.bank, ...(s.bank ?? {}) },
            // Saved before columns were configurable: the preset's own headings.
            columns: s.columns?.length ? s.columns : defaultColumns(preset),
        };
    }, [template, presets]);

    const form = useForm<FormData>({
        name: template?.name ?? '',
        is_default: template?.is_default ?? false,
        settings: initialSettings,
        terms_html:
            template?.terms_html ??
            (module.type === 'quotation'
                ? 'Quotation valid for 7 days.'
                : 'Payment due within 7 days.'),
        footer_html: template?.footer_html ?? '',
    });

    const settings = form.data.settings;

    /** Phones keep the form; from the tablet breakpoint up the sheet is the form. */
    const sheetEditable = !useIsMobile();

    /** The callout for a section, worded for this module and the preset in play. */
    const stepCallout = (
        key: BuilderStep,
        preset: TemplateSettings['preset'],
    ): Omit<GuideCallout, 'pulse'> => {
        const entry = STEP_GUIDE[key];
        const body = entry.body(singularLabel, preset);

        return {
            eyebrow: 'What this changes',
            title: entry.title,
            body:
                sheetEditable && entry.sheetHint
                    ? `${body} ${entry.sheetHint}`
                    : body,
            regions: entry.regions(preset),
        };
    };

    const [guide, setGuide] = React.useState<GuideCallout>(() => ({
        ...stepCallout('preset', initialSettings.preset),
        pulse: 0,
    }));
    const userId = page.props.auth.user.id;
    const [guideOpen, setGuideOpen] = React.useState(
        () => !hasSeenGuide(userId),
    );
    const previewRef = React.useRef<HTMLDivElement>(null);

    React.useEffect(() => {
        markGuideSeen(userId);
    }, [userId]);

    /** Replaces the callout and replays the highlight; stays closed if dismissed. */
    const showGuide = (next: Omit<GuideCallout, 'pulse'>) => {
        setGuide((current) => ({ ...next, pulse: current.pulse + 1 }));
    };

    const selectStep = (key: BuilderStep) => {
        setStep(key);
        showGuide(stepCallout(key, settings.preset));
    };

    /** The server reports template-level failures under a key the form itself doesn't own. */
    const templateError = (form.errors as Record<string, string | undefined>)
        .template;

    const presetError = (form.errors as Record<string, string | undefined>)[
        'settings.preset'
    ];

    const applyPreset = (presetId: TemplateSettings['preset']) => {
        const preset = PRESETS.find((p) => p.id === presetId);

        const next: TemplateSettings = {
            ...DEFAULT_SETTINGS,
            ...settings,
            preset: presetId,
            brand: {
                ...DEFAULT_SETTINGS.brand,
                ...settings.brand,
                ...(preset?.defaults.brand ?? {}),
            },
            layout: {
                ...DEFAULT_SETTINGS.layout,
                ...settings.layout,
                ...(preset?.defaults.layout ?? {}),
            },
            visibility: {
                ...DEFAULT_SETTINGS.visibility,
                ...settings.visibility,
            },
            content: { ...DEFAULT_SETTINGS.content, ...settings.content },
            bank: { ...DEFAULT_SETTINGS.bank, ...settings.bank },
            // Columns nobody has touched follow the design; edited ones stay.
            columns: sameColumns(
                settings.columns,
                defaultColumns(settings.preset),
            )
                ? defaultColumns(presetId)
                : settings.columns,
        };

        form.setData('settings', next);

        if (preset) {
            showGuide({
                eyebrow: 'Preset',
                title: preset.name,
                body: `${preset.explain} Style, Layout and Content fine-tune it from here.`,
                regions: ['sheet'],
            });

            if (window.matchMedia('(max-width: 1023px)').matches) {
                previewRef.current?.scrollIntoView({
                    behavior: 'smooth',
                    block: 'start',
                });
            }
        }
    };

    const setBrand = <K extends keyof TemplateSettings['brand']>(
        key: K,
        v: TemplateSettings['brand'][K],
    ) => {
        form.setData('settings', {
            ...settings,
            brand: { ...settings.brand, [key]: v },
        });
    };

    const setLayout = <K extends keyof TemplateSettings['layout']>(
        key: K,
        v: TemplateSettings['layout'][K],
    ) => {
        form.setData('settings', {
            ...settings,
            layout: { ...settings.layout, [key]: v },
        });
    };

    const setVisibility = <K extends keyof TemplateSettings['visibility']>(
        key: K,
        v: boolean,
    ) => {
        form.setData('settings', {
            ...settings,
            visibility: { ...settings.visibility, [key]: v },
        });
    };

    const setContent = <K extends keyof TemplateSettings['content']>(
        key: K,
        v: string,
    ) => {
        form.setData('settings', {
            ...settings,
            content: { ...settings.content, [key]: v },
        });
    };

    const setBank = (key: keyof TemplateSettings['bank'], v: string) => {
        form.setData('settings', {
            ...settings,
            bank: { ...settings.bank, [key]: v },
        });
    };

    const setColumns = (columns: ItemColumn[]) => {
        form.setData('settings', { ...settings, columns });
    };

    const sheetEdits: SheetEdits = {
        setVisibility,
        setBank,
        setTagline: (v) => setContent('tagline', v),
        setTerms: (v) => form.setData('terms_html', v),
        setFooter: (v) => form.setData('footer_html', v),
    };

    const order: BuilderStep[] = [
        'preset',
        'style',
        'layout',
        'content',
        'review',
    ];

    const validateStep = (s: BuilderStep) => {
        if (s === 'preset' && !form.data.name.trim()) {
            toast.error('Template name is required.');
            return false;
        }
        if (
            s === 'style' &&
            (!settings.brand.primary || !settings.brand.accent)
        ) {
            toast.error('Pick primary and accent colors.');
            return false;
        }
        if (
            s === 'layout' &&
            settings.columns.some((c) => c.label.trim() === '')
        ) {
            toast.error('Give every table column a heading.');
            return false;
        }
        return true;
    };

    const goNext = () => {
        if (!validateStep(step)) return;
        selectStep(order[Math.min(order.indexOf(step) + 1, order.length - 1)]);
    };

    const goBack = () => {
        selectStep(order[Math.max(order.indexOf(step) - 1, 0)]);
    };

    const save = () => {
        if (!form.data.name.trim()) {
            toast.error('Template name is required.');
            selectStep('preset');
            return;
        }

        const payload = {
            name: form.data.name,
            is_default: !!form.data.is_default,
            settings: form.data.settings,
            terms_html: form.data.terms_html,
            footer_html: form.data.footer_html,
        };

        const onError = (errors: Record<string, string>) => {
            toast.error(
                errors?.template ||
                    errors?.name ||
                    errors?.settings ||
                    Object.values(errors ?? {})[0] ||
                    'Failed to save template.',
            );
        };

        if (mode === 'create') {
            router.post(module.basePath, payload, {
                preserveScroll: true,
                preserveState: false,
                onSuccess: () =>
                    toast.success(`${module.singularTitle} created.`),
                onError,
            });
        } else {
            router.put(`${module.basePath}/${template?.id}`, payload, {
                preserveScroll: true,
                preserveState: false,
                onSuccess: () =>
                    toast.success(`${module.singularTitle} updated.`),
                onError,
            });
        }
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={`${module.singularTitle} builder`}>
                {/* Optional: ensure Inter/Roboto actually exist */}
                <link rel="preconnect" href="https://fonts.googleapis.com" />
                <link
                    rel="preconnect"
                    href="https://fonts.gstatic.com"
                    crossOrigin=""
                />
                <link
                    href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600;700&family=Roboto:wght@400;500;700&display=swap"
                    rel="stylesheet"
                />
            </Head>

            <motion.div
                initial={{ opacity: 0, y: 14 }}
                animate={{ opacity: 1, y: 0 }}
                transition={{ duration: 0.25, ease: 'easeOut' }}
                className="space-y-6"
            >
                <BuilderNav steps={STEPS} active={step} onSelect={selectStep} />

                {/*
                 * Desktop: the controls card spans both rows, so it starts level
                 * with the preview heading, and the heading is held to the sheet's
                 * on-screen width so its ends line up with the sheet's edges.
                 * Stacked: controls first, then preview.
                 */}
                <div className="grid grid-cols-1 gap-x-6 gap-y-4 lg:grid-cols-[minmax(0,1fr)_22rem] lg:items-start xl:grid-cols-[minmax(0,1fr)_24rem]">
                    {/* Controls: right of the preview on desktop, first when stacked */}
                    <Panel className="order-first flex flex-col lg:order-none lg:col-start-2 lg:row-span-2 lg:row-start-1">
                        <div className="flex-1">
                            <AnimatePresence mode="wait">
                                {step === 'preset' && (
                                    <motion.div
                                        key="preset"
                                        initial={{ opacity: 0, y: 10 }}
                                        animate={{ opacity: 1, y: 0 }}
                                        exit={{ opacity: 0, y: 10 }}
                                        transition={{ duration: 0.2 }}
                                        className="space-y-4"
                                    >
                                        <div className="space-y-2">
                                            <Label>Template name *</Label>
                                            <Input
                                                value={form.data.name}
                                                onChange={(e) =>
                                                    form.setData(
                                                        'name',
                                                        e.target.value,
                                                    )
                                                }
                                                className="rounded-xl"
                                            />
                                            {form.errors.name && (
                                                <p className="text-sm text-destructive">
                                                    {form.errors.name}
                                                </p>
                                            )}
                                        </div>

                                        <div className="flex items-center justify-between rounded-xl border p-4">
                                            <div>
                                                <div className="text-sm font-semibold">
                                                    Default template
                                                </div>
                                                <div className="text-xs text-muted-foreground">
                                                    Make this the default{' '}
                                                    {singularLabel} for this
                                                    company.
                                                </div>
                                            </div>
                                            <Switch
                                                checked={!!form.data.is_default}
                                                onCheckedChange={(v) =>
                                                    form.setData(
                                                        'is_default',
                                                        !!v,
                                                    )
                                                }
                                            />
                                        </div>

                                        <div className="space-y-2">
                                            <Label>Preset</Label>
                                            <div className="grid grid-cols-1 gap-3">
                                                {availablePresets.map((p) => {
                                                    const selected =
                                                        settings.preset ===
                                                        p.id;
                                                    return (
                                                        <button
                                                            type="button"
                                                            key={p.id}
                                                            onClick={() =>
                                                                applyPreset(
                                                                    p.id,
                                                                )
                                                            }
                                                            className={cn(
                                                                'w-full rounded-2xl border p-4 text-left transition',
                                                                'hover:bg-muted/30',
                                                                selected &&
                                                                    'border-foreground/30 bg-muted/40',
                                                            )}
                                                        >
                                                            <div className="flex items-start justify-between gap-2">
                                                                <div>
                                                                    <div className="text-sm font-semibold">
                                                                        {p.name}
                                                                    </div>
                                                                    <div className="mt-1 text-xs text-muted-foreground">
                                                                        {
                                                                            p.description
                                                                        }
                                                                    </div>
                                                                </div>
                                                                <div className="flex shrink-0 items-center gap-2">
                                                                    {isExclusive(
                                                                        p.id,
                                                                    ) && (
                                                                        <Badge
                                                                            variant="secondary"
                                                                            className="rounded-full"
                                                                        >
                                                                            Exclusive
                                                                        </Badge>
                                                                    )}
                                                                    {selected && (
                                                                        <Check className="h-4 w-4 opacity-80" />
                                                                    )}
                                                                </div>
                                                            </div>
                                                        </button>
                                                    );
                                                })}
                                            </div>
                                            {presetError && (
                                                <p className="text-sm text-destructive">
                                                    {presetError}
                                                </p>
                                            )}
                                        </div>
                                    </motion.div>
                                )}

                                {step === 'style' && (
                                    <motion.div
                                        key="style"
                                        initial={{ opacity: 0, y: 10 }}
                                        animate={{ opacity: 1, y: 0 }}
                                        exit={{ opacity: 0, y: 10 }}
                                        transition={{ duration: 0.2 }}
                                        className="space-y-4"
                                    >
                                        <div className="grid grid-cols-2 gap-3">
                                            <div className="space-y-2">
                                                <Label>Primary</Label>
                                                <Input
                                                    type="color"
                                                    value={
                                                        settings.brand.primary
                                                    }
                                                    onChange={(e) =>
                                                        setBrand(
                                                            'primary',
                                                            e.target.value,
                                                        )
                                                    }
                                                    className="h-10 rounded-xl p-1"
                                                />
                                            </div>
                                            <div className="space-y-2">
                                                <Label>Accent</Label>
                                                <Input
                                                    type="color"
                                                    value={
                                                        settings.brand.accent
                                                    }
                                                    onChange={(e) =>
                                                        setBrand(
                                                            'accent',
                                                            e.target.value,
                                                        )
                                                    }
                                                    className="h-10 rounded-xl p-1"
                                                />
                                            </div>
                                        </div>

                                        <div className="space-y-2">
                                            <Label>Header</Label>
                                            <Input
                                                type="color"
                                                value={settings.brand.header}
                                                onChange={(e) =>
                                                    setBrand(
                                                        'header',
                                                        e.target.value,
                                                    )
                                                }
                                                className="h-10 rounded-xl p-1"
                                            />
                                            <p className="text-xs text-muted-foreground">
                                                Background of the document
                                                header band.
                                            </p>
                                        </div>

                                        <div className="space-y-2">
                                            <Label>Font</Label>
                                            <Select
                                                value={settings.brand.font}
                                                onValueChange={(v) =>
                                                    setBrand(
                                                        'font',
                                                        v as TemplateSettings['brand']['font'],
                                                    )
                                                }
                                            >
                                                <SelectTrigger className="rounded-xl">
                                                    <SelectValue />
                                                </SelectTrigger>
                                                <SelectContent>
                                                    <SelectItem value="Inter">
                                                        Inter
                                                    </SelectItem>
                                                    <SelectItem value="Roboto">
                                                        Roboto
                                                    </SelectItem>
                                                    <SelectItem value="Arial">
                                                        Arial
                                                    </SelectItem>
                                                </SelectContent>
                                            </Select>
                                        </div>

                                        <div className="space-y-2">
                                            <Label>Density</Label>
                                            <Select
                                                value={settings.layout.density}
                                                onValueChange={(v) =>
                                                    setLayout(
                                                        'density',
                                                        v as TemplateSettings['layout']['density'],
                                                    )
                                                }
                                            >
                                                <SelectTrigger className="rounded-xl">
                                                    <SelectValue />
                                                </SelectTrigger>
                                                <SelectContent>
                                                    <SelectItem value="compact">
                                                        Compact
                                                    </SelectItem>
                                                    <SelectItem value="normal">
                                                        Normal
                                                    </SelectItem>
                                                    <SelectItem value="airy">
                                                        Airy
                                                    </SelectItem>
                                                </SelectContent>
                                            </Select>
                                        </div>
                                    </motion.div>
                                )}

                                {step === 'layout' && (
                                    <motion.div
                                        key="layout"
                                        initial={{ opacity: 0, y: 10 }}
                                        animate={{ opacity: 1, y: 0 }}
                                        exit={{ opacity: 0, y: 10 }}
                                        transition={{ duration: 0.2 }}
                                        className="space-y-4"
                                    >
                                        <div className="space-y-2">
                                            <Label>Header layout</Label>
                                            <Select
                                                value={settings.layout.header}
                                                onValueChange={(v) =>
                                                    setLayout(
                                                        'header',
                                                        v as TemplateSettings['layout']['header'],
                                                    )
                                                }
                                            >
                                                <SelectTrigger className="rounded-xl">
                                                    <SelectValue />
                                                </SelectTrigger>
                                                <SelectContent>
                                                    <SelectItem value="split">
                                                        Split (logo left, meta
                                                        right)
                                                    </SelectItem>
                                                    <SelectItem value="left">
                                                        Left aligned
                                                    </SelectItem>
                                                    <SelectItem value="center">
                                                        Centered
                                                    </SelectItem>
                                                </SelectContent>
                                            </Select>
                                        </div>

                                        <div className="space-y-2">
                                            <Label>Table style</Label>
                                            <Select
                                                value={settings.layout.table}
                                                onValueChange={(v) =>
                                                    setLayout(
                                                        'table',
                                                        v as TemplateSettings['layout']['table'],
                                                    )
                                                }
                                            >
                                                <SelectTrigger className="rounded-xl">
                                                    <SelectValue />
                                                </SelectTrigger>
                                                <SelectContent>
                                                    <SelectItem value="striped">
                                                        Striped
                                                    </SelectItem>
                                                    <SelectItem value="lined">
                                                        Lined
                                                    </SelectItem>
                                                    <SelectItem value="clean">
                                                        Clean
                                                    </SelectItem>
                                                </SelectContent>
                                            </Select>
                                        </div>

                                        <Separator />

                                        <ColumnEditor
                                            columns={settings.columns}
                                            onChange={setColumns}
                                        />

                                        <Separator />

                                        <SheetEditHint className="hidden md:flex" />

                                        <div className="space-y-3 md:hidden">
                                            <div className="text-sm font-semibold">
                                                Visibility (layout)
                                            </div>

                                            <ToggleRow
                                                label="Show logo"
                                                checked={
                                                    settings.visibility
                                                        .show_logo
                                                }
                                                onChange={(v) =>
                                                    setVisibility(
                                                        'show_logo',
                                                        v,
                                                    )
                                                }
                                            />
                                            <ToggleRow
                                                label="Show client email"
                                                checked={
                                                    settings.visibility
                                                        .show_client_email
                                                }
                                                onChange={(v) =>
                                                    setVisibility(
                                                        'show_client_email',
                                                        v,
                                                    )
                                                }
                                            />
                                            <ToggleRow
                                                label="Show contact person"
                                                checked={
                                                    settings.visibility
                                                        .show_contact_person
                                                }
                                                onChange={(v) =>
                                                    setVisibility(
                                                        'show_contact_person',
                                                        v,
                                                    )
                                                }
                                            />
                                        </div>
                                    </motion.div>
                                )}

                                {step === 'content' && (
                                    <motion.div
                                        key="content"
                                        initial={{ opacity: 0, y: 10 }}
                                        animate={{ opacity: 1, y: 0 }}
                                        exit={{ opacity: 0, y: 10 }}
                                        transition={{ duration: 0.2 }}
                                        className="space-y-4"
                                    >
                                        <SheetEditHint className="hidden md:flex" />

                                        {/* On tablet and up these are edited on the sheet itself */}
                                        <div className="space-y-3 md:hidden">
                                            <div className="text-sm font-semibold">
                                                Content blocks
                                            </div>

                                            <ToggleRow
                                                label="Show notes"
                                                checked={
                                                    settings.visibility
                                                        .show_notes
                                                }
                                                onChange={(v) =>
                                                    setVisibility(
                                                        'show_notes',
                                                        v,
                                                    )
                                                }
                                            />
                                            <ToggleRow
                                                label="Show terms"
                                                checked={
                                                    settings.visibility
                                                        .show_terms
                                                }
                                                onChange={(v) =>
                                                    setVisibility(
                                                        'show_terms',
                                                        v,
                                                    )
                                                }
                                            />
                                            <ToggleRow
                                                label="Show bank details"
                                                checked={
                                                    settings.visibility
                                                        .show_bank_details
                                                }
                                                onChange={(v) =>
                                                    setVisibility(
                                                        'show_bank_details',
                                                        v,
                                                    )
                                                }
                                            />
                                            <ToggleRow
                                                label="Show signature"
                                                checked={
                                                    settings.visibility
                                                        .show_signature
                                                }
                                                onChange={(v) =>
                                                    setVisibility(
                                                        'show_signature',
                                                        v,
                                                    )
                                                }
                                            />
                                        </div>

                                        {settings.visibility
                                            .show_bank_details && (
                                            <div className="space-y-4 md:hidden">
                                                <Separator />

                                                <div className="space-y-3">
                                                    <div>
                                                        <div className="text-sm font-semibold">
                                                            Bank details
                                                        </div>
                                                        <p className="text-xs text-muted-foreground">
                                                            Printed on every
                                                            document that uses
                                                            this template. Blank
                                                            fields are left off.
                                                        </p>
                                                    </div>

                                                    {BANK_FIELDS.map(
                                                        (field) => (
                                                            <div
                                                                key={field.key}
                                                                className="space-y-2"
                                                            >
                                                                <Label
                                                                    htmlFor={`bank-${field.key}`}
                                                                >
                                                                    {
                                                                        field.label
                                                                    }
                                                                </Label>
                                                                <Input
                                                                    id={`bank-${field.key}`}
                                                                    value={
                                                                        settings
                                                                            .bank[
                                                                            field
                                                                                .key
                                                                        ]
                                                                    }
                                                                    onChange={(
                                                                        e,
                                                                    ) =>
                                                                        setBank(
                                                                            field.key,
                                                                            e
                                                                                .target
                                                                                .value,
                                                                        )
                                                                    }
                                                                    maxLength={
                                                                        field.maxLength
                                                                    }
                                                                    className="rounded-xl"
                                                                />
                                                            </div>
                                                        ),
                                                    )}
                                                </div>
                                            </div>
                                        )}

                                        {settings.preset === 'meridian' && (
                                            <>
                                                <Separator />

                                                <div className="space-y-3">
                                                    <div className="text-sm font-semibold">
                                                        Meridian
                                                    </div>

                                                    <ToggleRow
                                                        label="Show QR code"
                                                        checked={
                                                            settings.visibility
                                                                .show_qr
                                                        }
                                                        onChange={(v) =>
                                                            setVisibility(
                                                                'show_qr',
                                                                v,
                                                            )
                                                        }
                                                    />

                                                    <div className="space-y-2">
                                                        <Label>
                                                            QR code link
                                                        </Label>
                                                        <Input
                                                            value={
                                                                settings.content
                                                                    .qr_url
                                                            }
                                                            onChange={(e) =>
                                                                setContent(
                                                                    'qr_url',
                                                                    e.target
                                                                        .value,
                                                                )
                                                            }
                                                            className="rounded-xl"
                                                        />
                                                        <p className="text-xs text-muted-foreground">
                                                            Scanning the code
                                                            opens this link.
                                                            Leave it empty to
                                                            show your logo
                                                            instead.
                                                        </p>
                                                        {(
                                                            form.errors as Record<
                                                                string,
                                                                string
                                                            >
                                                        )[
                                                            'settings.content.qr_url'
                                                        ] && (
                                                            <p className="text-sm text-destructive">
                                                                {
                                                                    (
                                                                        form.errors as Record<
                                                                            string,
                                                                            string
                                                                        >
                                                                    )[
                                                                        'settings.content.qr_url'
                                                                    ]
                                                                }
                                                            </p>
                                                        )}
                                                    </div>

                                                    <div className="space-y-2 md:hidden">
                                                        <Label>Tagline</Label>
                                                        <Input
                                                            value={
                                                                settings.content
                                                                    .tagline
                                                            }
                                                            onChange={(e) =>
                                                                setContent(
                                                                    'tagline',
                                                                    e.target
                                                                        .value,
                                                                )
                                                            }
                                                            className="rounded-xl"
                                                        />
                                                    </div>
                                                </div>
                                            </>
                                        )}

                                        <Separator className="md:hidden" />

                                        <div className="space-y-2 md:hidden">
                                            <Label>Default terms</Label>
                                            <Textarea
                                                value={form.data.terms_html}
                                                onChange={(e) =>
                                                    form.setData(
                                                        'terms_html',
                                                        e.target.value,
                                                    )
                                                }
                                                className="min-h-[120px] rounded-xl"
                                            />
                                        </div>

                                        <div className="space-y-2 md:hidden">
                                            <Label>Footer text</Label>
                                            <Textarea
                                                value={form.data.footer_html}
                                                onChange={(e) =>
                                                    form.setData(
                                                        'footer_html',
                                                        e.target.value,
                                                    )
                                                }
                                                className="min-h-[90px] rounded-xl"
                                            />
                                        </div>
                                    </motion.div>
                                )}

                                {step === 'review' && (
                                    <motion.div
                                        key="review"
                                        initial={{ opacity: 0, y: 10 }}
                                        animate={{ opacity: 1, y: 0 }}
                                        exit={{ opacity: 0, y: 10 }}
                                        transition={{ duration: 0.2 }}
                                        className="space-y-4"
                                    >
                                        <div className="rounded-2xl border p-4">
                                            <div className="text-sm font-semibold">
                                                Summary
                                            </div>

                                            <div className="mt-3 space-y-2 text-sm text-muted-foreground">
                                                <div>
                                                    <span className="font-medium text-foreground">
                                                        Name:
                                                    </span>{' '}
                                                    {form.data.name || '—'}
                                                </div>
                                                <div>
                                                    <span className="font-medium text-foreground">
                                                        Preset:
                                                    </span>{' '}
                                                    {settings.preset}
                                                </div>
                                                <div>
                                                    <span className="font-medium text-foreground">
                                                        Font:
                                                    </span>{' '}
                                                    {settings.brand.font}
                                                </div>
                                                <div>
                                                    <span className="font-medium text-foreground">
                                                        Header:
                                                    </span>{' '}
                                                    {settings.layout.header}
                                                </div>
                                                <div>
                                                    <span className="font-medium text-foreground">
                                                        Table:
                                                    </span>{' '}
                                                    {settings.layout.table}
                                                </div>
                                                <div>
                                                    <span className="font-medium text-foreground">
                                                        Columns:
                                                    </span>{' '}
                                                    {visibleColumns(
                                                        settings.columns,
                                                    )
                                                        .map((c) => c.label)
                                                        .join(' · ')}
                                                </div>
                                                <div>
                                                    <span className="font-medium text-foreground">
                                                        Default:
                                                    </span>{' '}
                                                    {form.data.is_default
                                                        ? 'Yes'
                                                        : 'No'}
                                                </div>
                                            </div>
                                        </div>

                                        <Button
                                            type="button"
                                            className="w-full gap-2 rounded-xl transition-transform hover:scale-[1.02] active:scale-[0.98]"
                                            onClick={save}
                                            disabled={form.processing}
                                        >
                                            {form.processing ? (
                                                <NiloSpinner size={16} />
                                            ) : (
                                                <CheckCircle2 className="h-4 w-4" />
                                            )}
                                            {mode === 'create'
                                                ? 'Save template'
                                                : 'Update template'}
                                        </Button>

                                        {templateError && (
                                            <p className="text-sm text-destructive">
                                                {templateError}
                                            </p>
                                        )}

                                        {presetError && (
                                            <p className="text-sm text-destructive">
                                                {presetError}
                                            </p>
                                        )}
                                    </motion.div>
                                )}
                            </AnimatePresence>
                        </div>

                        <Separator className="my-4" />

                        <div className="flex items-center justify-between">
                            <Button
                                type="button"
                                variant="outline"
                                onClick={goBack}
                                disabled={step === 'preset' || form.processing}
                                className="rounded-xl"
                            >
                                Back
                            </Button>

                            {step !== 'review' && (
                                <Button
                                    type="button"
                                    onClick={goNext}
                                    disabled={form.processing}
                                    className="rounded-xl"
                                >
                                    Next
                                </Button>
                            )}
                        </div>

                        <Separator className="my-4" />

                        <div className="flex flex-col gap-2">
                            <Button
                                type="button"
                                className="w-full gap-2 rounded-xl transition-transform hover:scale-[1.02] active:scale-[0.98]"
                                onClick={save}
                                disabled={form.processing}
                            >
                                {form.processing ? (
                                    <NiloSpinner size={16} />
                                ) : (
                                    <Save className="h-4 w-4" />
                                )}
                                {mode === 'create'
                                    ? 'Save template'
                                    : 'Update template'}
                            </Button>

                            <Button
                                type="button"
                                variant="outline"
                                className="w-full gap-2 rounded-xl"
                                onClick={() => router.visit(module.basePath)}
                            >
                                <ArrowLeft className="h-4 w-4" />
                                Back
                            </Button>
                        </div>
                    </Panel>

                    {/* Live preview: left on desktop. No card behind it, so the sheet sits on the backdrop. */}
                    <div
                        className={cn(
                            SHEET_WIDTH,
                            'flex flex-wrap items-center justify-between gap-2 lg:col-start-1 lg:row-start-1',
                        )}
                    >
                        <div className="flex items-center gap-2 text-white">
                            <Eye className="h-5 w-5 opacity-80" />
                            <div className="text-sm font-semibold">
                                Live preview
                            </div>
                        </div>
                        <div className="flex items-center gap-3">
                            <div className="hidden text-xs text-white/70 sm:block">
                                {sampleLabel}
                            </div>
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                className="gap-1.5 rounded-lg"
                                onClick={() => setGuideOpen(true)}
                            >
                                <Hand className="h-4 w-4" />
                                What does this change?
                            </Button>
                        </div>
                    </div>

                    <div
                        ref={previewRef}
                        className={cn(
                            SHEET_WIDTH,
                            'relative lg:col-start-1 lg:row-start-2',
                        )}
                    >
                        {/* The sheet renders smaller than life on desktop; the guide measures on-screen boxes, so it follows. */}
                        <SheetEditable.Provider value={sheetEditable}>
                            <div className="lg:[zoom:0.8]">
                                {settings.preset === 'meridian' ? (
                                    <A4PreviewMeridian
                                        documentNumberLabel={
                                            documentNumberLabel
                                        }
                                        documentNumberValue={
                                            documentNumberValue
                                        }
                                        documentTitle={documentTitle}
                                        documentType={module.type}
                                        settings={settings}
                                        company={company}
                                        terms={form.data.terms_html}
                                        footer={form.data.footer_html}
                                        edits={sheetEdits}
                                    />
                                ) : (
                                    <A4PreviewPremium
                                        documentNumberLabel={
                                            documentNumberLabel
                                        }
                                        documentNumberValue={
                                            documentNumberValue
                                        }
                                        documentTitle={documentTitle}
                                        documentType={module.type}
                                        settings={settings}
                                        company={company}
                                        terms={form.data.terms_html}
                                        footer={form.data.footer_html}
                                        edits={sheetEdits}
                                    />
                                )}
                            </div>
                        </SheetEditable.Provider>

                        <PreviewGuide
                            containerRef={previewRef}
                            callout={guide}
                            open={guideOpen}
                            onDismiss={() => setGuideOpen(false)}
                            measureKey={`${JSON.stringify(settings)}|${form.data.terms_html}|${form.data.footer_html}`}
                        />
                    </div>
                </div>
            </motion.div>
        </AppLayout>
    );
}

function ToggleRow({
    label,
    checked,
    onChange,
}: {
    label: string;
    checked: boolean;
    onChange: (v: boolean) => void;
}) {
    return (
        <div className="flex items-center justify-between rounded-xl border p-3">
            <div className="text-sm">{label}</div>
            <Switch checked={checked} onCheckedChange={(v) => onChange(!!v)} />
        </div>
    );
}

/**
 * The bank lines on a preview sheet. While the sheet is editable every field
 * shows as "Label: value" with the value typed in place, blanks included, so
 * the user can see what is missing. Otherwise only filled fields print,
 * matching App\Support\BankDetails.
 */
function SheetBankLines({
    bank,
    onChange,
    empty = null,
}: {
    bank: TemplateSettings['bank'];
    onChange: SheetEdits['setBank'];
    /** What to print when no field is filled in. */
    empty?: React.ReactNode;
}) {
    const editable = useSheetEditable();

    if (!editable) {
        const lines = bankLines(bank);

        return lines.length > 0 ? (
            <>
                {lines.map((line) => (
                    <div key={line.label}>
                        {line.label}: {line.value}
                    </div>
                ))}
            </>
        ) : (
            <>{empty}</>
        );
    }

    return (
        <div className="space-y-0.5">
            {BANK_FIELDS.map((field) => (
                <div key={field.key} className="flex items-baseline gap-1">
                    <span className="shrink-0">{field.label}:</span>
                    <SheetText
                        value={bank[field.key]}
                        onChange={(v) => onChange(field.key, v)}
                        label={field.label}
                        placeholder="Add"
                        maxLength={field.maxLength}
                    />
                </div>
            ))}
        </div>
    );
}

/**
 * Premium A4 preview inspired by the reference image:
 * - Dark hero header band
 * - Wave separator
 * - Accent table header + Grand Total bar
 * - Clean blocks for bill-to, notes, terms
 * - Added: bank details (entered in the Content step) + signature controlled by toggles
 * - Added: font family mapping (Inter/Roboto/Arial)
 */
function A4PreviewPremium({
    documentNumberLabel,
    documentNumberValue,
    documentTitle,
    documentType,
    settings,
    company,
    terms,
    footer,
    edits,
}: {
    documentNumberLabel: string;
    documentNumberValue: string;
    documentTitle: string;
    documentType: 'invoice' | 'quotation';
    settings: TemplateSettings;
    company: PreviewCompany;
    terms: string;
    footer: string;
    edits: SheetEdits;
}) {
    const accent = settings.brand.accent;
    const primary = settings.brand.primary;
    const headerColor = settings.brand.header || primary;

    const fontMap: Record<TemplateSettings['brand']['font'], string> = {
        Inter: 'Inter, ui-sans-serif, system-ui, -apple-system, Segoe UI, sans-serif',
        Roboto: 'Roboto, ui-sans-serif, system-ui, -apple-system, Segoe UI, sans-serif',
        Arial: 'Arial, Helvetica, ui-sans-serif, system-ui, sans-serif',
    };
    const fontFamily = fontMap[settings.brand.font] ?? fontMap.Inter;
    const editable = useSheetEditable();

    const items = SAMPLE.document.items.map((it) => ({
        ...it,
        total: it.qty * it.price,
    }));

    const subtotal = items.reduce((a, b) => a + b.total, 0);

    // NOTE: preview math only
    const vat = subtotal * 0.16;
    const grand = subtotal + vat;

    const density = settings.layout.density;
    const pad =
        density === 'compact'
            ? 'px-7 pt-7 pb-7'
            : density === 'airy'
              ? 'px-10 pt-10 pb-10'
              : 'px-8 pt-8 pb-8';

    const table = settings.layout.table;
    const header = settings.layout.header;
    const columns = visibleColumns(settings.columns);
    const isCenter = header === 'center';
    const isStacked = header === 'center' || header === 'left';

    return (
        <div className="flex justify-center">
            <div
                data-region="sheet"
                className="relative w-full max-w-[760px] overflow-hidden rounded-2xl bg-white shadow-xl"
                style={{ fontFamily }}
            >
                {/* ===== HERO HEADER ===== */}
                <div
                    data-region="header"
                    className={cn(
                        'relative text-white',
                        isCenter ? 'text-center' : 'text-left',
                    )}
                    style={{ backgroundColor: headerColor }}
                >
                    <div className={cn(pad, 'relative z-10 pb-16')}>
                        <div
                            className={cn(
                                'flex items-start justify-between gap-6',
                                isStacked && 'flex-col',
                                isCenter && 'items-center',
                                header === 'left' && 'items-start',
                            )}
                        >
                            <div
                                className={cn(
                                    'flex items-center gap-4',
                                    isCenter && 'justify-center',
                                )}
                            >
                                <SheetToggle
                                    shown={settings.visibility.show_logo}
                                    onToggle={(v) =>
                                        edits.setVisibility('show_logo', v)
                                    }
                                    label="logo"
                                    inline
                                    className="shrink-0"
                                >
                                    {company.logo_url ? (
                                        <img
                                            src={company.logo_url}
                                            alt="Logo"
                                            className="h-12 w-12 rounded-xl object-contain"
                                        />
                                    ) : (
                                        <div
                                            className="grid h-12 w-12 place-items-center rounded-xl text-[11px] font-bold"
                                            style={{
                                                backgroundColor: accent,
                                                color: primary,
                                            }}
                                        >
                                            LOGO
                                        </div>
                                    )}
                                </SheetToggle>
                                <div
                                    className={cn(
                                        'min-w-0',
                                        isCenter && 'text-center',
                                    )}
                                >
                                    <div className="text-lg leading-tight font-semibold">
                                        {company.name}
                                    </div>
                                    {company.address && (
                                        <div className="mt-1 text-xs opacity-80">
                                            {company.address}
                                        </div>
                                    )}
                                    {contactLine(company) !== '' && (
                                        <div className="text-xs opacity-80">
                                            {contactLine(company)}
                                        </div>
                                    )}
                                    {company.tpin && (
                                        <div className="text-xs opacity-80">
                                            TPIN: {company.tpin}
                                        </div>
                                    )}
                                </div>
                            </div>

                            <div
                                className={cn(
                                    'shrink-0',
                                    header === 'center' && 'text-center',
                                    header === 'left' && 'text-left',
                                    header === 'split' && 'text-right',
                                )}
                            >
                                <div className="text-3xl font-extrabold tracking-[0.18em]">
                                    {documentTitle}
                                </div>
                                <div className="mt-3 space-y-1 text-xs opacity-80">
                                    <div>
                                        {documentNumberLabel}:{' '}
                                        {documentNumberValue}
                                    </div>
                                    <div>
                                        Date: {SAMPLE.document.issue_date}
                                    </div>
                                    <div>Due: {SAMPLE.document.due_date}</div>
                                </div>
                            </div>
                        </div>
                    </div>

                    {/* wave */}
                    <svg
                        viewBox="0 0 1440 140"
                        className="absolute bottom-0 left-0 w-full"
                        preserveAspectRatio="none"
                    >
                        <path
                            fill="#ffffff"
                            d="M0,96L60,90.7C120,85,240,75,360,74.7C480,75,600,85,720,96C840,107,960,117,1080,117.3C1200,117,1320,107,1380,101.3L1440,96L1440,140L1380,140C1320,140,1200,140,1080,140C960,140,840,140,720,140C600,140,480,140,360,140C240,140,120,140,60,140L0,140Z"
                        />
                    </svg>
                </div>

                {/* ===== BODY ===== */}
                <div className={cn(pad, 'pt-8')}>
                    {/* Bill To + mini summary */}
                    <div className="mb-8 flex flex-col gap-5 sm:flex-row sm:items-start sm:justify-between">
                        <div data-region="client" className="min-w-0">
                            <div
                                className="text-xs font-semibold uppercase"
                                style={{ color: accent }}
                            >
                                To:
                            </div>
                            <div className="mt-1 text-sm font-semibold">
                                {SAMPLE.client.name}
                            </div>
                            <div className="text-xs text-muted-foreground">
                                {SAMPLE.client.address}
                            </div>

                            <SheetToggle
                                shown={settings.visibility.show_client_email}
                                onToggle={(v) =>
                                    edits.setVisibility('show_client_email', v)
                                }
                                label="client email"
                                inline
                                className="text-xs text-muted-foreground"
                            >
                                <div className="text-xs text-muted-foreground">
                                    {SAMPLE.client.email}
                                </div>
                            </SheetToggle>
                            <SheetToggle
                                shown={settings.visibility.show_contact_person}
                                onToggle={(v) =>
                                    edits.setVisibility(
                                        'show_contact_person',
                                        v,
                                    )
                                }
                                label="contact person"
                                inline
                                className="text-xs text-muted-foreground"
                            >
                                <div className="text-xs text-muted-foreground">
                                    Attn: {SAMPLE.client.contact_person}
                                </div>
                            </SheetToggle>
                        </div>

                        <div
                            data-region="totals"
                            className="w-full rounded-xl px-5 py-3 sm:w-[260px]"
                            style={{ backgroundColor: accent + '22' }}
                        >
                            <div className="flex items-center justify-between text-xs text-muted-foreground">
                                <span>Sub Total</span>
                                <span className="font-semibold text-foreground">
                                    {sampleMoney(subtotal)}
                                </span>
                            </div>
                            <div className="mt-2 flex items-center justify-between text-xs text-muted-foreground">
                                <span>VAT (16%)</span>
                                <span className="font-semibold text-foreground">
                                    {sampleMoney(vat)}
                                </span>
                            </div>
                            <div
                                className="mt-3 flex items-center justify-between gap-3 rounded-lg px-3 py-2 text-sm font-bold"
                                style={{
                                    backgroundColor: accent,
                                    color: primary,
                                }}
                            >
                                <span>GRAND TOTAL</span>
                                <span>{sampleMoney(grand)}</span>
                            </div>
                        </div>
                    </div>

                    {/* Items table */}
                    <div
                        data-region="table"
                        className="overflow-hidden rounded-xl border"
                    >
                        <div
                            className="grid gap-2 px-4 py-3 text-xs font-semibold uppercase"
                            style={{
                                backgroundColor: accent,
                                color: primary,
                                gridTemplateColumns: previewGrid(columns),
                            }}
                        >
                            {columns.map((c) => (
                                <div
                                    key={c.key}
                                    className={cn(
                                        isNumericColumn(c) && 'text-right',
                                    )}
                                >
                                    {c.label}
                                </div>
                            ))}
                        </div>

                        {items.map((it, idx) => (
                            <div
                                key={idx}
                                className={cn(
                                    'grid gap-2 px-4 py-3 text-sm',
                                    table === 'lined' && 'border-t',
                                    table === 'striped' &&
                                        idx % 2 === 1 &&
                                        'bg-black/[0.03]',
                                    table === 'clean' &&
                                        'border-t border-black/[0.04]',
                                )}
                                style={{
                                    gridTemplateColumns: previewGrid(columns),
                                }}
                            >
                                {columns.map((c) => (
                                    <div
                                        key={c.key}
                                        className={cn(
                                            'min-w-0',
                                            isNumericColumn(c) && 'text-right',
                                            c.type === 'amount' &&
                                                'font-semibold',
                                        )}
                                    >
                                        {c.type === 'description' ? (
                                            <>
                                                <div className="font-semibold">
                                                    {it.desc}
                                                </div>
                                                <div className="mt-0.5 text-xs text-muted-foreground">
                                                    Contrary to popular belief
                                                    Lorem ipsum simply random.
                                                </div>
                                            </>
                                        ) : (
                                            previewCell(
                                                c,
                                                it,
                                                idx,
                                                formatAmount,
                                            )
                                        )}
                                    </div>
                                ))}
                            </div>
                        ))}
                    </div>

                    {/* Bottom blocks */}
                    <div
                        data-region="blocks"
                        className="mt-10 grid grid-cols-1 gap-4 sm:grid-cols-2"
                    >
                        <div className="space-y-4">
                            <SheetToggle
                                shown={settings.visibility.show_notes}
                                onToggle={(v) =>
                                    edits.setVisibility('show_notes', v)
                                }
                                label="payment info"
                                className="text-muted-foreground"
                            >
                                <div className="rounded-xl border p-4">
                                    <div className="text-xs font-semibold text-muted-foreground uppercase">
                                        Payment Info
                                    </div>
                                    <div className="mt-2 text-sm text-muted-foreground">
                                        Paypal: paypal@company.com <br />
                                        Payment: Visa, Master Card <br />
                                        We accept Cheque
                                    </div>
                                </div>
                            </SheetToggle>

                            <SheetToggle
                                shown={settings.visibility.show_bank_details}
                                onToggle={(v) =>
                                    edits.setVisibility('show_bank_details', v)
                                }
                                label="bank details"
                                className="text-muted-foreground"
                            >
                                <div className="rounded-xl border p-4">
                                    <div className="text-xs font-semibold text-muted-foreground uppercase">
                                        Bank Details
                                    </div>
                                    <div className="mt-2 text-sm text-muted-foreground">
                                        <SheetBankLines
                                            bank={settings.bank}
                                            onChange={edits.setBank}
                                            empty="—"
                                        />
                                    </div>
                                </div>
                            </SheetToggle>

                            <SheetToggle
                                shown={settings.visibility.show_terms}
                                onToggle={(v) =>
                                    edits.setVisibility('show_terms', v)
                                }
                                label="terms"
                                className="text-muted-foreground"
                            >
                                <div className="rounded-xl border p-4">
                                    <div className="text-xs font-semibold text-muted-foreground uppercase">
                                        Terms
                                    </div>
                                    <div className="mt-2 text-sm whitespace-pre-wrap text-muted-foreground">
                                        {editable ? (
                                            <SheetText
                                                value={terms}
                                                onChange={edits.setTerms}
                                                label="Terms"
                                                placeholder="Add payment terms"
                                                multiline
                                            />
                                        ) : (
                                            terms || '—'
                                        )}
                                    </div>
                                </div>
                            </SheetToggle>
                        </div>

                        <div className="rounded-xl border p-4">
                            <div className="text-xs font-semibold text-muted-foreground uppercase">
                                Thank you for your business!
                            </div>
                            <div className="mt-2 text-sm text-muted-foreground">
                                {documentType === 'quotation'
                                    ? 'Thanks for considering this quotation. We are ready to proceed once approved.'
                                    : SAMPLE.document.notes}
                            </div>

                            <SheetToggle
                                shown={settings.visibility.show_signature}
                                onToggle={(v) =>
                                    edits.setVisibility('show_signature', v)
                                }
                                label="signature"
                                className="text-muted-foreground"
                                ghostClassName="mt-6"
                            >
                                <div className="mt-6 flex items-end justify-end">
                                    <div className="text-right">
                                        <div className="text-sm font-semibold">
                                            {SAMPLE.document.signature.name}
                                        </div>
                                        <div className="text-xs text-muted-foreground">
                                            {SAMPLE.document.signature.title}
                                        </div>
                                        <div className="mt-3 text-sm font-semibold italic opacity-70">
                                            {SAMPLE.document.signature.label}
                                        </div>
                                    </div>
                                </div>
                            </SheetToggle>
                        </div>
                    </div>

                    {/* Footer */}
                    <div
                        data-region="footer"
                        className="mt-10 text-center text-xs text-muted-foreground"
                    >
                        {editable ? (
                            <SheetText
                                value={footer}
                                onChange={edits.setFooter}
                                label="Footer text"
                                placeholder="Add a footer line, e.g. your registration number"
                                multiline
                                className="text-center"
                            />
                        ) : (
                            footer || ''
                        )}
                    </div>
                </div>
            </div>
        </div>
    );
}

/** Each column's share of a preview row; mirrors $columnWidths in default.blade.php. */
const PREVIEW_COLUMN_WIDTH: Record<ItemColumn['type'], string> = {
    description: '5fr',
    text: '2fr',
    quantity: '1.3fr',
    unit_price: '2fr',
    amount: '2fr',
};

function previewGrid(columns: ItemColumn[]): string {
    return columns.map((c) => PREVIEW_COLUMN_WIDTH[c.type]).join(' ');
}

function isNumericColumn(column: ItemColumn): boolean {
    return (
        column.type === 'quantity' ||
        column.type === 'unit_price' ||
        column.type === 'amount'
    );
}

/** The sheet's sample totals, in the form the printed one uses. */
const sampleMoney = (n: number): string => `K ${formatAmount(n)}`;

/** A sample line's value in one of the template's columns (not the description). */
function previewCell(
    column: ItemColumn,
    item: { qty: number; price: number; total: number },
    index: number,
    money: (n: number) => string,
): React.ReactNode {
    switch (column.type) {
        case 'quantity':
            return item.qty;
        case 'unit_price':
            return money(item.price);
        case 'amount':
            return money(item.total);
        default:
            return (
                <span className="text-muted-foreground">
                    {column.label} {index + 1}
                </span>
            );
    }
}

/**
 * A stand-in for the QR code in the builder preview. The scannable code is
 * drawn server-side when the document renders; this only has to look like
 * one, so it is a fixed pattern with the three finder squares in place.
 */
function QrPlaceholder({ color }: { color: string }) {
    const size = 21;
    const finder = (x: number, y: number) =>
        x < 7 && y < 7
            ? [0, 6].includes(x) ||
              [0, 6].includes(y) ||
              (x > 1 && x < 5 && y > 1 && y < 5)
            : null;

    const cells: Array<[number, number]> = [];
    for (let y = 0; y < size; y++) {
        for (let x = 0; x < size; x++) {
            const corner =
                finder(x, y) ??
                finder(size - 1 - x, y) ??
                finder(x, size - 1 - y);
            const inFinderZone =
                (x < 8 && y < 8) ||
                (x > size - 9 && y < 8) ||
                (x < 8 && y > size - 9);
            const on = inFinderZone
                ? corner === true
                : (x * 7 + y * 13 + x * y) % 3 === 0;
            if (on) cells.push([x, y]);
        }
    }

    return (
        <svg
            viewBox={`0 0 ${size} ${size}`}
            className="h-full w-full"
            shapeRendering="crispEdges"
        >
            <path
                fill={color}
                d={cells.map(([x, y]) => `M${x} ${y}h1v1h-1z`).join('')}
            />
        </svg>
    );
}

/**
 * Builder preview for the Meridian preset. Mirrors
 * resources/views/invoices/templates/presets/meridian.blade.php.
 */
function A4PreviewMeridian({
    documentNumberLabel,
    documentNumberValue,
    documentTitle,
    documentType,
    settings,
    company,
    terms,
    footer,
    edits,
}: {
    documentNumberLabel: string;
    documentNumberValue: string;
    documentTitle: string;
    documentType: 'invoice' | 'quotation';
    settings: TemplateSettings;
    company: PreviewCompany;
    terms: string;
    footer: string;
    edits: SheetEdits;
}) {
    const ink = settings.brand.primary;
    const accent = settings.brand.accent;
    const panel = settings.brand.header || ink;
    const editable = useSheetEditable();

    const fontMap: Record<TemplateSettings['brand']['font'], string> = {
        Inter: 'Inter, ui-sans-serif, system-ui, -apple-system, Segoe UI, sans-serif',
        Roboto: 'Roboto, ui-sans-serif, system-ui, -apple-system, Segoe UI, sans-serif',
        Arial: 'Arial, Helvetica, ui-sans-serif, system-ui, sans-serif',
    };

    const items = SAMPLE.document.items.map((it) => ({
        ...it,
        total: it.qty * it.price,
    }));
    const subtotal = items.reduce((a, b) => a + b.total, 0);
    const vat = subtotal * 0.16;
    const grand = subtotal + vat;

    const showQr =
        settings.visibility.show_qr && settings.content.qr_url.trim() !== '';
    const website = settings.content.qr_url
        .trim()
        .replace(/^https?:\/\/(www\.)?/, '')
        .replace(/\/$/, '');
    const bank = bankLines(settings.bank);
    const columns = visibleColumns(settings.columns);
    const initials = company.name
        .split(/\s+/)
        .slice(0, 2)
        .map((w) => w[0]?.toUpperCase())
        .join('');
    const table = settings.layout.table;

    return (
        <div className="flex justify-center">
            <div
                data-region="sheet"
                className="relative w-full max-w-[760px] overflow-hidden rounded-2xl bg-[#F1F3F6] px-6 pb-10 text-[11px] shadow-xl sm:px-8"
                style={{ fontFamily: fontMap[settings.brand.font], color: ink }}
            >
                <div className="flex gap-6 pt-6 sm:gap-10">
                    {/* Panel */}
                    <div className="w-[38%] shrink-0">
                        <div
                            data-region="header"
                            className="relative mt-14 rounded-bl-3xl px-5 pt-16 pb-6 text-white"
                            style={{ backgroundColor: panel }}
                        >
                            <div className="absolute -top-14 left-1/2 grid h-24 w-24 -translate-x-1/2 place-items-center rounded-xl bg-white p-2.5 shadow-lg">
                                {showQr ? (
                                    <QrPlaceholder color={panel} />
                                ) : (
                                    <span
                                        className="text-2xl font-extrabold"
                                        style={{ color: panel }}
                                    >
                                        {initials}
                                    </span>
                                )}
                            </div>

                            <div className="font-semibold">Date</div>
                            <div className="mb-3 opacity-85">
                                {SAMPLE.document.issue_date}
                            </div>
                            <div className="font-semibold">
                                {documentType === 'quotation'
                                    ? 'Valid until'
                                    : 'Due'}
                            </div>
                            <div className="mb-3 opacity-85">
                                {SAMPLE.document.due_date}
                            </div>
                            <div className="mb-3 h-px w-6 bg-white/60" />
                            <div data-region="client">
                                <div className="font-semibold">To</div>
                                <div className="opacity-85">
                                    {SAMPLE.client.name}
                                </div>
                                <SheetToggle
                                    shown={
                                        settings.visibility.show_contact_person
                                    }
                                    onToggle={(v) =>
                                        edits.setVisibility(
                                            'show_contact_person',
                                            v,
                                        )
                                    }
                                    label="contact person"
                                    inline
                                >
                                    <div className="opacity-85">
                                        Attn: {SAMPLE.client.contact_person}
                                    </div>
                                </SheetToggle>
                                <div className="opacity-85">
                                    {SAMPLE.client.address}
                                </div>
                                <SheetToggle
                                    shown={
                                        settings.visibility.show_client_email
                                    }
                                    onToggle={(v) =>
                                        edits.setVisibility(
                                            'show_client_email',
                                            v,
                                        )
                                    }
                                    label="client email"
                                    inline
                                    className="mt-2"
                                >
                                    <div className="opacity-85">
                                        {SAMPLE.client.email}
                                    </div>
                                </SheetToggle>
                            </div>
                        </div>
                    </div>

                    {/* Right column */}
                    <div className="min-w-0 flex-1">
                        <div className="flex items-center gap-2">
                            {showQr && (
                                <SheetToggle
                                    shown={settings.visibility.show_logo}
                                    onToggle={(v) =>
                                        edits.setVisibility('show_logo', v)
                                    }
                                    label="logo"
                                    inline
                                    className="shrink-0"
                                >
                                    {company.logo_url ? (
                                        <img
                                            src={company.logo_url}
                                            alt="Logo"
                                            className="h-8 w-8 rounded-md object-contain"
                                        />
                                    ) : (
                                        <div
                                            className="grid h-8 w-8 place-items-center rounded-md text-[9px] font-bold text-white"
                                            style={{ backgroundColor: panel }}
                                        >
                                            LOGO
                                        </div>
                                    )}
                                </SheetToggle>
                            )}
                            <div className="min-w-0 flex-1">
                                <div className="text-sm leading-tight font-bold">
                                    {company.name}
                                </div>
                                {editable ? (
                                    <div
                                        className="text-[10px] font-semibold"
                                        style={{ color: accent }}
                                    >
                                        <SheetText
                                            value={settings.content.tagline}
                                            onChange={edits.setTagline}
                                            label="Tagline"
                                            placeholder="Add a tagline"
                                        />
                                    </div>
                                ) : (
                                    settings.content.tagline.trim() !== '' && (
                                        <div
                                            className="text-[10px] font-semibold"
                                            style={{ color: accent }}
                                        >
                                            {settings.content.tagline}
                                        </div>
                                    )
                                )}
                            </div>
                        </div>

                        <div className="mt-8 text-[32px] leading-none font-extrabold tracking-tight sm:text-4xl">
                            {documentTitle}
                            <span style={{ color: accent }}>.</span>
                        </div>
                        <div className="mt-2 text-xs text-muted-foreground">
                            Smart Invoice Integration
                        </div>

                        <div className="mt-5 grid grid-cols-2 divide-x rounded-md bg-white py-3 text-center">
                            <div>
                                <div className="text-[10px] text-muted-foreground">
                                    {documentNumberLabel}
                                </div>
                                <div className="text-xs font-bold">
                                    {documentNumberValue}
                                </div>
                            </div>
                            <div>
                                <div className="text-[10px] text-muted-foreground">
                                    Amount
                                </div>
                                <div className="text-xs font-bold">
                                    {sampleMoney(grand)}
                                </div>
                            </div>
                        </div>

                        <div className="mt-5 flex gap-4">
                            <div className="w-14 shrink-0 font-bold">
                                From
                                <div
                                    className="mt-1 h-0.5 w-4"
                                    style={{ backgroundColor: accent }}
                                />
                            </div>
                            <div className="text-muted-foreground">
                                {company.name}
                                {company.address && (
                                    <>
                                        <br />
                                        {company.address}
                                    </>
                                )}
                                {company.tpin && (
                                    <>
                                        <br />
                                        TPIN: {company.tpin}
                                    </>
                                )}
                            </div>
                        </div>
                    </div>
                </div>

                {/* Items */}
                <div
                    data-region="table"
                    className="mt-8 overflow-hidden rounded-md bg-white"
                >
                    <div
                        className="grid gap-2 px-6 py-3 font-semibold text-white"
                        style={{
                            backgroundColor: panel,
                            gridTemplateColumns: previewGrid(columns),
                        }}
                    >
                        {columns.map((c) => (
                            <div
                                key={c.key}
                                className={cn(
                                    c.type === 'quantity' && 'text-center',
                                    (c.type === 'unit_price' ||
                                        c.type === 'amount') &&
                                        'text-right',
                                )}
                            >
                                {c.label}
                            </div>
                        ))}
                    </div>
                    {items.map((it, idx) => (
                        <div
                            key={idx}
                            className={cn(
                                'grid gap-2 px-6 py-3',
                                table === 'lined' && idx > 0 && 'border-t',
                                table === 'striped' &&
                                    idx % 2 === 1 &&
                                    'bg-black/[0.02]',
                            )}
                            style={{
                                gridTemplateColumns: previewGrid(columns),
                            }}
                        >
                            {columns.map((c) => (
                                <div
                                    key={c.key}
                                    className={cn(
                                        'min-w-0',
                                        c.type === 'quantity' && 'text-center',
                                        (c.type === 'unit_price' ||
                                            c.type === 'amount') &&
                                            'text-right',
                                        c.type === 'amount' && 'font-semibold',
                                    )}
                                >
                                    {c.type === 'description'
                                        ? it.desc
                                        : previewCell(c, it, idx, sampleMoney)}
                                </div>
                            ))}
                        </div>
                    ))}
                    <div data-region="totals" className="mx-6 border-t py-4">
                        <div className="ml-auto w-1/2 space-y-1.5">
                            <div className="flex justify-between">
                                <span className="font-semibold">Subtotal</span>
                                <span>{sampleMoney(subtotal)}</span>
                            </div>
                            <div className="flex justify-between">
                                <span className="font-semibold">VAT (16%)</span>
                                <span>{sampleMoney(vat)}</span>
                            </div>
                            <div
                                className="flex justify-between border-t pt-2 text-sm font-extrabold"
                                style={{ color: panel }}
                            >
                                <span>Total</span>
                                <span>{sampleMoney(grand)}</span>
                            </div>
                        </div>
                    </div>
                </div>

                {/* Footer blocks */}
                <div
                    data-region="blocks"
                    className="mt-6 grid grid-cols-2 gap-6 px-6"
                >
                    <div className="space-y-3 text-muted-foreground">
                        {(editable || terms.trim() !== '') && (
                            <SheetToggle
                                shown={settings.visibility.show_terms}
                                onToggle={(v) =>
                                    edits.setVisibility('show_terms', v)
                                }
                                label="terms"
                            >
                                <div className="mb-1 font-semibold text-foreground">
                                    Terms
                                </div>
                                <div className="whitespace-pre-wrap">
                                    {editable ? (
                                        <SheetText
                                            value={terms}
                                            onChange={edits.setTerms}
                                            label="Terms"
                                            placeholder="Add payment terms"
                                            multiline
                                        />
                                    ) : (
                                        terms
                                    )}
                                </div>
                            </SheetToggle>
                        )}
                        {(editable || bank.length > 0) && (
                            <SheetToggle
                                shown={settings.visibility.show_bank_details}
                                onToggle={(v) =>
                                    edits.setVisibility('show_bank_details', v)
                                }
                                label="payment details"
                            >
                                <div className="mb-1 font-semibold text-foreground">
                                    Payment details
                                </div>
                                <SheetBankLines
                                    bank={settings.bank}
                                    onChange={edits.setBank}
                                />
                            </SheetToggle>
                        )}
                    </div>
                    <div className="space-y-2.5">
                        {[
                            ['Email', company.email],
                            ['Phone', company.phone],
                            ['Website', website],
                        ]
                            .filter(([, v]) => v)
                            .map(([label, value]) => (
                                <div
                                    key={label}
                                    className="flex items-center gap-2.5"
                                >
                                    <div
                                        className="h-6 w-6 shrink-0 rounded-md"
                                        style={{ backgroundColor: panel }}
                                    />
                                    <div className="leading-tight text-muted-foreground">
                                        <div className="font-semibold text-foreground">
                                            {label}
                                        </div>
                                        {value}
                                    </div>
                                </div>
                            ))}
                    </div>
                </div>

                <SheetToggle
                    shown={settings.visibility.show_signature}
                    onToggle={(v) => edits.setVisibility('show_signature', v)}
                    label="signature lines"
                    className="text-muted-foreground"
                    ghostClassName="mt-8"
                >
                    <div
                        data-region="blocks"
                        className="mt-8 grid grid-cols-2 gap-6 px-6 text-muted-foreground"
                    >
                        <div className="border-t pt-2">
                            <div className="font-semibold text-foreground">
                                {company.name}
                            </div>
                            Authorised signatory
                        </div>
                        <div className="border-t pt-2">
                            <div className="font-semibold text-foreground">
                                Accepted by
                            </div>
                            Name, signature &amp; date
                        </div>
                    </div>
                </SheetToggle>

                {(editable || footer) && (
                    <div
                        data-region="footer"
                        className="mt-6 px-6 text-center text-muted-foreground"
                    >
                        {editable ? (
                            <SheetText
                                value={footer}
                                onChange={edits.setFooter}
                                label="Footer text"
                                placeholder="Add a footer line, e.g. your registration number"
                                multiline
                                className="text-center"
                            />
                        ) : (
                            footer
                        )}
                    </div>
                )}

                <div className="absolute inset-x-0 bottom-0 flex h-1.5">
                    <div
                        className="flex-[78]"
                        style={{ backgroundColor: panel }}
                    />
                    <div
                        className="flex-[22]"
                        style={{ backgroundColor: accent }}
                    />
                </div>
            </div>
        </div>
    );
}
