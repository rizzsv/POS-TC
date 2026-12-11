# Proposal Infrastruktur Staging OCI — POS(TC) (Paket 4)

- **Tanggal Penyusunan**: 11 Desember 2026
- **Target Lingkungan**: **Staging** (BUKAN Production)
- **Cloud Provider**: Oracle Cloud Infrastructure (OCI)
- **Reverse Proxy & Orkestrasi**: Nginx + Docker Compose ([compose.prod.yml](../../compose.prod.yml))
- **Status Dokumen**: **`PROPOSAL — REQUIRES OWNER APPROVAL`** *(tidak ada resource OCI yang dibuat pada tahap ini)*

---

## 1. Executive Summary

Proposal ini merancang arsitektur infrastruktur staging POS(TC) pada satu VM **OCI Compute Ampere A1 Flex (Ubuntu 24.04 LTS ARM64)** menggunakan konfigurasi Docker Compose staging yang telah diverifikasi lokal pada Paket 2.

- **Kelayakan Staging OCI Always Free**: **`SUITABLE WITH LIMITATIONS`** — cukup secara teknis untuk staging/UAT, namun memiliki risiko **kapasitas A1 penuh (*Out of Host Capacity*)**, **reklamasi instance idle 7 hari** (CPU p95 < 20%, Network < 20%, Memory < 20% secara bersamaan pada shape A1), dan **tidak ada SLA**.
- **Kompatibilitas ARM64**: Seluruh 6 base image Docker (`php:8.4-fpm-bookworm`, `composer:2`, `node:22-bookworm-slim`, `nginx:alpine`, `postgres:16-alpine`, `redis:7-alpine`) **terverifikasi** memiliki manifest native `linux/arm64`. Kompilasi & runtime end-to-end di ARM64 masih berstatus **`NOT VERIFIED`** sampai dijalankan pada VM ARM64 aktual (atau runner ARM64).
- **Akses OCI**: `oci` CLI belum terpasang pada workstation lokal (`BLOCKED` untuk audit tenancy otomatis); daftar pemeriksaan Console OCI disiapkan pada Bagian 2.

---

## 2. OCI Account Audit (`BLOCKED — REQUIRES OWNER CHECK`)

`oci` CLI tidak tersedia pada lingkungan kerja lokal sehingga tenancy tidak dapat diperiksa secara otomatis. Tidak ada data tenancy yang dikarang. Owner perlu memeriksa langsung melalui **OCI Console** sebelum Approval Gate 2:

| Item Pemeriksaan OCI Console | Status | Lokasi di OCI Console |
|---|---|---|
| Status Tenancy & Always Free Eligibility | `NOT VERIFIED` | Billing & Cost Management → Subscriptions |
| Home Region (wajib untuk Always Free A1) | `NOT VERIFIED` | Region Selector (kanan atas) |
| Availability Domain & Kapasitas `VM.Standard.A1.Flex` | `NOT VERIFIED` | Compute → Instances → Create Instance (cek ketersediaan shape) |
| Kuota OCPU, RAM, Block Volume, VCN, Public IP | `NOT VERIFIED` | Governance & Administration → Tenancy Management → Limits, Quotas and Usage |

---

## 3. Architecture Diagram

```mermaid
flowchart TD
    Client["Browser / Kasir Staging (HTTPS 443 / HTTP 80)"] --> OCI_IGW["OCI Internet Gateway + Reserved Public IP"]
    OCI_IGW --> OCI_NSG["OCI NSG / Security List (Allow 80, 443; 22 Restricted)"]
    OCI_NSG --> VM["Ubuntu 24.04 ARM64 VM (Docker Engine + Compose)"]
    subgraph DockerNet["Docker Bridge Network: pos-tc-internal (10.210.0.0/24)"]
        Web["web: Nginx (IP statis 10.210.0.10)\nTLS + Security Headers + Static /build/assets"]
        App["app: PHP 8.4-FPM (non-root www-data)\nLaravel + Inertia + TRUSTED_PROXIES=10.210.0.10"]
        Queue["queue: php artisan queue:work database\n--timeout=300 --max-time=3600"]
        Sched["scheduler: php artisan schedule:work"]
        PG["postgres: PostgreSQL 16 (5432 internal ONLY)\nPersistent Volume: pos_tc_prod_postgres"]
        RD["redis: Redis 7 (6379 internal ONLY, --requirepass)\nKhusus LoginRateLimiter"]
    end
    VM --> Web
    Web -->|"FastCGI :9000 + X-Forwarded-*"| App
    App --> PG
    App --> RD
    Queue --> PG
    Sched --> PG
```

---

