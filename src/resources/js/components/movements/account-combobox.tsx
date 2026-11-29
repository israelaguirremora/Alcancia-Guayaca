import { ChevronDown } from 'lucide-react';
import type { KeyboardEvent, Ref } from 'react';
import { useId, useMemo, useRef, useState } from 'react';
import { Label } from '@/components/ui/label';
import { cn } from '@/lib/utils';
import type { MovementAccount } from '@/types/finance';

/** Case and accent insensitive text used for searching. */
function normalize(text: string): string {
    return text
        .normalize('NFD')
        .replace(/\p{Diacritic}/gu, '')
        .toLowerCase();
}

function optionText(account: MovementAccount): string {
    return account.archived ? `${account.name} (archivada)` : account.name;
}

/**
 * Account picker with search (ARIA 1.2 combobox with a listbox popup):
 * typing filters, ArrowUp/ArrowDown move, Enter selects, Esc closes the list
 * (a second Esc closes the dialog). The selected account may be missing from
 * the options (an archived account while editing): it is shown as it is.
 */
export function AccountCombobox({
    id,
    label,
    options,
    value,
    selected,
    onChange,
    error,
    inputRef,
}: {
    id: string;
    label: string;
    options: MovementAccount[];
    value: number | null;
    /** Display data of the selected account when it is not among the options. */
    selected?: MovementAccount;
    onChange: (id: number | null) => void;
    error?: string;
    inputRef?: Ref<HTMLInputElement>;
}) {
    const listboxId = useId();
    const hintId = `${id}-hint`;
    const errorId = `${id}-error`;
    const current =
        options.find((option) => option.id === value) ??
        (selected && selected.id === value ? selected : undefined);

    const [open, setOpen] = useState(false);
    const [query, setQuery] = useState<string | null>(null);
    const [active, setActive] = useState(0);
    const listRef = useRef<HTMLUListElement>(null);

    const filtered = useMemo(() => {
        if (query === null || query.trim() === '') {
            return options;
        }

        const needle = normalize(query.trim());

        return options.filter((option) =>
            normalize(`${option.name} ${option.type_label}`).includes(needle),
        );
    }, [options, query]);

    const inputValue = query ?? (current ? optionText(current) : '');
    const activeOption = open ? filtered[active] : undefined;

    const openList = () => {
        const index = filtered.findIndex((option) => option.id === value);
        setActive(index >= 0 ? index : 0);
        setOpen(true);
    };

    const close = () => {
        setOpen(false);
        setQuery(null);
    };

    const choose = (account: MovementAccount) => {
        onChange(account.id);
        close();
    };

    const move = (index: number) => {
        setActive(index);
        listRef.current
            ?.querySelector<HTMLElement>(`[data-index="${index}"]`)
            ?.scrollIntoView({ block: 'nearest' });
    };

    const onKeyDown = (event: KeyboardEvent<HTMLInputElement>) => {
        switch (event.key) {
            case 'ArrowDown':
                event.preventDefault();

                if (!open) {
                    openList();
                } else if (filtered.length > 0) {
                    move((active + 1) % filtered.length);
                }

                break;
            case 'ArrowUp':
                event.preventDefault();

                if (!open) {
                    openList();
                } else if (filtered.length > 0) {
                    move((active - 1 + filtered.length) % filtered.length);
                }

                break;
            case 'Home':
                if (open && filtered.length > 0) {
                    event.preventDefault();
                    move(0);
                }

                break;
            case 'End':
                if (open && filtered.length > 0) {
                    event.preventDefault();
                    move(filtered.length - 1);
                }

                break;
            case 'Enter':
                if (open) {
                    // Never submit the form while choosing.
                    event.preventDefault();

                    if (activeOption) {
                        choose(activeOption);
                    }
                }

                break;
            case 'Escape':
                // The dialog ignores this Esc while the list is open (see
                // data-combobox-open); only the list closes.
                if (open) {
                    close();
                }

                break;
            case 'Tab':
                close();
                break;
        }
    };

    const describedBy =
        [hintId, error ? errorId : null].filter(Boolean).join(' ') || undefined;

    return (
        <div className="grid gap-1.5">
            <Label htmlFor={id}>{label}</Label>
            <div className="relative">
                <input
                    ref={inputRef}
                    id={id}
                    type="text"
                    role="combobox"
                    autoComplete="off"
                    spellCheck={false}
                    aria-autocomplete="list"
                    aria-expanded={open}
                    aria-controls={listboxId}
                    aria-activedescendant={
                        activeOption
                            ? `${listboxId}-${activeOption.id}`
                            : undefined
                    }
                    aria-invalid={error ? true : undefined}
                    aria-describedby={describedBy}
                    data-combobox-open={open ? 'true' : undefined}
                    placeholder="Busca por nombre…"
                    value={inputValue}
                    onChange={(event) => {
                        setQuery(event.target.value);
                        setActive(0);
                        setOpen(true);
                    }}
                    onClick={() => (open ? close() : openList())}
                    onBlur={close}
                    onKeyDown={onKeyDown}
                    className="flex h-11 w-full rounded-md border border-input bg-card py-2 pr-10 pl-3 text-base text-foreground outline-none placeholder:text-muted-foreground focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring aria-invalid:border-destructive md:h-10 md:text-sm"
                />
                <ChevronDown
                    aria-hidden="true"
                    className="pointer-events-none absolute top-1/2 right-3 size-4 -translate-y-1/2 text-muted-foreground"
                />
                <ul
                    ref={listRef}
                    id={listboxId}
                    role="listbox"
                    aria-label={label}
                    hidden={!open}
                    className="absolute z-50 mt-1 max-h-64 w-full overflow-y-auto rounded-md border border-border bg-popover p-1 text-popover-foreground shadow-md"
                >
                    {filtered.length === 0 ? (
                        <li
                            role="presentation"
                            className="px-3 py-2 text-sm text-muted-foreground"
                        >
                            Ninguna cuenta coincide.
                        </li>
                    ) : (
                        filtered.map((option, index) => (
                            <li
                                key={option.id}
                                id={`${listboxId}-${option.id}`}
                                data-index={index}
                                role="option"
                                aria-selected={option.id === value}
                                // Keep focus in the input while clicking.
                                onMouseDown={(event) => event.preventDefault()}
                                onClick={() => choose(option)}
                                onMouseMove={() => setActive(index)}
                                className={cn(
                                    'flex min-h-11 cursor-pointer items-center justify-between gap-3 rounded-sm px-3 py-1.5 text-sm md:min-h-9',
                                    index === active &&
                                        'bg-accent text-accent-foreground',
                                )}
                            >
                                <span className="min-w-0">
                                    <span className="block truncate font-medium">
                                        {option.name}
                                    </span>
                                    <span className="block text-xs text-muted-foreground">
                                        {option.type_label}
                                    </span>
                                </span>
                                {option.balance_formatted && (
                                    <span className="shrink-0 text-xs text-muted-foreground tabular-nums">
                                        {option.balance_formatted}
                                    </span>
                                )}
                            </li>
                        ))
                    )}
                </ul>
            </div>
            <p id={hintId} className="text-sm text-muted-foreground">
                {current
                    ? `${current.type_label}${current.balance_formatted ? ` · ${current.balance_formatted}` : ''}${current.archived ? ' · archivada' : ''}`
                    : 'Escribe para buscar y usa las flechas para elegir.'}
            </p>
            {error && (
                <p id={errorId} className="text-sm text-destructive-foreground">
                    {error}
                </p>
            )}
        </div>
    );
}
