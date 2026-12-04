import { SidebarProvider } from '@/components/ui/sidebar';
import { cn } from '@/lib/utils';
import { SharedData } from '@/types/index.d';
import { usePage } from '@inertiajs/react';

interface AppShellProps {
    children: React.ReactNode;
    variant?: 'header' | 'sidebar';
    /** Drops the centred 9/10 column so the shell spans the viewport. */
    fullWidth?: boolean;
}

export function AppShell({
    children,
    variant = 'header',
    fullWidth = false,
}: AppShellProps) {
    const isOpen = usePage<SharedData>().props.sidebarOpen;

    if (variant === 'header') {
        return (
            <div className="flex min-h-screen w-full flex-col">{children}</div>
        );
    }

    return (
        // The brand backdrop sits behind every card-based page so panels read as raised.
        <div className="min-h-svh w-full bg-[#0b1d38] bg-[linear-gradient(rgb(4_12_28/0.5),rgb(4_12_28/0.5)),url(/images/app-backdrop.webp)] bg-cover bg-fixed bg-center">
            <SidebarProvider
                defaultOpen={isOpen}
                style={{ '--sidebar-width': '17rem' } as React.CSSProperties}
                className={cn(
                    'bg-transparent',
                    !fullWidth && 'md:mx-auto md:w-9/10',
                )}
            >
                {children}
            </SidebarProvider>
        </div>
    );
}