## 4. VM Specification & Resource Sizing

Batas resmi **OCI Always Free Ampere A1 Flex** (terverifikasi dari dokumentasi resmi Oracle per **11 Desember 2026**): **total hingga 2 OCPU dan 12 GB RAM per tenancy** (1.500 OCPU-jam & 9.000 GB-jam/bulan) serta **200 GB total Boot/Block Volume** dan **10 TB/bulan outbound data transfer**.

### Alokasi Memori Estimasi (`ASSUMPTION` — Wajib Ukur Ulang di VM)
- PostgreSQL 16: `mem_limit: 1536m` (DB dev saat ini `11 MB`; cukup untuk pertumbuhan staging & uji beban).
- PHP-FPM (`app`): `mem_limit: 1280m` (`pm.max_children=12` memakai asumsi `~80 MB/worker` — **ASSUMPTION**, wajib kalibrasi dengan `ps -ylC php-fpm --sort:rss` di VM).
- Queue worker (`queue`): `mem_limit: 640m` (`memory_limit=512M` untuk ekspor XLSX/PDF besar).
- Redis (`redis`): `mem_limit: 320m` (`maxmemory 256mb`, khusus rate limiter).
- Scheduler + Nginx + OS + Swap 2 GB: `~800 MB`.

### Perbandingan 3 Opsi Sizing

| Opsi | Shape & Spesifikasi | Storage | Estimasi Biaya | Keterangan & Trade-Off |
|---|---|---|---|---|
| **1 (Minimum)** | `VM.Standard.A1.Flex`: 1 OCPU, 6 GB RAM | 50 GB Boot Volume | Always Free *(jika eligible)* | Cukup untuk smoke test ringan; risiko CPU contention saat build image/ekspor PDF besar. |
| **2 (Rekomendasi)** | `VM.Standard.A1.Flex`: **2 OCPU, 12 GB RAM** | **60 GB Boot Volume** (+ 2 GB swap) | Always Free *(jika eligible & di Home Region)* | Memanfaatkan penuh plafon Always Free A1; headroom nyaman untuk Docker build, Postgres, dan ekspor XLSX/PDF tanpa OOM. |
| **3 (Berbayar / PAYG)** | `VM.Standard.A1.Flex` PAYG: 2 OCPU, 12 GB RAM + 100 GB Block Volume | 100 GB | Berbayar per OCPU-jam & GB-jam bila melebihi Always Free | Menghindari risiko *Out of Host Capacity* & idle reclamation jika upgrade ke Pay-As-You-Go. |

---

## 5. ARM64 Compatibility Result

Pemeriksaan `docker manifest inspect` pada **11 Desember 2026**:

| Komponen / Base Image | Status Manifest `linux/arm64` | Catatan |
|---|---|---|
| `php:8.4-fpm-bookworm` | **`VERIFIED` (`arm64=True`)** | Ekstensi `bcmath`, `curl`, `gd` (freetype+jpeg), `intl`, `mbstring`, `opcache`, `pcntl`, `pdo_pgsql`, `zip`, `pecl redis` dikompilasi dari source di Dockerfile. |
| `composer:2` | **`VERIFIED` (`arm64=True`)** | Hanya binary `/usr/bin/composer` yang disalin ke stage `composer-deps`. |
| `node:22-bookworm-slim` | **`VERIFIED` (`arm64=True`)** | Hanya dipakai saat build stage `frontend-assets` (tidak ada di runtime). |
| `nginx:alpine` | **`VERIFIED` (`arm64=True`)** | Image resmi multi-arch. |
| `postgres:16-alpine` | **`VERIFIED` (`arm64=True`)** | Hanya memakai ekstensi standar `plpgsql 1.0`. |
| `redis:7-alpine` | **`VERIFIED` (`arm64=True`)** | Image resmi multi-arch. |
| **Full Native ARM64 Build & Runtime** | **`NOT VERIFIED`** | Belum dijalankan di CPU ARM64 nyata (uji lokal di x86-64). Wajib diverifikasi pada VM ARM64 sebelum menerima staging. |

---

## 6. Network Design

- **VCN**: 1 VCN (`10.0.0.0/16`) + 1 Public Subnet (`10.0.1.0/24`) + Internet Gateway + Route Table (`0.0.0.0/0 -> IGW`) + 1 Reserved Public IP.
- **OCI Network Security Group (NSG) / Security List**:
  - Ingress `TCP 80` dari `0.0.0.0/0` (ACME HTTP-01 challenge + redirect 301 ke HTTPS).
  - Ingress `TCP 443` dari `0.0.0.0/0` (HTTPS aplikasi staging).
  - Ingress `TCP 22` **HANYA** dari IP publik Owner (jangan `0.0.0.0/0`).
  - **DENY semua port lain** — port `5432` (PostgreSQL), `6379` (Redis), dan `9000` (PHP-FPM) **tidak pernah dibuka** di NSG maupun dipublikasikan di `compose.prod.yml`.
