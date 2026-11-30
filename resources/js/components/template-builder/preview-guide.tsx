import { AnimatePresence, motion, useReducedMotion } from 'framer-motion';
import { X } from 'lucide-react';
import * as React from 'react';

import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';

/**
 * A part of the preview sheet that a builder section changes. The preview
 * components tag the matching elements with `data-region`, and the guide
 * outlines whichever of them the open section controls.
 */
export type PreviewRegion =
    | 'sheet'
    | 'header'
    | 'client'
    | 'totals'
    | 'table'
    | 'blocks'
    | 'footer';

export type GuideCallout = {
    /** Small label above the title, e.g. "What this changes" or "Preset". */
    eyebrow: string;
    title: string;
    body: string;
    /** The parts of the sheet to outline, first one anchors the callout. */
    regions: PreviewRegion[];
    /** Bump to replay the highlight, e.g. when a preset is picked again. */
    pulse: number;
};

type Box = {
    region: PreviewRegion;
    top: number;
    left: number;
    width: number;
    height: number;
};

const CALLOUT_WIDTH = 300;
const CALLOUT_INSET = 12;

function sameBoxes(a: Box[], b: Box[]): boolean {
    if (a.length !== b.length) return false;
    return a.every((box, i) => {
        const other = b[i];
        return (
            box.region === other.region &&
            Math.abs(box.top - other.top) < 0.5 &&
            Math.abs(box.left - other.left) < 0.5 &&
            Math.abs(box.width - other.width) < 0.5 &&
            Math.abs(box.height - other.height) < 0.5
        );
    });
}

/**
 * Coach-mark layer for the template builder preview. It sits over the preview
 * container, measures the elements tagged with the callout's regions, outlines
 * them with a short highlight animation and anchors a pointing hand plus an
 * explanation card to the first one. It never blocks the preview itself; only
 * the card takes pointer events.
 */
