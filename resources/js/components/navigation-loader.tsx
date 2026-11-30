import NiloSpinner from '@/components/nilo-spinner';
import { router } from '@inertiajs/react';
import { AnimatePresence, motion, useReducedMotion } from 'framer-motion';
import { useEffect, useState } from 'react';

/**
 * Visits that finish inside this window never show the loader. Matches the
 * delay Inertia gave its own progress bar, so prefetched sidebar hops and
 * cached history restores stay silent.
 */
const SHOW_DELAY_MS = 250;

/**
 * Once the loader is on screen it stays at least this long, so a visit that
 * lands just after the delay reads as a pulse rather than a flicker.
 */
const MIN_VISIBLE_MS = 300;

/**
 * Brand replacement for Inertia's default progress bar. Mounted once beside
 * the Inertia `App`, it follows the router's own `start` / `finish` events and
 * respects each visit's `showProgress` flag, so prefetches and async visits
 * that opted out of progress stay invisible, exactly as they did before.
 *
 * In-flight visits are counted rather than toggled because Inertia fires
 * `finish` for cancelled and interrupted visits too, so the count always
 * returns to zero.
 */
export default function NavigationLoader() {
    const [visible, setVisible] = useState(false);
    const reducedMotion = useReducedMotion();

    useEffect(() => {
        let pending = 0;
        let shown = false;
        let shownAt = 0;
        let showTimer: ReturnType<typeof setTimeout> | undefined;
        let hideTimer: ReturnType<typeof setTimeout> | undefined;

        const show = () => {
            showTimer = undefined;

            if (pending === 0) {
                return;
            }

            shown = true;
            shownAt = Date.now();
            setVisible(true);
        };

        const hide = () => {
            hideTimer = undefined;
            shown = false;
            setVisible(false);
        };

        const offStart = router.on('start', (event) => {
            if (!event.detail.visit.showProgress) {
                return;
            }

            pending++;

            if (hideTimer !== undefined) {
                clearTimeout(hideTimer);
                hideTimer = undefined;

                return;
            }

            if (!shown && showTimer === undefined) {
                showTimer = setTimeout(show, SHOW_DELAY_MS);
            }
        });

        const offFinish = router.on('finish', (event) => {
            if (!event.detail.visit.showProgress) {
                return;
            }

            pending = Math.max(0, pending - 1);

            if (pending > 0) {
                return;
            }

            if (showTimer !== undefined) {
                clearTimeout(showTimer);
                showTimer = undefined;
            }

            if (shown && hideTimer === undefined) {
                const remaining = Math.max(
                    0,
                    MIN_VISIBLE_MS - (Date.now() - shownAt),
                );

                hideTimer = setTimeout(hide, remaining);
            }
        });

        return () => {
            offStart();
            offFinish();

            if (showTimer !== undefined) {
                clearTimeout(showTimer);
            }

            if (hideTimer !== undefined) {
                clearTimeout(hideTimer);
            }
        };
    }, []);

    return (
        <AnimatePresence>
            {visible && (
                <motion.div
                    key="navigation-loader"
                    role="status"
                    aria-live="polite"
                    initial={{ opacity: 0, y: reducedMotion ? 0 : -8 }}
                    animate={{ opacity: 1, y: 0 }}
                    exit={{ opacity: 0, y: reducedMotion ? 0 : -8 }}
                    transition={{ duration: 0.18, ease: 'easeOut' }}
                    className="pointer-events-none fixed inset-x-0 top-[calc(env(safe-area-inset-top)+0.75rem)] z-200 flex justify-center"
                >
                    <div className="flex items-center gap-2.5 rounded-full border border-border bg-card py-2 pr-4 pl-3 text-sm font-medium text-foreground shadow-lg shadow-black/10 dark:shadow-black/40">
                        <span aria-hidden>
                            <NiloSpinner size={18} />
                        </span>
                        <span>Loading…</span>
                    </div>
                </motion.div>
            )}
        </AnimatePresence>
    );
}