- **Jalur Request & Trusted Proxy**:
  - Topologi langsung (tanpa OCI LB/CDN): `Client → Public IP VM → Nginx (10.210.0.10) → PHP-FPM (app:9000)`. `TRUSTED_PROXIES=10.210.0.10` sudah tepat.
  - Jika nanti ditambah OCI Load Balancer / Cloudflare di depan Nginx: wajib tambahkan CIDR resminya ke `TRUSTED_PROXIES` (tidak dikarang sekarang).

---

## 7. Security Design

- **OS & SSH**: Ubuntu 24.04 LTS ARM64, unattended security upgrades, SSH key-only (`PasswordAuthentication no`, `PermitRootLogin no`), user non-root `deploy` untuk operasional Docker, UFW aktif selaras dengan OCI NSG.
- **Container & Aplikasi**: `APP_ENV=staging`, `APP_DEBUG=false`, container PHP berjalan sebagai non-root `www-data`, file `.env` permission `600` di host (tidak di Git, tidak di image layer, tidak di cloud-init), Redis wajib `--requirepass`, PostgreSQL password kuat dari `.env`, disk privat `local` `serve=false`, structured JSON log + `SensitiveDataRedactor`.

---

## 8. Domain & TLS Proposal (`PENDING OWNER`)

- Domain & pengelola DNS: **`belum ditentukan`** (placeholder `staging.example.com`).
- Setelah Owner menetapkan subdomain dan mengarahkan DNS `A` record ke Reserved Public IP VM:
  1. Terbitkan sertifikat Let's Encrypt via Certbot webroot (`certbot certonly --webroot -w /var/www/certbot -d <domain>`).
  2. Aktifkan [docker/production/nginx/tls.conf.example](../../docker/production/nginx/tls.conf.example) dengan TLS 1.2/1.3, HTTP→HTTPS 301, dan OCSP stapling.
  3. Verifikasi `certbot renew --dry-run` dan systemd timer/cron pembaruan otomatis.
  4. HSTS diaktifkan bertahap (`max-age=300`) **hanya setelah HTTPS stabil**, tanpa `preload` atau `includeSubDomains` tanpa persetujuan Owner.

---

## 9. Cost Estimation (Sumber Resmi OCI — Diperiksa 11 Desember 2026)

| Resource | Spesifikasi | Always Free Eligibility | Estimasi Biaya / Bulan | Potensi Biaya / Risiko Billing |
|---|---|---|---|---|
| Compute `VM.Standard.A1.Flex` | 2 OCPU, 12 GB RAM (Home Region) | **Ya** (dalam batas 2 OCPU / 12 GB total tenancy) | \$0 *(jika eligible)* | Berbayar jika melebihi plafon tenancy atau dibuat di luar Home Region. |
| Boot Volume | 60 GB Balanced | **Ya** (bagian dari total 200 GB Always Free) | \$0 *(jika total ≤ 200 GB)* | Berbayar bila total semua volume tenancy > 200 GB. |
| VCN, Subnet, IGW, NSG, 1 Public IP | 1 VCN + 1 Reserved IPv4 | **Ya** (hingga 2 VCN) | \$0 | IPv4 tambahan / LB > 10 Mbps dapat berbayar. |
| Outbound Data Transfer | < 100 GB/bulan (staging) | **Ya** (hingga 10 TB/bulan) | \$0 | Berbayar bila egress > 10 TB/bulan. |
| Off-site Backup Storage | `belum diputuskan` | Tergantung provider (OCI Object Storage: 20 GB Always Free) | `PENDING OWNER` | Biaya storage jika > kuota gratis. |

> **Peringatan Billing**: Tidak menjanjikan "zero cost" mutlak sebelum eligibility tenancy, Home Region, dan total pemakaian resource existing di akun OCI Owner terverifikasi.

---

## 10. Backup & Recovery (`PENDING OWNER` untuk Kebijakan)

- Dasar teknis mengikuti [docs/operations/BACKUP_AND_RESTORE.md](./BACKUP_AND_RESTORE.md) (`pg_dump -Fc --no-owner --no-acl` + `pg_restore --exit-on-error` sudah teruji pada `temancanggih_restore_test`).
- **Rencana Paket 5**: enkripsi backup sebelum upload off-site (key dipegang Owner, terpisah dari server & backup), pruning dengan dry-run + minimum backup valid, alert Telegram untuk kegagalan backup/disk/readiness.
- **Menunggu Keputusan Owner**: provider off-site backup, jadwal/retensi, target RPO & RTO (`belum diputuskan`), serta penerima alert Telegram.

