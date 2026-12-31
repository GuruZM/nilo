// resources/js/Pages/Dashboard.tsx
import { Head, Link, usePage, useRemember } from '@inertiajs/react';
import {
    AlertTriangle,
    BarChart3,
    Building2,
    CalendarDays,
    ChevronLeft,
    ChevronRight,
    ChevronsRight,
    Clock3,
    Coins,
    Factory,
    Files,
    PieChart as PieChartIcon,
    Plus,
    Settings,
    ShoppingCart,
    TrendingUp,
    Users,
    Wallet,
    X,
} from 'lucide-react';
import * as React from 'react';
import {
    Area,
    AreaChart,
    CartesianGrid,
    Cell,
    Legend,
    Line,
    LineChart,
    Pie,
    PieChart,
    ResponsiveContainer,
    Tooltip,
    XAxis,
    YAxis,
} from 'recharts';

import {
    documentNavItems,
    settingsSectionItems,
} from '@/components/app-sidebar';
import { resolveHref } from '@/components/nav-main';
import AppLayout from '@/layouts/app-layout';
import { toast } from '@/lib/toast';
import { dashboard } from '@/routes';
import { type BreadcrumbItem, type SharedData } from '@/types/index.d';

import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';

import {
    Chip,
    IconButton,
    InitialsAvatar,
    Panel,
    PanelHeader,
    Ring,
    SoftTile,
    StatTile,
    StatusPill,
} from '@/components/dashboard/primitives';
import { FxNote, type FxMeta } from '@/components/fx-note';
import {
    formatMoneyText,
    useActiveCurrency,
    useMoney,
} from '@/components/money';
import { formatAmount } from '@/lib/money';
import { cn } from '@/lib/utils';

type DashboardStats = {
    total_invoices: number;
    client_count: number;

    paid_count: number;
    pending_count: number;

    paid_revenue: number;
    pending_revenue: number;

    overdue_revenue: number;
    due_in_7_revenue: number;

    currency_code?: string | null;
    precision?: number | null;
};

type Charts = {
    paid_vs_pending: {
        labels: string[];
        counts: number[];
        revenue: number[];
    };
    monthly_trend: {
        labels: string[];
        paid: number[];
        pending: number[];
    };
    stat_series: {
        labels: string[];
        paid: number[];
        pending: number[];
        overdue: number[];
        clients: number[];
    };
};

type CalendarEvent = {
    id: number;
    title: string;
    date: string; // YYYY-MM-DD
    status: 'paid' | 'pending' | string;
    amount: number;
    currency_code: string;
    url: string;
};

type ModuleCounts = {
    companies: number;
    clients: number;
    suppliers: number;
    /** Keyed by each register's URL slug, e.g. `credit-notes`. */
    documents: Record<string, number>;
};

type TopClient = {
    client_id: number;
    name: string;
    pending_total: number;
};

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Dashboard', href: dashboard().url },
];

// Paid = deep brand blue, Pending = light brand blue (matches the hero palette)
const PIE_COLORS = ['#1a56db', '#8db4ff'];
const CHART_PAID = '#1a56db';
const CHART_PENDING = '#8db4ff';
const STAT_AMBER = '#d97706';
const STAT_ROSE = '#e11d48';

/** Softened recharts tooltip so it matches the borderless card language. */
const TOOLTIP_STYLE = {
    borderRadius: 14,
    border: 'none',
    boxShadow: '0 12px 32px -12px rgb(16 24 40 / 0.24)',
    fontSize: 12,
    padding: '8px 12px',
} as const;

const LEGEND_STYLE = { fontSize: 11 } as const;

const MONTH_NAMES = [
    'January',
    'February',
    'March',
    'April',
    'May',
    'June',
    'July',
    'August',
    'September',
    'October',
    'November',
    'December',
];

function monthLabel(year: number, month: number): string {
    return `${MONTH_NAMES[month - 1] ?? ''} ${year}`;
}

/**
 * Calendar cells are only ~40px wide once the dashboard is pinned to one
 * viewport, so amounts are abbreviated and the currency code is dropped.
 */
function compactAmount(n: number): string {
    if (!Number.isFinite(n)) {
        return '0';
    }
    if (Math.abs(n) >= 1_000_000) {
        return `${formatAmount(n / 1_000_000, 1)}m`;
    }
    if (Math.abs(n) >= 1_000) {
        return `${formatAmount(n / 1_000, 1)}k`;
    }
    return String(Math.round(n));
}

/** Chart axis figures: whole amounts in full until they outgrow the axis. */
function axisAmount(n: number): string {
    return Math.abs(n) >= 10_000_000
        ? compactAmount(n)
        : formatAmount(n, Number.isInteger(n) ? 0 : 2);
}

