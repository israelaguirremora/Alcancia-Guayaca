import { ChevronDown } from 'lucide-react';
import type { KeyboardEvent, Ref } from 'react';
import { useEffect, useId, useRef, useState } from 'react';
import { Label } from '@/components/ui/label';
import { cn } from '@/lib/utils';
import { candidates } from '@/routes/refunds';
import type { RefundExpense } from '@/types/finance';

const DEBOUNCE_MS = 250;

function optionText(expense: RefundExpense): string {
    return `${expense.label} · ${expense.date_label}`;
}

/**
 * Picker of the expense being refunded (ARIA 1.2 combobox with a listbox
 * popup, same keyboard pattern as AccountCombobox). The options come from
 * refunds.candidates: the server searches the note, the category and the
 * account (debounced) and sends every text already formatted. The number of
 * results is announced in a polite live region.
 */
export function ExpenseCombobox({
    id,
    label,
    value,
    onChange,
    error,
    inputRef,
}: {
    id: string;
    label: string;
    value: RefundExpense | null;
    onChange: (expense: RefundExpense) => void;
    error?: string;
    inputRef?: Ref<HTMLInputElement>;
}) {
    const listboxId = useId();
    const hintId = `${id}-hint`;
    const errorId = `${id}-error`;
    const statusId = `${id}-status`;

    const [open, setOpen] = useState(false);
    const [query, setQuery] = useState<string | null>(null);
    const [active, setActive] = useState(0);
    const [results, setResults] = useState<RefundExpense[] | null>(null);
    const [loading, setLoading] = useState(false);
    const [failed, setFailed] = useState(false);
    const listRef = useRef<HTMLUListElement>(null);
    const requestRef = useRef<AbortController | null>(null);

    const search = query?.trim() ?? '';

    // Debounced search while the list is open; the previous request is aborted.
    useEffect(() => {
        if (!open) {
            return;
        }

        const timer = window.setTimeout(() => {
            requestRef.current?.abort();
            const controller = new AbortController();
            requestRef.current = controller;
            setLoading(true);
            setFailed(false);

            fetch(
                candidates.url({ query: search === '' ? {} : { q: search } }),
                {
                    headers: {
                        Accept: 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                    signal: controller.signal,
                },
            )
                .then((response) => {
                    if (!response.ok) {
                        throw new Error(String(response.status));
                    }

                    return response.json() as Promise<{
                        expenses: RefundExpense[];
                    }>;
                })
                .then((data) => {
                    setResults(data.expenses);
                    setActive(0);
                    setLoading(false);
                })
                .catch((reason: unknown) => {
                    if (
                        reason instanceof DOMException &&
                        reason.name === 'AbortError'
                    ) {
                        return;
                    }

                    setResults([]);
                    setFailed(true);
                    setLoading(false);
                });
        }, DEBOUNCE_MS);

        return () => window.clearTimeout(timer);
    }, [open, search]);

    useEffect(() => () => requestRef.current?.abort(), []);

    const options = results ?? [];
    const inputValue = query ?? (value ? optionText(value) : '');
    const activeOption = open ? options[active] : undefined;

    const status = !open
        ? ''
        : loading || results === null
          ? 'Buscando gastos…'
          : failed
            ? 'No se pudo cargar la lista de gastos. Inténtalo de nuevo.'
            : options.length === 0
              ? 'No hay gastos reembolsables que coincidan.'
              : options.length === 1
                ? '1 gasto reembolsable.'
                : `${options.length} gastos reembolsables.`;

    const close = () => {
        setOpen(false);
        setQuery(null);
    };

    const choose = (expense: RefundExpense) => {
        onChange(expense);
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
                    setOpen(true);
                } else if (options.length > 0) {
                    move((active + 1) % options.length);
                }

                break;
            case 'ArrowUp':
                event.preventDefault();

                if (!open) {
                    setOpen(true);
                } else if (options.length > 0) {
                    move((active - 1 + options.length) % options.length);
                }

                break;
            case 'Home':
                if (open && options.length > 0) {
                    event.preventDefault();
                    move(0);
                }

                break;
            case 'End':
                if (open && options.length > 0) {
                    event.preventDefault();
                    move(options.length - 1);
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

    const describedBy = [hintId, error ? errorId : null]
        .filter(Boolean)
        .join(' ');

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
                    placeholder="Busca por nota, categoría o cuenta…"
                    value={inputValue}
                    onChange={(event) => {
                        setQuery(event.target.value);
                        setActive(0);
                        setOpen(true);
                    }}
                    onClick={() => (open ? close() : setOpen(true))}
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
                    aria-busy={loading || undefined}
                    hidden={!open}
                    className="absolute z-50 mt-1 max-h-72 w-full overflow-y-auto rounded-md border border-border bg-popover p-1 text-popover-foreground shadow-md"
                >
                    {options.length === 0 ? (
                        <li
                            role="presentation"
                            className="px-3 py-2 text-sm text-muted-foreground"
                        >
                            {status}
                        </li>
                    ) : (
                        options.map((option, index) => (
                            <li
                                key={option.id}
                                id={`${listboxId}-${option.id}`}
                                data-index={index}
                                role="option"
                                aria-selected={option.id === value?.id}
                                // Keep focus in the input while clicking.
                                onMouseDown={(event) => event.preventDefault()}
                                onClick={() => choose(option)}
                                onMouseMove={() => setActive(index)}
                                className={cn(
                                    'flex min-h-11 cursor-pointer items-center justify-between gap-3 rounded-sm px-3 py-1.5 text-sm',
                                    index === active &&
                                        'bg-accent text-accent-foreground',
                                )}
                            >
                                <span className="min-w-0">
                                    <span className="block truncate font-medium">
                                        {option.label}
                                    </span>
                                    <span className="block text-xs text-muted-foreground">
                                        {option.date_label} ·{' '}
                                        {option.account_name}
                                    </span>
                                </span>
                                <span className="shrink-0 text-right text-xs text-muted-foreground tabular-nums">
                                    Reembolsable {option.remaining_formatted}
                                    <span className="block">
                                        de {option.amount_formatted}
                                    </span>
                                </span>
                            </li>
                        ))
                    )}
                </ul>
            </div>
            <p id={hintId} className="text-sm text-muted-foreground">
                {value
                    ? `Gasto de ${value.amount_formatted} con ${value.account_name}. Reembolsable: ${value.remaining_formatted}.`
                    : 'Escribe para buscar y usa las flechas para elegir.'}
            </p>
            <p id={statusId} aria-live="polite" className="sr-only">
                {status}
            </p>
            {error && (
                <p id={errorId} className="text-sm text-destructive-foreground">
                    {error}
                </p>
            )}
        </div>
    );
}