---

## 11. Deployment Sequence (Staging)

1. Provisioning VM + VCN/NSG + SSH hardening + install Docker Engine & Compose plugin (setelah Approval Gate 4).
2. Siapkan direktori `/opt/pos-tc`, buat `.env` dari `.env.production.example` (`chmod 600`), generate `APP_KEY` di server.
3. Build/pull image (`docker compose -f compose.prod.yml build`).
4. Start `postgres` dan `redis` lebih dulu hingga `healthy`.
5. Jalankan `docker compose -f compose.prod.yml run --rm app php artisan migrate --force` (**sebelum** `queue`/`scheduler` berjalan, mencegah error tabel `cache`/`jobs` belum ada).
6. Jalankan `up -d app web queue scheduler`.
7. Verifikasi `/health/live`, `/health/ready`, `/login`, `/docs/api` (`404`), dan smoke test fungsional (data fiktif staging).

---

## 12. Rollback Plan

- Simpan tag image & commit SHA rilis sebelumnya sebelum setiap update.
- **Rollback Aplikasi**: hentikan `queue` gracefully (`queue:restart`), kembalikan tag image/config sebelumnya, `up -d`, verifikasi `/health/ready`.
- **Rollback Database**: **jangan jalankan `migrate:rollback`** setelah ada data transaksi; gunakan pre-deployment `pg_dump -Fc` untuk restore ke database baru, verifikasi integritas/trigger, lalu alihkan koneksi.
- **Rollback Infrastruktur**: seluruh resource OCI staging (Compute, Boot Volume, VCN, NSG) dapat dihapus bersih via OCI Console/CLI (**penghapusan Boot Volume/DB bersifat permanen dan tidak dapat dipulihkan tanpa backup off-site**).

---

## 13. Risks & Blockers

| Risiko / Blocker | Dampak | Mitigasi | Status |
|---|---|---|---|
| **OCI A1 Out of Host Capacity** | Pembuatan VM A1 gagal di region/AD penuh | Coba AD lain di Home Region atau pertimbangkan PAYG | `ASSUMPTION / RISIKO` |
| **OCI 7-Day Idle Reclamation** | VM Always Free dimatikan otomatis bila idle 7 hari | Hanya untuk staging/demo; pantau via uptime alert Telegram | `RISIKO OPERASIONAL` |
| **ARM64 Build/Runtime Belum Diuji di CPU ARM64** | Potensi error kompilasi ekstensi PHP/PECL di ARM64 | Uji build pertama di VM ARM64 sebelum UAT | `NOT VERIFIED` |
| **`oci` CLI & `gh` CLI belum terautentikasi** | Tidak bisa audit tenancy / pantau CI otomatis via CLI | Owner cek OCI Console & login `gh auth login` (atau cek web GitHub) | `BLOCKED` |
| **7 Security Advisories pada 2 package Composer** | Kerentanan dependency existing | Audit `composer audit` & jadwalkan upgrade terpisah pasca persetujuan Owner | `OUT OF SCOPE` |

---

## 14. Owner Decisions Required (Approval Gate 2)

1. Persetujuan arsitektur & spesifikasi VM staging (`VM.Standard.A1.Flex`, 2 OCPU, 12 GB RAM, 60 GB Boot Volume, Ubuntu 24.04 ARM64).
2. Konfirmasi **Home Region OCI** & status Always Free tenancy Owner.
3. Konfirmasi **IP publik Owner** untuk whitelist SSH port 22.
4. Konfirmasi **subdomain staging & DNS manager** (atau deploy awal via IP HTTP sementara khusus uji internal sebelum DNS siap).
5. Keputusan operasional (boleh tetap `belum diputuskan` sampai Paket 5): off-site backup, retensi, RPO/RTO, penerima alert Telegram.

---

## 15. Final Recommendation

Rekomendasi: **Lanjutkan dengan urutan berikut**:
1. Setujui **Approval Gate 1** (2 commit lokal: `composer.lock` + 8 file Paket 2).
2. Setujui **Approval Gate 3** (push `feature/FT-20-21-integrity-security` ke `origin` untuk verifikasi remote GitHub Actions CI).
3. Review dan setujui **Approval Gate 2** (proposal OCI staging ini) beserta konfirmasi Home Region & status tenancy sebelum memasuki Paket 5 (Approval Gate 4: Provisioning & Deployment Staging).
