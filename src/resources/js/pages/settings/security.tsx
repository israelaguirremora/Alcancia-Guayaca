import { Form, Head } from '@inertiajs/react';
import { useRef } from 'react';
import SecurityController from '@/actions/App/Http/Controllers/Settings/SecurityController';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { edit } from '@/routes/security';
import type { Props as ManagePasskeysProps } from '@/components/manage-passkeys';
import ManagePasskeys from '@/components/manage-passkeys';

type Props = {
    passwordRules: string;
} & ManagePasskeysProps;

export default function Security(props: Props) {
    const passwordInput = useRef<HTMLInputElement>(null);
    const currentPasswordInput = useRef<HTMLInputElement>(null);

    return (
        <>
            <Head title="Contraseña y acceso" />

            <section className="space-y-6 rounded-xl border border-border bg-card p-4 md:p-6">
                <Heading
                    variant="small"
                    title="Cambiar la contraseña"
                    description="Usa una contraseña larga y difícil de adivinar."
                />

                <Form
                    {...SecurityController.update.form()}
                    options={{
                        preserveScroll: true,
                    }}
                    resetOnError={[
                        'password',
                        'password_confirmation',
                        'current_password',
                    ]}
                    resetOnSuccess
                    onError={(errors) => {
                        if (errors.password) {
                            passwordInput.current?.focus();
                        }

                        if (errors.current_password) {
                            currentPasswordInput.current?.focus();
                        }
                    }}
                    className="space-y-6"
                >
                    {({ errors, processing }) => (
                        <>
                            <div className="grid gap-2">
                                <Label htmlFor="current_password">
                                    Contraseña actual
                                </Label>

                                <PasswordInput
                                    id="current_password"
                                    ref={currentPasswordInput}
                                    name="current_password"
                                    className="min-h-11"
                                    autoComplete="current-password"
                                    aria-invalid={
                                        errors.current_password
                                            ? true
                                            : undefined
                                    }
                                    aria-describedby={
                                        errors.current_password
                                            ? 'current_password-error'
                                            : undefined
                                    }
                                />

                                <InputError
                                    id="current_password-error"
                                    message={errors.current_password}
                                />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="password">
                                    Contraseña nueva
                                </Label>

                                <PasswordInput
                                    id="password"
                                    ref={passwordInput}
                                    name="password"
                                    className="min-h-11"
                                    autoComplete="new-password"
                                    aria-invalid={
                                        errors.password ? true : undefined
                                    }
                                    aria-describedby={
                                        errors.password
                                            ? 'password-error'
                                            : undefined
                                    }
                                    passwordrules={props.passwordRules}
                                />

                                <InputError
                                    id="password-error"
                                    message={errors.password}
                                />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="password_confirmation">
                                    Repite la contraseña nueva
                                </Label>

                                <PasswordInput
                                    id="password_confirmation"
                                    name="password_confirmation"
                                    className="min-h-11"
                                    autoComplete="new-password"
                                    aria-invalid={
                                        errors.password_confirmation
                                            ? true
                                            : undefined
                                    }
                                    aria-describedby={
                                        errors.password_confirmation
                                            ? 'password_confirmation-error'
                                            : undefined
                                    }
                                    passwordrules={props.passwordRules}
                                />

                                <InputError
                                    id="password_confirmation-error"
                                    message={errors.password_confirmation}
                                />
                            </div>

                            <div className="flex items-center gap-4">
                                <Button
                                    className="min-h-11 md:min-h-9"
                                    disabled={processing}
                                    data-test="update-password-button"
                                >
                                    Guardar
                                </Button>
                            </div>
                        </>
                    )}
                </Form>
            </section>

            {props.canManagePasskeys && (
                <section className="rounded-xl border border-border bg-card p-4 md:p-6">
                    <ManagePasskeys
                        canManagePasskeys={props.canManagePasskeys}
                        passkeys={props.passkeys}
                    />
                </section>
            )}
        </>
    );
}

Security.layout = {
    breadcrumbs: [
        {
            title: 'Ajustes: contraseña y acceso',
            href: edit(),
        },
    ],
};
