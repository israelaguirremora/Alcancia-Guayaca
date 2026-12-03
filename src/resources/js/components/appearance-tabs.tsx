import type { LucideIcon } from 'lucide-react';
import { Monitor, Moon, Sun } from 'lucide-react';
import type { HTMLAttributes } from 'react';
import type { Appearance } from '@/hooks/use-appearance';
import { useAppearance } from '@/hooks/use-appearance';
import { cn } from '@/lib/utils';

/** Theme choice: toggle buttons (aria-pressed) for light, dark or the system's. */
export default function AppearanceToggleTab({
    className = '',
    ...props
}: HTMLAttributes<HTMLDivElement>) {
    const { appearance, updateAppearance } = useAppearance();

    const tabs: { value: Appearance; icon: LucideIcon; label: string }[] = [
        { value: 'light', icon: Sun, label: 'Claro' },
        { value: 'dark', icon: Moon, label: 'Oscuro' },
        { value: 'system', icon: Monitor, label: 'Sistema' },
    ];

    return (
        <div
            role="group"
            aria-label="Tema"
            className={cn(
                'inline-flex flex-wrap gap-1 rounded-lg border border-border bg-muted p-1',
                className,
            )}
            {...props}
        >
            {tabs.map(({ value, icon: Icon, label }) => {
                const selected = appearance === value;

                return (
                    <button
                        key={value}
                        type="button"
                        aria-pressed={selected}
                        onClick={() => updateAppearance(value)}
                        className={cn(
                            'flex min-h-11 items-center rounded-md px-3.5 text-sm outline-none focus-visible:ring-2 focus-visible:ring-ring motion-safe:transition-colors md:min-h-9',
                            selected
                                ? 'bg-card font-medium text-foreground shadow-xs'
                                : 'text-muted-foreground hover:bg-card hover:text-foreground',
                        )}
                    >
                        <Icon className="-ml-1 h-4 w-4" aria-hidden="true" />
                        <span className="ml-1.5">{label}</span>
                    </button>
                );
            })}
        </div>
    );
}
