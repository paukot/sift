import { useEffect, useRef, useState } from 'react';

const STORAGE_KEY = 'sift.feed-shortcuts';

function readEnabled(): boolean {
    try {
        return window.localStorage.getItem(STORAGE_KEY) !== 'off';
    } catch {
        return true;
    }
}

/** Whether this browser uses the feed's single-key shortcuts. They are on until the user turns them off. */
export function useShortcutPreference(): [boolean, (enabled: boolean) => void] {
    const [enabled, setEnabled] = useState(() => typeof window === 'undefined' || readEnabled());

    return [
        enabled,
        (next) => {
            setEnabled(next);

            try {
                window.localStorage.setItem(STORAGE_KEY, next ? 'on' : 'off');
            } catch {
                // Private windows may refuse storage; the choice then lasts until the page is closed.
            }
        },
    ];
}

export type FeedShortcuts = Partial<Record<string, () => void>>;

/** Keys that may repeat while held down. Every other one acts once per press. */
const REPEATABLE = new Set(['j', 'k']);

function isTyping(target: EventTarget | null): boolean {
    return target instanceof HTMLElement && (target.isContentEditable || target.closest('input:not([type="checkbox"]), textarea, select') !== null);
}

function isActivating(target: EventTarget | null): boolean {
    return target instanceof HTMLElement && target.closest('a, button, summary, [role="checkbox"], [role="switch"]') !== null;
}

/**
 * Runs the handler of a single key. Keys are left alone while the user types, holds a modifier or has a dialog, menu or
 * popover open, and Enter keeps its own meaning on a link or a button.
 */
export function useFeedShortcuts(enabled: boolean, shortcuts: FeedShortcuts): void {
    const current = useRef(shortcuts);

    useEffect(() => {
        current.current = shortcuts;
    });

    useEffect(() => {
        if (!enabled) {
            return;
        }

        const onKeyDown = (event: KeyboardEvent) => {
            if (event.defaultPrevented || event.ctrlKey || event.metaKey || event.altKey || event.isComposing || isTyping(event.target)) {
                return;
            }

            const key = event.key.length === 1 ? event.key.toLowerCase() : event.key;
            const handler = current.current[key];

            if (handler === undefined || (event.repeat && !REPEATABLE.has(key)) || (key === 'Enter' && isActivating(event.target))) {
                return;
            }

            if (document.querySelector('[role="dialog"], [role="alertdialog"], [role="menu"], [role="listbox"]') !== null) {
                return;
            }

            event.preventDefault();
            handler();
        };

        window.addEventListener('keydown', onKeyDown);

        return () => window.removeEventListener('keydown', onKeyDown);
    }, [enabled]);
}
