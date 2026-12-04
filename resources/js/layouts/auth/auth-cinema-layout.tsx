import { CinemaTopBar } from '@/components/cinema/cinema-top-bar';
import ResonanttLogo from '@/components/resonantt-logo';
import { home, login, register } from '@/routes';
import { Link, usePage } from '@inertiajs/react';
import { Info } from 'lucide-react';
import { type PropsWithChildren } from 'react';

const legalLinks = [
    { label: 'Terms', href: '/terms' },
    { label: 'Privacy', href: '/privacy' },
    { label: 'Plans', href: '/#pricing' },
    { label: 'Support', href: '/#contact' },
] as const;

const barPillClass =
    'inline-flex h-7 items-center rounded-full px-3 text-xs font-semibold transition focus-visible:ring-2 focus-visible:ring-white/60 focus-visible:outline-none';

interface AuthLayoutProps {
    title?: string;
    description?: string;
    tagline?: string;
}

/**
 * The sign-in pages in the dashboard's dress: the navy top bar, the band that
 * carries it down with the tagline on it, a white panel holding the form laid
 * over the band's lower edge.
 */
export default function AuthCinemaLayout({
    children,
    title,
    description,
    tagline = 'The busywork handled, your focus where it counts.',
}: PropsWithChildren<AuthLayoutProps>) {
    const path = usePage().url.split('?')[0];
    const onLogin = path === login().url;

    return (
        <div className="flex min-h-dvh flex-col bg-canvas [--page-gutter:1rem] md:[--page-gutter:10%]">
            <CinemaTopBar
                homeHref={home()}
                actions={
                    onLogin ? (
                        <Link
                            href={register()}
                            className={`${barPillClass} bg-brand-300 text-brand-900 hover:bg-brand-200`}
                        >
                            Create account
                        </Link>
                    ) : (
                        <Link
                            href={login()}
                            className={`${barPillClass} bg-white text-brand-900 hover:bg-white/85`}
                        >
                            Sign in
                        </Link>
                    )
                }
            />

            <main className="relative flex-1 px-(--page-gutter) pb-10">
                <div
                    aria-hidden
                    className="absolute inset-x-0 top-0 h-44 rounded-b-[2rem] bg-brand-900 md:inset-x-[2%]"
                />

                <div className="relative mx-auto flex w-full max-w-md flex-col gap-4 pt-3">
                    <p className="flex items-center gap-2 px-1 text-sm text-white">
                        <Info aria-hidden className="size-4 shrink-0" />
                        {tagline}
                    </p>

                    <section className="flex flex-col gap-6 rounded-3xl bg-card p-6 text-card-foreground shadow-[0_1px_2px_0_rgb(11_29_56/0.04),0_16px_36px_-18px_rgb(11_29_56/0.28)] sm:p-8 dark:shadow-none dark:ring-1 dark:ring-white/10">
                        <div className="flex flex-col gap-1.5">
                            <h1 className="text-2xl font-extrabold tracking-tight sm:text-3xl">
                                {title}
                            </h1>
                            {description && (
                                <p className="text-sm text-muted-foreground">
                                    {description}
                                </p>
                            )}
                        </div>
                        {children}
                    </section>

                    <div className="flex flex-col items-center gap-3 px-1 text-xs text-muted-foreground">
                        <span className="inline-flex items-center gap-2">
                            <ResonanttLogo className="h-5 w-auto" />
                            By Resonantt
                        </span>
                        <nav
                            className="flex flex-wrap items-center justify-center gap-x-4 gap-y-1"
                            aria-label="Legal"
                        >
                            {legalLinks.map(({ label, href }) => (
                                <a
                                    key={href}
                                    href={href}
                                    className="transition-colors hover:text-foreground"
                                >
                                    {label}
                                </a>
                            ))}
                        </nav>
                    </div>
                </div>
            </main>
        </div>
    );
}
