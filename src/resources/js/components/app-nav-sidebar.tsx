import { Link, router, usePage } from '@inertiajs/react';
import type { InertiaLinkProps } from '@inertiajs/react';
import type { LucideIcon } from 'lucide-react';
import {
    LayoutDashboard,
    LogOut,
    PanelLeftClose,
    PanelLeftOpen,
    PiggyBank,
    Settings,
    Tags,
    WalletCards,
} from 'lucide-react';
import { useEffect } from 'react';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
    useSidebar,
} from '@/components/ui/sidebar';
import { useCurrentUrl } from '@/hooks/use-current-url';
import { dashboard, logout } from '@/routes';
import { index as accountsIndex } from '@/routes/accounts';
import { index as categoriesIndex } from '@/routes/categories';
import { edit as editProfile } from '@/routes/profile';

export const APP_SIDEBAR_ID = 'app-sidebar';

type NavItem = {
    title: string;
    href: NonNullable<InertiaLinkProps['href']>;
    icon: LucideIcon;
};

const navItems: NavItem[] = [
    { title: 'General', href: dashboard(), icon: LayoutDashboard },
    { title: 'Cuentas y tarjetas', href: accountsIndex(), icon: WalletCards },
    { title: 'Categorías', href: categoriesIndex(), icon: Tags },
];

// 44px targets in the mobile drawer (below the md breakpoint); discreet,
// motion-safe hover; active item on a subtle accent background.
const itemClass =
    'h-11 md:h-9 hover:bg-muted hover:text-foreground data-[active=true]:hover:bg-sidebar-accent data-[active=true]:hover:text-sidebar-accent-foreground motion-safe:transition-colors';

/**
 * Fixed left sidebar (kit ui/sidebar), collapsible to icons. Below the md
 * breakpoint the kit renders it as a drawer (Sheet).
 */
export function AppNavSidebar() {
    const { auth } = usePage().props;
    const { state, isMobile, toggleSidebar, setOpenMobile } = useSidebar();
    const { isCurrentOrParentUrl } = useCurrentUrl();
    const collapsed = state === 'collapsed' && !isMobile;
    // Accessible name for controls that only show their icon.
    const iconLabel = (title: string) => (collapsed ? title : undefined);

    // Navigating closes the mobile drawer.
    useEffect(
        () => router.on('navigate', () => setOpenMobile(false)),
        [setOpenMobile],
    );

    return (
        <Sidebar id={APP_SIDEBAR_ID} collapsible="icon" variant="sidebar">
            <SidebarHeader>
                <SidebarMenu>
                    <SidebarMenuItem>
                        <SidebarMenuButton
                            asChild
                            size="lg"
                            tooltip="Alcancía Guayaca"
                            className="hover:bg-muted hover:text-foreground motion-safe:transition-colors"
                        >
                            <Link
                                href={dashboard()}
                                aria-label={iconLabel('Alcancía Guayaca')}
                            >
                                <span className="flex size-8 shrink-0 items-center justify-center rounded-md bg-primary text-primary-foreground">
                                    <PiggyBank className="size-5" aria-hidden="true" />
                                </span>
                                <span className="truncate text-base font-semibold">
                                    Alcancía Guayaca
                                </span>
                            </Link>
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                </SidebarMenu>
            </SidebarHeader>

            <SidebarContent>
                <nav aria-label="Navegación principal" className="p-2">
                    <SidebarMenu>
                        {navItems.map((item) => {
                            const active = isCurrentOrParentUrl(item.href);

                            return (
                                <SidebarMenuItem key={item.title}>
                                    <SidebarMenuButton
                                        asChild
                                        isActive={active}
                                        tooltip={item.title}
                                        className={itemClass}
                                    >
                                        <Link
                                            href={item.href}
                                            aria-current={active ? 'page' : undefined}
                                            aria-label={iconLabel(item.title)}
                                        >
                                            <item.icon aria-hidden="true" />
                                            <span>{item.title}</span>
                                        </Link>
                                    </SidebarMenuButton>
                                </SidebarMenuItem>
                            );
                        })}
                    </SidebarMenu>
                </nav>
            </SidebarContent>

            <SidebarFooter className="border-t border-sidebar-border">
                <div className="px-2 py-1 group-data-[collapsible=icon]:hidden">
                    <p className="truncate text-sm font-semibold">
                        {auth.user.name}
                    </p>
                    <p className="truncate text-sm text-muted-foreground">
                        {auth.user.email}
                    </p>
                </div>
                <SidebarMenu>
                    <SidebarMenuItem>
                        <SidebarMenuButton asChild tooltip="Ajustes" className={itemClass}>
                            <Link href={editProfile()} aria-label={iconLabel('Ajustes')}>
                                <Settings aria-hidden="true" />
                                <span>Ajustes</span>
                            </Link>
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                    <SidebarMenuItem>
                        <SidebarMenuButton asChild tooltip="Cerrar sesión" className={itemClass}>
                            <Link
                                href={logout()}
                                as="button"
                                onClick={() => router.flushAll()}
                                aria-label={iconLabel('Cerrar sesión')}
                                data-test="logout-button"
                            >
                                <LogOut aria-hidden="true" />
                                <span>Cerrar sesión</span>
                            </Link>
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                    {!isMobile && (
                        <SidebarMenuItem>
                            <SidebarMenuButton
                                type="button"
                                onClick={toggleSidebar}
                                aria-expanded={!collapsed}
                                aria-controls={APP_SIDEBAR_ID}
                                aria-label={iconLabel('Expandir menú')}
                                tooltip="Expandir menú"
                                className={itemClass}
                            >
                                {collapsed ? (
                                    <PanelLeftOpen aria-hidden="true" />
                                ) : (
                                    <PanelLeftClose aria-hidden="true" />
                                )}
                                <span>{collapsed ? 'Expandir menú' : 'Contraer menú'}</span>
                            </SidebarMenuButton>
                        </SidebarMenuItem>
                    )}
                </SidebarMenu>
            </SidebarFooter>
        </Sidebar>
    );
}
