/**
 * Copies text and says whether it worked. Browsers offer the clipboard API only over https, and a self-hosted Sift may
 * be opened over plain http, so there it falls back to copying a selection.
 */
export async function copyText(text: string): Promise<boolean> {
    if (navigator.clipboard !== undefined) {
        try {
            await navigator.clipboard.writeText(text);

            return true;
        } catch {
            // Refused by the browser; the selection may still work.
        }
    }

    const focused = document.activeElement;
    const field = document.createElement('textarea');
    field.value = text;
    field.setAttribute('readonly', '');
    field.className = 'sr-only';
    document.body.append(field);
    field.select();
    const copied = document.execCommand('copy');
    field.remove();

    if (focused instanceof HTMLElement) {
        focused.focus();
    }

    return copied;
}
