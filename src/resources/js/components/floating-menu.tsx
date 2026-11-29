import { Link, router, usePage } from '@inertiajs/react';
import type { InertiaLinkProps } from '@inertiajs/react';
import type { LucideIcon } from 'lucide-react';
import {
    LayoutDashboard,
    LogOut,
    Menu,
    Settings,
    Tags,
    WalletCards,
} from 'lucide-react';
import { useCallback, useEffect, useId, useRef, useState } from 'react';
import { useCurrentUrl } from '@/hooks/use-current-url';
import { cn } from '@/lib/utils';
import { dashboard, logout } from '@/routes';
import { index as accountsIndex } from '@/routes/accounts';
import { index as categoriesIndex } from '@/routes/categories';
import { edit as editProfile } from '@/routes/profile';

type MenuItem = {
    title: string;
    href: NonNullable<InertiaLinkProps['href']>;
    icon: LucideIcon;
};

const items: MenuItem[] = [
    { title: 'General', href: dashboard(), icon: LayoutDashboard },
    { title: 'Cuentas y tarjetas', href: accountsIndex(), icon: WalletCards },
    { title: 'Categorías', href: categoriesIndex(), icon: Tags },
];

const itemClass =
    'flex min-h-11 w-full items-center gap-3 rounded-lg px-3 text-sm font-medium text-foreground outline-none hover:bg-accent hover:text-accent-foreground focus-visible:ring-2 focus-visible:ring-ring motion-safe:transition-colors';

/**
 * "Menú" button plus a floating glass panel with the main navigation.
 * Opens on click only; closes with Esc (focus returns to the button), on a
 * click outside and on navigation.
 */
export function FloatingMenu() {
    const [open, setOpen] = useState(false);
    const panelId = useId();
    const buttonRef = useRef<HTMLButtonElement>(null);
    const panelRef = useRef<HTMLDivElement>(null);
    const { auth } = usePage().props;
    const { isCurrentOrParentUrl } = useCurrentUrl();

    const close = useCallback((returnFocus: boolean) => {
        setOpen(false);

        if (returnFocus) {
            buttonRef.current?.focus();
        }
    }, []);

    // Esc closes and returns focus to the button.
    useEffect(() => {
        if (!open) {
            return;
        }

        const onKeyDown = (event: KeyboardEvent) => {
            if (event.key === 'Escape') {
                event.preventDefault();
                close(true);
            }
        };

        document.addEventListener('keydown', onKeyDown);

        return () => document.removeEventListener('keydown', onKeyDown);
    }, [open, close]);

    // A click outside the panel (and outside the button) closes it.
    useEffect(() => {
        if (!open) {
            return;
        }

        const onPointerDown = (event: PointerEvent) => {
            const target = event.target as Node;

            if (
                panelRef.current?.contains(target) ||
                buttonRef.current?.contains(target)
            ) {
                return;
            }

            close(false);
        };

        document.addEventListener('pointerdown', onPointerDown);

        return () => document.removeEventListener('pointerdown', onPointerDown);
    }, [open, close]);

    // Navigating closes the panel.
    useEffect(() => router.on('navigate', () => setOpen(false)), []);

    // Move focus into the panel when it opens.
    useEffect(() => {
        if (open) {
            panelRef.current?.querySelector<HTMLElement>('a, button')?.focus();
        }
    }, [open]);

    const isActive = (href: MenuItem['href']) => isCurrentOrParentUrl(href);

    return (
        <>
            <button
                ref={buttonRef}
                type="button"
                aria-expanded={open}
                aria-controls={panelId}
                onClick={() => setOpen((value) => !value)}
                className="inline-flex min-h-11 items-center gap-2 rounded-lg border border-input bg-card px-3 text-sm font-medium text-foreground outline-none hover:bg-accent hover:text-accent-foreground focus-visible:ring-2 focus-visible:ring-ring motion-safe:transition-colors"
            >
                <Menu className="size-5" aria-hidden="true" />
                Menú
            </button>

            <div
                ref={panelRef}
                id={panelId}
                hidden={!open}
                className={cn(
                    'glass-panel fixed top-[4.5rem] left-3 z-50 w-[calc(100vw-1.5rem)] rounded-2xl border border-glass-border p-3 text-foreground shadow-glass sm:left-4 sm:w-80',
                    open &&
                        'motion-safe:animate-in motion-safe:fade-in-0 motion-safe:slide-in-from-left-2 motion-safe:duration-200',
                )}
            >
                <nav aria-label="Navegación principal">
                    <ul className="flex flex-col gap-1">
                        {items.map((item) => {
                            const active = isActive(item.href);

                            return (
                                <li key={item.title}>
                                    <Link
                                        href={item.href}
                                        aria-current={active ? 'page' : undefined}
                                        className={cn(
                                            itemClass,
                                            active &&
                                                'bg-accent text-accent-foreground',
                                        )}
                                        onClick={() => setOpen(false)}
                                    >
                                        <item.icon
                                            className="size-5 shrink-0"
                                            aria-hidden="true"
                                        />
                                        <span>{item.title}</span>
                                        {active && (
                                            <span className="sr-only">
                                                (página actual)
                                            </span>
                                        )}
                                    </Link>
                                </li>
                            );
                        })}
                    </ul>
                </nav>

                <div className="mt-3 border-t border-glass-border pt-3">
                    <div className="px-3 pb-2">
                        <p className="truncate text-sm font-semibold">
                            {auth.user.name}
                        </p>
                        <p className="truncate text-sm text-muted-foreground">
                            {auth.user.email}
                        </p>
                    </div>
                    <ul className="flex flex-col gap-1">
                        <li>
                            <Link
                                href={editProfile()}
                                className={itemClass}
                                onClick={() => setOpen(false)}
                            >
                                <Settings
                                    className="size-5 shrink-0"
                                    aria-hidden="true"
                                />
                                Ajustes
                            </Link>
                        </li>
                        <li>
                            <Link
                                href={logout()}
                                as="button"
                                className={itemClass}
                                onClick={() => {
                                    setOpen(false);
                                    router.flushAll();
                                }}
                                data-test="logout-button"
                            >
                                <LogOut
                                    className="size-5 shrink-0"
                                    aria-hidden="true"
                                />
                                Cerrar sesión
                            </Link>
                        </li>
                    </ul>
                </div>
            </div>
        </>
    );
}
