import { Head } from '@inertiajs/react';
import AppearanceTabs from '@/components/appearance-tabs';
import Heading from '@/components/heading';
import { edit as editAppearance } from '@/routes/appearance';

export default function Appearance() {
    return (
        <>
            <Head title="Apariencia" />

            <section className="space-y-6 rounded-xl border border-border bg-card p-4 md:p-6">
                <Heading
                    variant="small"
                    title="Tema"
                    description="Claro, oscuro o el mismo que usa tu sistema."
                />
                <AppearanceTabs />
            </section>
        </>
    );
}

Appearance.layout = {
    breadcrumbs: [{ title: 'Ajustes: apariencia', href: editAppearance() }],
};
