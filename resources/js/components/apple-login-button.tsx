import NiloSpinner from '@/components/nilo-spinner';
import { cn } from '@/lib/utils';
import { type MouseEvent, useState } from 'react';

interface AppleLoginButtonProps {
    label?: string;
    tabIndex?: number;
    iconOnly?: boolean;
    intent?: 'login' | 'register';
    disabled?: boolean;
    onDisabledClick?: () => void;
}

const AppleIcon = () => (
    <svg
        className="h-5 w-5 text-black dark:text-white"
        viewBox="0 0 24 24"
        aria-hidden="true"
    >
        <path
            fill="currentColor"
            d="M12.152 6.896c-.948 0-2.415-1.078-3.96-1.04-2.04.027-3.91 1.183-4.961 3.014-2.117 3.675-.546 9.103 1.519 12.09 1.013 1.454 2.208 3.09 3.792 3.039 1.52-.065 2.09-.987 3.935-.987 1.831 0 2.35.987 3.96.948 1.637-.026 2.676-1.48 3.676-2.948 1.156-1.688 1.636-3.325 1.662-3.415-.039-.013-3.182-1.221-3.22-4.857-.026-3.04 2.48-4.494 2.597-4.559-1.429-2.09-3.623-2.324-4.39-2.376-2-.156-3.675 1.09-4.61 1.09zM15.53 3.83c.843-1.012 1.4-2.427 1.245-3.83-1.207.052-2.662.805-3.532 1.818-.78.896-1.454 2.338-1.273 3.714 1.338.104 2.715-.688 3.559-1.701"
        />
    </svg>
);

export default function AppleLoginButton({
    label = 'Continue with Apple',
    tabIndex,
    iconOnly = false,
    intent = 'login',
    disabled = false,
    onDisabledClick,
}: AppleLoginButtonProps) {
    const [loading, setLoading] = useState(false);

    const href =
        intent === 'register'
            ? '/auth/apple?intent=register&terms=1'
            : '/auth/apple';

    const handleClick = (event: MouseEvent): void => {
        if (disabled || loading) {
            event.preventDefault();
            if (disabled) {
                onDisabledClick?.();
            }

            return;
        }

        setLoading(true);
    };

    if (iconOnly) {
        return (
            <a
                href={href}
                onClick={handleClick}
                tabIndex={disabled ? -1 : tabIndex}
                aria-label={label}
                aria-disabled={disabled || loading}
                aria-busy={loading}
                title={label}
                className={cn(
                    'inline-flex size-11 items-center justify-center rounded-full border border-border bg-white shadow-sm transition-all hover:bg-gray-50 hover:shadow-md active:scale-[0.99] dark:border-input dark:bg-white/[0.04] dark:hover:bg-white/[0.08]',
                    (disabled || loading) && 'cursor-not-allowed opacity-50',
                )}
            >
                {loading ? <NiloSpinner size={22} /> : <AppleIcon />}
            </a>
        );
    }

    return (
        <a
            href={href}
            onClick={handleClick}
            tabIndex={disabled ? -1 : tabIndex}
            aria-disabled={disabled || loading}
            aria-busy={loading}
            className={cn(
                'inline-flex h-11 w-full items-center justify-center gap-3 rounded-full border border-border bg-white px-4 text-[15px] font-medium text-gray-700 shadow-sm transition-all hover:bg-gray-50 hover:shadow-md active:scale-[0.99] dark:border-input dark:bg-white/[0.04] dark:text-foreground dark:hover:bg-white/[0.08]',
                (disabled || loading) && 'cursor-not-allowed opacity-50',
            )}
        >
            {loading ? (
                <>
                    <NiloSpinner size={20} />
                    Connecting…
                </>
            ) : (
                <>
                    <AppleIcon />
                    {label}
                </>
            )}
        </a>
    );
}
