import { createInertiaApp, router } from '@inertiajs/react';
import { createRoot } from 'react-dom/client';
import type { ComponentType } from 'react';

const appName = import.meta.env.VITE_APP_NAME || 'Laravel';

const pages = import.meta.glob<{ default: ComponentType }>('./pages/**/*.tsx', {
    eager: true,
});

createInertiaApp({
    title: (title) => (title ? `${title} — ${appName}` : appName),
    resolve: (name) => {
        const page = pages[`./pages/${name}.tsx`];

        if (!page) {
            throw new Error(`Inertia page not found: ${name}`);
        }

        return page;
    },
    setup({ el, App, props }) {
        createRoot(el).render(<App {...props} />);
    },
    progress: {
        color: '#0f766e',
    },
});

/**
 * Cegah halaman privat dipulihkan dari back-forward cache setelah logout.
 *
 * Header `Cache-Control: no-store` dari server tidak selalu cukup: Chromium
 * dapat tetap memulihkan dokumen dari bfcache saat tombol Back ditekan.
 * Saat dokumen dipulihkan dari bfcache (`event.persisted`), muat ulang dari
 * server sehingga sesi yang sudah berakhir menghasilkan redirect ke login.
 */
window.addEventListener('pageshow', (event: PageTransitionEvent) => {
    if (!event.persisted) {
        return;
    }

    // Muat ulang penuh; server akan menolak halaman privat bila sesi berakhir.
    window.location.reload();
});

/**
 * Muat ulang bila riwayat diubah lewat Back/Forward menuju halaman privat.
 *
 * Saat navigasi bertipe `history` (bukan `visit`), Inertia memulihkan halaman
 * dari state memori. Untuk halaman privat, muat ulang penuh agar server
 * memutuskan sendiri apakah sesi masih sah.
 */
router.on('navigate', (event) => {
    if (event.detail.type !== 'history') {
        return;
    }

    const target = event.detail.page?.url ?? '';

    if (target.startsWith('/users')) {
        window.location.reload();
    }
});
