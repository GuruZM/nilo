import { FloatingMenu } from '@/components/floating-menu';
import { cn } from '@/lib/utils';
import { type NotificationItem, type SharedData } from '@/types';
import { Link, usePage } from '@inertiajs/react';
import { Bell, CheckCheck } from 'lucide-react';

const toneDotClass: Record<NotificationItem['tone'], string> = {
    danger: 'bg-rose-500',
    warning: 'bg-orange-400',
    info: 'bg-brand-500',
};

/**
 * The bell on the navy top bar: a count of live alerts and, when opened, the
 * list of them. Each alert links to where it is dealt with, and drops out on
 * its own once it is.
 */
export function NotificationBell() {
    const feed = usePage<SharedData>().props.notifications;

    if (!feed) {
        return null;
    }

    const { count, items } = feed;
    const badge = count > 9 ? '9+' : String(count);

    return (
        <FloatingMenu
            placement="bottom-end"
            panelClassName="w-80 max-w-[calc(100vw-2rem)]"
            trigger={({ open, toggle }) => (
                <button
                    type="button"
                    aria-haspopup="menu"
                    aria-expanded={open}
                    aria-label={
                        count > 0
                            ? `Notifications, ${count} need attention`
                            : 'Notifications'
                    }
                    onClick={toggle}
                    className={cn(
                        'relative grid size-9 place-items-center rounded-full text-white transition-colors',
                        'focus-visible:ring-2 focus-visible:ring-white/60 focus-visible:outline-none',
                        open ? 'bg-white/15' : 'hover:bg-white/10',
                    )}
                >
                    <Bell aria-hidden className="size-5" strokeWidth={2} />
                    {count > 0 ? (
                        <span
                            aria-hidden
                            className="absolute -top-0.5 -right-0.5 grid h-4.5 min-w-4.5 place-items-center rounded-full bg-orange-400 px-1 text-[10px] leading-none font-bold text-brand-900 ring-2 ring-brand-900"
                        >
                            {badge}
                        </span>
                    ) : null}
                </button>
            )}
        >
            {(close) => (
                <div className="flex flex-col">
                    <div className="flex items-center justify-between px-3 pt-2 pb-2">
                        <p className="text-sm font-semibold text-foreground">
                            Notifications
                        </p>
                        {count > 0 ? (
                            <span className="text-xs text-muted-foreground">
                                {count} need attention
                            </span>
                        ) : null}
                    </div>

                    {items.length === 0 ? (
                        <div className="flex flex-col items-center gap-2 px-3 py-6 text-center">
                            <span className="grid size-9 place-items-center rounded-full bg-brand-50 text-brand-600 dark:bg-brand-500/15 dark:text-brand-300">
                                <CheckCheck className="size-4.5" />
                            </span>
                            <p className="text-sm font-medium text-foreground">
                                You're all caught up
                            </p>
                            <p className="text-xs text-muted-foreground">
                                Overdue and upcoming invoices show up here.
                            </p>
                        </div>
                    ) : (
                        <ul className="max-h-96 space-y-0.5 overflow-y-auto">
                            {items.map((item) => (
                                <li key={item.key}>
                                    <Link
                                        href={item.href}
                                        onClick={close}
                                        className="flex items-start gap-3 rounded-xl px-3 py-2.5 transition-colors hover:bg-muted focus-visible:ring-2 focus-visible:ring-brand-400 focus-visible:outline-none dark:hover:bg-white/5"
                                    >
                                        <span
                                            aria-hidden
                                            className={cn(
                                                'mt-1.5 size-2 shrink-0 rounded-full',
                                                toneDotClass[item.tone],
                                            )}
                                        />
                                        <span className="min-w-0">
                                            <span className="block truncate text-[13px] font-semibold text-foreground">
                                                {item.title}
                                            </span>
                                            <span className="block truncate text-xs text-muted-foreground">
                                                {item.body}
                                            </span>
                                        </span>
                                    </Link>
                                </li>
                            ))}
                        </ul>
                    )}

                    {count > items.length ? (
                        <Link
                            href="/invoices"
                            onClick={close}
                            className="mt-1 rounded-xl px-3 py-2 text-center text-xs font-semibold text-brand-600 transition-colors hover:bg-muted dark:text-brand-300 dark:hover:bg-white/5"
                        >
                            See all invoices
                        </Link>
                    ) : null}
                </div>
            )}
        </FloatingMenu>
    );
}
