# TSK-0175 — Bootstrap Laravel, Inertia, Tailwind, shadcn/ui & TypeScript strict

**Phase:** PH-0 Platform Foundation
**Branch:** `feature/tsk-0175-project-bootstrap` (dibuat dari `development` @ `864f77b`)
**Tanggal:** 2 Desember 2026
**Status:** **Partially Done** — bootstrap dan seluruh verifikasi lulus, kecuali Redis cache/queue yang terblokir oleh ekstensi PHP.

---

## 1. Ringkasan pekerjaan

Repository `POS-TC` sebelumnya hanya berisi folder `docs/`. Belum ada aplikasi, `composer.json`, maupun `package.json`.

TSK-0175 membuat kerangka aplikasi di root repo:

- Laravel 13 diinstal lewat `composer create-project`, lalu isi skeleton dipindah ke root agar `docs/` yang sudah ada tidak tertimpa.
- Inertia.js v3 dipasang di server (`inertiajs/inertia-laravel`) dan client (`@inertiajs/react`).
- React 19 + TypeScript strict, dibangun dengan Vite 7 + `laravel-vite-plugin`, memakai `@inertiajs/vite`.
- Tailwind CSS v4 lewat `@tailwindcss/vite`, ditambah token shadcn/ui dan satu komponen (`button`) sebagai bukti toolchain UI berjalan.
- PostgreSQL dan Redis dikonfigurasi di `.env`/`.env.example`; koneksi keduanya terverifikasi sebelum konfigurasi ditulis.
- Satu route Inertia (`/` → `Welcome`) sebagai pembuktian integrasi backend–frontend.

Tidak ada modul bisnis, autentikasi, RBAC, atau halaman desain system yang dibuat.

---

## 2. Versi framework dan dependency

### PHP / Composer

| Paket | Versi |
|---|---|
| PHP (runtime terpakai) | 8.4.24 NTS x64 (`C:\php84\php.exe`) |
| Composer | 2.11.3 |
| laravel/framework | 13.x (lihat `composer.lock`) |
| inertiajs/inertia-laravel | ^3.8 |
| laravel/tinker | ^3.0 |
| phpunit/phpunit | ^12.5.12 |
| laravel/pint | ^1.27 |
| nunomaduro/collision | ^8.6 |

### Node / npm

| Paket | Versi |
|---|---|
| Node.js | 22.23.5 |
| npm | 10.9.9 |
| react / react-dom | 19.3.x |
| @inertiajs/react / @inertiajs/vite | 3.11 |
| vite | 7.3.8 |
| laravel-vite-plugin | 2.1.0 |
| @vitejs/plugin-react | ^5.1.0 |
| tailwindcss / @tailwindcss/vite | 4.3.5 |
| typescript | 7.0.2 |
| class-variance-authority, clsx, tailwind-merge, lucide-react, radix-ui, tw-animate-css | terpasang sesuai kebutuhan komponen shadcn/ui |

Catatan versi: `@vitejs/plugin-react` ditahan di `^5.1.0` karena `6.x` mensyaratkan `vite ^8`, sedangkan `laravel-vite-plugin` 2.x memakai `vite ^7`. Konflik ini ditemukan saat `npm install` pertama dan diselesaikan dengan menurunkan plugin-react, bukan `--force`/`--legacy-peer-deps`.

### Infrastruktur

| Layanan | Versi / Lokasi |
|---|---|
| PostgreSQL | 16.16 — container `temancanggih-postgres` (`127.0.0.1:5433` → 5432) |
| Redis | 7.4.9 — container `temancanggih-redis` (`127.0.0.1:6380` → 6379) |

Container tersebut sudah ada di mesin developer sebelum task ini; TSK-0175 tidak membuat container baru (Docker Compose adalah scope TSK-0176).

---

## 3. Struktur folder project

```text
POS/
├── app/
│   ├── Http/
│   │   ├── Controllers/Controller.php
│   │   └── Middleware/HandleInertiaRequests.php
│   ├── Models/User.php
│   └── Providers/AppServiceProvider.php
├── bootstrap/app.php
├── config/                      # config Laravel standar
├── database/{factories,migrations,seeders}
├── docs/                        # TIDAK diubah (handbook, ERD, PRD, reports)
├── public/{index.php,.htaccess,robots.txt,favicon.ico}
├── resources/
│   ├── css/app.css
│   ├── js/
│   │   ├── app.tsx
│   │   ├── components/ui/button.tsx
│   │   ├── lib/utils.ts
│   │   ├── pages/Welcome.tsx
│   │   └── vite-env.d.ts
│   └── views/app.blade.php
├── routes/{web.php,console.php}
├── storage/                     # mengikuti konvensi Laravel
├── tests/{Feature,Unit,TestCase.php}
├── components.json              # konfigurasi shadcn/ui
├── composer.json / composer.lock
├── package.json / package-lock.json
├── tsconfig.json
├── vite.config.ts
├── phpunit.xml
└── README.md
```

