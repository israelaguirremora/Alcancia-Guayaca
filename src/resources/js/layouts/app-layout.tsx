import AppLayoutTemplate from '@/layouts/app/app-sidebar-nav-layout';
import type { AppLayoutProps } from '@/types';

export default function AppLayout({
    breadcrumbs = [],
    title,
    children,
}: AppLayoutProps) {
    return (
        <AppLayoutTemplate breadcrumbs={breadcrumbs} title={title}>
            {children}
        </AppLayoutTemplate>
    );
}
