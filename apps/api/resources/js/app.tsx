// Fonts are self-hosted (no third-party font CDN): faster in South Africa and no tracking.
import '@fontsource/dm-sans/400.css';
import '@fontsource/dm-sans/700.css';
import '@fontsource/manrope/700.css';
import '@fontsource/manrope/800.css';
import { createInertiaApp, router } from '@inertiajs/react';
import type { ComponentType } from 'react';
import { createRoot } from 'react-dom/client';
import { setLocale } from './lib/i18n';

// Each page is its own chunk, so a parent on mobile data downloads only the screen they open.
const pages = import.meta.glob<{ default: ComponentType }>('./pages/**/*.tsx');

void createInertiaApp({
    title: (title) => (title ? `${title} · Lumora` : 'Lumora'),
    resolve: async (name) => {
        const load = pages[`./pages/${name}.tsx`];
        if (!load) throw new Error(`Unknown Inertia page: ${name}`);
        return (await load()).default;
    },
    setup({ el, App, props }) {
        // Sprint 7E: one language for tr() everywhere, following the signed-in account.
        const localeOf = (p: unknown) => (p as { auth?: { locale?: string } | null } | undefined)?.auth?.locale;
        setLocale(localeOf(props.initialPage.props));
        router.on('navigate', (e) => setLocale(localeOf(e.detail.page.props)));
        createRoot(el).render(<App {...props} />);
    },
    progress: { color: '#F5C84B' },
});
