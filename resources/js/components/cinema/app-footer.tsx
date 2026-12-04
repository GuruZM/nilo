import { type SharedData } from '@/types';
import { usePage } from '@inertiajs/react';

/** Good morning until noon, afternoon until five, evening after that. */
function greetingFor(date: Date): string {
    const hour = date.getHours();

    if (hour < 12) {
        return 'Good morning';
    }

    return hour < 17 ? 'Good afternoon' : 'Good evening';
}

/**
 * The foot of every signed-in page: one pill with a greeting by the visitor's
 * own clock, the product credit and the release. Layouts give their main area the spare height, so
 * this stays at the bottom of the screen however short the page is.
 */
export function AppFooter() {
    const { auth, appVersion } = usePage<SharedData>().props;
    const firstName = auth?.user?.name?.trim().split(/\s+/)[0];
    const greeting = greetingFor(new Date());

    return (
        <footer className="flex justify-center px-(--page-gutter) pb-8">
            <span className="inline-flex h-7 items-center gap-2 rounded-full bg-card px-3 text-xs font-medium whitespace-nowrap shadow-[0_1px_2px_0_rgb(11_29_56/0.04),0_8px_20px_-14px_rgb(11_29_56/0.25)] dark:shadow-none dark:ring-1 dark:ring-white/10">
                <span>
                    {firstName ? `${greeting}, ${firstName}` : greeting}
                </span>
                <span aria-hidden className="h-3 w-px bg-border" />
                <span className="text-muted-foreground">Nilo by Resonantt</span>
                {appVersion ? (
                    <>
                        <span aria-hidden className="h-3 w-px bg-border" />
                        <span className="text-muted-foreground tabular-nums">
                            Version {appVersion}
                        </span>
                    </>
                ) : null}
            </span>
        </footer>
    );
}