### Keputusan struktur terkait Modular Monolith

Handbook menetapkan arsitektur "Laravel Modular Monolith" tetapi **tidak menetapkan** nama modul, namespace, maupun pembagian folder Domain/Application/Infrastructure/Presentation.

Karena itu TSK-0175 **tidak** membuat folder modul kosong. Membuat puluhan direktori atau class kosong hanya untuk terlihat modular akan melanggar aturan "hindari boilerplate berlebihan".

Pembagian tanggung jawab saat modul pertama dikerjakan (disarankan: FT-01 Identity) adalah `app/Modules/<Module>/{Domain,Application,Infrastructure,Http}` dengan namespace `App\Modules\<Module>\…`, didaftarkan sebagai PSR-4 tambahan di `composer.json`. Struktur ini belum dibuat karena belum ada modul yang diimplementasikan.

---

## 4. Keputusan teknis dan alasannya

1. **Laravel 13** — rilis stabil saat ini dan mendukung PHP 8.4 (`^8.3`). Skeleton Laravel 13 dipilih, bukan Laravel 12, agar tidak mulai dari versi yang sudah tertinggal.
2. **Skeleton diinstal ke folder sementara lalu dipindah ke root** — `composer create-project` menolak direktori tujuan yang tidak kosong (`docs/` sudah ada). Memindahkan isi skeleton lebih aman daripada menghapus `docs/`.
3. **`@inertiajs/vite`** dipakai karena menyediakan dukungan Vite 7 / SSR untuk Inertia v3, sesuai paket resmi yang dipasangkan dengan `@inertiajs/react` 3.11.
4. **`@vitejs/plugin-react` 5.x** — versi 6 mensyaratkan Vite 8 yang tidak kompatibel dengan `laravel-vite-plugin` 2.x (Vite 7). Menurunkan plugin lebih benar daripada memaksa resolusi dependency.
5. **TypeScript strict** dengan opsi tambahan `noUncheckedIndexedAccess`, `noImplicitOverride`, `noFallthroughCasesInSwitch`, `verbatimModuleSyntax`, `isolatedModules`. `baseUrl` tidak dipakai karena TypeScript 7 menghapus opsi tersebut — alias memakai `paths: { "@/*": ["./resources/js/*"] }`.
6. **Alias `@/` disamakan di dua tempat** — `tsconfig.json` `paths` dan `vite.config.ts` `resolve.alias`. Tanpa keduanya, typecheck lulus tetapi build gagal (atau sebaliknya).
7. **shadcn/ui dipasang manual, bukan `shadcn init`** — `shadcn init` memakai generator yang mengasumsikan proyek terpisah/Next dan menulis ulang CSS + import. Konfigurasi `components.json`, `lib/utils.ts`, token CSS, dan satu komponen `button` dibuat eksplisit; `shadcn add` tetap berfungsi.
   - Komponen yang dihasilkan registry memakai `import { cn } from "cn"` (salah) dan menambahkan dependency npm bernama `cn` yang tidak relevan. Import diperbaiki ke `@/lib/utils` dan paket `cn` dihapus.
8. **`tw-animate-css`** diimpor di `app.css` karena komponen shadcn modern memakai utility animasi tersebut.
9. **`SESSION_DRIVER=database`** dipertahankan (nilai default skeleton) sehingga session tersimpan di PostgreSQL — terverifikasi 7 baris masuk ke tabel `sessions`.
10. **`.env` tidak di-commit** (sudah masuk `.gitignore` bawaan). `.env.example` memuat nilai non-rahasia; password DB di `.env` lokal tidak ditulis ke repo.
11. **Tidak membuat Docker Compose** walau container DB/Redis sudah ada — itu TSK-0176.

---

## 5. File yang dibuat dan diubah

### Dibuat

