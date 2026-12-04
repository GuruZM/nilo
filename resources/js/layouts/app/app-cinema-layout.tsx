import { AppFooter } from '@/components/cinema/app-footer';
import { CinemaTopBar } from '@/components/cinema/cinema-top-bar';
import { ModuleStrip } from '@/components/cinema/module-strip';
import { type BreadcrumbItem } from '@/types/index.d';
import { type PropsWithChildren } from 'react';

/**
 * Every tenant page: the dark top bar across the screen, the band under it
 * with the way back and any section pills, then the page on the grey canvas
 * and a footer with the greeting and version.
 * There is no sidebar; the page gutter holds content to the centre four fifths
 * on wider screens.
 */
export default function AppCinemaLayout({
    children,
    breadcrumbs = [],
}: PropsWithChildren<{ breadcrumbs?: BreadcrumbItem[] }>) {
    return (
        <div className="flex min-h-svh flex-col bg-canvas [--page-gutter:1rem] md:[--page-gutter:10%]">
            <CinemaTopBar />
            <ModuleStrip breadcrumbs={breadcrumbs} />
            {/* flex-1 takes the spare height, so the footer sits at the bottom of the screen on a short page. */}
            <main className="w-full flex-1 px-(--page-gutter) pb-10">
                {children}
            </main>
            <AppFooter />
        </div>
    );
}
