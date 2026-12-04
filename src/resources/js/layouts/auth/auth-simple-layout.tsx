import { Link } from '@inertiajs/react';
import { PiggyBank } from 'lucide-react';
import { home } from '@/routes';
import type { AuthLayoutProps } from '@/types';

export default function AuthSimpleLayout({
    children,
    title,
    description,
}: AuthLayoutProps) {
    return (
        <div className="flex min-h-svh flex-col items-center justify-center gap-6 bg-background p-6 md:p-10">
            <div className="w-full max-w-sm">
                <div className="flex flex-col gap-8">
                    <div className="flex flex-col items-center gap-4">
                        {/* Same piggy bank as the sidebar; the visible app
                            name is the link's name. */}
                        <Link
                            href={home()}
                            className="flex min-h-11 items-center gap-2 rounded-md px-2 text-lg font-semibold text-foreground outline-none focus-visible:ring-2 focus-visible:ring-ring"
                        >
                            <PiggyBank
                                className="size-9 shrink-0 text-accent-fg"
                                aria-hidden="true"
                            />
                            <span>Alcancía Guayaca</span>
                        </Link>

                        <div className="space-y-2 text-center">
                            <h1 className="text-xl font-medium">{title}</h1>
                            <p className="text-center text-sm text-muted-foreground">
                                {description}
                            </p>
                        </div>
                    </div>
                    {children}
                </div>
            </div>
        </div>
    );
}