| File | Isi |
|---|---|
| `components.json` | konfigurasi shadcn/ui (alias `@/components`, `@/lib/utils`, `@/hooks`, css `resources/css/app.css`) |
| `resources/js/app.tsx` | entrypoint Inertia + React; `import.meta.glob` untuk `pages/**/*.tsx` |
| `resources/js/pages/Welcome.tsx` | halaman Inertia minimal (pembuktian integrasi) |
| `resources/js/lib/utils.ts` | helper `cn()` |
| `resources/js/components/ui/button.tsx` | komponen shadcn/ui (import diperbaiki) |
| `resources/js/vite-env.d.ts` | referensi tipe Vite |
| `resources/views/app.blade.php` | root template (`@vite`, `@inertia`, meta CSRF) |
| `app/Http/Middleware/HandleInertiaRequests.php` | middleware Inertia (`rootView = app`) |
| `tsconfig.json` | strict mode + alias `@/` |
| `vite.config.ts` | React, Tailwind, alias `@/`, input `app.tsx` |
| `.env` | konfigurasi lokal (tidak di-commit) |

Sisanya adalah file skeleton Laravel standar yang ikut ter-commit (`composer.json`, `composer.lock`, `package.json`, `package-lock.json`, `artisan`, `config/*`, `database/*`, `public/*`, `routes/*`, `storage/.gitignore`, `tests/*`, `phpunit.xml`, `.editorconfig`, `.gitattributes`, `.gitignore`).

### Diubah

| File | Perubahan |
|---|---|
| `bootstrap/app.php` | `$middleware->web(append: [HandleInertiaRequests::class])` |
| `routes/web.php` | `/` → `Inertia::render('Welcome')`, nama route `home` |
| `resources/css/app.css` | `@import 'tw-animate-css'`, `@source` untuk `.ts/.tsx`, token warna shadcn/ui (light + dark) |
| `.env.example` | `APP_NAME="TC POS"`, `DB_CONNECTION=pgsql` + host/port/db/user, `DB_PASSWORD` kosong |
| `composer.json` | tambah `inertiajs/inertia-laravel: ^3.8` |
| `package.json` | tambah React, Inertia, TypeScript, plugin Vite, Tailwind deps, script `typecheck` |
| `README.md` | diganti dari README bawaan Laravel menjadi README proyek |

### Dihapus

| File | Alasan |
|---|---|
| `resources/views/welcome.blade.php` | diganti `app.blade.php` (Inertia) |
| `resources/js/app.js`, `resources/js/bootstrap.js` | diganti `app.tsx` (satu entry, sesuai aturan "hindari dependency tidak perlu") |
| `vite.config.js` | diganti `vite.config.ts` |
| paket npm `cn` | dependency tidak relevan yang ditambahkan generator shadcn |

`docs/` tidak diubah sama sekali. Status TSK-0175 di Developer Handbook **tidak** diubah.

---

## 6. Perintah instalasi dan verifikasi

```bash
# instalasi
composer install
cp .env.example .env
php artisan key:generate
npm install
npm run build
php artisan migrate

# verifikasi
composer validate --strict
php artisan route:list
php artisan migrate:status
php artisan test
php vendor/bin/pint --test
npm run typecheck
npm run build
npm audit
```

Di mesin developer, PHP 8.4 ada di `C:\php84\php.exe` (bukan di `PATH` default — `php` di PATH menunjuk ke PHP 8.2 tanpa `pdo_sqlite`). Perintah di atas dijalankan lewat path absolut tersebut.

---

## 7. Hasil seluruh pengujian

| Pemeriksaan | Perintah | Hasil |
|---|---|---|
| Validasi composer | `composer validate --strict` | **PASS** — `./composer.json is valid` |
| Audit composer | `composer audit` | **PASS** — `No security vulnerability advisories found` |
| Boot aplikasi | `php artisan route:list` | **PASS** — route `home (GET /)`, route internal Inertia DevTools, dan route storage terdaftar |
| Application key | `php artisan key:generate` | **PASS** |
| Migrasi | `php artisan migrate --force` | **PASS** — `users`, `cache`, `jobs` (batch 1) |
| Status migrasi | `php artisan migrate:status` | **PASS** — 3 migrasi `Ran` |
| Test | `php artisan test` | **PASS** — 2 passed (2 assertions), 1.85s |
| Pint | `php vendor/bin/pint --test` | **PASS** — 27 files, tanpa issue |
| Typecheck | `npm run typecheck` (`tsc --noEmit`) | **PASS** — tanpa error |
| Build produksi | `npm run build` | **PASS** — 653 modul; `app-*.css` 22.76 kB, `app-*.js` 362.63 kB |
| Audit npm | `npm audit` | **PASS** — 0 vulnerabilities |
| Koneksi PostgreSQL | probe PDO dari `.env` | **PASS** — `pgsql: OK PostgreSQL 16.16` |
| Session di PostgreSQL | query tabel `sessions` | **PASS** — 7 baris, `driver: pgsql`, `session driver: database` |
| Koneksi Redis (TCP) | probe raw socket from `.env` | **PASS** — `+PONG` |
| Ekstensi PHP `redis` | probe | **FAIL** — `MISSING` (lihat bagian 8) |
| Inertia XHR | request dengan header `X-Inertia` + versi manifest | **PASS** — `200`, header `X-Inertia: true`, body `{"component":"Welcome"}` |
| Inertia full page | `curl` biasa | **PASS** — `200`, `947` byte, `data-page` ada, bundle `/build/assets/app-*` ada, meta `csrf-token` ada |
| Aplikasi berjalan lokal | `php artisan serve --host=0.0.0.0 --port=8123` + `curl` dari Windows | **PASS** — `status=200` |

