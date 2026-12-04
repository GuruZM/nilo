import { FloatingMenu, menuRowClass } from '@/components/floating-menu';
import { useWorkspace } from '@/components/workspace-switchers';
import { useInitials } from '@/hooks/use-initials';
import { cn } from '@/lib/utils';
import { type SharedData } from '@/types';
import { Link, usePage } from '@inertiajs/react';
import { Check, ChevronDown, Shield } from 'lucide-react';

const sectionLabelClass =
    'px-3 pt-2 pb-1 text-[10px] font-semibold tracking-[0.08em] text-muted-foreground uppercase';

/**
 * Which company you are working in and the way to the others, the display
 * currency beside it, and the admin platform for staff. It sits on the navy
 * top bar, so its trigger is coloured white explicitly.
 */
export function WorkspaceMenu() {
    const getInitials = useInitials();
    const { auth } = usePage<SharedData>().props;
    const isAdmin = auth?.roles?.includes('super-admin') ?? false;
    const {
        companies,
        activeCompanyId,
        activeCompany,
        currencies,
        activeCurrency,
        switchCompany,
        switchCurrency,
    } = useWorkspace();

    const label = activeCompany?.name ?? 'No company';

    return (
        <FloatingMenu
            placement="bottom-end"
            panelClassName="w-64"
            trigger={({ open, toggle }) => (
                <button
                    type="button"
                    aria-haspopup="menu"
                    aria-expanded={open}
                    onClick={toggle}
                    className={cn(
                        'flex max-w-60 items-center gap-2 rounded-full py-1 pr-2 pl-1 text-left transition-colors',
                        'focus-visible:ring-2 focus-visible:ring-white/60 focus-visible:outline-none',
                        open ? 'bg-white/10' : 'hover:bg-white/10',
                    )}
                >
                    <span
                        aria-hidden
                        className="grid size-8 shrink-0 place-items-center rounded-full bg-brand-500 text-xs font-semibold text-white"
                    >
                        {getInitials(label)}
                    </span>
                    <span className="hidden min-w-0 sm:block">
                        <span className="block truncate text-sm font-semibold text-white">
                            {label}
                        </span>
                        {activeCurrency ? (
                            <span className="block text-[11px] font-medium text-white/80">
                                {activeCurrency.code}
                            </span>
                        ) : null}
                    </span>
                    <ChevronDown
                        aria-hidden
                        className={cn(
                            'size-4 shrink-0 text-white/80 transition-transform duration-200',
                            open && 'rotate-180',
                        )}
                    />
                    <span className="sr-only">Switch company or currency</span>
                </button>
            )}
        >
            {(close) => (
                <div className="max-h-[70svh] overflow-y-auto">
                    <div className={sectionLabelClass}>Companies</div>
                    {companies.length === 0 ? (
                        <Link
                            href="/companies"
                            onClick={close}
                            className={menuRowClass()}
                        >
                            Add a company
                        </Link>
                    ) : (
                        companies.map((company) => {
                            const isActive = company.id === activeCompanyId;

                            return (
                                <button
                                    key={company.id}
                                    type="button"
                                    onClick={() => {
                                        close();
                                        if (!isActive) {
                                            switchCompany(String(company.id));
                                        }
                                    }}
                                    className={menuRowClass(isActive)}
                                >
                                    <span className="min-w-0 flex-1 truncate">
                                        {company.name}
                                    </span>
                                    {isActive ? (
                                        <Check className="size-4 shrink-0" />
                                    ) : null}
                                </button>
                            );
                        })
                    )}

                    {currencies.length > 1 ? (
                        <>
                            <div className="my-1 h-px bg-border" />
                            <div className={sectionLabelClass}>
                                Show figures in
                            </div>
                            {currencies.map((currency) => {
                                const isActive =
                                    currency.code === activeCurrency?.code;

                                return (
                                    <button
                                        key={currency.code}
                                        type="button"
                                        onClick={() => {
                                            close();
                                            if (!isActive) {
                                                switchCurrency(currency.code);
                                            }
                                        }}
                                        className={menuRowClass(isActive)}
                                    >
                                        <span className="min-w-0 flex-1 truncate">
                                            {currency.code}
                                            <span className="ml-1 text-muted-foreground">
                                                {currency.name}
                                            </span>
                                        </span>
                                        {isActive ? (
                                            <Check className="size-4 shrink-0" />
                                        ) : null}
                                    </button>
                                );
                            })}
                        </>
                    ) : null}

                    {isAdmin ? (
                        <>
                            <div className="my-1 h-px bg-border" />
                            <Link
                                href="/admin"
                                onClick={close}
                                className={menuRowClass()}
                            >
                                <Shield className="size-4 shrink-0" />
                                Admin platform
                            </Link>
                        </>
                    ) : null}
                </div>
            )}
        </FloatingMenu>
    );
}
