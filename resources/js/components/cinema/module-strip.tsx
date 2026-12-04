import { sectionGroups } from '@/components/app-sidebar';
import { BannerPills } from '@/components/cinema/banner-pills';
import { isItemActive, resolveHref } from '@/components/nav-main';
import { dashboard } from '@/routes';
import { type BreadcrumbItem } from '@/types/index.d';
import { Link, usePage } from '@inertiajs/react';
import { ChevronLeft } from 'lucide-react';

/**
 * The band that carries the top bar down on every page but the dashboard: the
 * way back out, then the pills for the page's sibling sections when it belongs
 * to a group such as Documents. A page with a parent crumb goes back to it;
 * anything else goes back to the dashboard, where every module starts.
 *
 * On wider screens it stops 2% short of each edge with its corners curved,
 * matching the dashboard hero's band (10% gutter less its 8% overhang); the
 * padding drops to 8% so the text still lines up with the page.
 */
export function ModuleStrip({
    breadcrumbs = [],
}: {
    breadcrumbs?: BreadcrumbItem[];
}) {
    const currentPath = usePage().url;
    const dashboardUrl = dashboard().url;

    if (currentPath.split('?')[0] === dashboardUrl) {
        return null;
    }

    const parent = breadcrumbs.at(-2);
    const current = breadcrumbs.at(-1);
    const hasParent =
        parent !== undefined &&
        current !== undefined &&
        resolveHref(parent.href) !== resolveHref(current.href);
    const back = hasParent
        ? { title: parent.title, href: parent.href }
        : { title: 'Dashboard', href: dashboardUrl };

    const group = sectionGroups.find((candidate) =>
        candidate.items.some((item) => isItemActive(item, currentPath)),
    );

    return (
        <div className="rounded-b-[2rem] bg-brand-900 px-(--page-gutter) pt-1 pb-5 text-white md:mx-[2%] md:px-[8%]">
            <Link
                href={back.href}
                className="inline-flex items-center gap-1 rounded-md text-sm font-semibold text-white/80 transition-colors hover:text-white focus-visible:ring-2 focus-visible:ring-white/60 focus-visible:outline-none"
            >
                <ChevronLeft aria-hidden className="size-4" />
                Back to {back.title}
            </Link>

            {group ? (
                <div className="mt-4 flex flex-col gap-3">
                    <h2 className="text-2xl font-extrabold tracking-tight text-white sm:text-3xl">
                        {group.title}
                    </h2>
                    <BannerPills
                        label={group.title}
                        items={group.items}
                        isCurrent={(item) => isItemActive(item, currentPath)}
                    />
                </div>
            ) : null}
        </div>
    );
}
