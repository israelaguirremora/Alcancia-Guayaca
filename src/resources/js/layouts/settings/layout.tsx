import { Link } from '@inertiajs/react';
import type { PropsWithChildren } from 'react';
import { useCurrentUrl } from '@/hooks/use-current-url';
import { cn, toUrl } from '@/lib/utils';
import { edit as editAppearance } from '@/routes/appearance';
import { edit } from '@/routes/profile';
import { edit as editSecurity } from '@/routes/security';
import type { NavItem } from '@/types';

const sidebarNavItems: NavItem[] = [
    { title: 'Perfil', href: edit(), icon: null },
    { title: 'Contraseña y acceso', href: editSecurity(), icon: null },
    { title: 'Apariencia', href: editAppearance(), icon: null },
];

/**
 * Settings: section navigation and the page, using the full content width
 * like the rest of the app (the page padding comes from the app layout).
 */
export default function SettingsLayout({ children }: PropsWithChildren) {
    const { isCurrentOrParentUrl } = useCurrentUrl();

    return (
        <div className="grid gap-6 lg:grid-cols-[14rem_minmax(0,1fr)] lg:items-start">
            <nav aria-label="Secciones de Ajustes">
                <ul className="flex flex-wrap gap-2 lg:flex-col">
                    {sidebarNavItems.map((item) => {
                        const current = isCurrentOrParentUrl(item.href);

                        return (
                            <li key={toUrl(item.href)}>
                                <Link
                                    href={item.href}
                                    aria-current={current ? 'page' : undefined}
                                    className={cn(
                                        'inline-flex min-h-11 w-full items-center rounded-md px-3 text-sm font-medium outline-none hover:bg-muted focus-visible:ring-2 focus-visible:ring-ring motion-safe:transition-colors md:min-h-9',
                                        current
                                            ? 'bg-sidebar-accent text-sidebar-accent-foreground'
                                            : 'text-muted-foreground hover:text-foreground',
                                    )}
                                >
                                    {item.title}
                                </Link>
                            </li>
                        );
                    })}
                </ul>
            </nav>

            <div className="grid min-w-0 gap-6">{children}</div>
        </div>
    );
}
