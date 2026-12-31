import { pillButtonClass } from '@/components/dashboard/primitives';
import PaperBoatScene from '@/components/paper-boat-scene';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { type SharedData, type UpdateNote } from '@/types/index.d';
import { router, usePage } from '@inertiajs/react';
import * as React from 'react';

/** The navy button would vanish against the navy dialog in dark mode. */
const MAIN_BUTTON = pillButtonClass(
    'solid',
    'sm',
    'dark:bg-brand-500 dark:hover:bg-brand-400',
);

/**
 * Tells a signed-in user what changed in Nilo.
 *
 * The server decides who sees it and what it says. News is told once; a
 * change that needs the user leads, and comes back at the next sign-in until
 * it is done. Closing it by any route counts, so it interrupts once and
 * nobody is kept from their saved documents.
 */
export default function SystemUpdateDialog() {
    const { systemUpdate, auth } = usePage<SharedData>().props;
    const [closed, setClosed] = React.useState(false);

    if (!systemUpdate) {
        return null;
    }

    const { title, points, action_label, notes, through } = systemUpdate;
    const firstName = auth.user.name.trim().split(/\s+/)[0];

    const close = () => {
        setClosed(true);
        router.post(
            '/system-update/close',
            { through },
            {
                only: ['systemUpdate'],
                preserveScroll: true,
                preserveState: true,
            },
        );
    };

    const act = () => {
        setClosed(true);
        router.post('/system-update/close', { through, act: true });
    };

    return (
        <Dialog open={!closed} onOpenChange={(open) => !open && close()}>
            <DialogContent className="flex max-h-[85dvh] flex-col gap-0 overflow-hidden rounded-2xl p-0 sm:max-w-md">
                <PaperBoatScene className="h-24 w-full shrink-0 sm:h-30" />

                <div className="min-h-0 space-y-4 overflow-y-auto px-6 pt-2 pb-1">
                    <DialogHeader className="text-left">
                        <DialogTitle className="leading-snug">
                            {title}
                        </DialogTitle>
                        <DialogDescription>
                            {action_label
                                ? `Hello ${firstName}. This update needs a choice from you.`
                                : `Hello ${firstName}. Here is what has changed for you.`}
                        </DialogDescription>
                    </DialogHeader>

                    {points.length > 0 && <Points points={points} />}

                    {action_label && notes.length > 0 && (
                        <p className="border-t pt-4 text-sm font-semibold">
                            Also new in Nilo
                        </p>
                    )}

                    {notes.map((note) => (
                        <Note key={note.id} note={note} />
                    ))}
                </div>

                <div className="flex shrink-0 flex-col-reverse gap-2 px-6 pt-4 pb-6 sm:flex-row sm:justify-end">
                    <button
                        type="button"
                        onClick={close}
                        className={
                            action_label
                                ? pillButtonClass('ghost', 'sm')
                                : MAIN_BUTTON
                        }
                    >
                        {action_label ? 'Later' : 'Got it'}
                    </button>

                    {action_label && (
                        <button
                            type="button"
                            onClick={act}
                            className={MAIN_BUTTON}
                        >
                            {action_label}
                        </button>
                    )}
                </div>
            </DialogContent>
        </Dialog>
    );
}

function Note({ note }: { note: UpdateNote }) {
    return (
        <section className="space-y-2">
            <div>
                <h3 className="text-sm font-semibold">{note.title}</h3>
                <p className="text-xs text-muted-foreground">{note.date}</p>
            </div>
            <Points points={note.points} />
        </section>
    );
}

function Points({ points }: { points: string[] }) {
    return (
        <ul className="list-disc space-y-2 pl-5 text-sm marker:text-brand-400">
            {points.map((point) => (
                <li key={point}>{point}</li>
            ))}
        </ul>
    );
}
