import type { ComponentProps } from 'react';
import { Input } from '@/components/ui/input';

/**
 * Keep only what a money field allows: digits and one decimal separator
 * (dot or comma; later separators are dropped), at most 2 decimals, no
 * thousands separators or spaces, and a single leading "-" when allowed.
 * It only filters characters: it never parses or formats money (the server
 * validates the amount with Money).
 */
export function sanitizeMoney(raw: string, allowNegative = false): string {
    const negative = allowNegative && raw.trimStart().startsWith('-');
    let result = '';
    let separator = false;
    let decimals = 0;

    for (const char of raw) {
        if (char >= '0' && char <= '9') {
            if (separator) {
                if (decimals >= 2) {
                    continue;
                }

                decimals++;
            }

            result += char;
        } else if ((char === '.' || char === ',') && !separator) {
            separator = true;
            result += char;
        }
    }

    return (negative ? '-' : '') + result;
}

/** Keep only digits, up to maxDigits. */
export function sanitizeInteger(raw: string, maxDigits: number): string {
    return raw.replace(/\D/g, '').slice(0, maxDigits);
}

type BaseProps = Omit<
    ComponentProps<typeof Input>,
    'type' | 'inputMode' | 'value' | 'onChange'
> & {
    value: string;
    onValueChange: (value: string) => void;
};

/**
 * Text field for money or whole numbers. Not type="number" (Firefox lets
 * letters through and the wheel changes values): a text field with
 * inputmode whose typed and pasted text is filtered on every change.
 */
export function NumericInput(
    props: BaseProps &
        (
            | { kind: 'money'; allowNegative?: boolean }
            | { kind: 'integer'; maxDigits: number }
        ),
) {
    const { value, onValueChange, ...rest } = props;
    const inputProps = { ...rest } as Record<string, unknown>;
    delete inputProps.kind;
    delete inputProps.allowNegative;
    delete inputProps.maxDigits;

    const sanitize = (raw: string) =>
        props.kind === 'money'
            ? sanitizeMoney(raw, props.allowNegative ?? false)
            : sanitizeInteger(raw, props.maxDigits);

    return (
        <Input
            {...(inputProps as ComponentProps<typeof Input>)}
            type="text"
            inputMode={props.kind === 'money' ? 'decimal' : 'numeric'}
            autoComplete="off"
            maxLength={props.kind === 'integer' ? props.maxDigits : undefined}
            value={value}
            onChange={(event) => onValueChange(sanitize(event.target.value))}
        />
    );
}
