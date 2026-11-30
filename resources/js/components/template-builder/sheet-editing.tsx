import { Eye, EyeOff, Pencil } from 'lucide-react';
import * as React from 'react';

import { cn } from '@/lib/utils';

/**
 * Whether the preview sheet takes edits in place. The builder turns it on
 * from the tablet breakpoint up; on phones the sheet is too cramped, so the
 * form in the settings panel stays the only way in.
 */
export const SheetEditable = React.createContext(false);

export function useSheetEditable(): boolean {
    return React.useContext(SheetEditable);
}

const FIELD_CLASS = cn(
    'block w-full min-w-0 cursor-text rounded-sm bg-transparent p-0 placeholder:italic placeholder:opacity-60',
    'outline-1 outline-offset-2 outline-transparent transition-[outline-color] outline-dashed',
    'hover:outline-brand-400 focus:outline-brand-500 focus:outline-solid',
);

/**
 * Text on the sample sheet that the user can type into directly. It wears
 * the surrounding print styles (font, size, colour come from the parent), and
 * shows a dashed outline on hover so it reads as editable without looking
 * like a form. Multiline fields grow with their content.
 */
export function SheetText({
    value,
    onChange,
    label,
    placeholder,
    multiline = false,
    maxLength,
    className,
}: {
    value: string;
    onChange: (value: string) => void;
    /** Read out to screen readers; the sheet has no visible labels. */
    label: string;
    placeholder: string;
    multiline?: boolean;
    maxLength?: number;
    className?: string;
}) {
    const areaRef = React.useRef<HTMLTextAreaElement>(null);

    React.useLayoutEffect(() => {
        const area = areaRef.current;
        if (!area) return;
        area.style.height = '0px';
        area.style.height = `${area.scrollHeight}px`;
    }, [value]);

    if (multiline) {
        return (
            <textarea
                ref={areaRef}
                rows={1}
                value={value}
                onChange={(e) => onChange(e.target.value)}
                aria-label={label}
                title={`Click to edit ${label.toLowerCase()}`}
                placeholder={placeholder}
                maxLength={maxLength}
                className={cn(
                    FIELD_CLASS,
                    'resize-none overflow-hidden',
                    className,
                )}
            />
        );
    }

    return (
        <input
            type="text"
            value={value}
            onChange={(e) => onChange(e.target.value)}
            aria-label={label}
            title={`Click to edit ${label.toLowerCase()}`}
            placeholder={placeholder}
            maxLength={maxLength}
            className={cn(FIELD_CLASS, className)}
        />
    );
}

/**
 * A block on the sheet the template can show or hide. While editing, a
 * "Hide" chip appears on hover, and a hidden block leaves a dashed ghost in
 * its place so it can be brought back. Outside editing it simply renders the
 * block or nothing, exactly as the printed document would.
 *
 * `inline` suits single lines like the client email, where a full-width
 * ghost would push the layout around.
 */
export function SheetToggle({
    shown,
    onToggle,
    label,
    inline = false,
    className,
    ghostClassName,
    children,
}: {
    shown: boolean;
    onToggle: (shown: boolean) => void;
    /** What the block is, as in "Hide bank details". */
    label: string;
    inline?: boolean;
    className?: string;
    /** Extra classes for the hidden-state placeholder only, e.g. its margin. */
    ghostClassName?: string;
    children: React.ReactNode;
}) {
    const editable = useSheetEditable();

    if (!editable) {
        return shown ? <>{children}</> : null;
    }

    if (!shown) {
        return (
            <button
                type="button"
                onClick={() => onToggle(true)}
                className={cn(
                    'flex items-center gap-1.5 border border-dashed border-current/30 text-current opacity-55 transition hover:border-brand-400 hover:opacity-100',
                    inline
                        ? 'my-0.5 rounded-md px-1.5 py-0.5 text-[10px]'
                        : 'w-full justify-center rounded-xl px-3 py-3 text-xs',
                    className,
                    ghostClassName,
                )}
            >
                <Eye className="h-3 w-3 shrink-0" />
                Show {label}
            </button>
        );
    }

    return (
        <div className={cn('group/sheet relative', className)}>
            {children}
            <button
                type="button"
                onClick={() => onToggle(false)}
                aria-label={`Hide ${label}`}
                className={cn(
                    'absolute z-10 flex items-center gap-1 rounded-full bg-white px-2 py-0.5 text-[10px] font-medium text-slate-700 shadow-md ring-1 ring-black/10 transition',
                    'opacity-0 group-hover/sheet:opacity-100 hover:text-slate-950 focus-visible:opacity-100',
                    inline
                        ? 'top-1/2 right-0 -translate-y-1/2'
                        : '-top-2.5 -right-2',
                )}
            >
                <EyeOff className="h-3 w-3" />
                Hide
            </button>
        </div>
    );
}

/** One line telling the user the sheet itself is the form. */
export function SheetEditHint({ className }: { className?: string }) {
    return (
        <div
            className={cn(
                'flex items-start gap-3 rounded-2xl bg-brand-50 p-4 text-sm text-brand-800 dark:bg-brand-500/15 dark:text-brand-100',
                className,
            )}
        >
            <Pencil className="mt-0.5 h-4 w-4 shrink-0" />
            <div>
                <div className="font-semibold">Edit right on the sample</div>
                <p className="mt-0.5 text-xs leading-relaxed opacity-90">
                    Click any outlined text on the sheet to type into it. Hover
                    a block and press Hide to leave it off, or press Show on a
                    faded block to bring it back.
                </p>
            </div>
        </div>
    );
}
