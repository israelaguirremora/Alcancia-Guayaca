import type { Auth } from '@/types/auth';
import type { MovementFormData } from '@/types/finance';

declare module 'react' {
    interface InputHTMLAttributes<T> {
        passwordrules?: string;
    }
}

declare module '@inertiajs/core' {
    export interface InertiaConfig {
        sharedPageProps: {
            name: string;
            auth: Auth;
            sidebarOpen: boolean;
            movementForm: MovementFormData | null;
            [key: string]: unknown;
        };
    }
}
