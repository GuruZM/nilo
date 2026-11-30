import type { LucideIcon } from 'lucide-react';
import { Check } from 'lucide-react';

import { cn } from '@/lib/utils';

export type BuilderNavStep<K extends string> = {
    key: K;
    title: string;
    icon: LucideIcon;
};

/**
 * The builder's section switcher, detached from the settings panel so each
 * option stands on its own card. Earlier sections read as done, the open one
 * is ringed in brand colour. On narrow screens the cards scroll sideways
 * rather than stacking.
 */
export function BuilderNav<K extends string>({
    steps,
    active,
    onSelect,
}: {
    steps: BuilderNavStep<K>[];
    active: K;
    onSelect: (key: K) => void;
}) {
    const activeIndex = steps.findIndex((step) => step.key === active);

    return (
        <nav
            aria-label="Template builder sections"
            className="-mx-1 flex snap-x gap-3 overflow-x-auto px-1 pt-1 pb-2 xl:grid xl:grid-cols-5 xl:overflow-visible"
        >
            {steps.map((step, index) => {
                const isActive = step.key === active;
                const isDone = index < activeIndex;
                const Icon = step.icon;

                return (
                    <button
                        type="button"
                        key={step.key}
                        onClick={() => onSelect(step.key)}
                        aria-current={isActive ? 'step' : undefined}
                        className={cn(
                            'w-[232px] shrink-0 snap-start rounded-2xl bg-card p-4 text-left transition xl:w-auto',
                            'shadow-[0_1px_2px_0_rgb(16_24_40/0.04),0_12px_32px_-14px_rgb(16_24_40/0.16)]',
                            'hover:-translate-y-0.5 hover:shadow-[0_1px_2px_0_rgb(16_24_40/0.06),0_16px_36px_-14px_rgb(16_24_40/0.22)]',
                            'focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none',
                            'dark:shadow-none dark:ring-1 dark:ring-white/10',
                            isActive &&
                                'ring-2 ring-brand-500 dark:ring-2 dark:ring-brand-400',
                        )}
                    >
                        <div className="flex items-center gap-3">
                            <span
                                className={cn(
                                    'grid h-9 w-9 shrink-0 place-items-center rounded-xl transition-colors',
                                    isActive
                                        ? 'bg-brand-600 text-white dark:bg-brand-500'
                                        : isDone
                                          ? 'bg-brand-50 text-brand-600 dark:bg-brand-500/15 dark:text-brand-300'
                                          : 'bg-muted text-muted-foreground',
                                )}
                            >
                                {isDone ? (
                                    <Check className="h-4 w-4" />
                                ) : (
                                    <Icon className="h-4 w-4" />
                                )}
                            </span>

                            <div className="flex min-w-0 items-baseline gap-1.5 text-sm font-semibold">
                                <span className="text-[11px] font-medium text-muted-foreground tabular-nums">
                                    {index + 1}
                                </span>
                                {step.title}
                            </div>
                        </div>
                    </button>
                );
            })}
        </nav>
    );
}
