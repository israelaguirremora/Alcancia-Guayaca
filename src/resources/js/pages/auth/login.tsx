import { Form, Head } from '@inertiajs/react';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import TextLink from '@/components/text-link';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { store } from '@/routes/login';
import { unavailable } from '@/routes/password';

type Props = {
    status?: string;
};

/** aria attributes linking a login field with its error. */
function errorProps(id: string, error?: string) {
    return {
        'aria-invalid': error ? true : undefined,
        'aria-describedby': error ? `${id}-error` : undefined,
    } as const;
}

/**
 * Simple centered login: email, password, "Entrar" and the link to recover
 * the password (it leads to "Servicio no disponible"). No "remember me" and
 * no registration link; passkey login is not offered here.
 */
export default function Login({ status }: Props) {
    return (
        <>
            <Head title="Entrar" />

            {status && (
                <p
                    role="status"
                    className="rounded-lg border border-success-line bg-success-subtle px-3 py-2 text-center text-sm text-success-fg"
                >
                    {status}
                </p>
            )}

            <Form
                {...store.form()}
                resetOnSuccess={['password']}
                className="grid gap-6"
            >
                {({ processing, errors }) => (
                    <>
                        <div className="grid gap-2">
                            <Label htmlFor="email">Correo</Label>
                            <Input
                                id="email"
                                type="email"
                                name="email"
                                required
                                autoFocus
                                autoComplete="email"
                                className="min-h-11"
                                {...errorProps('email', errors.email)}
                            />
                            <InputError
                                id="email-error"
                                message={errors.email}
                            />
                        </div>

                        <div className="grid gap-2">
                            <Label htmlFor="password">Contraseña</Label>
                            <PasswordInput
                                id="password"
                                name="password"
                                required
                                autoComplete="current-password"
                                className="min-h-11"
                                {...errorProps('password', errors.password)}
                            />
                            <InputError
                                id="password-error"
                                message={errors.password}
                            />
                        </div>

                        <Button
                            type="submit"
                            className="min-h-11 w-full"
                            disabled={processing}
                            data-test="login-button"
                        >
                            {processing && <Spinner />}
                            Entrar
                        </Button>

                        <TextLink
                            href={unavailable()}
                            className="inline-flex min-h-11 items-center justify-center text-sm"
                        >
                            ¿Olvidaste tu contraseña?
                        </TextLink>
                    </>
                )}
            </Form>
        </>
    );
}

Login.layout = {
    title: 'Entrar a Alcancía Guayaca',
    description: 'Escribe tu correo y tu contraseña.',
};