### Bukti rollout Inertia (uji nyata, bukan klaim)

- Request XHR dengan header `X-Inertia` → **status 200**, `X-Inertia: true`, `{"component":"Welcome","props":{"errors":[]}}`.
- Request XHR tanpa header versi → **status 409**, sesuai perilaku resmi Inertia (memaksa reload penuh setelah build baru). Ini bukti versi aset dihitung dari `public/build/manifest.json`.
- Request biasa → **200**, HTML mengandung `data-page` dan URL bundle hasil build.

### Catatan lingkungan pengujian

Server dijalankan dari Windows (`php.exe` Windows). Windows Firewall memblokir akses dari WSL ke port Windows, sehingga `curl` terhadap `127.0.0.1:8123` dijalankan dari sisi Windows. Ini batasan jaringan lokal, bukan cacat konfigurasi aplikasi.

---

## 8. Kendala dan hal yang belum selesai

### 8.1 Ekstensi PHP `redis` tidak terpasang (BLOCKER untuk cache/queue Redis)

- `php -m` pada PHP 8.4.24 **tidak** memuat `redis`; folder `ext` juga tidak berisi `php_redis.dll`.
- Dengan `REDIS_CLIENT=phpredis` (nilai default skeleton), `CACHE_STORE=redis` atau `QUEUE_CONNECTION=redis` akan gagal saat runtime.
- Konsekuensi: `CACHE_STORE` dan `QUEUE_CONNECTION` dibiarkan `database`. Ini keputusan sadar dan terdokumentasi, **bukan** konfigurasi Redis yang sudah berjalan.
- Redis server sendiri terbukti hidup dan bisa di-PING.

Upaya mengatasi butuh memilih DLL ekstensi dari sumber resmi Windows PHP/pecl dan mengubah `php.ini` global Windows — tindakan ini **di luar scope TSK-0175** dan menyentuh konfigurasi global developer, sehingga tidak dilakukan tanpa persetujuan. Opsi yang setara: menjalankan Redis client murni-PHP (`predis/predis`), tetapi itu menambah dependency yang belum diminta task.

### 8.2 Dua interpreter PHP di mesin developer

- `php` di `PATH` = PHP 8.2.29 (ZTS) tanpa `pdo_sqlite`; PHP 8.4.24 ada di `C:\php84\php.exe`.
- Seluruh perintah pada laporan ini dijalankan dengan `C:\php84\php.exe`. Developer lain harus memastikan path tersebut, atau `php` di PATH diarahkan ke 8.4.

### 8.3 Folder modul belum dibuat

Sesuai bagian 3 — sengaja ditunda sampai ada modul nyata.

### 8.4 Belum ada Docker Compose

Container PostgreSQL/Redis di mesin developer sudah ada sebelumnya dan dipakai apa adanya (port 5433 / 6380). Konfigurasi container untuk repo ini adalah TSK-0176.

### 8.5 Inertia DevTools

`inertiajs/inertia-laravel` v3 mendaftarkan route `_inertia/devtools/*`. Route aktif hanya dengan konfigurasi devtools; saat ini muncul di `route:list`. Tidak diubah karena merupakan perilaku bawaan paket.

---

## 9. Acceptance criteria