export default function Dashboard() {
    const page = usePage<
        SharedData & {
            company: { id: number; name: string } | null;
            stats: DashboardStats | null;
            charts: Charts | null;
            calendar: CalendarEvent[];
            top_clients: TopClient[];
            fx: FxMeta | null;
            modules: ModuleCounts | null;
        }
    >();
    const { company, stats, charts, calendar, top_clients, fx, modules } =
        page.props;

    // Show the welcome toast after a user verifies their email.
    React.useEffect(() => {
        const success = page.props?.flash?.success;

        if (success) {
            toast.success(success);
        }
    }, [page.props?.flash?.success]);

    // ---------------------------
    // Currency + formatting
    // ---------------------------
    /**
     * The server states which currency it converted the figures into. With no
     * company yet there are no figures to convert, so fall back to the currency
     * the user picked in the switcher rather than to a hardcoded default.
     */
    const activeCurrency = useActiveCurrency();

    const baseCurrency = stats?.currency_code ?? activeCurrency.code;
    const precision = Number.isFinite(Number(stats?.precision))
        ? Number(stats?.precision)
        : Number.isFinite(Number(activeCurrency.precision))
          ? Number(activeCurrency.precision)
          : 2;

    const currency = React.useMemo(
        () => ({ code: baseCurrency, precision }),
        [baseCurrency, precision],
    );

    /**
     * Plain string form, for chart internals (tooltips) that render into SVG
     * and cannot take markup.
     */
    const moneyText = React.useCallback(
        (n: number, code?: string) =>
            formatMoneyText(n, { ...currency, code: code ?? currency.code }),
        [currency],
    );

    /** Markup form — figure plus superscript currency code. */
    const money = useMoney(currency);

    // ---------------------------
    // Charts prep
    // ---------------------------
    const paidPendingPie = React.useMemo(() => {
        if (!charts?.paid_vs_pending) return [];
        return charts.paid_vs_pending.labels.map((name, idx) => ({
            name,
            value: charts.paid_vs_pending.counts[idx] ?? 0,
            revenue: charts.paid_vs_pending.revenue[idx] ?? 0,
        }));
    }, [charts?.paid_vs_pending]);

    const monthlyTrend = React.useMemo(() => {
        if (!charts?.monthly_trend) return [];
        return charts.monthly_trend.labels.map((label, idx) => ({
            name: label,
            paid: charts.monthly_trend.paid[idx] ?? 0,
            pending: charts.monthly_trend.pending[idx] ?? 0,
        }));
    }, [charts?.monthly_trend]);

    // ---------------------------
    // Calendar month grid + drawer
    // ---------------------------
    const todayIso = React.useMemo(
        () => new Date().toISOString().slice(0, 10),
        [],
    );

    const monthKey = (d: Date) =>
        `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}`;

    const [calMonth, setCalMonth] = React.useState(() => monthKey(new Date()));
    const [selectedDay, setSelectedDay] = React.useState<string | null>(null);

    const monthDays = React.useMemo(() => {
        const [y, m] = calMonth.split('-').map(Number);
        const first = new Date(y, m - 1, 1);
        const last = new Date(y, m, 0);

        // start from Monday
        const start = new Date(first);
        const day = start.getDay();
        const shift = day === 0 ? 6 : day - 1;
        start.setDate(start.getDate() - shift);

        const days: { date: Date; iso: string }[] = [];
        const cursor = new Date(start);

        while (cursor <= last || cursor.getDay() !== 1) {
            const iso = cursor.toISOString().slice(0, 10);
            days.push({ date: new Date(cursor), iso });
            cursor.setDate(cursor.getDate() + 1);
            if (days.length > 42) break;
        }

        return days;
    }, [calMonth]);

    const eventsByDate = React.useMemo(() => {
        const map = new Map<string, CalendarEvent[]>();
        (calendar ?? []).forEach((ev) => {
            if (!map.has(ev.date)) map.set(ev.date, []);
            map.get(ev.date)!.push(ev);
        });

        for (const [k, arr] of map) {
            arr.sort((a, b) => {
                if (a.status !== b.status)
                    return a.status === 'pending' ? -1 : 1;
                return (b.amount ?? 0) - (a.amount ?? 0);
            });
            map.set(k, arr);
        }
        return map;
    }, [calendar]);

    const goMonth = (dir: -1 | 1) => {
        const [y, m] = calMonth.split('-').map(Number);
        const d = new Date(y, m - 1, 1);
        d.setMonth(d.getMonth() + dir);
        setCalMonth(monthKey(d));
        setSelectedDay(null);
    };

    const selectedEvents = React.useMemo(() => {
        if (!selectedDay) return [];
        return eventsByDate.get(selectedDay) ?? [];
    }, [selectedDay, eventsByDate]);

    const [openModule, setOpenModule] = useRemember<ModuleKey | null>(
        null,
        'dashboard-open-module',
    );

    const documentTotal = Object.values(modules?.documents ?? {}).reduce(
        (sum, count) => sum + count,
        0,
    );

    const tiles: ModuleTileSpec[] = [
        {
            key: 'insights',
            title: 'Insights',
            icon: BarChart3,
            badge: money(stats?.pending_revenue ?? 0),
        },
        {
            key: 'documents',
            title: 'Documents',
            icon: Files,
            badge: documentTotal.toLocaleString(),
        },
        {
            key: 'clients',
            title: 'Clients',
            icon: Users,
            badge: (modules?.clients ?? 0).toLocaleString(),
        },
        {
            key: 'suppliers',
            title: 'Suppliers',
            icon: Factory,
            badge: (modules?.suppliers ?? 0).toLocaleString(),
        },
        {
            key: 'companies',
            title: 'Companies',
            icon: Building2,
            badge: (modules?.companies ?? 0).toLocaleString(),
        },
        {
            key: 'settings',
            title: 'Settings',
            icon: Settings,
        },
    ];

    const openTile = tiles.find((tile) => tile.key === openModule) ?? null;

    /**
     * On a phone the posters run off the right edge. The hint shows only while
     * there is more row to reveal, so it disappears on wide screens and once
     * the user has swiped to the end.
     */
    const posterRowRef = React.useRef<HTMLDivElement>(null);
    const [showSwipeHint, setShowSwipeHint] = React.useState(false);

    const updateSwipeHint = React.useCallback(() => {
        const row = posterRowRef.current;

        if (!row) {
            return;
        }

        setShowSwipeHint(
            row.scrollLeft + row.clientWidth < row.scrollWidth - 8,
        );
    }, []);

    React.useEffect(() => {
        updateSwipeHint();
        window.addEventListener('resize', updateSwipeHint);

        return () => window.removeEventListener('resize', updateSwipeHint);
    }, [updateSwipeHint]);

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Dashboard" />

            {/*
                The dashboard opens as a banner and a shelf of module posters,
                nothing else. Tapping a poster unfolds its options and figures
                underneath, so the charts come into view only for someone who
                asked for them.
             */}
            <div className="flex w-full flex-col gap-6 pb-3">
                <DashboardHero company={company} stats={stats} money={money} />

                <section aria-label="Modules" className="flex flex-col gap-3">
                    <div className="flex items-center justify-between gap-3 px-1">
                        <h2 className="text-lg font-semibold tracking-tight md:text-xl">
                            Your workspace
                        </h2>
                        {showSwipeHint ? (
                            <span
                                aria-hidden
                                className="inline-flex h-7 items-center gap-1 rounded-full bg-card px-3 text-xs font-medium text-muted-foreground shadow-[0_1px_2px_0_rgb(11_29_56/0.04),0_8px_20px_-14px_rgb(11_29_56/0.25)] duration-200 animate-in fade-in-0 dark:shadow-none dark:ring-1 dark:ring-white/10"
                            >
                                Swipe
                                <ChevronsRight className="size-3.5 motion-safe:animate-nudge" />
                            </span>
                        ) : null}
                    </div>
                    <div
                        ref={posterRowRef}
                        onScroll={updateSwipeHint}
                        className="-mx-1 -mb-5 flex snap-x snap-mandatory scroll-px-1 gap-3 overflow-x-auto px-1 pt-2 pb-8 [scrollbar-width:none] md:snap-none md:gap-4"
                    >
                        {tiles.map((tile) => (
                            <ModulePoster
                                key={tile.key}
                                tile={tile}
                                isOpen={tile.key === openModule}
                                onToggle={() =>
                                    setOpenModule(
                                        tile.key === openModule
                                            ? null
                                            : tile.key,
                                    )
                                }
                            />
                        ))}
                    </div>
                </section>

                {openTile ? (
                    <ModuleDetail
                        tile={openTile}
                        onClose={() => setOpenModule(null)}
                    >
                        {openTile.key === 'insights' ? (
                            <div className="flex flex-col gap-4">
                                <StatsGrid
                                    stats={stats}
                                    money={money}
                                    statSeries={charts?.stat_series}
                                />

                                <FxNote fx={fx} />

                                <div className="grid grid-cols-1 gap-4 lg:h-[560px] lg:grid-cols-12">
                                    <div className="flex flex-col gap-4 lg:col-span-7 lg:min-h-0">
                                        <PaidPendingCard
                                            paidPendingPie={paidPendingPie}
                                            stats={stats}
                                            money={money}
                                            moneyText={moneyText}
                                        />

                                        <MonthlyTrendCard
                                            monthlyTrend={monthlyTrend}
                                            moneyText={moneyText}
                                        />
                                    </div>

                                    <div className="flex flex-col lg:col-span-5 lg:min-h-0">
                                        <CalendarCard
                                            calMonth={calMonth}
                                            goMonth={goMonth}
                                            monthDays={monthDays}
                                            eventsByDate={eventsByDate}
                                            selectedDay={selectedDay}
                                            setSelectedDay={setSelectedDay}
                                            selectedEvents={selectedEvents}
                                            money={money}
                                            todayIso={todayIso}
                                        />
                                    </div>
                                </div>
                            </div>
                        ) : null}

                        {openTile.key === 'documents' ? (
                            <DocumentsDetail counts={modules?.documents} />
                        ) : null}

                        {openTile.key === 'clients' ? (
                            <div className="grid grid-cols-1 gap-4 lg:grid-cols-12">
                                <OptionsPanel
                                    stacked
                                    className="lg:col-span-5 lg:self-start"
                                    options={[
                                        {
                                            title: 'All clients',
                                            href: '/clients',
                                            icon: Users,
                                            count: modules?.clients ?? 0,
                                        },
                                        {
                                            title: 'Add a client',
                                            href: '/clients/create',
                                            icon: Plus,
                                        },
                                    ]}
                                />
                                <TopClientsCard
                                    className="lg:col-span-7"
                                    topClients={top_clients ?? []}
                                    money={money}
                                />
                            </div>
                        ) : null}

                        {openTile.key === 'suppliers' ? (
                            <OptionsPanel
                                options={[
                                    {
                                        title: 'All suppliers',
                                        href: '/suppliers',
                                        icon: Factory,
                                        count: modules?.suppliers ?? 0,
                                    },
                                    {
                                        title: 'Purchase orders',
                                        href: '/purchase-orders',
                                        icon: ShoppingCart,
                                        count:
                                            modules?.documents?.[
                                                'purchase-orders'
                                            ] ?? 0,
                                    },
                                    {
                                        title: 'New purchase order',
                                        href: '/purchase-orders/create',
                                        icon: Plus,
                                    },
                                ]}
                            />
                        ) : null}

                        {openTile.key === 'companies' ? (
                            <OptionsPanel
                                options={[
                                    {
                                        title: company
                                            ? company.name
                                            : 'No company yet',
                                        href: '/companies',
                                        icon: Building2,
                                        badge: company ? 'Active' : undefined,
                                    },
                                    {
                                        title: 'All companies',
                                        href: '/companies',
                                        icon: Building2,
                                        count: modules?.companies ?? 0,
                                    },
                                    {
                                        title: 'Currencies',
                                        href: '/settings/currencies',
                                        icon: Coins,
                                    },
                                ]}
                            />
                        ) : null}

                        {openTile.key === 'settings' ? (
                            <OptionsPanel
                                options={settingsSectionItems.map((item) => ({
                                    title: item.title,
                                    href: resolveHref(item.href),
                                    icon: item.icon ?? Settings,
                                }))}
                            />
                        ) : null}
                    </ModuleDetail>
                ) : null}
            </div>
        </AppLayout>
    );
}

