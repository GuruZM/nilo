import { cn } from '@/lib/utils';
import { motion, useReducedMotion } from 'framer-motion';

/**
 * An invoice folded into a boat, coming down the river: Nilo is named for the
 * Nile. It sails in once and stays put, so it never competes with the words
 * under it. The nearest wave is the dialog's own surface.
 */
export default function PaperBoatScene({ className }: { className?: string }) {
    const reduceMotion = useReducedMotion();

    return (
        <svg
            viewBox="0 0 448 120"
            preserveAspectRatio="xMidYMax slice"
            aria-hidden
            className={cn('bg-brand-100 dark:bg-brand-800', className)}
        >
            <path
                d="M0 78C48 60 96 60 150 74s104 16 158 0 96-16 140-2v48H0Z"
                className="fill-brand-300 dark:fill-brand-600"
            />

            <motion.g
                initial={reduceMotion ? false : { x: -90, y: 5, rotate: -7 }}
                animate={{ x: 0, y: 0, rotate: 0 }}
                transition={{ duration: 1.1, ease: [0.22, 1, 0.36, 1] }}
            >
                <path d="M284 20v-12l17 6Z" fill="#ff5757" />
                <path d="M284 20 252 74h32Z" fill="#ffffff" />
                <path d="M284 20 316 74h-32Z" className="fill-brand-200" />
                <path
                    d="M274 50h7M268 60h13"
                    strokeWidth="3"
                    strokeLinecap="round"
                    className="stroke-brand-300"
                />
                <path d="M222 58 284 74 264 106h-18Z" fill="#ffffff" />
                <path
                    d="M346 58 284 74 304 106h18Z"
                    className="fill-brand-200"
                />
                <path d="M284 74 264 106h40Z" className="fill-brand-50" />
            </motion.g>

            <path
                d="M0 92c50-14 92-12 142 0s104 12 156 0 100-12 150 0v28H0Z"
                className="fill-brand-500"
            />
            <path
                d="M0 108c60-10 110-6 168 2s118 8 172 0 78-8 108-2v16H0Z"
                className="fill-background"
            />
        </svg>
    );
}
