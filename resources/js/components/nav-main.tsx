import { SidebarGroup, SidebarMenu, useSidebar } from '@/components/ui/sidebar';
import { cn } from '@/lib/utils';
import { type NavItem } from '@/types';
import { Link, usePage } from '@inertiajs/react';
import { ChevronLeft, ChevronRight } from 'lucide-react';
import { useState } from 'react';

/** A run of pills at the top level, optionally under a small caps label. */
export type NavSection = {
    label?: string;
    items: NavItem[];
};

type Direction = 'forward' | 'back' | null;

export const resolveHref = (href?: NavItem['href']): string => {
    if (!href) {
        return '';
    }

    return typeof href === 'string' ? href : href.url;
};

export const isItemActive = (item: NavItem, currentPath: string): boolean => {
    const href = resolveHref(item.href);

    if (href && href !== '#') {
        const pathWithoutQuery = currentPath.split('?')[0];
        if (
            pathWithoutQuery === href ||
            pathWithoutQuery.startsWith(href + '/')
        ) {
            return true;
        }
    }

    return (item.items ?? []).some((child) => isItemActive(child, currentPath));
};

/**
 * The groups leading down to the page on screen, outermost first. The rail
 * opens at that depth, so a user on /invoices lands among the document pills
 * rather than at the top of the menu.
 */
const activeTrail = (items: NavItem[], currentPath: string): NavItem[] => {
    for (const item of items) {
        if (!item.items?.length || !isItemActive(item, currentPath)) {
            continue;
        }

        return [item, ...activeTrail(item.items, currentPath)];
    }

    return [];
};

const pillClass = (state: 'idle' | 'trail' | 'current'): string =>
    cn(
        'group/pill flex w-full items-center gap-3 rounded-full px-3.5 py-2.5 text-sm font-medium transition-colors',
        'focus-visible:ring-2 focus-visible:ring-brand-400 focus-visible:outline-none',
        state === 'idle' &&
            'bg-muted/60 text-foreground/75 hover:bg-muted hover:text-foreground dark:bg-white/5 dark:hover:bg-white/10',
        state === 'trail' &&
            'bg-brand-50 text-brand-700 hover:bg-brand-100 dark:bg-brand-500/15 dark:text-brand-200 dark:hover:bg-brand-500/25',
        state === 'current' &&
            'bg-brand-600 font-semibold text-white shadow-[0_6px_16px_-8px_rgb(11_29_56/0.45)] dark:bg-brand-500 dark:shadow-none',
        // Icon-collapsed rail: each pill becomes a round button.
        'group-data-[collapsible=icon]:size-9 group-data-[collapsible=icon]:justify-center group-data-[collapsible=icon]:p-0',
    );

const iconClass = (state: 'idle' | 'trail' | 'current'): string =>
    cn(
        'h-4.5 w-4.5 shrink-0',
        state === 'idle' &&
            'text-muted-foreground group-hover/pill:text-foreground',
        state === 'trail' && 'text-brand-600 dark:text-brand-300',
    );

const labelClass =
    'flex-1 truncate text-left group-data-[collapsible=icon]:hidden';

function NavPill({
    item,
    currentPath,
    onDrill,
}: {
    item: NavItem;
    currentPath: string;
    onDrill: (item: NavItem) => void;
}) {
    const isActive = isItemActive(item, currentPath);
    const hasChildren = (item.items?.length ?? 0) > 0;
    const state = isActive ? (hasChildren ? 'trail' : 'current') : 'idle';

    const icon = item.icon ? (
        <item.icon className={iconClass(state)} />
    ) : (
        <span
            className={cn(
                'mx-[5px] h-1.5 w-1.5 shrink-0 rounded-full',
                state === 'current' ? 'bg-white' : 'bg-muted-foreground/40',
            )}
        />
    );

    if (hasChildren) {
        return (
            <li>
                <button
                    type="button"
                    onClick={() => onDrill(item)}
                    title={item.title}
                    className={pillClass(state)}
                >
                    {icon}
                    <span className={labelClass}>{item.title}</span>
                    <ChevronRight className="h-4 w-4 shrink-0 opacity-60 group-data-[collapsible=icon]:hidden" />
                </button>
            </li>
        );
    }

    if (!resolveHref(item.href)) {
        return null;
    }

    return (
        <li>
            <Link
                href={item.href}
                prefetch
                title={item.title}
                className={pillClass(state)}
            >
                {icon}
                <span className={labelClass}>{item.title}</span>
            </Link>
        </li>
    );
}