/* -----------------------------------------
   Hero
------------------------------------------ */
const heroPillClass =
    'inline-flex h-7 items-center justify-center gap-1.5 rounded-full px-3 text-xs font-semibold transition focus-visible:ring-2 focus-visible:ring-brand-400 focus-visible:ring-offset-2 focus-visible:ring-offset-card focus-visible:outline-none';

/**
 * The top of the dashboard: the navy band that carries the top bar down, with
 * a white panel laid over its lower edge holding the company, the three
 * figures that matter most, and the everyday actions. The greeting lives in
 * the footer.
 */
function DashboardHero({
    company,
    stats,
    money,
}: {
    company: { id: number; name: string } | null;
    stats: DashboardStats | null;
    money: (n: number, code?: string) => React.ReactNode;
}) {
    const figures = [
        { label: 'Outstanding', value: stats?.pending_revenue ?? 0 },
        { label: 'Overdue', value: stats?.overdue_revenue ?? 0 },
        { label: 'Paid', value: stats?.paid_revenue ?? 0 },
    ];

    return (
        <section className="relative pt-1">
            <div
                aria-hidden
                className="absolute top-0 right-[calc(var(--page-gutter)*-1)] left-[calc(var(--page-gutter)*-1)] h-1/2 rounded-b-[2rem] bg-brand-900"
            />
            <div className="relative rounded-3xl bg-card text-card-foreground shadow-[0_1px_2px_0_rgb(11_29_56/0.04),0_16px_36px_-18px_rgb(11_29_56/0.28)] dark:shadow-none dark:ring-1 dark:ring-white/10">
                <div className="flex flex-col gap-5 p-5 sm:p-7">
                    <h1 className="text-2xl leading-tight font-extrabold tracking-tight text-balance sm:text-3xl">
                        {company?.name ?? 'Dashboard'}
                    </h1>

                    <dl className="flex flex-wrap gap-x-8 gap-y-3">
                        {figures.map((figure) => (
                            <div key={figure.label}>
                                <dt className="text-xs text-muted-foreground">
                                    {figure.label}
                                </dt>
                                <dd className="text-lg font-semibold tabular-nums sm:text-xl">
                                    {money(figure.value)}
                                </dd>
                            </div>
                        ))}
                    </dl>

                    <div className="flex flex-wrap items-center gap-3">
                        <Link
                            href="/invoices/create"
                            className={cn(
                                heroPillClass,
                                'bg-brand text-brand-foreground shadow-[0_6px_16px_-6px_rgb(11_29_56/0.45)] hover:bg-brand-700 dark:bg-brand-500 dark:hover:bg-brand-400',
                            )}
                        >
                            <Plus aria-hidden className="size-3.5" />
                            New invoice
                        </Link>
                        <Link
                            href="/quotations/create"
                            className={cn(
                                heroPillClass,
                                'bg-brand-50 text-brand-900 hover:bg-brand-100 dark:bg-white/10 dark:text-white dark:hover:bg-white/15',
                            )}
                        >
                            New quotation
                        </Link>
                    </div>
                </div>
            </div>
        </section>
    );
}

