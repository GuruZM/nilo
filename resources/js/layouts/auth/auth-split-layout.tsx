import AppLogoIcon from '@/components/app-logo-icon';
import ResonanttLogo from '@/components/resonantt-logo';
import { home } from '@/routes';
import { Link } from '@inertiajs/react';
import { motion, useReducedMotion } from 'framer-motion';
import { type PropsWithChildren } from 'react';

const legalLinks = [
    { label: 'Terms', href: '/terms' },
    { label: 'Privacy', href: '/privacy' },
    { label: 'Plans', href: '/#pricing' },
    { label: 'Support', href: '/#contact' },
] as const;

interface AuthLayoutProps {
    title?: string;
    description?: string;
    tagline?: string;
}

export default function AuthSplitLayout({
    children,
    title,
    description,
    tagline = 'The busywork handled, your focus where it counts.',
}: PropsWithChildren<AuthLayoutProps>) {
    const reducedMotion = useReducedMotion();

    const hour = new Date().getHours();
    const period = hour < 12 ? 'morning' : hour < 18 ? 'afternoon' : 'evening';

    const fadeUp = (delay: number) => ({
        initial: { opacity: 0, y: reducedMotion ? 0 : 16 },
        animate: { opacity: 1, y: 0 },
        transition: { duration: 0.5, delay, ease: 'easeOut' as const },
    });

    return (
        <div className="grid min-h-dvh lg:grid-cols-[1.05fr_1fr]">
            {/* Brand panel */}
            <div className="relative hidden flex-col justify-start overflow-hidden rounded-r-[2.5rem] bg-gradient-to-br from-brand-700 via-brand-900 to-brand-950 py-10 pr-10 pl-[10vw] text-white shadow-2xl shadow-brand-950/40 lg:flex xl:py-14 xl:pr-14">
                <Link
                    href={home()}
                    aria-label="Nilo home"
                    className="relative z-10 w-fit"
                >
                    <AppLogoIcon className="h-5 w-auto brightness-0 invert" />
                </Link>

                {/*
                 * The greeting and tagline sit side by side only when the
                 * tagline can keep a readable column; below that the row
                 * wraps and the tagline drops under the greeting, carrying
                 * its divider along as a left rule.
                 */}
                <div className="relative z-10 flex flex-1 items-center justify-start">
                    <div className="flex flex-wrap items-center gap-6">
                        <div className="shrink-0">
                            <h2 className="text-[clamp(2.25rem,4vw,3.5rem)] leading-[1.05] font-bold tracking-tight">
                                Good{' '}
                                <span className="animate-shimmer bg-[linear-gradient(110deg,#ffffff,45%,rgba(255,255,255,0.55),55%,#ffffff)] bg-[length:200%_100%] bg-clip-text text-transparent">
                                    {period}
                                </span>
                                ,
                            </h2>
                            <span className="mt-3 block h-1 w-12 rounded-full bg-orange-400" />
                        </div>
                        <p className="max-w-[16rem] min-w-[13rem] flex-1 border-l border-white/15 pl-6 text-sm leading-relaxed text-brand-100/80">
                            {tagline}
                        </p>
                    </div>
                </div>

                <div className="relative z-10 flex items-center justify-between text-xs text-white/60">
                    <span className="inline-flex items-center gap-2 text-white/80">
                        <ResonanttLogo className="h-5 w-auto" />
                        By Resonantt
                    </span>
                    <nav className="flex items-center gap-4" aria-label="Legal">
                        {legalLinks.map(({ label, href }) => (
                            <a
                                key={href}
                                href={href}
                                className="transition-colors hover:text-white"
                            >
                                {label}
                            </a>
                        ))}
                    </nav>
                </div>
            </div>

            {/* Form panel */}
            <div className="relative flex flex-col overflow-hidden bg-background">
                {/* Abstract corner shapes; below lg they would collide with the compact header and footer */}
                <div
                    aria-hidden
                    className="pointer-events-none absolute top-0 right-0 hidden h-28 w-28 rounded-bl-[3.5rem] bg-orange-400/60 lg:block"
                />
                <div
                    aria-hidden
                    className="pointer-events-none absolute right-0 bottom-0 hidden h-24 w-24 rounded-tl-full bg-orange-400/60 lg:block"
                />

                {/* Compact brand header, standing in for the brand panel below lg */}
                <div className="relative z-10 overflow-hidden rounded-b-[2rem] bg-gradient-to-br from-brand-700 via-brand-900 to-brand-950 px-6 pt-[max(1.5rem,env(safe-area-inset-top))] pb-8 text-white shadow-xl shadow-brand-950/25 sm:px-12 lg:hidden">
                    <div
                        aria-hidden
                        className="pointer-events-none absolute top-0 right-0 size-16 rounded-bl-[2rem] bg-orange-400/90"
                    />
                    <div className="relative mx-auto w-full max-w-md">
                        <Link
                            href={home()}
                            aria-label="Nilo home"
                            className="block w-fit"
                        >
                            <AppLogoIcon className="h-5 w-auto brightness-0 invert" />
                        </Link>
                    </div>
                    <motion.div
                        {...fadeUp(0)}
                        className="relative mx-auto mt-7 flex w-full max-w-md flex-col gap-3"
                    >
                        <p className="text-[1.75rem] leading-tight font-bold tracking-tight">
                            Good{' '}
                            <span className="animate-shimmer bg-[linear-gradient(110deg,#ffffff,45%,rgba(255,255,255,0.55),55%,#ffffff)] bg-[length:200%_100%] bg-clip-text text-transparent">
                                {period}
                            </span>
                            ,
                        </p>
                        <p className="max-w-xs border-l-2 border-orange-400 pl-3 text-sm leading-snug text-brand-100/80">
                            {tagline}
                        </p>
                    </motion.div>
                </div>

                <div className="relative z-10 flex flex-1 justify-center px-6 pt-8 pb-10 sm:items-center sm:px-12 sm:py-12 xl:px-16">
                    <motion.div
                        {...fadeUp(reducedMotion ? 0 : 0.08)}
                        className="flex w-full max-w-md flex-col gap-6 sm:gap-8"
                    >
                        <div className="flex flex-col gap-2">
                            <h1 className="text-2xl font-bold tracking-tight text-foreground sm:text-3xl">
                                {title}
                            </h1>
                            {description && (
                                <p className="text-[15px] text-muted-foreground">
                                    {description}
                                </p>
                            )}
                        </div>
                        {children}
                    </motion.div>
                </div>

                <footer className="relative z-10 flex flex-col items-center gap-3 border-t border-border/60 px-6 pt-5 pb-[max(1.5rem,env(safe-area-inset-bottom))] text-xs text-muted-foreground sm:flex-row sm:justify-between sm:px-12 lg:hidden">
                    <span className="inline-flex items-center gap-2">
                        <span className="inline-flex size-6 items-center justify-center rounded-md bg-brand-900 p-1">
                            <ResonanttLogo className="h-full w-auto" />
                        </span>
                        By Resonantt
                    </span>
                    <nav
                        className="flex flex-wrap items-center justify-center gap-x-5 gap-y-2"
                        aria-label="Legal"
                    >
                        {legalLinks.map(({ label, href }) => (
                            <a
                                key={href}
                                href={href}
                                className="py-1 transition-colors hover:text-foreground"
                            >
                                {label}
                            </a>
                        ))}
                    </nav>
                </footer>
            </div>
        </div>
    );
}
