import { Form, Head, Link } from '@inertiajs/react';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { logout } from '@/routes';
import { update } from '@/routes/password/change';

type Props = {
    passwordRules: string;
};

const FIELDS = [
    {
        name: 'current_password',
        label: 'Contraseña temporal',
        autoComplete: 'current-password',
    },
    {
        name: 'password',
        label: 'Nueva contraseña',
        autoComplete: 'new-password',
    },
    {
        name: 'password_confirmation',
        label: 'Confirmar nueva contraseña',
        autoComplete: 'new-password',
    },
] as const;

/**
 * Forced change after `usuario:restablecer-clave`: until it is done, the
 * user can only use this page or sign out.
 */
export default function ChangePassword({ passwordRules }: Props) {
    return (
        <>
            <Head title="Debes cambiar tu contraseña" />

            <Form
                {...update.form()}
                resetOnError
                className="grid gap-6"
                onError={(errors) => {
                    const first = FIELDS.find((field) => errors[field.name]);

                    if (first) {
                        document.getElementById(first.name)?.focus();
                    }
                }}
            >
                {({ processing, errors }) => (
                    <>
                        {FIELDS.map((field, index) => {
                            const error = errors[field.name];

                            return (
                                <div key={field.name} className="grid gap-2">
                                    <Label htmlFor={field.name}>
                                        {field.label}
                                    </Label>
                                    <PasswordInput
                                        id={field.name}
                                        name={field.name}
                                        required
                                        autoFocus={index === 0}
                                        autoComplete={field.autoComplete}
                                        passwordrules={
                                            field.name === 'current_password'
                                                ? undefined
                                                : passwordRules
                                        }
                                        className="min-h-11"
                                        aria-invalid={error ? true : undefined}
                                        aria-describedby={
                                            error
                                                ? `${field.name}-error`
                                                : undefined
                                        }
                                    />
                                    <InputError
                                        id={`${field.name}-error`}
                                        message={error}
                                    />
                                </div>
                            );
                        })}

                        <Button
                            type="submit"
                            className="min-h-11 w-full"
                            disabled={processing}
                        >
                            {processing && <Spinner />}
                            Cambiar contraseña
                        </Button>
                    </>
                )}
            </Form>

            <Link
                href={logout()}
                as="button"
                className="inline-flex min-h-11 items-center justify-center rounded-sm text-sm font-medium text-accent-fg underline underline-offset-4 outline-none focus-visible:ring-2 focus-visible:ring-ring"
            >
                Cerrar sesión
            </Link>
        </>
    );
}

ChangePassword.layout = {
    title: 'Debes cambiar tu contraseña',
    description:
        'Entraste con una contraseña temporal. Elige una nueva para continuar.',
};
