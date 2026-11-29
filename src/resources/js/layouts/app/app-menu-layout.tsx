import { FloatingMenu } from '@/components/floating-menu';
import type { AppLayoutProps } from '@/types';

/**
 * Authenticated layout: minimal header with the "Menú" button and the
 * current page title. Replaces the kit's sidebar layout.
 */
export default function AppMenuLayout({
    children,
    title,
    breadcrumbs = [],
}: AppLayoutProps) {
    const pageTitle = title ?? breadcrumbs.at(-1)?.title ?? '';

    return (
        <div className="min-h-svh bg-background text-foreground">
            <header className="sticky top-0 z-40 border-b border-border bg-background">
                <div className="mx-auto flex h-16 w-full max-w-6xl items-center gap-4 px-3 sm:px-4">
                    <FloatingMenu />
                    <h1 className="truncate text-lg font-semibold">
                        {pageTitle}
                    </h1>
                </div>
            </header>
            <main className="mx-auto w-full max-w-6xl px-3 py-6 sm:px-4">
                {children}
            </main>
        </div>
    );
}
