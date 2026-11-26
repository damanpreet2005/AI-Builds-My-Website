import '../css/app.css';

import { createInertiaApp } from '@inertiajs/react';
import { resolvePageComponent } from 'laravel-vite-plugin/inertia-helpers';
import { createRoot } from 'react-dom/client';

const appName = 'AI Builds My Website';

createInertiaApp({
    // Published business sites keep their own title (passed as "site:<title>"); app pages get the app name.
    title: (title) => (title?.startsWith('site:') ? title.slice(5) : title ? `${title} – ${appName}` : appName),
    resolve: (name) => resolvePageComponent(`./Pages/${name}.jsx`, import.meta.glob('./Pages/**/*.jsx')),
    setup({ el, App, props }) {
        createRoot(el).render(<App {...props} />);
    },
    progress: { color: '#0071e3', showSpinner: false },
});
