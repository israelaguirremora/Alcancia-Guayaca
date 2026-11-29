import { usePage } from '@inertiajs/react';
import { Menu, Plus } from 'lucide-react';
import { useEffect, useRef } from 'react';
import { APP_SIDEBAR_ID, AppNavSidebar } from '@/components/app-nav-sidebar';
import {
    MovementDialogProvider,
    useMovementDialog,
} from '@/components/movements/movement-dialog';
import { Button } from '@/components/ui/button';
import {
    SidebarInset,
    SidebarProvider,
    useSidebar,
} from '@/components/ui/sidebar';
import type { AppLayoutProps } from '@/types';

/**
 * "Menú" button shown below the md breakpoint; opens the sidebar as a drawer.
 * The drawer has no Radix trigger, so focus is returned here when it closes.
 */
function MobileMenuButton() {
    const { isMobile, openMobile, setOpenMobile } = useSidebar();
    const buttonRef = useRef<HTMLButtonElement>(null);
    const wasOpen = useRef(false);

    useEffect(() => {
        if (wasOpen.current && !openMobile) {
            buttonRef.current?.focus();
        }

        wasOpen.current = openMobile;
    }, [openMobile]);

    if (!isMobile) {
        return null;
    }

    return (
        <button
            ref={buttonRef}
            type="button"
            aria-expanded={openMobile}
            aria-controls={APP_SIDEBAR_ID}
            onClick={() => setOpenMobile(!openMobile)}
            className="inline-flex min-h-11 items-center gap-2 rounded-md border border-input bg-card px-3 text-sm font-medium text-foreground outline-none hover:bg-muted focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:ring-offset-background motion-safe:transition-colors"
        >
            <Menu className="size-5" aria-hidden="true" />
            Menú
        </button>
    );
}

/** Opens the global movement modal; on narrow screens only the icon shows. */
function NewMovementButton() {
    const { openNew } = useMovementDialog();

    return (
        <Button
            type="button"
            className="min-h-11 min-w-11"
            aria-label="Nuevo movimiento"
            onClick={openNew}
        >
            <Plus aria-hidden="true" />
            <span className="hidden sm:inline">Nuevo movimiento</span>
        </Button>
    );
}

/**
 * Authenticated layout: fixed sidebar (collapsible to icons, state kept in
 * the kit's sidebar_state cookie / sidebarOpen shared prop), a thin header
 * and a full-width content area.
 */
export default function AppSidebarNavLayout({
    children,
    title,
    breadcrumbs = [],
    showNewMovement = false,
}: AppLayoutProps) {
    const sidebarOpen = usePage().props.sidebarOpen;
    const pageTitle = title ?? breadcrumbs.at(-1)?.title ?? '';

    return (
        <SidebarProvider defaultOpen={sidebarOpen}>
            <MovementDialogProvider>
                <AppNavSidebar />
                <SidebarInset className="min-w-0">
                    <header className="sticky top-0 z-20 flex h-14 shrink-0 items-center gap-3 border-b border-border bg-background px-4 md:px-6">
                        <MobileMenuButton />
                        <h1 className="truncate text-lg font-semibold">
                            {pageTitle}
                        </h1>
                        <div className="ml-auto flex items-center gap-2">
                            {showNewMovement && <NewMovementButton />}
                        </div>
                    </header>
                    <div className="w-full max-w-(--content-max-width) px-4 py-6 md:px-6">
                        {children}
                    </div>
                </SidebarInset>
            </MovementDialogProvider>
        </SidebarProvider>
    );
}
