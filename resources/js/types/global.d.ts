import type { Auth } from '@/types/auth';
import type { Broadcasting } from '@/types/broadcasting';
import type { WorkspaceSummary } from '@/types/workspace';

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
            canRegister: boolean;
            workspaces: WorkspaceSummary[];
            currentWorkspace: WorkspaceSummary | null;
            broadcasting: Broadcasting | null;
            [key: string]: unknown;
        };
    }
}
