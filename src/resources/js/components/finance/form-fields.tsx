import type { ComponentProps, ReactNode } from 'react';
import { Label } from '@/components/ui/label';
import { cn } from '@/lib/utils';

/**
 * Single help text for every field where money is typed (linked to the
 * field with aria-describedby through Field's hint).
 */
export const AMOUNT_HINT =
    '12.34 y 12,34 equivalen a 12 dólares y 34 centavos. Sin separador de miles.';

/**
 * Help text of every transfer-fee field. It omits "Sin separador de miles"
 * on purpose (wording approved in prompt 8).
 */
export const FEE_HINT =
    'Valor de servicio del banco. Vacío o 0: sin comisión. 12.34 y 12,34 equivalen a 12 dólares y 34 centavos.';

/** Errors returned by the server, including the general "form" error. */
export function formErrors(errors: object): Record<string, string | undefined> {
    return errors as Record<string, string | undefined>;
}

export function FieldError({ id, message }: { id: string; message?: string }) {
    if (!message) {
        return null;
    }

    return (
        <p id={id} className="text-sm text-destructive-foreground">
            {message}
        </p>
    );
}

/** General form error (key "form"), announced to screen readers. */
export function FormError({ message }: { message?: string }) {
    if (!message) {
        return null;
    }

    return (
        <div
            role="alert"
            className="rounded-lg border border-danger-line bg-danger-subtle px-3 py-2 text-sm text-danger-fg"
        >
            {message}
        </div>
    );
}

export function Field({
    id,
    label,
    error,
    hint,
    children,
    className,
}: {
    id: string;
    label: string;
    error?: string;
    hint?: ReactNode;
    children: ReactNode;
    className?: string;
}) {
    return (
        <div className={cn('grid gap-1.5', className)}>
            <Label htmlFor={id}>{label}</Label>
            {children}
            {hint && (
                <p id={`${id}-hint`} className="text-sm text-muted-foreground">
                    {hint}
                </p>
            )}
            <FieldError id={`${id}-error`} message={error} />
        </div>
    );
}

/**
 * Two fields side by side in equal columns at every width. Each child Field
 * takes PAIRED_FIELD so its label, input, hint and error rows line up with
 * the other column (a subgrid): both inputs stay on one line even when only
 * one label wraps.
 */
export function FieldPair({ children }: { children: ReactNode }) {
    return <div className="grid grid-cols-2 gap-x-3">{children}</div>;
}

/** className for each Field inside FieldPair. */
export const PAIRED_FIELD =
    'row-span-4 grid-rows-subgrid gap-y-1.5 [&>label]:self-end';

/** aria attributes linking a control with its hint and error. */
export function describedBy(id: string, error?: string, hint?: boolean) {
    const ids = [hint ? `${id}-hint` : null, error ? `${id}-error` : null]
        .filter(Boolean)
        .join(' ');

    return {
        'aria-invalid': error ? true : undefined,
        'aria-describedby': ids || undefined,
    } as const;
}

/** Native select styled like the kit's inputs. */
export function NativeSelect({
    className,
    ...props
}: ComponentProps<'select'>) {
    return (
        <select
            className={cn(
                'flex h-10 w-full rounded-md border border-input bg-card px-3 text-base text-foreground outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring disabled:cursor-not-allowed disabled:opacity-60 aria-invalid:border-destructive max-sm:min-h-11 md:text-sm',
                className,
            )}
            {...props}
        />
    );
}

/** Native checkbox with a visible label (keeps form semantics simple). */
export function CheckboxField({
    id,
    label,
    checked,
    disabled,
    onChange,
    error,
    hint,
}: {
    id: string;
    label: string;
    checked: boolean;
    disabled?: boolean;
    onChange: (checked: boolean) => void;
    error?: string;
    hint?: ReactNode;
}) {
    return (
        <div className="grid gap-1.5">
            <div className="flex min-h-11 items-center gap-3">
                <input
                    id={id}
                    type="checkbox"
                    className="size-5 shrink-0 accent-primary disabled:cursor-not-allowed"
                    checked={checked}
                    disabled={disabled}
                    onChange={(event) => onChange(event.target.checked)}
                    {...describedBy(id, error, Boolean(hint))}
                />
                <Label
                    htmlFor={id}
                    className={cn(disabled && 'text-muted-foreground')}
                >
                    {label}
                </Label>
            </div>
            {hint && (
                <p id={`${id}-hint`} className="text-sm text-muted-foreground">
                    {hint}
                </p>
            )}
            <FieldError id={`${id}-error`} message={error} />
        </div>
    );
}