/* -----------------------------------------
   Module posters
------------------------------------------ */
type ModuleKey =
    | 'insights'
    | 'documents'
    | 'clients'
    | 'suppliers'
    | 'companies'
    | 'settings';

type ModuleTileSpec = {
    key: ModuleKey;
    title: string;
    icon: React.ComponentType<{ className?: string; strokeWidth?: number }>;
    /** A count or figure flagged on the poster, like a box-set's episode count. */
    badge?: React.ReactNode;
};

/**
 * A module as a navy card: its icon in white beside the name, with the count
 * under the name. Cards share out the row and lift forward on hover; the open
 * one turns the secondary orange, with navy text so it stays legible.
 */
function ModulePoster({
    tile,
    isOpen,
    onToggle,
}: {
    tile: ModuleTileSpec;
    isOpen: boolean;
    onToggle: () => void;
}) {
    return (
        <button
            type="button"
            onClick={onToggle}
            aria-expanded={isOpen}
            aria-controls="dashboard-module-detail"
            className="group max-w-56 min-w-36 shrink-0 grow basis-0 cursor-pointer snap-start rounded-2xl text-left focus-visible:outline-none"
        >
            <div
                className={cn(
                    'dark relative flex h-20 items-center gap-3 overflow-hidden rounded-2xl px-4 text-foreground ring-1',
                    'transition duration-300 ease-out will-change-transform group-hover:shadow-lg group-hover:shadow-black/40 motion-safe:group-hover:scale-[1.03] motion-safe:group-focus-visible:scale-[1.03]',
                    isOpen
                        ? 'bg-orange-400 shadow-lg shadow-orange-900/25 ring-orange-300'
                        : 'bg-brand-900 ring-white/10 group-hover:ring-white/30 group-focus-visible:ring-2 group-focus-visible:ring-white',
                )}
            >
                <tile.icon
                    aria-hidden
                    strokeWidth={1.5}
                    className={cn(
                        'size-6 shrink-0',
                        isOpen ? 'text-brand-900' : 'text-white',
                    )}
                />
                <div className="min-w-0">
                    <p
                        className={cn(
                            'truncate text-sm leading-tight font-bold tracking-tight',
                            isOpen ? 'text-brand-900' : 'text-white',
                        )}
                    >
                        {tile.title}
                    </p>
                    {tile.badge !== undefined ? (
                        <p
                            className={cn(
                                'mt-0.5 truncate text-xs tabular-nums',
                                isOpen ? 'text-brand-900/75' : 'text-white/70',
                            )}
                        >
                            {tile.badge}
                        </p>
                    ) : null}
                </div>
            </div>
        </button>
    );
}

