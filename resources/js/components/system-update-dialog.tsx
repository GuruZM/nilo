import { pillButtonClass } from '@/components/dashboard/primitives';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { type SharedData } from '@/types/index.d';
import { router, usePage } from '@inertiajs/react';
import { BellRing } from 'lucide-react';
import * as React from 'react';

/**
 * Tells a signed-in user about a change to Nilo that needs them.
 *
 * The server decides who sees it and what it says. Closing it, by any route,
 * is remembered until the next sign-in, so it interrupts once and nobody is
 * kept from their saved documents.
 */
export default function SystemUpdateDialog() {
    const { systemUpdate } = usePage<SharedData>().props;
    const [closed, setClosed] = React.useState(false);

    if (!systemUpdate) {
        return null;
    }

    const later = () => {
        setClosed(true);
        router.post(
            '/system-update/close',
            {},
            {
                only: ['systemUpdate'],
                preserveScroll: true,
                preserveState: true,
            },
        );
    };

    const act = () => {
        setClosed(true);
        router.post('/system-update/close', { act: true });
    };

    return (
        <Dialog open={!closed} onOpenChange={(open) => !open && later()}>
            <DialogContent className="rounded-2xl sm:max-w-md">
                <DialogHeader>
                    <span className="mb-2 grid h-11 w-11 place-items-center rounded-2xl bg-brand-50 text-brand-600 dark:bg-brand-500/15 dark:text-brand-300">
                        <BellRing className="h-6 w-6" />
                    </span>

                    <DialogDescription>System update</DialogDescription>
                    <DialogTitle>{systemUpdate.title}</DialogTitle>
                </DialogHeader>

                <ul className="list-disc space-y-2 pl-5 text-sm">
                    {systemUpdate.points.map((point) => (
                        <li key={point}>{point}</li>
                    ))}
                </ul>

                <div className="flex flex-col-reverse gap-2 pt-1 sm:flex-row sm:justify-end">
                    <button
                        type="button"
                        onClick={later}
                        className={pillButtonClass('ghost', 'sm')}
                    >
                        Later
                    </button>

                    <button
                        type="button"
                        onClick={act}
                        className={pillButtonClass('solid', 'sm')}
                    >
                        {systemUpdate.action_label}
                    </button>
                </div>
            </DialogContent>
        </Dialog>
    );
}
