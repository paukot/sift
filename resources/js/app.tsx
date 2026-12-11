import '../css/app.css';

import { createInertiaApp } from '@inertiajs/react';
import type { ResolvedComponent } from '@inertiajs/react';
import AppLayout from '@/layouts/AppLayout';

const appName = import.meta.env.VITE_APP_NAME ?? 'Sift';

const pages = import.meta.glob('./pages/**/*.tsx');

createInertiaApp({
    title: (title) => (title ? `${title} - ${appName}` : appName),
    resolve: async (name): Promise<ResolvedComponent> => {
        const importPage = pages[`./pages/${name}.tsx`];

        if (importPage === undefined) {
            throw new Error(`Unknown Inertia page component: ${name}`);
        }

        const page = (await importPage()) as { default: ResolvedComponent };

        return page.default;
    },
    layout: (name) => (name.startsWith('Auth/') ? null : [AppLayout]),
});
