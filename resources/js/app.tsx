import { createInertiaApp, router } from '@inertiajs/react';
import { createRoot } from 'react-dom/client';
import { useEffect } from 'react';
import type { ComponentType } from 'react';
import { ToastProvider, useToast } from '@/components/ui/toast';

const appName = import.meta.env.VITE_APP_NAME || 'Laravel';

const pages = import.meta.glob<{ default: ComponentType }>('./pages/**/*.tsx');

function VisitFeedback() {
    const { notify } = useToast();

    useEffect(() => {
        const stopHttp = router.on('httpException', ({ detail: { response } }) => {
            // Inertia owns protocol redirects and server-rendered Inertia error pages.
            if ('x-inertia' in response.headers) return;

            switch (response.status) {
                case 401:
                    router.clearHistory();
                    window.location.replace('/login');
                    return false;
                case 403:
                    notify({ title: 'Anda tidak memiliki izin untuk aksi ini.',
                        description: 'Jika hak akses Anda berubah, silakan masuk kembali.', variant: 'destructive' });
                    return false;
                case 419:
                    notify({ title: 'Halaman atau sesi telah kedaluwarsa.',
                        description: 'Muat ulang halaman sebelum mencoba lagi. Masuk kembali jika diminta.', variant: 'destructive' });
                    return false;
                case 409:
                    notify({ title: 'Aksi tidak dapat diselesaikan karena terjadi konflik.',
                        description: 'Periksa status perubahan sebelum mencoba lagi.', variant: 'destructive' });
                    return false;
            }
        });
        const stopNetwork = router.on('networkError', () => {
            notify({ title: 'Tidak dapat terhubung ke server.',
                description: 'Periksa koneksi dan status perubahan sebelum mencoba lagi.', variant: 'destructive' });
            return false;
        });
        const stopSuccess = router.on('success', (event) => {
            const flash = (
                event.detail.page.props as {
                    flash?: { status?: string | null };
                }
            ).flash;

            if (flash?.status) {
                notify({ title: flash.status, variant: 'success' });
            }
        });
        return () => {
            stopHttp();
            stopNetwork();
            stopSuccess();
        };
    }, [notify]);

    return null;
}

createInertiaApp({
    title: (title) => (title ? `${title} — ${appName}` : appName),
    resolve: async (name) => {
        const page = pages[`./pages/${name}.tsx`];

        if (!page) {
            throw new Error(`Inertia page not found: ${name}`);
        }

        return (await page()).default;
    },
    setup({ el, App, props }) {
        createRoot(el).render(
            <ToastProvider>
                <VisitFeedback />
                <App {...props} />
            </ToastProvider>,
        );
    },
    progress: {
        color: 'var(--primary)',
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
    const { page, type } = event.detail;

    if (type === 'history' && page.component !== 'Welcome' && page.component !== 'auth/Login') {
        window.location.reload();
    } else if (type === 'visit' && page.component === 'auth/Login') {
        // Logout and expired web sessions reach Login via the existing server redirect.
        router.clearHistory();
    }
});