/**
 * Drill-in navigation. The rail shows one level at a time as pills: a group
 * opens into its own list with a back pill above it, instead of unfolding
 * beneath its parent. Each level stays short however deep the tree goes.
 */
export function NavMain({ sections }: { sections: NavSection[] }) {
    const currentPath = usePage().url;
    const { state: sidebarState, isMobile, setOpen } = useSidebar();

    const [trail, setTrail] = useState<NavItem[]>(() =>
        activeTrail(
            sections.flatMap((section) => section.items),
            currentPath,
        ),
    );
    const [direction, setDirection] = useState<Direction>(null);

    const drillInto = (item: NavItem) => {
        // A collapsed rail has no room for the sub-list, so open it first.
        if (sidebarState === 'collapsed' && !isMobile) {
            setOpen(true);
        }
        setDirection('forward');
        setTrail((current) => [...current, item]);
    };

    const goBack = () => {
        setDirection('back');
        setTrail((current) => current.slice(0, -1));
    };

    const group = trail.at(-1);
    const levelSections: NavSection[] = group
        ? [{ items: group.items ?? [] }]
        : sections;
    const parentTitle = trail.at(-2)?.title ?? 'Menu';

    return (
        <SidebarGroup className="overflow-hidden px-3 py-0">
            <div
                key={trail.map((item) => item.title).join('/') || 'root'}
                className={cn(
                    'flex flex-col gap-3 motion-reduce:animate-none',
                    direction && 'duration-200 ease-out animate-in fade-in-0',
                    direction === 'forward' && 'slide-in-from-right-6',
                    direction === 'back' && 'slide-in-from-left-6',
                )}
            >
                {group ? (
                    <button
                        type="button"
                        onClick={goBack}
                        aria-label={`Back to ${parentTitle}`}
                        title={`Back to ${parentTitle}`}
                        className="flex items-center gap-2 rounded-full px-1 pt-2 text-left transition-opacity group-data-[collapsible=icon]:justify-center group-data-[collapsible=icon]:px-0 hover:opacity-70 focus-visible:ring-2 focus-visible:ring-brand-400 focus-visible:outline-none"
                    >
                        <span className="grid size-7 shrink-0 place-items-center rounded-full bg-muted text-foreground dark:bg-white/10">
                            <ChevronLeft className="h-4 w-4" />
                        </span>
                        <span className="truncate text-sm font-semibold group-data-[collapsible=icon]:hidden">
                            {group.title}
                        </span>
                    </button>
                ) : null}

                {levelSections.map((section, index) => (
                    <div key={section.label ?? index}>
                        {section.label ? (
                            <div className="px-3 pt-3 pb-2 text-[11px] font-semibold tracking-[0.08em] text-muted-foreground uppercase group-data-[collapsible=icon]:hidden">
                                {section.label}
                            </div>
                        ) : null}
                        <SidebarMenu className="gap-1.5 group-data-[collapsible=icon]:items-center">
                            {section.items.map((item) => (
                                <NavPill
                                    key={item.title}
                                    item={item}
                                    currentPath={currentPath}
                                    onDrill={drillInto}
                                />
                            ))}
                        </SidebarMenu>
                    </div>
                ))}
            </div>
        </SidebarGroup>
    );
}
