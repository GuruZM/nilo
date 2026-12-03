import { isAdminPath } from '@/components/app-sidebar';
import { AppToaster } from '@/components/app-toaster';
import AppCinemaLayout from '@/layouts/app/app-cinema-layout';
import AppSidebarLayout from '@/layouts/app/app-sidebar-layout';
import { type BreadcrumbItem } from '@/types/index.d';
import { usePage } from '@inertiajs/react';
import { type ReactNode } from 'react';
interface AppLayoutProps {
    children: ReactNode;
    breadcrumbs?: BreadcrumbItem[];
}

/**
 * Tenant pages wear the top-bar shell. The admin platform keeps the sidebar:
 * its pages are wide tables with a menu of their own, reached from the
 * workspace menu's "Admin platform" entry.
 */
export default ({ children, breadcrumbs, ...props }: AppLayoutProps) => {
    const AppLayoutTemplate = isAdminPath(usePage().url)
        ? AppSidebarLayout
        : AppCinemaLayout;

    return (
        <AppLayoutTemplate breadcrumbs={breadcrumbs} {...props}>
            <AppToaster />
            {children}
        </AppLayoutTemplate>
    );
};
