import type { ReactNode } from 'react';
import { sileo, type SileoOptions, type SileoState } from 'sileo';

/**
 * Sonner-style toast API backed by Sileo, so call sites keep using
 * `toast.success('Saved.')` and `toast.loading()` + `{ id }` updates.
 *
 * Sileo renders the title on a single pill, so longer messages move into the
 * expandable description under a short state label.
 */
type ToastOptions = {
    id?: string;
    description?: ReactNode;
    duration?: number | null;
};

const MAX_TITLE_LENGTH = 40;

const stateLabels: Record<SileoState, string> = {
    success: 'Success',
    error: 'Error',
    warning: 'Warning',
    info: 'Info',
    loading: 'Loading',
    action: 'Action',
};

let toastSequence = 0;

function show(
    state: SileoState,
    message: string,
    { id, description, duration }: ToastOptions = {},
): string {
    const fitsInTitle = message.length <= MAX_TITLE_LENGTH;

    const options: SileoOptions & { id: string } = {
        id: id ?? `toast-${++toastSequence}`,
        type: state,
        title: fitsInTitle ? message : stateLabels[state],
        description: fitsInTitle ? description : (description ?? message),
        duration: state === 'loading' ? null : duration,
        styles: { title: 'normal-case!' },
    };

    return sileo.show(options);
}

export const toast = {
    success: (message: string, options?: ToastOptions) =>
        show('success', message, options),
    error: (message: string, options?: ToastOptions) =>
        show('error', message, options),
    warning: (message: string, options?: ToastOptions) =>
        show('warning', message, options),
    info: (message: string, options?: ToastOptions) =>
        show('info', message, options),
    message: (message: string, options?: ToastOptions) =>
        show('info', message, options),
    loading: (message: string, options?: ToastOptions) =>
        show('loading', message, options),
    dismiss: (id: string) => sileo.dismiss(id),
};
