import { cn } from '@/lib/utils';
import * as React from 'react';

interface AuthNoticeProps {
    tone?: 'info' | 'error';
    children: React.ReactNode;
}

/** A banner for status and error messages above an auth form. */
export default function AuthNotice({
    tone = 'info',
    children,
}: AuthNoticeProps): React.ReactElement {
    return (
        <div
            role={tone === 'error' ? 'alert' : 'status'}
            className={cn(
                'rounded-xl border px-4 py-3 text-center text-sm font-medium',
                tone === 'error'
                    ? 'border-destructive/20 bg-destructive/10 text-destructive'
                    : 'border-brand/20 bg-brand-50 text-brand dark:bg-brand-950/50 dark:text-brand-300',
            )}
        >
            {children}
        </div>
    );
}
