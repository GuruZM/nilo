import { cn } from '@/lib/utils';
import { type NavItem } from '@/types';
import { Link } from '@inertiajs/react';

const pillClass =
    'inline-flex h-7 shrink-0 items-center justify-center gap-1.5 rounded-full px-3 text-xs font-semibold transition focus-visible:ring-2 focus-visible:ring-white focus-visible:ring-offset-2 focus-visible:ring-offset-brand-900 focus-visible:outline-none sm:h-7 sm:px-3';

/**
 * A row of rounded links on the dark band: the current one in brand blue, the
 * rest white. They scroll sideways on phones rather than wrapping, and their
 * icons show from tablet width up so the labels fit.
 */
export function BannerPills({
    items,
    isCurrent,
    label,
    className,
}: {
    items: NavItem[];
    isCurrent: (item: NavItem) => boolean;
    label: string;
    className?: string;
}) {
    return (
        <nav
            aria-label={label}
            className={cn(
                '-mx-1 flex items-center gap-2 overflow-x-auto px-1 py-1 [scrollbar-width:none] sm:gap-3',
                className,
            )}
        >
            {items.map((item) => {
                const current = isCurrent(item);

                return (
                    <Link
                        key={item.title}
                        href={item.href}
                        prefetch
                        preserveScroll
                        aria-current={current ? 'page' : undefined}
                        className={cn(
                            pillClass,
                            current
                                ? 'bg-brand-300 text-brand-900 shadow-md shadow-black/30 hover:bg-brand-200'
                                : 'bg-white text-neutral-950 hover:bg-white/85',
                        )}
                    >
                        {item.icon ? (
                            <item.icon
                                aria-hidden
                                className="hidden size-3.5 sm:block"
                            />
                        ) : null}
                        {item.title}
                    </Link>
                );
            })}
        </nav>
    );
}
