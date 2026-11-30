import { Toaster } from 'sileo';

/**
 * Brand colours for Sileo live in app.css and are driven by the app's CSS
 * variables, so toasts follow light / dark mode automatically.
 */
export function AppToaster() {
    return <Toaster position="top-right" />;
}

export default AppToaster;
