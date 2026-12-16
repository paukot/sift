/**
 * The preset form edits the configuration document itself, the same JSON the server parses. Values may have any shape
 * after a hand edit of the JSON, so every read goes through a helper that tolerates it; the server reports what is wrong.
 */
export type PresetDocument = Record<string, unknown>;

export function parseDocument(text: string): PresetDocument | null {
    try {
        const value: unknown = JSON.parse(text);

        return isRecord(value) ? value : null;
    } catch {
        return null;
    }
}

function isRecord(value: unknown): value is Record<string, unknown> {
    return typeof value === 'object' && value !== null && !Array.isArray(value);
}

export function asRecord(value: unknown): Record<string, unknown> {
    return isRecord(value) ? value : {};
}

export function asText(value: unknown): string {
    return typeof value === 'string' ? value : '';
}

export function asList(value: unknown): string[] {
    return Array.isArray(value) ? value.filter((item): item is string => typeof item === 'string') : [];
}

/** The text of a number input. */
export function asNumberText(value: unknown): string {
    return typeof value === 'number' ? String(value) : '';
}

/** An empty input means "not set", which the parser reads as the field being omitted. */
export function toNumber(text: string): number | null {
    return text.trim() === '' ? null : Number(text);
}

export type FieldErrors = Record<string, string | undefined>;

/**
 * The server's messages for one field and everything under it. Keys look like `configuration.skills.requiredAny.0`, and
 * each message repeats its path, which is noise beside the field itself.
 */
export function errorFor(errors: FieldErrors, path: string): string | undefined {
    const field = `configuration.${path}`;
    const messages = Object.entries(errors)
        .filter(([key]) => key === field || key.startsWith(`${field}.`))
        .map(([key, message]) => {
            const prefix = `${key.slice('configuration.'.length)}: `;

            return message?.startsWith(prefix) === true ? message.slice(prefix.length) : message;
        });

    return messages.length === 0 ? undefined : messages.join(' ');
}

/**
 * Moves one weight and shares what is left of 100 among the others in proportion to what they had, so the sliders
 * always add up to 100. Leftover points from rounding go to the largest remainders.
 */
export function rebalanceWeights(weights: Record<string, number>, keys: string[], changed: string, value: number): Record<string, number> {
    const target = Math.min(100, Math.max(0, Math.round(value)));
    const others = keys.filter((key) => key !== changed);
    const remaining = 100 - target;
    const current = others.reduce((sum, key) => sum + (weights[key] ?? 0), 0);
    const shares = others.map((key) => {
        const exact = current === 0 ? remaining / others.length : ((weights[key] ?? 0) * remaining) / current;

        return { key, points: Math.floor(exact), rest: exact - Math.floor(exact) };
    });

    const leftover = remaining - shares.reduce((sum, share) => sum + share.points, 0);
    [...shares]
        .sort((left, right) => right.rest - left.rest)
        .slice(0, leftover)
        .forEach((share) => share.points++);

    const points = new Map(shares.map((share) => [share.key, share.points]));

    return Object.fromEntries(keys.map((key) => [key, key === changed ? target : (points.get(key) ?? 0)]));
}
