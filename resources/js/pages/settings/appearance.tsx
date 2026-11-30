import { Head } from '@inertiajs/react';

import AppearanceTabs from '@/components/appearance-tabs';
import { Panel } from '@/components/dashboard/primitives';
import HeadingSmall from '@/components/heading-small';
import { type BreadcrumbItem } from '@/types/index.d';

import AppLayout from '@/layouts/app-layout';
import { edit as editAppearance } from '@/routes/appearance';

const breadcrumbs: BreadcrumbItem[] = [
    {
        title: 'Appearance settings',
        href: editAppearance().url,
    },
];

export default function Appearance() {
    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Appearance settings" />

            <div className="py-6">
                <Panel className="space-y-6">
                    <HeadingSmall
                        title="Appearance settings"
                        description="Update your account's appearance settings"
                    />
                    <AppearanceTabs />
                </Panel>
            </div>
        </AppLayout>
    );
}