/** The unfolded area under the tiles: a heading row, then the module's own content. */
function ModuleDetail({
    tile,
    onClose,
    children,
}: {
    tile: ModuleTileSpec;
    onClose: () => void;
    children: React.ReactNode;
}) {
    const ref = React.useRef<HTMLElement>(null);

    // On a phone the tiles fill the screen, so bring the opened section up.
    React.useEffect(() => {
        ref.current?.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    }, [tile.key]);

    return (
        <section
            ref={ref}
            key={tile.key}
            id="dashboard-module-detail"
            aria-label={tile.title}
            className="flex scroll-mt-24 flex-col gap-3 duration-200 ease-out animate-in fade-in-0 slide-in-from-top-2 motion-reduce:animate-none"
        >
            <div className="flex items-center justify-between gap-2 px-1">
                <h2 className="text-base font-semibold">{tile.title}</h2>
                <IconButton label={`Close ${tile.title}`} onClick={onClose}>
                    <X className="h-4 w-4" />
                </IconButton>
            </div>
            {children}
        </section>
    );
}

type ModuleOption = {
    title: string;
    href: string;
    icon: React.ComponentType<{ className?: string }>;
    count?: number;
    badge?: string;
    /** Secondary "new" action shown as a round plus beside the option. */
    createHref?: string;
};

function OptionsPanel({
    options,
    className,
    stacked = false,
}: {
    options: ModuleOption[];
    className?: string;
    /** One option per row, for panels that share their row with another card. */
    stacked?: boolean;
}) {
    return (
        <Panel className={className}>
            <ul
                className={cn(
                    'grid grid-cols-1 gap-2',
                    !stacked && 'sm:grid-cols-2 lg:grid-cols-3',
                )}
            >
                {options.map((option) => (
                    <li key={option.title} className="flex items-center gap-2">
                        <Link
                            href={option.href}
                            prefetch
                            className="group flex min-w-0 flex-1 items-center gap-3 rounded-full bg-muted/50 py-2 pr-4 pl-2 transition-colors hover:bg-brand-50 dark:bg-white/5 dark:hover:bg-brand-500/15"
                        >
                            <span className="grid h-8 w-8 shrink-0 place-items-center rounded-full bg-card text-brand-600 dark:bg-white/10 dark:text-brand-300">
                                <option.icon className="h-4 w-4" />
                            </span>
                            <span className="flex-1 truncate text-sm font-medium">
                                {option.title}
                            </span>
                            {option.badge ? (
                                <Chip interactive={false}>{option.badge}</Chip>
                            ) : null}
                            {option.count !== undefined ? (
                                <span className="text-sm font-semibold text-muted-foreground tabular-nums group-hover:text-brand-700 dark:group-hover:text-brand-200">
                                    {option.count.toLocaleString()}
                                </span>
                            ) : null}
                        </Link>
                        {option.createHref ? (
                            <Link
                                href={option.createHref}
                                aria-label={`New ${option.title}`}
                                title={`New ${option.title}`}
                                className="grid h-10 w-10 shrink-0 place-items-center rounded-full bg-muted/50 text-muted-foreground transition-colors hover:bg-brand-600 hover:text-white dark:bg-white/5"
                            >
                                <Plus className="h-4 w-4" />
                            </Link>
                        ) : null}
                    </li>
                ))}
            </ul>
        </Panel>
    );
}

/** Registers that can be raised from scratch; delivery notes come off an invoice. */
const DOCUMENT_CREATE_SLUGS = new Set([
    'invoices',
    'quotations',
    'receipts',
    'credit-notes',
    'purchase-orders',
]);

