/**
 * Shared Tailwind class strings, so focus styling and buttons look the same on every page.
 */
export const focusRing =
    'focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-indigo-600';

const buttonBase = `inline-flex items-center justify-center rounded-md px-3 py-1.5 text-sm font-medium disabled:cursor-not-allowed disabled:opacity-50 ${focusRing}`;

export const buttonPrimary = `${buttonBase} bg-indigo-600 text-white hover:bg-indigo-700`;

export const buttonSecondary = `${buttonBase} border border-slate-300 bg-white text-slate-900 hover:bg-slate-50`;

export const buttonDanger = `${buttonBase} bg-red-700 text-white hover:bg-red-800`;