| Kriteria | Status | Bukti |
|---|---|---|
| Laravel stable kompatibel PHP 8.4 | **Terpenuhi** | Laravel 13; `php -v` 8.4.24; route:list & migrate berjalan |
| Struktur Laravel standar terorganisasi | **Terpenuhi** | folder skeleton standar (bagian 3) |
| Konfigurasi environment | **Terpenuhi** | `.env.example` + `.env` + `key:generate` |
| Konfigurasi PostgreSQL | **Terpenuhi** | `DB_CONNECTION=pgsql`, koneksi `OK`, migrasi `Ran`, session tersimpan |
| Konfigurasi Redis | **Sebagian** | server ter-PING; ekstensi PHP `redis` tidak ada → driver cache/queue tetap `database` |
| Inertia server-side integration | **Terpenuhi** | middleware, `app.blade.php`, `X-Inertia: true` 200, 409 pada versi salah |
| Struktur dasar mendukung Modular Monolith | **Terpenuhi (dasar)** | konvensi Laravel dipertahankan; pembagian Domain/Application/Infrastructure/Presentation ditunda atas dasar YAGNI — lihat bagian 3 |
| React | **Terpenuhi** | React 19.3, `pages/Welcome.tsx` dirender |
| TypeScript strict | **Terpenuhi** | `tsc --noEmit` PASS dengan `strict` + opsi tambahan |
| Inertia React adapter | **Terpenuhi** | `@inertiajs/react` 3.11 dipakai di `app.tsx` |
| Tailwind CSS | **Terpenuhi** | `@tailwindcss/vite` 4.3.5, CSS hasil build 22.76 kB |
| shadcn/ui | **Terpenuhi** | `components.json`, token warna, `lib/utils.ts`, komponen `button` |
| Vite sesuai integrasi Laravel | **Terpenuhi** | `laravel-vite-plugin` 2.1.0 + `@inertiajs/vite`, `npm run build` PASS |
| Struktur folder frontend konsisten | **Terpenuhi** | `resources/js/{pages,components/ui,lib}` |
| Alias TS dan Vite konsisten | **Terpenuhi** | `@/` → `resources/js/` di `tsconfig.json` dan `vite.config.ts`; komponen `button` mengimpor lewat alias |
| Tidak memasang banyak komponen shadcn sekaligus | **Terpenuhi** | hanya `button` |
| Tidak ada modul bisnis | **Terpenuhi** | tidak ada controller/route bisnis, auth, atau RBAC |
| `composer validate` | **Terpenuhi** | PASS |
| Laravel boot | **Terpenuhi** | `route:list` PASS |
| `route:list` | **Terpenuhi** | PASS |
| Migration status | **Terpenuhi** | 3 `Ran` |
| `npm install` | **Terpenuhi** | 0 vulnerabilities |
| Typecheck | **Terpenuhi** | PASS |
| Production build | **Terpenuhi** | PASS |
| Verifikasi integrasi Inertia + React | **Terpenuhi** | 200 XHR + HTML `data-page` + bundle |
| Aplikasi dapat dijalankan lokal | **Terpenuhi** | `php artisan serve` + `curl` 200 |
| Tanpa dependency conflict | **Terpenuhi** | konflik plugin-react 6 vs Vite 7 diselesaikan dengan versi yang benar, bukan `--force` |
| Laporan | **Terpenuhi** | dokumen ini |
| Status TSK-0175 di handbook tidak diubah | **Terpenuhi** | `docs/` tidak tersentuh |

---

## 10. Rekomendasi langkah selanjutnya

1. **Review dan persetujuan Project Owner** atas laporan ini sebelum status TSK-0175 diubah.
2. **Putuskan penanganan Redis** (khususnya untuk TSK-0174 dan TSK-0181):
   - pasang ekstensi `php_redis` sesuai versi PHP 8.4 NTS + TS (perlu izin mengubah `php.ini`), atau
   - gunakan `predis/predis` (pure PHP, tanpa ekstensi) dan set `REDIS_CLIENT=predis`, atau
   - tetap di driver `database` sampai Docker Compose (TSK-0176) menetapkan image PHP produksi yang sudah membawa ekstensi `redis`.
   Pilihan ini memengaruhi TSK-0176 dan TSK-0174, jadi sebaiknya diputuskan sebelum keduanya dimulai.
3. **TSK-0176 Docker Compose** — definisikan service app/web/queue/PostgreSQL/Redis di dalam repo agar port dan kredensial tidak lagi mengandalkan container ad-hoc.
4. **TSK-0180 CI** — pipeline sudah bisa langsung memakai `composer validate`, `pint --test`, `php artisan test`, `npm run typecheck`, `npm run build`.
5. **Saat modul pertama (FT-01) dimulai** — tetapkan namespace `App\Modules\<Module>` beserta registrasi PSR-4, lalu buat hanya folder modul yang benar-benar dipakai.
6. **Perbaiki `npm test`-style script** (opsional): belum ada script `lint` pada `package.json`; tambahkan bila CI membutuhkannya.

---

## 11. Ringkasan status

**Partially Done.** Semua acceptance criteria terpenuhi kecuali konfigurasi Redis untuk cache/queue, yang terblokir ekstensi PHP `redis` di mesin developer dan sengaja tidak diakali. Tidak ada klaim yang tidak terverifikasi di laporan ini; setiap hasil pada bagian 7 berasal dari output perintah yang benar-benar dijalankan.

Belum ada commit maupun push ke remote.