function DocumentsDetail({ counts }: { counts?: Record<string, number> }) {
    const options: ModuleOption[] = documentNavItems.map((item) => {
        const href = resolveHref(item.href);
        const slug = href.replace(/^\//, '');

        return {
            title: item.title,
            href,
            icon: item.icon ?? Files,
            count: counts?.[slug] ?? 0,
            createHref: DOCUMENT_CREATE_SLUGS.has(slug)
                ? `${href}/create`
                : undefined,
        };
    });

    return <OptionsPanel options={options} />;
}

/* -----------------------------------------
   Stats Grid
------------------------------------------ */
function StatsGrid({
    stats,
    money,
    statSeries,
}: {
    stats: DashboardStats | null;
    money: (n: number, code?: string) => React.ReactNode;
    statSeries?: Charts['stat_series'];
}) {
    const intFmt = React.useCallback(
        (n: number) => Math.round(n).toLocaleString(),
        [],
    );

    return (
        <div className="grid shrink-0 grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-4">
            <StatCard
                gradientId="sc-paid"
                title="Paid revenue"
                value={stats?.paid_revenue ?? 0}
                formatValue={money}
                sub={`${stats?.paid_count ?? 0} invoices`}
                series={statSeries?.paid ?? []}
                color={CHART_PAID}
                icon={Wallet}
            />
            <StatCard
                gradientId="sc-pending"
                title="Pending revenue"
                value={stats?.pending_revenue ?? 0}
                formatValue={money}
                sub={`${stats?.pending_count ?? 0} invoices`}
                series={statSeries?.pending ?? []}
                color={STAT_AMBER}
                icon={Clock3}
            />
            <StatCard
                gradientId="sc-overdue"
                title="Overdue"
                value={stats?.overdue_revenue ?? 0}
                formatValue={money}
                sub="Pending past due date"
                series={statSeries?.overdue ?? []}
                color={STAT_ROSE}
                icon={AlertTriangle}
                higherIsBetter={false}
            />
            <StatCard
                gradientId="sc-clients"
                title="Clients"
                value={stats?.client_count ?? 0}
                formatValue={intFmt}
                sub={`${stats?.total_invoices ?? 0} invoices total`}
                series={statSeries?.clients ?? []}
                color={CHART_PAID}
                icon={Users}
            />
        </div>
    );
}

/* -----------------------------------------
   Paid vs Pending Card (fixed height)
------------------------------------------ */
function PaidPendingCard({
    paidPendingPie,
    stats,
    money,
    moneyText,
}: {
    paidPendingPie: Array<{ name: string; value: number; revenue: number }>;
    stats: DashboardStats | null;
    money: (n: number, code?: string) => React.ReactNode;
    moneyText: (n: number, code?: string) => string;
}) {
    const pending = stats?.pending_revenue ?? 0;
    const share = (part: number) => (pending > 0 ? (part / pending) * 100 : 0);

    return (
        <Panel className="flex flex-col lg:min-h-0 lg:flex-1">
            <PanelHeader
                icon={PieChartIcon}
                title="Paid vs Pending"
                subtitle="Counts and revenue split."
                action={
                    <div className="text-xs text-muted-foreground">
                        Paid: {money(stats?.paid_revenue ?? 0)} • Pending:{' '}
                        {money(pending)}
                    </div>
                }
            />

            <div className="grid grid-cols-1 gap-4 md:grid-cols-2 lg:min-h-0 lg:flex-1">
                <div className="h-[200px] lg:h-auto lg:min-h-0">
                    <ResponsiveContainer width="100%" height="100%">
                        <PieChart>
                            <Pie
                                data={paidPendingPie}
                                dataKey="value"
                                nameKey="name"
                                cx="50%"
                                cy="50%"
                                innerRadius="52%"
                                outerRadius="78%"
                                paddingAngle={2}
                                stroke="none"
                            >
                                {paidPendingPie.map((_, idx) => (
                                    <Cell
                                        key={idx}
                                        fill={
                                            PIE_COLORS[idx % PIE_COLORS.length]
                                        }
                                    />
                                ))}
                            </Pie>
                            <Tooltip
                                contentStyle={TOOLTIP_STYLE}
                                formatter={(value, name, props) => {
                                    const rev = props?.payload?.revenue ?? 0;
                                    return [
                                        `${value} • ${moneyText(rev)}`,
                                        name,
                                    ];
                                }}
                            />
                            <Legend
                                iconType="circle"
                                wrapperStyle={LEGEND_STYLE}
                            />
                        </PieChart>
                    </ResponsiveContainer>
                </div>

                <div className="flex flex-col justify-center gap-2 overflow-hidden lg:min-h-0">
                    <InsightRow
                        label="Due in 7 days"
                        value={money(stats?.due_in_7_revenue ?? 0)}
                        percent={share(stats?.due_in_7_revenue ?? 0)}
                        color={STAT_AMBER}
                    />
                    <InsightRow
                        label="Overdue"
                        value={money(stats?.overdue_revenue ?? 0)}
                        percent={share(stats?.overdue_revenue ?? 0)}
                        color={STAT_ROSE}
                        danger
                    />
                </div>
            </div>
        </Panel>
    );
}

/* -----------------------------------------
   Monthly Trend Card (fixed height)
------------------------------------------ */
function MonthlyTrendCard({
    monthlyTrend,
    moneyText,
}: {
    monthlyTrend: Array<{ name: string; paid: number; pending: number }>;
    moneyText: (n: number, code?: string) => string;
}) {
    return (
        <Panel className="flex flex-col lg:min-h-0 lg:flex-1">
            <PanelHeader
                icon={TrendingUp}
                title="Monthly trend"
                subtitle="Last 12 months paid vs pending totals."
            />

            <div className="h-[220px] lg:h-auto lg:min-h-0 lg:flex-1">
                <ResponsiveContainer width="100%" height="100%">
                    <LineChart
                        data={monthlyTrend}
                        margin={{ top: 4, right: 8, bottom: 0, left: -12 }}
                    >
                        <CartesianGrid
                            strokeDasharray="3 3"
                            vertical={false}
                            className="stroke-muted"
                        />
                        <XAxis
                            dataKey="name"
                            tick={{ fontSize: 11 }}
                            tickLine={false}
                            axisLine={false}
                            interval={2}
                        />
                        <YAxis
                            tick={{ fontSize: 11 }}
                            tickLine={false}
                            axisLine={false}
                            tickFormatter={axisAmount}
                            width={72}
                        />
                        <Tooltip
                            contentStyle={TOOLTIP_STYLE}
                            formatter={(v, k) => [
                                moneyText(Number(v)),
                                String(k).toUpperCase(),
                            ]}
                        />
                        <Legend iconType="circle" wrapperStyle={LEGEND_STYLE} />
                        <Line
                            type="monotone"
                            dataKey="paid"
                            stroke={CHART_PAID}
                            strokeWidth={2.5}
                            dot={false}
                        />
                        <Line
                            type="monotone"
                            dataKey="pending"
                            stroke={CHART_PENDING}
                            strokeWidth={2.5}
                            dot={false}
                        />
                    </LineChart>
                </ResponsiveContainer>
            </div>
        </Panel>
    );
}

/* -----------------------------------------
   Calendar Card + Drawer (no overflow past card)
------------------------------------------ */
function CalendarCard({
    calMonth,
    goMonth,
    monthDays,
    eventsByDate,
    selectedDay,
    setSelectedDay,
    selectedEvents,
    money,
    todayIso,
}: {
    calMonth: string;
    goMonth: (dir: -1 | 1) => void;
    monthDays: Array<{ date: Date; iso: string }>;
    eventsByDate: Map<string, CalendarEvent[]>;
    selectedDay: string | null;
    setSelectedDay: (d: string | null) => void;
    selectedEvents: CalendarEvent[];
    money: (n: number, code?: string) => React.ReactNode;
    todayIso: string;
}) {
    const [y, m] = calMonth.split('-').map(Number);

    // Rows vary between 5 and 6 depending on where the month starts, so the
    // grid is told how many rows to share the available height between.
    const rowCount = Math.ceil(monthDays.length / 7);

    return (
        <Panel className="flex flex-col lg:min-h-0 lg:flex-1">
            <PanelHeader
                icon={CalendarDays}
                title={monthLabel(y, m)}
                action={
                    <>
                        <IconButton
                            label="Previous month"
                            onClick={() => goMonth(-1)}
                        >
                            <ChevronLeft className="h-4 w-4" />
                        </IconButton>
                        <IconButton
                            label="Next month"
                            onClick={() => goMonth(1)}
                        >
                            <ChevronRight className="h-4 w-4" />
                        </IconButton>
                    </>
                }
            />

            <div className="grid shrink-0 grid-cols-7 gap-1 pb-1 text-center text-[10px] font-medium text-muted-foreground">
                {['M', 'T', 'W', 'T', 'F', 'S', 'S'].map((d, i) => (
                    <div key={`${d}-${i}`}>{d}</div>
                ))}
            </div>

            <div
                className="grid grid-cols-7 gap-1 lg:min-h-0 lg:flex-1"
                style={{
                    gridTemplateRows: `repeat(${rowCount}, minmax(0, 1fr))`,
                }}
            >
                {monthDays.map(({ date, iso }) => {
                    const evs = eventsByDate.get(iso) ?? [];
                    const inMonth =
                        date.getFullYear() === y && date.getMonth() === m - 1;

                    const pendingTotal = evs
                        .filter((e) => e.status === 'pending')
                        .reduce((a, b) => a + (b.amount ?? 0), 0);

                    const isToday = iso === todayIso;
                    const isSelected = selectedDay === iso;

                    return (
                        <button
                            key={iso}
                            type="button"
                            onClick={() => setSelectedDay(iso)}
                            className={cn(
                                'flex min-h-[52px] flex-col overflow-hidden rounded-lg bg-muted/40 px-1 py-0.5 text-left transition lg:min-h-0',
                                !inMonth && 'opacity-45',
                                isToday && 'ring-1 ring-brand-400 ring-inset',
                                isSelected &&
                                    'bg-brand-50 ring-2 ring-brand ring-inset dark:bg-brand-500/20',
                                'hover:bg-brand-50/70 dark:bg-white/5 dark:hover:bg-brand-500/10',
                            )}
                        >
                            <div className="flex shrink-0 items-center justify-between gap-1">
                                <span className="text-[11px] leading-none font-semibold">
                                    {date.getDate()}
                                </span>
                                {evs.length > 0 ? (
                                    <span className="rounded-full bg-background px-1 text-[9px] leading-tight font-semibold text-muted-foreground">
                                        {evs.length}
                                    </span>
                                ) : null}
                            </div>

                            {pendingTotal > 0 ? (
                                <div className="mt-auto truncate rounded bg-amber-500/15 px-1 text-[9px] leading-tight text-amber-700 dark:text-amber-300">
                                    {compactAmount(pendingTotal)}
                                </div>
                            ) : evs.some((e) => e.status === 'paid') ? (
                                <div className="mt-auto h-1 rounded-full bg-emerald-500/50" />
                            ) : null}
                        </button>
                    );
                })}
            </div>

            <DayDetailsDialog
                selectedDay={selectedDay}
                setSelectedDay={setSelectedDay}
                selectedEvents={selectedEvents}
                money={money}
            />
        </Panel>
    );
}

/**
 * Day details moved out of the card body and into a dialog so that opening a
 * day can never change the dashboard's height.
 */
function DayDetailsDialog({
    selectedDay,
    setSelectedDay,
    selectedEvents,
    money,
}: {
    selectedDay: string | null;
    setSelectedDay: (d: string | null) => void;
    selectedEvents: CalendarEvent[];
    money: (n: number, code?: string) => React.ReactNode;
}) {
    return (
        <Dialog
            open={selectedDay !== null}
            onOpenChange={(open) => {
                if (!open) {
                    setSelectedDay(null);
                }
            }}
        >
            <DialogContent className="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle>Due on {selectedDay}</DialogTitle>
                    <DialogDescription>
                        {selectedEvents.length
                            ? `${selectedEvents.length} invoice(s) due this day.`
                            : 'No invoices due on this day.'}
                    </DialogDescription>
                </DialogHeader>

                <div className="max-h-[50vh] space-y-2 overflow-auto">
                    {selectedEvents.map((ev) => (
                        <Link
                            key={ev.id}
                            href={ev.url}
                            className="flex items-center justify-between gap-3 rounded-2xl bg-muted/40 p-3 transition hover:bg-brand-50/70 dark:bg-white/5 dark:hover:bg-brand-500/10"
                        >
                            <div className="min-w-0">
                                <div className="truncate text-sm font-semibold">
                                    {ev.title}
                                </div>
                                <div className="mt-1">
                                    <StatusPill status={ev.status} />
                                </div>
                            </div>
                            <div className="shrink-0 text-sm tabular-nums">
                                {money(ev.amount, ev.currency_code)}
                            </div>
                        </Link>
                    ))}
                </div>
            </DialogContent>
        </Dialog>
    );
}

/* -----------------------------------------
   Top Clients Card
------------------------------------------ */
function TopClientsCard({
    topClients,
    money,
    className,
}: {
    topClients: TopClient[];
    money: (n: number, code?: string) => React.ReactNode;
    className?: string;
}) {
    return (
        <Panel className={cn('flex flex-col', className)}>
            <PanelHeader icon={Users} title="Top clients (pending)" />

            <div className="max-h-[260px] space-y-1.5 overflow-auto pr-1">
                {topClients.length ? (
                    topClients.map((c) => (
                        <Link
                            key={c.client_id}
                            href={`/invoices?client_id=${c.client_id}&status=pending`}
                            className="flex items-center justify-between gap-2 rounded-xl bg-muted/40 p-1.5 transition hover:bg-brand-50/70 dark:bg-white/5 dark:hover:bg-brand-500/10"
                        >
                            <div className="flex min-w-0 items-center gap-2">
                                <InitialsAvatar
                                    name={c.name}
                                    className="h-6 w-6 text-[10px]"
                                />
                                <span className="truncate text-xs font-semibold">
                                    {c.name}
                                </span>
                            </div>
                            <span className="shrink-0 text-xs tabular-nums">
                                {money(c.pending_total)}
                            </span>
                        </Link>
                    ))
                ) : (
                    <SoftTile className="p-4 text-sm text-muted-foreground">
                        No pending balances yet.
                    </SoftTile>
                )}
            </div>
        </Panel>
    );
}

/* -----------------------------------------
   Shared UI pieces
------------------------------------------ */
/**
 * Animates a number from 0 up to `target` on mount / when target changes.
 */
function useCountUp(target: number, durationMs = 750): number {
    const [display, setDisplay] = React.useState(0);

    React.useEffect(() => {
        let raf = 0;
        const start = performance.now();
        const from = 0;

        const tick = (now: number) => {
            const t = Math.min(1, (now - start) / durationMs);
            // easeOutCubic
            const eased = 1 - Math.pow(1 - t, 3);
            setDisplay(from + (target - from) * eased);
            if (t < 1) {
                raf = requestAnimationFrame(tick);
            }
        };

        raf = requestAnimationFrame(tick);
        return () => cancelAnimationFrame(raf);
    }, [target, durationMs]);

    return display;
}

/** Month-over-month % change from the last two non-empty points. */
function computeTrend(series: number[]): number | null {
    if (!series || series.length < 2) {
        return null;
    }
    const last = series[series.length - 1] ?? 0;
    const prev = series[series.length - 2] ?? 0;
    if (prev === 0) {
        return null;
    }
    return ((last - prev) / prev) * 100;
}

function StatCard({
    gradientId,
    title,
    value,
    formatValue,
    sub,
    series,
    color,
    icon,
    higherIsBetter = true,
}: {
    gradientId: string;
    title: string;
    value: number;
    formatValue: (n: number) => React.ReactNode;
    sub: string;
    series: number[];
    color: string;
    icon: React.ComponentType<{ className?: string }>;
    higherIsBetter?: boolean;
}) {
    const animated = useCountUp(value);
    const trend = computeTrend(series);
    const data = React.useMemo(
        () => series.map((v, i) => ({ i, v })),
        [series],
    );

    return (
        <StatTile
            title={title}
            value={formatValue(animated)}
            sub={sub}
            icon={icon}
            trend={trend}
            higherIsBetter={higherIsBetter}
            sparkline={
                data.length > 1 ? (
                    <ResponsiveContainer width="100%" height="100%">
                        <AreaChart
                            data={data}
                            margin={{ top: 0, right: 0, bottom: 0, left: 0 }}
                        >
                            <defs>
                                <linearGradient
                                    id={gradientId}
                                    x1="0"
                                    y1="0"
                                    x2="0"
                                    y2="1"
                                >
                                    <stop
                                        offset="0%"
                                        stopColor={color}
                                        stopOpacity={0.4}
                                    />
                                    <stop
                                        offset="100%"
                                        stopColor={color}
                                        stopOpacity={0}
                                    />
                                </linearGradient>
                            </defs>
                            <Area
                                type="monotone"
                                dataKey="v"
                                stroke={color}
                                strokeWidth={2}
                                fill={`url(#${gradientId})`}
                                fillOpacity={1}
                                isAnimationActive={false}
                                dot={false}
                            />
                        </AreaChart>
                    </ResponsiveContainer>
                ) : null
            }
        />
    );
}

function InsightRow({
    label,
    value,
    percent,
    color,
    danger,
}: {
    label: string;
    value: React.ReactNode;
    percent: number;
    color: string;
    danger?: boolean;
}) {
    return (
        <SoftTile className="flex shrink-0 items-center gap-3 p-2.5">
            <Ring percent={percent} color={color} label={label} size={42} />
            <div className="min-w-0">
                <div className="truncate text-xs font-semibold">{label}</div>
                <div
                    className={cn(
                        'mt-0.5 truncate text-sm tabular-nums',
                        danger && 'text-rose-600 dark:text-rose-400',
                    )}
                >
                    {value}
                </div>
            </div>
        </SoftTile>
    );
}
