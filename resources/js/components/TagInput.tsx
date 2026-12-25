import { X } from 'lucide-react';
import { type KeyboardEvent, useId, useState } from 'react';
import type { PresetTerm } from '@/contracts/pages';
import { cn } from '@/lib/utils';

type TagInputProps = {
    id: string;
    values: string[];
    onChange: (values: string[]) => void;
    /** When given, only these can be added, found by label or code as you type. Without them any text can. */
    options?: PresetTerm[];
    /** Codes already used elsewhere, left out of the suggestions. */
    unavailable?: string[];
    placeholder?: string;
    /** Shown in the input once at least one chip is already present. */
    addPlaceholder?: string;
    /** For short codes and title words that are often pasted as a comma-separated list. */
    splitOnComma?: boolean;
    format?: (text: string) => string;
    invalid?: boolean;
    describedBy?: string;
};

/**
 * A list of values as removable chips with a text box to add more. With options it is an autocomplete: arrow keys move
 * through the suggestions and Enter picks one.
 */
export default function TagInput({
    id,
    values,
    onChange,
    options,
    unavailable = [],
    placeholder,
    addPlaceholder,
    splitOnComma = false,
    format = (text) => text,
    invalid = false,
    describedBy,
}: TagInputProps) {
    const listId = useId();
    const [text, setText] = useState('');
    const [open, setOpen] = useState(false);
    const [highlighted, setHighlighted] = useState(0);

    const query = text.trim().toLowerCase();
    const suggestions = (options ?? []).filter(
        (option) =>
            !values.includes(option.code) &&
            !unavailable.includes(option.code) &&
            (option.label.toLowerCase().includes(query) || option.code.includes(query)),
    );
    const showSuggestions = options !== undefined && open && suggestions.length > 0;
    const active = Math.min(highlighted, suggestions.length - 1);
    const labelOf = (value: string) => options?.find((option) => option.code === value)?.label ?? value;

    const add = (entries: string[]) => {
        const added = entries.map((entry) => format(entry.trim())).filter((entry) => entry !== '' && !values.includes(entry));

        if (added.length > 0) {
            onChange([...values, ...new Set(added)]);
        }
    };

    const pick = (code: string) => {
        add([code]);
        setText('');
        setHighlighted(0);
    };

    const commit = () => {
        if (options === undefined) {
            add([text]);
            setText('');

            return;
        }

        const exact = options.find((option) => option.code === query || option.label.toLowerCase() === query);

        if (exact !== undefined) {
            pick(exact.code);
        }
    };

    const type = (value: string) => {
        setOpen(true);
        setHighlighted(0);

        if (splitOnComma && value.includes(',')) {
            const parts = value.split(',');
            const rest = parts.pop() ?? '';
            add(parts);
            setText(rest);

            return;
        }

        setText(value);
    };

    const onKeyDown = (event: KeyboardEvent<HTMLInputElement>) => {
        if (event.key === 'Enter') {
            // Enter adds a value; it must not submit the whole form.
            event.preventDefault();

            if (showSuggestions) {
                pick(suggestions[active].code);
            } else {
                commit();
            }
        } else if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
            event.preventDefault();
            setOpen(true);
            const step = event.key === 'ArrowDown' ? 1 : -1;
            setHighlighted(suggestions.length === 0 ? 0 : (active + step + suggestions.length) % suggestions.length);
        } else if (event.key === 'Escape') {
            setOpen(false);
        } else if (event.key === 'Backspace' && text === '' && values.length > 0) {
            onChange(values.slice(0, -1));
        }
    };

    return (
        <div className="relative">
            <div
                className={cn(
                    'flex min-h-9 flex-wrap items-center gap-1.5 rounded-lg border border-input bg-input-bg px-2.5 py-1.5 transition-colors hover:border-ring/60 focus-within:border-ring focus-within:ring-3 focus-within:ring-ring/50',
                    invalid && 'border-destructive focus-within:border-destructive focus-within:ring-destructive/25',
                )}
            >
                {values.map((value) => (
                    <span key={value} className="inline-flex items-center gap-1 rounded-full border border-border bg-background py-0.5 pr-1 pl-2.5 text-xs font-medium text-foreground">
                        {labelOf(value)}
                        <button
                            type="button"
                            onClick={() => onChange(values.filter((other) => other !== value))}
                            className="relative rounded-full p-0.5 text-muted-foreground after:absolute after:-inset-1 transition-colors hover:bg-accent hover:text-foreground"
                            aria-label={`Remove ${labelOf(value)}`}
                        >
                            <X className="size-3" aria-hidden="true" />
                        </button>
                    </span>
                ))}
                <input
                    id={id}
                    type="text"
                    value={text}
                    placeholder={values.length === 0 ? placeholder : addPlaceholder}
                    autoComplete="off"
                    role={options === undefined ? undefined : 'combobox'}
                    aria-expanded={options === undefined ? undefined : showSuggestions}
                    aria-controls={showSuggestions ? listId : undefined}
                    aria-activedescendant={showSuggestions ? `${listId}-${suggestions[active].code}` : undefined}
                    aria-invalid={invalid}
                    aria-describedby={describedBy}
                    onChange={(event) => type(event.target.value)}
                    onKeyDown={onKeyDown}
                    onFocus={() => setOpen(true)}
                    onBlur={() => {
                        setOpen(false);
                        commit();
                    }}
                    className="h-6 min-w-32 flex-1 bg-transparent text-sm outline-none placeholder:text-muted-foreground"
                />
                {options === undefined && text.trim() !== '' && (
                    <button
                        type="button"
                        onMouseDown={(event) => event.preventDefault()}
                        onClick={commit}
                        className="rounded-md px-2 py-0.5 text-xs font-semibold text-ring transition-colors hover:bg-accent"
                    >
                        Add
                    </button>
                )}
            </div>
            {showSuggestions && (
                <ul id={listId} role="listbox" className="absolute z-20 mt-1.5 max-h-60 w-full overflow-auto rounded-lg border border-border bg-popover p-1 text-sm shadow-xl">
                    {suggestions.map((option, index) => (
                        <li
                            key={option.code}
                            id={`${listId}-${option.code}`}
                            role="option"
                            aria-selected={index === active}
                            ref={index === active ? (node) => node?.scrollIntoView({ block: 'nearest' }) : undefined}
                            // Keeps focus in the text box, so picking with the mouse does not close the list first.
                            onMouseDown={(event) => event.preventDefault()}
                            onMouseEnter={() => setHighlighted(index)}
                            onClick={() => pick(option.code)}
                            className={cn('flex cursor-pointer justify-between gap-3 rounded-md px-2.5 py-1.5', index === active && 'bg-accent text-accent-foreground')}
                        >
                            <span>{option.label}</span>
                            <span className="font-mono text-xs text-muted-foreground">{option.code}</span>
                        </li>
                    ))}
                </ul>
            )}
        </div>
    );
}
