const PRESSABLE = 'button, [role="button"], input[type="submit"]';

const TAP_DURATION_MS = 8;

/**
 * Gives every button a short tap of vibration when pressed.
 *
 * Delegated from the document rather than wired into `<Button>` because most
 * of the app's buttons are plain `<button>` elements or Radix triggers. Only
 * browsers that implement `navigator.vibrate` (Chrome on Android) respond;
 * iOS Safari and desktops ignore it silently.
 */
export const initializeHaptics = (): void => {
    if (typeof navigator === 'undefined' || !('vibrate' in navigator)) {
        return;
    }

    document.addEventListener(
        'click',
        (event) => {
            const pressed = (event.target as Element | null)?.closest?.(
                PRESSABLE,
            );

            if (
                !pressed ||
                pressed.matches(':disabled') ||
                pressed.getAttribute('aria-disabled') === 'true'
            ) {
                return;
            }

            navigator.vibrate(TAP_DURATION_MS);
        },
        { capture: true, passive: true },
    );
};