export function PreviewGuide({
    containerRef,
    callout,
    open,
    onDismiss,
    measureKey,
}: {
    containerRef: React.RefObject<HTMLElement | null>;
    callout: GuideCallout;
    open: boolean;
    onDismiss: () => void;
    /** Changes whenever the preview may have re-laid out, so boxes re-measure. */
    measureKey: string;
}) {
    const [boxes, setBoxes] = React.useState<Box[]>([]);
    const [containerSize, setContainerSize] = React.useState({
        width: 0,
        height: 0,
    });
    const reduceMotion = useReducedMotion();
    const regions = callout.regions;

    const measure = React.useCallback(() => {
        const container = containerRef.current;
        if (!container) return;

        const origin = container.getBoundingClientRect();
        const next: Box[] = [];

        for (const region of regions) {
            container
                .querySelectorAll<HTMLElement>(`[data-region="${region}"]`)
                .forEach((element) => {
                    const rect = element.getBoundingClientRect();
                    if (rect.width === 0 || rect.height === 0) return;
                    next.push({
                        region,
                        top: rect.top - origin.top,
                        left: rect.left - origin.left,
                        width: rect.width,
                        height: rect.height,
                    });
                });
        }

        setContainerSize((prev) =>
            prev.width === origin.width && prev.height === origin.height
                ? prev
                : { width: origin.width, height: origin.height },
        );
        setBoxes((prev) => (sameBoxes(prev, next) ? prev : next));
    }, [containerRef, regions]);

    React.useLayoutEffect(() => {
        measure();
    }, [measure, measureKey, open]);

    React.useEffect(() => {
        const container = containerRef.current;
        if (!container || !open) return;

        const observer = new ResizeObserver(() => measure());
        observer.observe(container);
        container
            .querySelectorAll<HTMLElement>('[data-region]')
            .forEach((element) => observer.observe(element));

        window.addEventListener('resize', measure);
        document.fonts?.ready.then(measure).catch(() => undefined);

        return () => {
            observer.disconnect();
            window.removeEventListener('resize', measure);
        };
    }, [containerRef, measure, measureKey, open]);

    const anchor = boxes[0];
    /** Flush with the outlined region's left edge, kept within the sheet. */
    const calloutLeft = anchor
        ? Math.max(
              0,
              Math.min(anchor.left, containerSize.width - CALLOUT_WIDTH),
          )
        : 0;
    /**
     * A region low on the sheet would push the card past the bottom of the
     * panel, so the card sits above it instead and the hand turns to point down.
     */
    const placeAbove =
        anchor !== undefined && anchor.top > containerSize.height * 0.55;
    const calloutPosition = anchor
        ? placeAbove
            ? { bottom: containerSize.height - anchor.top + CALLOUT_INSET }
            : { top: anchor.top + CALLOUT_INSET }
        : { top: CALLOUT_INSET };

    return (
        <div
            className="pointer-events-none absolute inset-0 z-20"
            aria-hidden={!open}
        >
            <AnimatePresence>
                {open &&
                    boxes.map((box, index) => (
                        <motion.div
                            key={`${callout.pulse}-${box.region}-${index}`}
                            className={cn(
                                'absolute',
                                box.region === 'sheet'
                                    ? 'rounded-2xl'
                                    : 'rounded-xl',
                            )}
                            style={{
                                top: box.top,
                                left: box.left,
                                width: box.width,
                                height: box.height,
                            }}
                            initial={{
                                opacity: 0,
                                scale: reduceMotion ? 1 : 1.03,
                            }}
                            animate={{ opacity: 1, scale: 1 }}
                            exit={{ opacity: 0 }}
                            transition={{ duration: 0.3, ease: 'easeOut' }}
                        >
                            <motion.div
                                className="absolute inset-0 rounded-[inherit] ring-2 ring-brand-500 dark:ring-brand-400"
                                initial={{
                                    backgroundColor: 'rgba(26, 95, 158, 0.16)',
                                }}
                                animate={{
                                    backgroundColor: 'rgba(26, 95, 158, 0)',
                                }}
                                transition={{
                                    duration: reduceMotion ? 0 : 1.2,
                                    ease: 'easeOut',
                                }}
                            />
                            {!reduceMotion && (
                                <motion.div
                                    className="absolute inset-0 rounded-[inherit] ring-2 ring-brand-400"
                                    initial={{ opacity: 0.9, scale: 1 }}
                                    animate={{ opacity: 0, scale: 1.045 }}
                                    transition={{
                                        duration: 1.1,
                                        repeat: 1,
                                        ease: 'easeOut',
                                    }}
                                />
                            )}
                        </motion.div>
                    ))}
            </AnimatePresence>

            <AnimatePresence>
                {open && anchor && (
                    <motion.div
                        key={`callout-${callout.pulse}-${callout.title}`}
                        role="status"
                        aria-live="polite"
                        className="pointer-events-auto absolute rounded-2xl bg-card p-4 pl-5 text-left shadow-[0_8px_30px_-8px_rgb(16_24_40/0.35)] ring-1 ring-black/5 dark:ring-white/10"
                        style={{
                            ...calloutPosition,
                            left: calloutLeft,
                            width: Math.min(
                                CALLOUT_WIDTH,
                                Math.max(
                                    containerSize.width - CALLOUT_INSET * 2,
                                    0,
                                ),
                            ),
                        }}
                        initial={{ opacity: 0, y: placeAbove ? -8 : 8 }}
                        animate={{ opacity: 1, y: 0 }}
                        exit={{ opacity: 0, y: placeAbove ? -4 : 4 }}
                        transition={{
                            duration: 0.25,
                            ease: 'easeOut',
                            delay: reduceMotion ? 0 : 0.15,
                        }}
                    >
                        <img
                            src="/pointer-hand.svg"
                            alt=""
                            aria-hidden
                            width={40}
                            height={40}
                            className={cn(
                                'absolute -left-3 h-10 w-10 max-w-none select-none',
                                placeAbove
                                    ? '-bottom-4 rotate-[168deg]'
                                    : '-top-4 -rotate-12',
                            )}
                        />

                        <div className="flex items-start justify-between gap-3">
                            <div className="min-w-0">
                                <div className="text-[11px] font-semibold tracking-wide text-brand-600 uppercase dark:text-brand-300">
                                    {callout.eyebrow}
                                </div>
                                <div className="mt-0.5 text-sm font-semibold">
                                    {callout.title}
                                </div>
                                <p className="mt-1 text-xs leading-relaxed text-muted-foreground">
                                    {callout.body}
                                </p>
                            </div>
                            <button
                                type="button"
                                onClick={onDismiss}
                                aria-label="Dismiss explanation"
                                className="-mt-1 -mr-1 grid h-7 w-7 shrink-0 place-items-center rounded-full text-muted-foreground transition hover:bg-muted hover:text-foreground"
                            >
                                <X className="h-4 w-4" />
                            </button>
                        </div>

                        <Button
                            type="button"
                            size="sm"
                            variant="secondary"
                            className="mt-3 rounded-lg"
                            onClick={onDismiss}
                        >
                            Got it
                        </Button>
                    </motion.div>
                )}
            </AnimatePresence>
        </div>
    );
}
