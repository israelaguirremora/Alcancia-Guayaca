import { Head } from '@inertiajs/react';
import TextLink from '@/components/text-link';
import { login } from '@/routes';

/** Page behind "¿Olvidaste tu contraseña?" while recovery is not offered. */
export default function Unavailable() {
    return (
        <>
            <Head title="Servicio no disponible" />

            <div className="grid gap-4 text-center">
                <p role="status" className="text-sm">
                    Esta función aún no está disponible.
                </p>
                <TextLink
                    href={login()}
                    className="inline-flex min-h-11 items-center justify-center text-sm"
                >
                    Volver a entrar
                </TextLink>
            </div>
        </>
    );
}

Unavailable.layout = {
    title: 'Servicio no disponible',
    description: 'Recuperar la contraseña',
};
