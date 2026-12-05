# KEPUTUSAN PROJECT OWNER — FT-01 TAHAP 2

**Tanggal dicatat:** 2026-12-04
**Dicatat oleh:** Hermes Agent (implementasi)
**Status keputusan:** Diberikan eksplisit oleh Project Owner

Dokumen ini mencatat keputusan Project Owner yang diberikan untuk penutupan
FT-01 Identity, Session & RBAC Tahap 2. Ini **bukan** approval atas pekerjaan;
hanya pencatatan keputusan operasional.

Dokumen otoritatif lain tidak diubah: `docs/prd/PRD_Stok_Grosir_v1.2.md`,
`docs/developer-handbook/DEV_HANDBOOK.pdf`, dan
`docs/revision/DEV_HANDBOOK_Stok_Grosir_v2.0.html`.

---

## KD-FT01-01 — Rate limit login

| Aspek | Nilai |
|---|---|
| Ambang percobaan | **5 percobaan** |
| Jendela waktu | **60 detik** |
| Komposisi key | **email + IP** |
| Penyimpanan counter | **Redis**, bukan cache database |

**Keputusan Project Owner:** DISETUJUI.

**Dasar teknis.** DEV_HANDBOOK (Bagian 3, FT-01, Rekomendasi Teknis poin 4)
menyebut "Rate limit login memakai cache Redis dengan key per email+IP" namun
tidak menetapkan angka. Sebelum keputusan ini, angka 5/60 adalah nilai bawaan
implementasi dan belum disetujui sebagai angka bisnis. Dengan keputusan ini,
angka tersebut resmi.

**Implementasi.** `app/Services/LoginRateLimiter.php`
(`MAX_ATTEMPTS = 5`, `DECAY_SECONDS = 60`, `STORE = 'redis'`).
Email dinormalisasi (`mb_strtolower` + `trim`) sebelum membentuk key
`login:<email>|<ip>`.

**Dampak.** Tidak ada perubahan kode; hanya menetapkan status angka yang sudah
dipakai.

**OQ terkait.** OQ-16 pada handbook v1.0 (kepemilikan `payment_verification`)
tidak berkaitan. Untuk rate limit, keputusan ini menutup pertanyaan terbuka
"angka batas belum ditetapkan".

---

## KD-FT01-02 — Commit lokal

| Aspek | Keputusan |
|---|---|
| Commit lokal setelah seluruh pemeriksaan lulus | **JANGAN** |

**Keputusan Project Owner:** JANGAN.

**Dampak.** Tidak ada `git add`, `git commit`, atau `git push`. Working tree
dibiarkan pada kondisi akhir dan seluruh perubahan dilaporkan apa adanya.

---

## Keputusan yang TIDAK diberikan pada misi ini

Hal berikut **tidak** disetujui secara otomatis dan tidak boleh dianggap
keputusan:

- Struktur kolom final `payment_verification`.
- Perubahan permission matrix FT-01 (dilarang oleh handbook v2.0).
- Penghapusan tabel fitur yang dihapus dari scope v2.0.
- Perubahan algoritma/parameter hashing password (OQ-08 masih terbuka).
- Kebijakan retensi data pribadi (OQ-12 masih terbuka).

---

## Catatan konflik scope v2.0

`docs/revision/DEV_HANDBOOK_Stok_Grosir_v2.0.html` menyatakan FT-01
"Tetap; tidak diubah" dengan catatan "Tidak menambah atau mengubah role,
permission, dan akses lokasi". Dokumen yang sama menghapus FT-06, FT-09, FT-11,
FT-12, FT-13, FT-14, dan FT-16 sebagai fitur bisnis.

FT-01 pada handbook v1.0 mendefinisikan `payment_allocations` menargetkan
`sales`, `supplier_invoices`, `expenses`, dan `refund_liabilities` yang dimiliki
fitur-fitur terhapus tersebut.

**Dampak aktual:** nihil. Database saat ini hanya berisi 17 tabel — 9 tabel
FT-01 ditambah 8 tabel infrastruktur Laravel. Tabel FT-06/09/11/12/13/14 belum
pernah dibuat, sehingga tidak ada yang perlu dihapus. Tidak ada aksi yang
dilakukan.
