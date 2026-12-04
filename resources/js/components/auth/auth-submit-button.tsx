import NiloSpinner from '@/components/nilo-spinner';
import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';
import { ArrowRight } from 'lucide-react';
import * as React from 'react';

interface AuthSubmitButtonProps extends React.ComponentProps<typeof Button> {
    processing?: boolean;
}

/**
 * The full-width primary action shared by every auth screen: a spinner while
 * the form is in flight, the label and a nudging arrow otherwise.
 */
export default function AuthSubmitButton({
    processing = false,
    disabled,
    className,
    children,
    type = 'submit',
    ...props
}: AuthSubmitButtonProps): React.ReactElement {
    return (
        <Button
            type={type}
            disabled={disabled ?? processing}
            className={cn(
                'group h-11 w-full rounded-full bg-brand text-sm font-semibold text-white shadow-[0_6px_16px_-6px_rgb(11_29_56/0.45)] transition-colors duration-200 hover:bg-brand-700 active:scale-[0.99] dark:bg-brand-500 dark:hover:bg-brand-400',
                className,
            )}
            {...props}
        >
            {processing ? (
                <NiloSpinner size={16} />
            ) : (
                <>
                    {children}
                    <ArrowRight className="size-4 transition-transform duration-200 group-hover:translate-x-0.5" />
                </>
            )}
        </Button>
    );
}
