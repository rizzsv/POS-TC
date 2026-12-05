# TC POS — Sistem Manajemen Stok dan Kasir Grosir

Bootstrap proyek untuk `TSK-0175` (PH-0 Platform Foundation).

## Stack

| Lapisan | Teknologi |
|---|---|
| Backend | Laravel 13 (PHP ≥ 8.3, terverifikasi pada PHP 8.4.24) |
| Bridge | Inertia.js v3 (`inertiajs/inertia-laravel`, `@inertiajs/react`) |
| Frontend | React 19 + TypeScript (strict) |
| Build | Vite 7 + `laravel-vite-plugin` |
| Styling | Tailwind CSS v4 (`@tailwindcss/vite`) |
| UI | shadcn/ui (lihat `components.json`) |
| Database | PostgreSQL 16 |
| Cache/Queue | Redis (belum diaktifkan, lihat catatan di bawah) |

Dokumen acuan: `docs/developer-handbook/DEV_HANDBOOK.md`, `docs/prd/PRD_Stok_Grosir_v1.2.md`, `docs/erd/ERD.pdf`.

## Kebutuhan lingkungan

- PHP ≥ 8.3 dengan ekstensi `pdo_pgsql`, `mbstring`, `intl`, `bcmath`, `openssl`, `zip`, `fileinfo`
- Composer 2
- Node.js 22 + npm 10
- PostgreSQL (default lokal: `127.0.0.1:5432`)
- Redis (opsional saat ini; butuh ekstensi PHP `redis` lalu set `CACHE_STORE=redis`)

## Instalasi

```bash
composer install
cp .env.example .env
php artisan key:generate
npm install
npm run build
php artisan migrate
```

Jalankan mode pengembangan:

```bash
composer run dev      # php artisan serve + queue:listen + pail + vite
```

## Verifikasi

```bash
composer validate --strict
php artisan route:list
php artisan migrate:status
php artisan test
php vendor/bin/pint --test
npm run typecheck
npm run build
```

## Struktur frontend

```text
resources/
├── css/app.css                  # Tailwind + token shadcn/ui
├── js/
│   ├── app.tsx                  # entry Inertia + React
│   ├── components/ui/           # komponen shadcn/ui
│   ├── lib/utils.ts             # cn() helper
│   └── pages/                   # halaman Inertia (dipetakan otomatis)
└── views/app.blade.php          # root template
```

Import memakai alias `@/` → `resources/js/` (selaras di `tsconfig.json` dan `vite.config.ts`).

## Catatan

- Konfigurasi DB/session memakai PostgreSQL (`SESSION_DRIVER=database`). Cache dan queue masih memakai driver `database` karena ekstensi PHP `redis` belum terpasang di mesin developer; Redis server sudah tersedia dan koneksinya terverifikasi.
- Belum ada modul bisnis, autentikasi, atau RBAC di repo ini. Semua itu dikerjakan pada task PH-0 berikutnya.
- Docker Compose, storage S3, logging terstruktur, backup, dan CI berada di luar scope TSK-0175.
