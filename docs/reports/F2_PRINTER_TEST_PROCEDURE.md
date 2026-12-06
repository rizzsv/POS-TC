# F2 — VERIFIKASI CETAK STRUK PADA PRINTER FISIK

> **Status F2: BLOCKED — HARDWARE UNAVAILABLE.**
> Tidak diklaim lulus. Prosedur di bawah adalah uji manual yang harus
> dijalankan Project Owner ketika printer tersedia.
> Tanggal pemeriksaan perangkat: 2026-12-09.

## Hasil pemeriksaan perangkat

Diperiksa dari environment pengembangan:

| Pemeriksaan | Hasil |
| --- | --- |
| `Get-Printer` (Windows) | Hanya `Microsoft Print to PDF` dan `OneNote (Desktop)` |
| Printer thermal / POS / receipt | **Tidak ada** |
| USB printer di WSL (`lsusb`) | Tidak ada perangkat printer |
| `/dev/usb` | Tidak tersedia |

Tidak ada printer fisik yang terpasang, sehingga uji cetak tidak dapat
dijalankan. Print preview browser **bukan** bukti uji printer fisik dan tidak
diperlakukan sebagai pengganti.

## Yang sudah diverifikasi (bukan F2)

- Halaman struk memakai `print:` utilitas Tailwind dan aturan `@media print`
  untuk menyembunyikan tombol aksi saat dicetak.
- Total, kembalian, uang diterima, dan rincian item terverifikasi tampil benar
  di browser (`docs/evidence/ft10/browser_check.py`, 28/28 PASS).
- Struk dapat dibuka ulang dari histori tanpa membuat transaksi baru; membuka
  struk hanya `GET /pos/sales/{sale}` yang tidak menulis apa pun.

## Prosedur uji manual (untuk Owner)

Prasyarat: printer thermal 58 mm atau 80 mm terpasang dan tercetak sebagai
printer Windows.

1. Buka `/pos`, selesaikan satu penjualan, lalu struk tampil.
2. Tekan **Cetak** di halaman struk (atau Ctrl+P).
3. Pilih printer thermal pada dialog cetak. Jangan pakai *Microsoft Print to
   PDF* — itu tidak menguji printer fisik.
4. Atur ukuran kertas sesuai perangkat:
   - 58 mm: lebar kertas 58 mm, margin 0 s.d. 2 mm.
   - 80 mm: lebar kertas 80 mm, margin 0 s.d. 3 mm.
5. Cetak, lalu periksa daftar berikut.

### Daftar periksa hasil cetak

| # | Yang diperiksa | Kriteria lulus |
| --- | --- | --- |
| C1 | Nomor transaksi | Tercetak utuh, tidak terpotong di tepi kanan |
| C2 | Tanggal dan nama kasir | Terbaca, tidak bertumpuk |
| C3 | Nama produk panjang | Membungkus (wrap) ke baris berikutnya, bukan terpotong |
| C4 | SKU | Terbaca sebagai teks kecil, tidak menimpa kolom lain |
| C5 | Kuantitas, harga, total baris | Rata kanan konsisten, tidak meluber |
| C6 | Total penjualan | Angka utuh termasuk pemisah ribuan |
| C7 | Metode pembayaran dan akun | Tercetak per baris alokasi |
| C8 | Uang diterima dan kembalian | Muncul hanya bila ada pembayaran tunai |
| C9 | Keterbacaan | Font tidak terlalu kecil; kontras cukup |
| C10 | Pemotongan kertas | Bila printer mendukung, kertas terpotong rapi (auto-cut) |
| C11 | Cetak ulang | Menekan Cetak dua kali tidak membuat penjualan baru |

### Bukti yang perlu disimpan

- Foto atau scan struk fisik (58 mm dan/atau 80 mm).
- Catatan printer yang dipakai: merek, model, lebar kertas, driver.
- Hasil tiap butir C1–C11 dengan status lulus/tidak.

## Kriteria status

- **PASS** hanya jika C1–C9 dan C11 lulus pada printer fisik, dengan bukti
  foto. C10 opsional bergantung kemampuan perangkat.
- **FAIL** jika ada butir yang tidak lulus; catat butir dan gejalanya.
- Bila gagal karena format, perbaikan dilakukan pada halaman
  `resources/js/pages/sales/Receipt.tsx` — bukan dengan mengubah data
  transaksi.

## Catatan penting

- Kegagalan cetak **tidak boleh** membatalkan transaksi yang sudah sah.
  Transaksi sudah commit sebelum struk dicetak; mencetak hanya membaca data.
  Jadi bila printer macet, ulangi cetak, jangan buat penjualan baru.
- Jangan menambahkan dependensi atau integrasi printer baru (ESC/POS, driver
  vendor, service print agent) tanpa persetujuan Project Owner.
