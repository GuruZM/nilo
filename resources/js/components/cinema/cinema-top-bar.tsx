import AppLogo from '@/components/app-logo';
import { NotificationBell } from '@/components/cinema/notification-bell';
import { WorkspaceMenu } from '@/components/cinema/workspace-menu';
import { UserMenu } from '@/components/user-menu';
import { dashboard } from '@/routes';
import { type SharedData } from '@/types';
import { Link, usePage } from '@inertiajs/react';
import { type ReactNode } from 'react';

/**
 * The workspace bar: solid navy across the top of the screen. Its contents
 * are coloured white explicitly: the theme's colour tokens resolve at the page
 * root, so a nested `dark` class would not lighten them, and it would put
 * dark-mode styling on the menus' white dropdown panels. It carries no page links;
 * modules are reached from their posters on the dashboard, and sibling pages
 * from the section pills under the bar.
 */
export function CinemaTopBar({
    actions,
    homeHref = dashboard(),
}: {
    /** Replaces the workspace and account menus, e.g. on the sign-in pages. */
    actions?: ReactNode;
    /** Where the logo leads; the public home page for signed-out visitors. */
    homeHref?: string | ReturnType<typeof dashboard>;
} = {}) {
    const user = usePage<SharedData>().props.auth?.user ?? null;

    return (
        <header className="sticky top-0 z-40 bg-brand-900 pt-[env(safe-area-inset-top,0px)] text-white">
            <div className="flex h-16 items-center gap-4 px-(--page-gutter)">
                <Link
                    href={homeHref}
                    prefetch
                    className="flex shrink-0 items-center rounded-lg transition-opacity hover:opacity-80"
                >
                    <AppLogo className="h-6 brightness-0 invert" />
                </Link>

                <div className="ml-auto flex items-center gap-1 md:gap-2">
                    {actions ?? (
                        <>
                            <NotificationBell />
                            <WorkspaceMenu />
                            {user ? <UserMenu user={user} onDark /> : null}
                        </>
                    )}
                </div>
            </div>
        </header>
    );
}
