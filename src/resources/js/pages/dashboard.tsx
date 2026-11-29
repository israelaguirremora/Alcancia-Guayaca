import { Head } from '@inertiajs/react';
import { LayoutDashboard } from 'lucide-react';

export default function Dashboard() {
    return (
        <>
            <Head title="General" />
            <section className="flex flex-col items-center gap-3 rounded-2xl border border-border bg-card px-6 py-12 text-center">
                <span className="flex size-12 items-center justify-center rounded-full bg-lavender text-lavender-strong">
                    <LayoutDashboard className="size-6" aria-hidden="true" />
                </span>
                <h2 className="text-lg font-semibold">Panel general</h2>
                <p className="max-w-md text-sm text-muted-foreground">
                    Aquí vivirá el panel con el resumen de tus finanzas. Por
                    ahora puedes gestionar tus cuentas, tarjetas y categorías
                    desde el menú.
                </p>
            </section>
        </>
    );
}

Dashboard.layout = {
    title: 'General',
};
