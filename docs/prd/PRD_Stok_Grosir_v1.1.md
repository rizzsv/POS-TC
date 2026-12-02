# PRD Sistem Manajemen Stok dan Kasir Grosir

Versi 1.1 | 2 Desember 2026 | Frontend Next.js dan backend Go | Status Draft baseline untuk review bisnis dan implementasi

## 1 Tujuan dan cara menggunakan dokumen

Sistem ini membantu usaha grosir mengelola barang, pembelian, penerimaan, penjualan per pelanggan, persediaan, harga pokok penjualan atau HPP, utang, piutang, dan biaya operasional dalam satu aplikasi. Pemilik dapat menelusuri angka dashboard sampai transaksi sumbernya. Kasir dapat menjual cepat tanpa mengorbankan ketepatan stok dan pencatatan pembayaran.

Dokumen menjadi acuan pemilik usaha, business analyst, UI UX, developer, QA, dan pengguna UAT. Persyaratan bertanda P0 wajib untuk rilis inti; P1 merupakan pengembangan setelah inti stabil; P2 merupakan pengembangan lanjutan. Asumsi dan angka kapasitas adalah usulan awal, bukan hasil survei lapangan atau komitmen jadwal.

Permintaan yang sudah diketahui: sistem untuk grosir, input barang masuk, input barang terjual oleh kasir, master data, pengelolaan HPP, serta dashboard pemasukan kotor dan bersih. Fitur tambahan dalam dokumen ini merupakan rancangan untuk melengkapi alur operasional tersebut.

## 2 Masalah dan hasil yang diharapkan

| Masalah operasional | Hasil yang harus disediakan sistem |
|---|---|
| Stok catatan berbeda dengan fisik | Semua perubahan melalui kartu stok, opname, dan dokumen koreksi |
| Pembelian dus dijual kembali per pcs | Konversi satuan konsisten pada pembelian, penjualan, harga, dan retur |
| Harga beli berubah tetapi laba hanya memakai harga terakhir | HPP menggunakan valuasi persediaan dan snapshot transaksi |
| Pembayaran pelanggan bercampur dengan omzet | Laporan penjualan, piutang, penerimaan pembayaran, dan arus kas terpisah |
| Harga grosir berbeda per volume dan pelanggan | Harga bertingkat, golongan pelanggan, dan batas diskon |
| Retur atau pembatalan menghapus jejak | Dokumen pembalik yang tetap tertaut ke transaksi asal |
| Barang menumpuk atau habis tanpa diketahui | Peringatan minimum stok, barang lambat bergerak, dan usulan pembelian |
| Pemilik sulit mengecek kasir | Shift, rekonsiliasi, akses terbatas, dan audit perubahan |

### 2.1 Ukuran keberhasilan pilot

1. Seluruh SKU uji memiliki saldo akhir yang sama dengan stok awal ditambah mutasi, dan dapat direkonsiliasi dengan fisik.
2. Tidak ada stok negatif atau checkout duplikat pada uji transaksi serentak dan pengiriman ulang permintaan.
3. Dashboard, detail transaksi, dan ekspor dengan periode serta filter sama tidak memiliki selisih nilai di luar pembulatan terdokumentasi.
4. Target median checkout 10 baris maksimal 60 detik, tidak termasuk waktu pelanggan membayar; diukur pada perangkat dan jaringan pilot.
5. Seluruh transaksi posting dapat ditelusuri ke pembuat, waktu, item, harga, HPP, pembayaran, dan mutasinya.
6. Pemulihan backup berhasil diuji sebelum operasional dan selama uji pemulihan berkala.

## 3 Asumsi dan ruang lingkup

Baseline: satu badan usaha, IDR, zona waktu bisnis Asia Jakarta, beberapa pengguna dan terminal kasir online, barang milik sendiri, dan satu toko dengan satu atau beberapa lokasi penyimpanan. Data harus memiliki lokasi sejak awal meskipun implementasi pertama memakai satu lokasi. Jual beli barang kemasan menjadi baseline; barang timbang dan penelusuran kedaluwarsa disiapkan sebagai opsi.

| Prioritas | Cakupan |
|---|---|
| P0 Rilis inti | Login, role, master, multi satuan, harga grosir, POS, pelanggan, penjualan tunai dan tempo, pembelian sederhana, penerimaan, tagihan pemasok, pembayaran, HPP, retur, opname, biaya, shift, dashboard, laporan, impor, audit, backup |
| P1 Pengembangan operasional | PO dengan approval berjenjang, transfer antarlokasi, penjualan dengan pengiriman terpisah, harga kontrak pelanggan, batch dan kedaluwarsa, barang timbang, uang muka, rekonsiliasi bank dengan impor mutasi |
| P2 Pengembangan lanjutan | POS offline dengan sinkronisasi, QRIS otomatis, marketplace, aplikasi native, integrasi akuntansi dan perpajakan, multi perusahaan |

Rilis inti menggunakan POS yang menyerahkan barang saat checkout. Stok berkurang ketika transaksi diposting, termasuk penjualan tempo. Pemesanan yang dibayar sekarang tetapi dikirim nanti memerlukan alur sales order dan delivery P1; jangan diakali memakai transaksi POS yang belum menyerahkan barang.

Tidak termasuk baseline: manufaktur, BOM, konsinyasi, serial number per unit, loyalty kompleks, payroll, general ledger lengkap, laporan pajak resmi, dan perhitungan laba bersih setelah seluruh pajak. Semua perlu scope terpisah bila dibutuhkan.

## 4 Pengguna dan hak akses

| Aksi | Owner | Admin | Gudang | Kasir | Finance |
|---|---|---|---|---|---|
| User dan pengaturan | Kelola | Sesuai delegasi | Tidak | Tidak | Tidak |
| Produk satuan barcode | Kelola | Kelola | Lihat | Cari untuk POS | Lihat |
| Harga jual | Setujui | Kelola sesuai batas | Tidak | Lihat harga efektif | Lihat |
| Harga beli dan HPP | Lihat | Sesuai izin | Opsional | Tidak | Lihat |
| Pembelian dan penerimaan | Kelola | Buat pembelian | Terima barang | Tidak | Lihat |
| Opname dan adjustment | Setujui | Ajukan | Hitung dan ajukan | Tidak | Lihat nilai |
| Penjualan | Semua | Sesuai izin | Tidak | Buat di shift sendiri | Lihat |
| Diskon khusus retur void | Setujui | Sesuai limit | Inspeksi retur | Ajukan | Proses pembayaran balik |
| Piutang utang pembayaran biaya | Kelola | Sesuai izin | Tidak | Terima pembayaran sesuai izin | Kelola |
| Laba ekspor keuangan dan audit | Semua | Sesuai izin | Stok saja | Shift sendiri | Keuangan |

Role dapat dikombinasikan melalui permission. Pembatasan lokasi, nominal, serta akses dokumen berlaku di backend dan ekspor. Menyembunyikan tombol tidak dianggap kontrol akses. Akun tidak boleh dipakai bersama. Minimal satu Owner aktif harus tersedia.

Jika usaha kecil mengizinkan Owner menyetujui dokumennya sendiri, sistem tetap meminta alasan dan merekam bahwa pembuat serta penyetuju sama. Approval sensitif harus mengacu pada nilai dan isi dokumen; perubahan sesudah approval membatalkan approval sebelumnya.

## 5 Peta menu dan kebutuhan layar

| Menu | Isi utama |
|---|---|
| Dashboard | Penjualan, margin, biaya, laba operasional, kas, stok, piutang, utang |
| Kasir | Pencarian dan barcode, keranjang, pelanggan, pembayaran, hold, struk |
| Penjualan | Daftar transaksi, detail, pembayaran, retur, pembatalan |
| Pembelian | Dokumen pembelian, penerimaan, invoice pemasok, retur |
| Persediaan | Saldo per lokasi, kartu stok, stok awal, opname, adjustment |
| Master data | Produk, kategori, merek, satuan, barcode, harga, pemasok, pelanggan |
| Keuangan | Kas bank, piutang, utang, pembayaran, biaya, refund |
| Shift kasir | Buka tutup shift, kas masuk keluar, rekonsiliasi |
| Laporan | Penjualan, HPP, laba, kas, stok, aging, audit |
| Pengaturan | Identitas toko, user, role, approval, nomor dokumen, periode, backup |

Layar daftar menyediakan cari, filter, sort, pagination, dan ekspor sesuai izin. Detail menunjukkan status, riwayat, lampiran, dan dokumen terkait. Form panjang menjaga input ketika validasi gagal. Semua layar memiliki keadaan loading, kosong, gagal, sukses, dan akses ditolak. Informasi peringatan stok tidak hanya dibedakan lewat warna.

## 6 Master produk dan satuan

| ID | Kebutuhan | Aturan dan kriteria penerimaan |
|---|---|---|
| MD01 | Identitas produk | SKU unik, nama, kategori, satuan dasar, status wajib; merek, foto, deskripsi, rak opsional |
| MD02 | Multi satuan | Setiap SKU memiliki satuan dasar faktor 1; contoh 1 DUS sama dengan 12 PAK sama dengan 120 PCS |
| MD03 | Barcode | Unik lintas produk dan satuan, disimpan sebagai teks agar nol di depan tidak hilang; SKU tetap bisa dicari tanpa barcode |
| MD04 | Harga | Harga jual per satuan dan golongan pelanggan; histori berisi waktu efektif dan pembuat |
| MD05 | Persediaan | Minimum, target, lokasi default, status boleh dijual; saldo tidak dapat diedit melalui master |
| MD06 | Supplier | Kode, nama, kontak, alamat, termin default dan status; nomor invoice pemasok dicegah duplikat dalam pemasok sama |
| MD07 | Pelanggan | Kode, nama, kontak, alamat, golongan, limit kredit, termin dan status; pelanggan umum tersedia |
| MD08 | Referensi | Kategori biaya, akun kas bank, metode pembayaran, alasan retur, alasan koreksi, terminal dan lokasi |
| MD09 | Impor | Template CSV, preview, validasi, laporan per baris, deteksi duplikat; batch valid diposting atomik |
| MD10 | Arsip dan hapus | Produk tanpa histori dapat dihapus jika tidak direferensikan; produk berhistori hanya diarsipkan dan tetap tampil di laporan historis |

Contoh pembelian 10 DUS isi 120 PCS menghasilkan 1.200 PCS stok dasar. Penjualan 2 DUS dan 5 PCS mengurangi 245 PCS. Struk tetap mencetak satuan yang dipilih pengguna. Satuan transaksi menyimpan snapshot faktor konversi.

Satuan dasar dan faktor yang sudah dipakai transaksi tidak dapat diubah secara retroaktif. Perubahan isi kemasan memakai versi satuan atau SKU baru. Jumlah kemasan wajib bilangan bulat; kuantitas desimal hanya untuk satuan yang secara eksplisit mengizinkan barang timbang pada P1. Kuantitas nol dan negatif ditolak pada dokumen biasa.

Produk diarsipkan tidak dapat dijual baru, tetapi retur historis tetap diizinkan. Barang hasil retur produk arsip masuk lokasi karantina dan perlu keputusan Owner sebelum dijual lagi.

## 7 Harga grosir dan diskon

### 7.1 Aturan penentuan harga

Urutan baseline: harga aktif sesuai golongan pelanggan dan satuan; jika tidak ada gunakan harga umum satuan tersebut. Dalam daftar harga yang dipilih, tier dengan batas minimum tertinggi yang terpenuhi menjadi harga efektif. Harga kontrak per pelanggan merupakan P1 dan memiliki prioritas lebih tinggi bila aktif.

| Qty satuan yang sama | Contoh harga per PCS |
|---|---|
| 1 sampai 11 | Rp10.000 |
| 12 sampai 59 | Rp9.500 |
| 60 ke atas | Rp9.000 |

Ambang dihitung dari total SKU dan satuan yang sama dalam keranjang. Baseline tidak mencampur pembelian DUS dengan PCS untuk mencapai tier; masing masing memakai daftar harganya. Perilaku ini harus jelas di UI dan dapat dikembangkan bila bisnis menghendaki tier ekuivalen PCS.

### 7.2 Validasi harga

- Tier tidak boleh memiliki ambang duplikat dalam daftar harga dan periode sama. Periode aktif yang bertabrakan ditolak.
- Diskon baris dalam persen atau nominal dipilih salah satu. Diskon invoice diterapkan setelah diskon baris.
- Diskon tidak boleh melampaui nilai barang. Harga nol dan harga di bawah batas minimum memerlukan izin khusus.
- Harga di bawah HPP memunculkan peringatan dan approval sesuai konfigurasi. Kasir tidak menerima nilai HPP melalui API jika tidak berizin.
- Ganti pelanggan menghitung ulang harga dan meminta konfirmasi sebelum menimpa override yang sudah disetujui.
- Harga divalidasi lagi saat posting. Jika berbeda dengan keranjang karena perubahan daftar harga, checkout meminta review; tidak mengubah diam diam setelah pembayaran.
- Setelah posting, harga dan diskon bersifat tetap. Koreksi memakai retur atau pembalik dan transaksi pengganti.
- Cetak struk dan laporan menggunakan snapshot transaksi, bukan nama atau harga master terbaru.

## 8 Pembelian dan barang masuk

### 8.1 Alur inti

Admin membuat pembelian sederhana atau penerimaan langsung dari pemasok. Gudang menginput barang fisik yang diterima, satuan, jumlah, kondisi, dan lokasi. Sistem mengonversi jumlah ke satuan dasar. Posting penerimaan menambah stok dan nilai persediaan. Finance mengaitkan tagihan pemasok dan mencatat pembayaran penuh atau sebagian.

Penerimaan barang dan pembayaran adalah kejadian terpisah. Membayar supplier tidak menambah stok atau langsung menjadi HPP penjualan.

| ID | Kebutuhan dan aturan |
|---|---|
| PB01 | Data dokumen: nomor otomatis, pemasok, tanggal fisik, tanggal posting, referensi, item, qty, satuan, harga beli, diskon, ongkir, biaya perolehan, lampiran dan catatan |
| PB02 | Bisa menerima sebagian; penerimaan kumulatif tidak boleh melebihi kuantitas order tanpa approval toleransi |
| PB03 | Barang rusak dipisahkan dari barang layak jual; penerimaan yang ditolak tidak menambah stok tersedia |
| PB04 | Penerimaan langsung wajib memiliki biaya perolehan yang disetujui; nol biaya hanya untuk barang gratis yang ditandai dan diberi alasan |
| PB05 | Satu invoice dapat mencakup beberapa penerimaan; penerimaan dapat ditagih bertahap sampai jumlah dan nilai yang sah |
| PB06 | Invoice pemasok tidak menambah stok lagi. Selisih harga atau biaya terhadap penerimaan ditangani sebagai koreksi valuasi terkendali |
| PB07 | Sistem menampilkan qty dipesan, diterima, ditagih, diretur, dan saldo belum selesai |
| PB08 | Ongkir perolehan dialokasikan proporsional nilai beli bersih baris; biaya penjualan tidak dimasukkan sebagai biaya perolehan |
| PB09 | Pembayaran parsial mengurangi utang dan akun kas bank; nomor referensi dan alokasi invoice wajib terlacak |

### 8.2 Penerimaan sebelum invoice

Penerimaan memakai nilai biaya yang disetujui sebagai nilai sementara dan menambah kewajiban barang diterima belum ditagih. Saat invoice diposting, kewajiban tersebut direklasifikasi menjadi utang pemasok tanpa menggandakan beban atau persediaan. Dashboard kewajiban menampilkan dua komponen tersebut secara terpisah.

Baseline P0 meminta biaya invoice sama dengan biaya penerimaan atau dikoreksi sebelum ada pemakaian stok. Jika barang sudah terjual dan invoice berbeda, sistem memblokir perubahan biasa dan meminta dokumen koreksi valuasi oleh Finance dengan approval Owner. Untuk baseline, selisih dipisahkan menjadi bagian persediaan tersisa dan penyesuaian HPP berdasarkan sisa kuantitas penerimaan yang ditelusuri. Engine wajib menyimpan asal penerimaan untuk alokasi ini; bila belum tersedia, kasus tersebut merupakan blocker rilis, bukan dibebankan seluruhnya ke stok yang tersisa.

PO lengkap P1 menambahkan request pembelian, approval, status order, serta pengukuran kinerja pemasok. Alur penerimaan langsung tetap dapat dipakai dengan izin khusus.

## 9 POS dan penjualan

### 9.1 Alur kasir

1. Kasir login, memilih terminal dan membuka shift dengan modal kas.
2. Pilih pelanggan umum atau pelanggan terdaftar.
3. Scan barcode atau cari SKU dan nama. Produk masuk keranjang beserta satuan, qty, harga, dan diskon.
4. Kasir dapat mengubah qty, memilih satuan aktif, menghapus baris draft, atau menahan transaksi.
5. Sistem menampilkan subtotal, diskon, biaya tambahan, komponen pajak bila dikonfigurasi, total tagihan, dan stok tersedia.
6. Pilih pembayaran tunai, transfer manual, QRIS manual, atau tempo. Split payment didukung untuk pembayaran yang sudah dikonfirmasi.
7. Backend memvalidasi ulang harga, kredit, shift, stok, dan approval lalu memposting sekali secara atomik.
8. Sistem menerbitkan nomor transaksi, struk, kartu stok, HPP, serta piutang atau pembayaran.

### 9.2 Persyaratan POS

| ID | Kebutuhan | Kriteria penerimaan |
|---|---|---|
| POS01 | Pencarian cepat | Cari SKU nama barcode; scan berulang menambah qty satuan terkait |
| POS02 | Stok tersedia | Sistem memperingatkan kekurangan sebelum checkout dan menolak saat posting bila tidak cukup |
| POS03 | Hold transaksi | Keranjang dapat dilanjutkan oleh pengguna berizin; hold tidak mengurangi atau mereservasi stok |
| POS04 | Pelanggan | Transaksi terhubung pelanggan, sementara penjualan umum tetap dapat berlangsung |
| POS05 | Pembayaran campuran | Jumlah alokasi pembayaran dan kredit yang disetujui sama dengan total tagihan |
| POS06 | Tunai | Uang diterima minimal alokasi tunai; kembalian hanya dari uang tunai dan tercatat terpisah |
| POS07 | Nontunai manual | Nomor referensi dan konfirmasi diperlukan; status belum terverifikasi tidak dianggap lunas |
| POS08 | Cetak | Struk termal 58 atau 80 mm sesuai perangkat pilot; nota A4 dan unduh PDF; reprint bertanda salinan |
| POS09 | Klik ganda | Idempotency key memastikan satu checkout menghasilkan satu transaksi, stok, dan pembayaran |
| POS10 | Gangguan jaringan | Jika hasil checkout tidak diketahui, cari berdasarkan request ID sebelum retry; keranjang tidak langsung dibersihkan |
| POS11 | Gagal printer | Penjualan tetap sah, antrean cetak dapat dicoba kembali tanpa posting ulang |
| POS12 | Histori | Cari berdasarkan nomor, tanggal, kasir, pelanggan, metode, status, SKU dan lokasi |

Draft tidak memengaruhi keuangan. Konfirmasi pembayaran manual menunjukkan siapa yang memverifikasi dan kapan. Integrasi QRIS otomatis P2 memerlukan callback terautentikasi, deduplikasi referensi, serta penanganan pembayaran terlambat setelah transaksi kedaluwarsa.

## 10 Penjualan tempo dan piutang

Penjualan tempo hanya untuk pelanggan terdaftar yang diizinkan kredit. Data wajib meliputi jatuh tempo, limit, jumlah belum dibayar, dan status blokir. Sistem mengecek total exposure pelanggan secara atomik termasuk transaksi serentak; kelebihan limit atau tunggakan yang melanggar kebijakan perlu approval.

Finance dapat menerima cicilan dan mengalokasikannya ke satu atau beberapa invoice. Baseline mewajibkan alokasi eksplisit; saran alokasi dimulai dari invoice jatuh tempo paling lama. Pembayaran tidak boleh melebihi sisa tagihan; kelebihan menjadi kredit pelanggan hanya melalui fitur saldo kredit dengan bukti, bukan membuat piutang negatif tanpa penjelasan.

Saldo piutang = saldo awal + tagihan penjualan kredit − alokasi pembayaran − kredit retur atau pembalik. Retur pelanggan belum tentu mengeluarkan kas; dapat mengurangi piutang yang masih terbuka terlebih dahulu. Penghapusan piutang memerlukan dokumen write off, alasan, approval, dan pencatatan beban.

Aging dihitung pada tanggal laporan berdasarkan tanggal jatuh tempo: belum jatuh tempo, 1–30 hari, 31–60, 61–90, dan lebih dari 90 hari. Transaksi dan pembayaran setelah tanggal laporan tidak boleh mengubah saldo historis tanggal tersebut.

## 11 HPP dan valuasi persediaan

### 11.1 Metode baseline

Gunakan perpetual moving weighted average dalam satuan dasar per SKU per lokasi. Pemilihan metode ini merupakan keputusan desain baseline dan harus dikunci sebelum migrasi. Harga beli terakhir boleh tampil sebagai informasi pembelian, tetapi tidak menggantikan HPP rata rata.

Nilai penerimaan = nilai barang setelah diskon + biaya perolehan yang dialokasikan + komponen pajak yang ditetapkan sebagai bagian biaya perolehan. Konfigurasi pajak merupakan parameter bisnis yang harus ditinjau pihak keuangan; dokumen ini tidak menetapkan tarif perpajakan.

HPP rata rata baru = (nilai persediaan lama + nilai penerimaan) / (qty lama + qty diterima).

HPP penjualan = qty dasar keluar × HPP rata rata sesaat sebelum posting. HPP disimpan sebagai snapshot; pembelian berikutnya tidak mengubah HPP transaksi lama. Saat stok menjadi nol, residu pembulatan nilai harus ditutup melalui aturan pembulatan terdokumentasi agar tidak tersisa nilai tanpa kuantitas.

### 11.2 Contoh yang harus dapat direproduksi

| Kejadian | Qty masuk atau keluar | Nilai | Saldo qty | Nilai persediaan |
|---|---|---|---|---|
| Stok awal | Masuk 100 PCS | Rp1.000.000 | 100 | Rp1.000.000 |
| Pembelian | Masuk 50 PCS | Rp600.000 | 150 | Rp1.600.000 |
| HPP rata rata | Tidak ada mutasi | Rp10.666,666667 per PCS | 150 | Rp1.600.000 |
| Penjualan | Keluar 30 PCS | HPP Rp320.000 | 120 | Rp1.280.000 |
| Harga jual Rp15.000 per PCS | Tidak ada tambahan mutasi | Penjualan Rp450.000 | 120 | Rp1.280.000 |
| Laba kotor penjualan tersebut | Tidak ada mutasi | Rp130.000 | 120 | Rp1.280.000 |

### 11.3 Aturan khusus valuasi

- Stok awal wajib memiliki qty dan nilai; stok positif tanpa biaya ditolak kecuali ditandai barang gratis dengan alasan sah.
- Retur penjualan layak jual masuk dengan HPP snapshot penjualan asal. Rata rata berjalan dihitung ulang dari nilai yang kembali.
- Retur barang rusak tidak menambah stok tersedia; nilai keluar dari HPP penjualan menjadi persediaan karantina terlebih dahulu, lalu write off bila dimusnahkan.
- Retur pemasok keluar dari persediaan pada HPP berjalan. Nilai kredit pemasok memakai nilai dokumen yang disetujui; selisih dicatat sebagai selisih retur pembelian agar tidak merusak valuasi.
- Koreksi harga beli sesudah barang dipakai tidak boleh menimpa snapshot HPP. Gunakan dokumen penyesuaian nilai yang terpisah dan dapat ditelusuri.
- Kuantitas dan nilai menggunakan decimal tetap, bukan floating point. Usulan qty 6 desimal, biaya per unit 8 desimal, nilai internal 4 desimal, nilai tagihan rupiah bulat.
- Diskon invoice dan biaya alokasi dibagi proporsional; sisa pembulatan ditempatkan deterministik pada satu baris agar jumlah baris sama dengan header.
- Tanggal fisik boleh dicatat mundur sebagai informasi; tanggal posting tidak boleh disisipkan ke urutan valuasi lampau pada P0. Posting efektif saat ini, dan UI menjelaskan dampaknya.
- Perubahan metode HPP di tengah periode atau penghitungan ulang histori tidak termasuk tindakan admin biasa dan memerlukan migrasi tervalidasi.

## 12 Persediaan dan kartu stok

Setiap mutasi memiliki ID, SKU, lokasi, qty dasar bertanda, nilai bertanda, jenis mutasi, referensi sumber, waktu posting, tanggal fisik, pelaku, dan saldo setelah mutasi. Sumber mutasi: stok awal, penerimaan, penjualan, retur, opname, adjustment, dan transfer P1.

Saldo fisik terkelola dipisahkan menjadi layak jual dan karantina. Stok tersedia = stok layak jual − reservasi aktif; reservasi bernilai nol pada alur POS P0. Barang rusak, ditahan, atau di karantina tidak dapat dijual. Nilai seluruh status persediaan tetap dapat ditelusuri sampai pelepasan atau write off.

Kartu stok menampilkan saldo awal periode, seluruh masuk keluar, dan saldo akhir. Pengguna dapat membuka dokumen sumber. Saldo cache wajib bisa direkonsiliasi terhadap ledger; saldo bukan angka yang bebas diubah.

### 12.1 Opname

P0 menggunakan penguncian lokasi selama hitung fisik dan posting opname. Sistem menolak penerimaan, penjualan, dan mutasi terhadap lokasi terkunci. Gudang menghitung tanpa melihat saldo sistem jika mode blind count aktif, mengisi hasil, dan menjelaskan selisih. Owner menyetujui adjustment. Pembatalan sesi sebelum posting melepaskan lock tanpa mutasi.

Penguncian harus terlihat di POS sebelum kasir bekerja. Jika bisnis tidak dapat menghentikan lokasi, metode cycle count dengan snapshot dan rekonsiliasi mutasi menjadi P1 dan wajib dirancang sebelum digunakan.

Adjustment plus atau minus wajib memiliki alasan dan approval. Adjustment minus menggunakan HPP berjalan; adjustment plus membutuhkan nilai perolehan yang disetujui dan memperbarui rata rata. Selisih opname bernilai dimasukkan ke laporan penyesuaian persediaan dan laba operasional sesuai kategori.

### 12.2 Transfer P1

Transfer memiliki asal, tujuan, item, qty, pengirim, penerima, dan status in transit. Pengiriman mengurangi stok asal dan memindahkan nilainya ke transit, penerimaan mengeluarkan transit dan menambah tujuan dengan nilai terbawa. Perbedaan fisik perlu dokumen selisih; tidak boleh membuat stok tujuan dua kali.

## 13 Retur dan pembatalan

| Kondisi | Perlakuan |
|---|---|
| Batalkan draft | Tidak ada efek stok atau uang; jejak aktivitas dapat disimpan |
| Void transaksi posting | Dokumen pembalik dengan alasan dan approval; ditolak jika masih ada dependensi yang belum dibereskan |
| Retur jual sebagian | Referensi baris penjualan, qty tidak melebihi qty terjual dikurangi retur sebelumnya |
| Retur jual layak jual | Tambah stok tersedia dengan HPP asal, kurangi penjualan dan HPP terkait |
| Retur jual rusak | Masuk karantina dengan nilai asal; pemusnahan membuat beban kerusakan terpisah |
| Invoice masih terutang | Kredit retur mengurangi piutang yang terkait |
| Invoice sudah lunas | Bentuk kewajiban refund atau kredit pelanggan; pembayaran refund mencatat kas keluar terpisah |
| Retur beli | Kurangi stok yang benar benar dikembalikan; kredit pemasok mengurangi utang atau membentuk tagihan refund pemasok |
| Barang ditukar | Retur transaksi lama dan penjualan baru saling tertaut; selisih pembayaran dihitung jelas |

Diskon dan komponen invoice pada retur dihitung dari alokasi transaksi asal, bukan harga master saat ini. Pembulatan retur terakhir mengambil sisa nilai agar total retur penuh sama dengan transaksi asal. Refund tidak boleh melebihi hak pelanggan setelah pembayaran, retur sebelumnya, dan saldo utang diperhitungkan.

Void penuh hanya diizinkan setelah alokasi pembayaran, retur, dan dependensi sudah dibalik dengan benar. Transaksi periode tertutup tidak dihapus atau dibalik mundur; gunakan koreksi pada periode berjalan dengan referensi dokumen asal.

## 14 Kas bank biaya dan shift

### 14.1 Akun dan pembayaran

Setiap pembayaran mencatat arah masuk atau keluar, tanggal, akun kas bank, metode, nominal, status, referensi, lampiran, pembuat, dan alokasi dokumen. Transfer antar akun milik usaha mencatat dua sisi yang berpasangan dan tidak menjadi pendapatan atau beban.

Transaksi bank manual dicatat hanya setelah verifikasi Finance sesuai kewenangan. Pembatalan pembayaran memakai pembalik serta membuka kembali sisa piutang atau utang. Referensi eksternal yang sama dicegah dicatat berulang sesuai kombinasi akun dan metode.

### 14.2 Biaya operasional

Kategori contoh: gaji, sewa, listrik, transport, administrasi bank, kemasan penjualan, dan perawatan. Biaya memiliki tanggal pengakuan, tanggal pembayaran, kategori, nominal, penerima, lampiran, status, dan akun pembayaran. Pengakuan biaya yang belum dibayar membuat kewajiban biaya; pembayaran kemudian mengurangi kewajiban tanpa mengakui beban kedua kali.

Pembelian barang dagang menjadi persediaan, bukan langsung biaya operasional. Modal pemilik, pengambilan pribadi, dan pokok pinjaman memiliki kategori kas tersendiri dan tidak masuk laba operasional. Penyusutan dapat dicatat sebagai penyesuaian beban manual berizin pada P0; manajemen aset lengkap berada di luar baseline.

### 14.3 Shift kasir

- Satu terminal hanya memiliki satu shift terbuka; aturan satu pengguna aktif per terminal diterapkan.
- Buka shift mencatat modal kas dan sumber pemindahannya. Modal bukan omzet dan tidak dihitung dua kali sebagai penerimaan usaha.
- Semua penjualan dan pergerakan kas laci memiliki shift sumber.
- Kas masuk atau keluar nonpenjualan memerlukan jenis, alasan, serta akun lawan yang jelas.
- Kas seharusnya = modal awal + penerimaan tunai pelanggan + kas masuk lain − kembalian − refund tunai − kas keluar lain. Penerimaan tunai pada rumus adalah uang yang diserahkan pelanggan, sehingga kembalian dikurangi sekali.
- Pembayaran nontunai tidak menambah uang fisik laci.
- Kasir memasukkan kas aktual saat tutup. Selisih wajib dijelaskan dan disetujui sesuai ambang.
- Penutupan merekonsiliasi dan mengunci shift; tidak menghapus selisih atau otomatis mengubahnya menjadi biaya.
- Setoran laci ke kas utama dicatat sebagai transfer internal tersendiri.
- Shift tertinggal dapat ditutup oleh supervisor dengan alasan dan jejak audit.

## 15 Dashboard dan definisi angka

Dashboard harus menyediakan filter periode, lokasi, pelanggan, kategori, kasir, dan metode bila relevan. Label setiap kartu membedakan basis tanggal transaksi, tanggal pengakuan, atau tanggal kas. Penjualan memakai tanggal posting; arus kas memakai tanggal pembayaran terkonfirmasi. Batas hari bisnis menggunakan Asia Jakarta dan rentang waktu awal inklusif akhir eksklusif.

| KPI | Definisi produk |
|---|---|
| Penjualan bruto | Jumlah qty × harga sebelum diskon dan retur; tidak termasuk pajak titipan dan ongkir yang ditagih terpisah |
| Diskon | Total diskon baris dan invoice yang dialokasikan |
| Retur penjualan | Nilai penjualan bersih barang yang diretur, mengikuti nilai asal |
| Penjualan neto | Penjualan bruto − diskon − retur penjualan |
| HPP neto | HPP barang terjual − HPP yang dibalik atas retur + penyesuaian HPP periode |
| Laba kotor | Penjualan neto − HPP neto |
| Margin kotor | Laba kotor / penjualan neto × 100 persen; tampil tidak tersedia bila penyebut nol |
| Markup | (Harga jual − HPP) / HPP × 100 persen; tidak tersedia bila HPP nol |
| Biaya operasional | Biaya yang diakui pada periode, termasuk biaya belum dibayar yang sudah diposting |
| Laba operasional | Laba kotor + pendapatan operasional lain − biaya operasional ± penyesuaian operasional |
| Penerimaan pelanggan | Kas dan bank yang benar benar diterima dari pelanggan; termasuk cicilan invoice lama |
| Kas masuk total | Seluruh penerimaan eksternal, ditampilkan per kategori; transfer internal dieliminasi pada total usaha |
| Kas keluar total | Seluruh pengeluaran eksternal termasuk pembelian, biaya, refund, dan kategori nonoperasional |
| Arus kas bersih | Kas masuk total − kas keluar total untuk lingkup akun yang dipilih |
| Saldo kas bank | Saldo awal + mutasi akun sampai tanggal akhir |
| Piutang pelanggan | Tagihan yang belum terselesaikan pada tanggal laporan |
| Utang dan kewajiban | Utang supplier, barang diterima belum ditagih, biaya belum dibayar, dan refund belum dibayar ditampilkan terpisah |
| Nilai persediaan | Nilai ledger stok per tanggal, termasuk karantina dengan pemisahan status |
| Stok rendah atau habis | Stok tersedia di bawah atau sama dengan minimum; habis dipisahkan saat nol |

Dashboard tidak menggunakan satu label ambigu seperti pemasukan bersih. Permintaan tersebut diwakili oleh kartu Penjualan Neto, Laba Operasional, dan Arus Kas Bersih karena ketiganya menjawab pertanyaan berbeda. Laba setelah seluruh pajak tidak diklaim tersedia tanpa modul dan data pendukungnya.

### 15.1 Contoh penjualan kredit

Barang dijual Rp1.000.000 dengan HPP Rp700.000. Pelanggan membayar Rp400.000 dan sisanya tempo. Biaya periode Rp100.000 sudah diakui dan dibayar. Dengan asumsi tidak ada transaksi lain, penjualan neto Rp1.000.000, laba kotor Rp300.000, laba operasional Rp200.000, penerimaan pelanggan Rp400.000, piutang Rp600.000, dan arus kas dari kejadian tersebut Rp300.000. Pembayaran pembelian persediaan, jika ada, menambah kas keluar di periode pembayarannya.

### 15.2 Visual dan insight

Grafik penjualan serta laba harian, komposisi metode pembayaran, top produk berdasarkan qty dan laba, pelanggan terbesar, barang tanpa penjualan 30 atau 60 atau 90 hari, dan jatuh tempo terdekat. Setiap kartu dapat dibuka ke daftar pendukung dengan filter yang sama. Perbandingan periode memakai durasi setara dan menampilkan rentang pembanding; persentase perubahan tidak dihitung jika pembanding nol.

## 16 Laporan dan ekspor

| Laporan | Isi minimum |
|---|---|
| Penjualan detail dan rekap | Nomor tanggal pelanggan kasir SKU satuan qty harga diskon total HPP margin dan status |
| Barang masuk dan pembelian | Pemasok referensi qty biaya perolehan penerimaan invoice dan pembayaran |
| Kartu stok | Saldo awal mutasi dokumen sumber qty nilai dan saldo akhir |
| Valuasi persediaan | SKU lokasi status qty HPP rata rata dan nilai pada tanggal laporan |
| Laba rugi operasional | Penjualan neto HPP laba kotor biaya penyesuaian dan laba operasional |
| Kas bank | Saldo awal penerimaan pengeluaran transfer saldo akhir dan rekonsiliasi |
| Piutang dan utang | Saldo awal penambahan pembayaran kredit saldo akhir jatuh tempo dan aging |
| Retur pembalik dan adjustment | Referensi alasan pembuat penyetuju nilai qty dan dampak |
| Shift kasir | Modal penjualan per metode uang tunai kembalian kas aktual selisih dan setoran |
| Produk | Stok minimum top selling slow moving margin per SKU dan histori harga |
| Audit | Pengguna waktu objek aksi perubahan dan referensi approval |

Ekspor XLSX atau CSV untuk data, PDF untuk laporan siap cetak. Ekspor membawa judul, periode, filter, basis tanggal, waktu pembuatan dan identitas pengguna. Kolom HPP atau laba tidak boleh muncul bagi pengguna tanpa izin. Data teks yang diawali karakter formula harus diamankan pada ekspor spreadsheet. Ekspor besar dijalankan sebagai job dengan hasil terbatas ke pemohon dan waktu kedaluwarsa unduh.

## 17 Status dokumen dan integritas transaksi

| Objek | Status baseline |
|---|---|
| Draft transaksi | Draft, held, cancelled |
| Penjualan | Posted, partially returned, fully returned, reversed |
| Pembayaran invoice | Unpaid, partially paid, paid; dihitung dari alokasi aktif |
| Penerimaan | Draft, pending approval bila diperlukan, posted, reversed |
| Invoice pemasok | Draft, posted, reversed; pembayaran memakai status terpisah |
| Retur dan adjustment | Draft, pending approval, approved, posted, rejected, reversed |
| Shift | Open, closing, closed |
| Periode | Open, closed |

Status pembayaran dan status pemenuhan tidak digabung menjadi satu label. Dokumen posted immutable. Reversal menciptakan entri lawan dan referensi, bukan menghapus histori. Nomor dokumen unik per jenis dan lingkup dengan penomoran atomik; nomor batal tetap terlacak dan tidak digunakan ulang.

Posting penjualan harus menulis header, item, snapshot harga dan HPP, stock movement, pembayaran atau piutang, audit, dan penandaan request idempotent dalam satu transaksi database. Jika salah satu gagal, semua batal. Notifikasi dan pencetakan dilakukan setelah commit dan boleh diulang tanpa mengulang posting.

Kunci stok mengikuti SKU dan lokasi dengan urutan konsisten untuk mencegah deadlock. Dua kasir yang menjual stok terakhir tidak boleh sama sama berhasil. Retry akibat deadlock terbatas dan memakai request ID sama. Validasi limit kredit serta alokasi pembayaran juga harus aman terhadap transaksi serentak.

## 18 Model data konseptual

| Kelompok | Entitas utama dan relasi |
|---|---|
| Organisasi | Business, location, terminal, business_period |
| Akses | User, role, permission, user_role, role_permission, location_access |
| Katalog | Product, category, brand, product_unit, barcode, price_list, price_tier, price_history |
| Mitra | Customer, customer_group, supplier, credit_policy |
| Pembelian | Purchase_document, purchase_item, goods_receipt, goods_receipt_item, supplier_invoice, supplier_invoice_item |
| Penjualan | Sale, sale_item, held_cart, sale_return, sale_return_item |
| Persediaan | Stock_movement, inventory_balance, cost_event, receipt_trace, stocktake, stocktake_item, adjustment |
| Keuangan | Account, payment, payment_allocation, supplier_credit, customer_credit, refund_liability, expense, expense_category, cash_movement |
| Kontrol | Cashier_shift, shift_reconciliation, approval, audit_event, attachment, idempotency_record, import_batch, export_job |

Setiap item transaksi menyimpan produk dan snapshot nama, SKU, satuan, faktor, qty dasar, harga, diskon, biaya, serta komponen terkait. Header menyimpan business_id, location_id, status, nomor, creator, approver, posted_at dan waktu pembalikan bila ada. Timestamp disimpan dalam UTC dan ditampilkan pada zona bisnis.

Ledger adalah sumber mutasi; tabel balance merupakan ringkasan yang dijaga dalam transaksi sama. Index minimum mencakup SKU, barcode, tanggal posting per lokasi, nomor dokumen, customer_id, supplier_id, due_date, dan sumber mutasi. Constraint unik mencakup nomor dokumen, idempotency key dalam lingkup operasi, serta referensi sumber mutasi untuk mencegah posting ganda.

## 19 Kebutuhan nonfungsional

### 19.1 Kapasitas dan performa target

Usulan uji awal: 20.000 SKU, 30 pengguna aktif, 10 terminal POS bersamaan, dan 2.000 transaksi penjualan per hari dengan rata rata 10 baris. Volume ini perlu diganti jika data bisnis nyata berbeda.

| Operasi | Target uji pada dataset dan jaringan pilot |
|---|---|
| Pencarian produk | P95 maksimal 1 detik |
| Perubahan keranjang lokal | Respons tampilan maksimal 200 ms di perangkat target |
| Posting checkout | P95 maksimal 2 detik di luar layanan eksternal dan cetak |
| Dashboard periode berjalan | P95 maksimal 5 detik |
| Laporan besar | Diproses asinkron; pengguna melihat status dan dapat melanjutkan pekerjaan |

Dashboard menyebut waktu pembaruan jika menggunakan cache. Data saldo untuk checkout selalu tervalidasi terhadap sumber transaksi, bukan cache laporan. SLA ketersediaan perlu disepakati setelah infrastruktur dipilih; bukan janji dalam PRD ini.

### 19.2 Keamanan dan audit

HTTPS, password hash adaptif, rate limit login, sesi aman, pencabutan sesi user nonaktif, validasi input server, perlindungan CSRF sesuai mekanisme autentikasi, serta query terparameterisasi. MFA diutamakan untuk Owner dan Finance bila layanan mendukung.

Lampiran hanya menerima tipe dan ukuran yang diizinkan, divalidasi isi serta ekstensi, memakai nama acak, dan disimpan di area yang tidak bisa menjalankan file. Unduh melalui otorisasi atau URL terbatas waktu. Audit tidak menyimpan password atau token dan tidak dapat diedit pengguna operasional.

Log memuat request ID, durasi, error dan sumber dokumen tanpa membocorkan data sensitif. Alert minimum: kegagalan backup, error posting berulang, selisih saldo ledger, dan kegagalan job kritis. Data pribadi pelanggan dibatasi pada kebutuhan operasional; retensi dan akses disepakati pemilik usaha.

### 19.3 Backup dan pemulihan

Target usulan RPO maksimal 1 jam dan RTO maksimal 4 jam. Infrastruktur harus menyediakan backup database yang konsisten, log atau incremental backup yang mendukung RPO, salinan terpisah dari server utama, enkripsi, retensi, serta backup lampiran. Backup harian saja tidak cukup untuk menjanjikan RPO 1 jam. Lakukan uji restore sebelum go live dan berkala; hasil uji harus menunjukkan durasi pemulihan dan data yang dapat dipulihkan.

### 19.4 Perangkat dan usability

Aplikasi web desktop first dengan tampilan responsif tablet. Target browser stabil di perangkat pilot, scanner USB yang bertindak sebagai keyboard, keyboard shortcut POS, dan printer termal yang diuji secara fisik. Cetak langsung tanpa dialog memerlukan komponen lokal tersendiri bila dibutuhkan; cetak browser menjadi baseline.

POS P0 memerlukan koneksi. Saat offline, sistem menahan checkout dan menjelaskan bahwa transaksi belum diposting. Offline tidak boleh menghasilkan penjualan seolah sukses lalu kehilangan stok atau pembayaran.

## 20 Tech stack dan rancangan implementasi

Frontend wajib menggunakan Next.js dan backend wajib menggunakan Go sesuai arahan pemilik produk. Backend dibangun sebagai monolith modular dengan satu PostgreSQL agar posting penjualan, stok, HPP, piutang, dan pembayaran dapat konsisten dalam satu transaksi. Frontend dan backend merupakan aplikasi terpisah dengan kontrak REST API.

### 20.1 Stack yang ditetapkan

| Lapisan | Teknologi | Tanggung jawab |
|---|---|---|
| Frontend | Next.js App Router, React, TypeScript strict | Dashboard, POS, formulir, navigasi dan presentasi data |
| UI | Tailwind CSS dan shadcn/ui | Komponen konsisten, dialog, tabel, aksesibilitas dan layout responsif |
| Data server di browser | TanStack Query | Fetch, pagination, status permintaan dan invalidasi data setelah mutasi |
| State POS lokal | Zustand | Keranjang, fokus scanner dan tampilan; bukan sumber saldo resmi |
| Form | React Hook Form dan Zod | Validasi input dan pesan kesalahan; backend tetap memvalidasi ulang |
| Visualisasi | Recharts | Grafik penjualan, laba, stok dan pembayaran |
| Backend | Go dengan net/http dan routing standar | REST API, otorisasi, aturan bisnis dan orkestrasi posting |
| Database | PostgreSQL | Ledger stok dan keuangan, transaksi, constraint dan row locking |
| Akses database | pgx dan sqlc | Koneksi serta transaksi PostgreSQL dan query SQL dengan kode Go bertipe |
| Migrasi | goose | Migrasi schema SQL berurutan dan terversi |
| Presisi angka | PostgreSQL NUMERIC dan shopspring/decimal di Go | Qty, biaya, diskon dan pembulatan eksplisit |
| Cache dan worker | Redis dan Asynq | Job ekspor, notifikasi serta pekerjaan nonkritis setelah commit |
| Lampiran | Object storage S3 compatible privat | Foto produk, invoice, bukti bayar dan hasil ekspor |
| Dokumentasi kontrak | OpenAPI dan client TypeScript hasil generator | Kontrak FE BE, schema, error dan dokumentasi endpoint |
| Pengujian frontend | Vitest, React Testing Library dan Playwright | Komponen penting dan alur end to end |
| Pengujian backend | Go testing dan PostgreSQL uji terisolasi | Aturan harga, HPP, posting, integrasi dan concurrency |
| Deployment | Docker, Nginx, Node.js untuk Next.js, binary Go untuk API dan worker | Lingkungan dev staging production terpisah |
| Observability | Go slog, request ID, OpenTelemetry dan error tracking | Log terstruktur, jejak request, metrik dan investigasi |

Next.js dan Go adalah pilihan wajib. Paket pendukung pada tabel adalah baseline implementasi yang dapat diganti melalui keputusan teknis terdokumentasi selama seluruh acceptance criteria tetap terpenuhi. Versi patch tidak diasumsikan dari dokumen ini: pilih rilis stabil yang masih didukung saat inisialisasi, cek kompatibilitas Next.js dengan Node.js, pin package lockfile dan go.mod serta go.sum, dan catat versi image database.

### 20.2 Pembagian frontend dan backend

Next.js mengelola tampilan dan interaksi. Gunakan Server Components untuk layout dan pembacaan awal yang sesuai; gunakan Client Components untuk scanner, keranjang, keyboard shortcut, pembayaran dan grafik interaktif. Tidak perlu membuat seluruh aplikasi sebagai Client Component.

Go menjadi satu satunya pemilik aturan harga efektif, diskon, HPP, saldo stok, limit kredit, approval, penomoran, retur, dan posting keuangan. Frontend boleh memberi preview tetapi hasil resmi selalu berasal dari API. Next.js tidak mengakses PostgreSQL langsung untuk membaca atau menulis data bisnis dan tidak menghitung HPP resmi melalui Server Actions atau Route Handlers.

Data otorisasi, saldo, HPP, dan laporan privat tidak boleh masuk cache publik atau static export. Setelah mutasi berhasil, invalidasi query produk, stok, transaksi, dan ringkasan terkait. Cache dashboard mencantumkan waktu pembaruan; checkout tidak mengandalkan cache tersebut.

Keranjang yang dipertahankan di browser hanya memuat data minimum dan diberi user serta business scope. Setelah logout atau berganti usaha keranjang dibersihkan atau diisolasi. Data kartu pembayaran, token, dan HPP terlarang tidak disimpan di localStorage. Held cart yang perlu dibuka lintas perangkat disimpan oleh backend.

### 20.3 Topologi deployment dan autentikasi

Pengguna membuka satu origin HTTPS. Nginx meneruskan halaman ke Next.js dan prefix /api/v1 ke Go. Routing satu origin mempermudah penggunaan cookie dan mengurangi kebutuhan CORS. Next.js tetap menggunakan server Node.js karena aplikasi memakai fitur server; static export bukan baseline.

Go membuat opaque session ID acak yang dikirim melalui cookie HttpOnly, Secure, SameSite=Lax dan Path=/; token tidak diekspos ke JavaScript. Simpan hash ID sesi, user, expiry, dan revocation di database. Rotasi sesi setelah login atau perubahan hak sensitif. Logout dan nonaktif user mencabut sesi. Operasi mutasi memerlukan proteksi CSRF yang diverifikasi Go dan pemeriksaan Origin sesuai kebijakan.

Password dihash menggunakan Argon2id dengan parameter yang diuji pada server. RBAC dan pembatasan lokasi dilakukan pada setiap endpoint dan setiap objek, termasuk unduh lampiran serta ekspor. Jika Server Component memanggil API privat, teruskan konteks sesi dengan aman dan nonaktifkan cache bersama. Frontend tidak menjadi lapisan otorisasi final.

### 20.4 Organisasi kode dan modul

| Area | Direktori usulan | Isi |
|---|---|---|
| Web | apps/web/app | Route group autentikasi, dashboard dan POS |
| Fitur web | apps/web/features | catalog, purchasing, inventory, sales, finance, reports |
| Komponen bersama | apps/web/components | UI, form, data table dan layout |
| Client API | apps/web/lib/api | Client hasil OpenAPI, penanganan error dan request ID |
| API Go | services/api/cmd/api | Entry point server HTTP dan graceful shutdown |
| Worker Go | services/api/cmd/worker | Entry point job dan retry |
| Domain Go | services/api/internal | catalog, purchasing, inventory, sales, receivables, payables, cash, reporting, identity, audit |
| Database | services/api/db | migrations, queries dan kode sqlc |
| Kontrak | contracts/openapi.yaml | Schema request response, security dan error |
| Operasional | infra dan docs | Docker, konfigurasi deploy, SOP dan keputusan teknis |

Di setiap modul, handler menangani HTTP, service mengatur use case dan transaksi, repository menjalankan query, dan domain menangani aturan serta nilai uang. Service memakai context request dengan timeout. Seluruh query dalam satu posting harus memakai objek transaksi yang sama; jangan melakukan sebagian query lewat connection pool di luar transaksi tersebut.

### 20.5 Kontrak REST API minimum

| Metode | Endpoint | Tujuan dan kontrol |
|---|---|---|
| POST | /api/v1/auth/login dan /auth/logout | Membuat atau mencabut sesi dengan rate limit |
| GET | /api/v1/auth/me | Profil, permission dan lokasi yang diizinkan |
| GET POST PATCH | /api/v1/products dan /products/{id} | Katalog; perubahan saldo stok tidak tersedia di sini |
| GET | /api/v1/products/lookup | Pencarian barcode SKU nama dan unit |
| POST | /api/v1/sales/preview | Hitung preview harga diskon dan total; tidak posting |
| POST | /api/v1/sales | Checkout atomik dengan Idempotency-Key |
| GET | /api/v1/operations/{request_id} | Periksa hasil operasi setelah timeout; hanya pemohon atau supervisor berizin |
| POST | /api/v1/sales/{id}/returns | Retur terhadap baris dan nilai asal |
| POST | /api/v1/goods-receipts | Posting penerimaan dengan biaya perolehan |
| POST | /api/v1/supplier-invoices | Catat invoice dan tautkan penerimaan tanpa menambah stok ulang |
| POST | /api/v1/payments | Pembayaran dengan alokasi dan deduplikasi |
| GET | /api/v1/inventory/balances dan /inventory/ledger | Saldo dan kartu stok sesuai lokasi |
| POST | /api/v1/stocktakes/{id}/post | Posting opname yang disetujui dan terkunci |
| POST | /api/v1/shifts/open dan /shifts/{id}/close | Buka tutup serta rekonsiliasi |
| GET | /api/v1/dashboard dan /reports/{report_type} | KPI serta laporan dengan filter dan permission |
| POST GET | /api/v1/exports dan /exports/{id} | Buat job ekspor dan periksa hasil sesuai pemohon |

Daftar endpoint merupakan baseline kontrak, bukan seluruh endpoint CRUD. OpenAPI harus melengkapi entitas yang belum tercantum. Gunakan request_id dan error.code yang konsisten, field_errors untuk validasi, pagination berbatas, serta filter tanggal dan lokasi yang eksplisit. Contoh error bisnis: INSUFFICIENT_STOCK, CREDIT_LIMIT_EXCEEDED, PRICE_CHANGED, LOCATION_LOCKED, PERIOD_CLOSED dan IDEMPOTENCY_CONFLICT.

Nominal dan kuantitas desimal ditransmisikan sebagai string desimal di JSON agar tidak kehilangan presisi di JavaScript. Frontend tidak melakukan floating point untuk hasil resmi. Gunakan HTTP 401 untuk sesi tidak sah, 403 untuk akses ditolak, 409 untuk konflik state atau stok, dan 422 untuk input bisnis tidak valid. Error internal tidak membocorkan SQL atau stack trace.

### 20.6 Posting atomik dan pekerjaan asinkron

1. Go mengautentikasi, mengotorisasi, memvalidasi body dan memeriksa Idempotency-Key dalam scope usaha, user dan operasi. Key sama dengan body berbeda ditolak.
2. Mulai transaksi PostgreSQL. Klaim key dengan unique constraint sehingga request serentak tidak mengeksekusi dua kali.
3. Kunci periode, shift, lokasi opname, pelanggan kredit, serta baris inventory yang terkait sesuai urutan lock terdokumentasi. Semua jenis mutasi harus memakai protokol lock yang kompatibel agar opname dan tutup periode tidak berpacu dengan checkout.
4. Validasi ulang state, saldo, limit kredit, harga dan approval. Hitung nilai dengan decimal dan pembulatan yang ditetapkan.
5. Tulis dokumen, baris, snapshot HPP, ledger, balance, alokasi pembayaran, audit, hasil idempotency, dan outbox event dalam transaksi yang sama.
6. Commit; jika gagal rollback seluruh efek database. Retry deadlock hanya dengan batas dan key yang sama.
7. Worker meneruskan outbox ke antrean setelah commit. Job ekspor, cetak atau notifikasi harus idempotent; worker gagal tidak membatalkan transaksi sah.

Jangan menjadikan Redis lock atau antrean sebagai satu satunya penjaga konsistensi uang dan stok. Pengiriman job langsung sesudah commit dapat kehilangan pekerjaan saat proses mati; transactional outbox menjadi baseline untuk kejadian yang wajib diproses. Outbox event dan job tidak memuat token atau informasi yang tidak diperlukan.

### 20.7 Deployment pengujian dan gerbang rilis

Container terpisah untuk web Next.js, API Go dan worker; PostgreSQL serta Redis memakai persistence dan kredensial minimum. Secrets dikelola lewat konfigurasi deployment dan tidak dimasukkan ke variabel NEXT_PUBLIC atau repository. Pisahkan data dev staging production. Batasi akses database dari jaringan aplikasi, bukan internet publik.

Pipeline minimum: lint dan TypeScript check, unit test frontend, gofmt check, go vet, unit test Go, integration test dengan PostgreSQL, build web, build API worker, dan smoke test staging. Jalankan go test -race untuk area konkuren serta uji checkout dua terminal, timeout dan duplicate request. SQL migration diuji pada salinan data staging dengan strategi perubahan schema kompatibel; backup harus tersedia sebelum migrasi produksi.

Playwright memverifikasi login, role, penjualan multi satuan, pembayaran parsial, retur, opname, shift dan angka dashboard. Perhitungan HPP serta idempotency diuji pada service Go dan integrasi database; tidak cukup memakai mock UI. Uji penghilangan field HPP dari response kasir dan isolasi cache antar pengguna.

Sediakan /health/live untuk proses dan /health/ready untuk kesiapan dependency kritis tanpa membocorkan detail publik. Go mendukung graceful shutdown agar request posting yang sedang berjalan diberi kesempatan selesai. Dokumentasikan rollback binary dan kompatibilitas schema; jangan mengandalkan down migration destruktif terhadap transaksi produksi.

### 20.8 Referensi teknis

- Next.js App Router: https://nextjs.org/docs/app
- Next.js Server and Client Components: https://nextjs.org/docs/app/getting-started/server-and-client-components
- Go database transactions: https://go.dev/doc/database/execute-transactions

Referensi digunakan untuk batas tanggung jawab rendering dan transaksi. Pilihan library pendukung adalah keputusan rancangan proyek; versi serta kompatibilitasnya diperiksa kembali ketika dependency diinisialisasi.

## 21 Acceptance criteria dan skenario UAT

| ID | Skenario | Hasil yang wajib |
|---|---|---|
| U01 | Buat SKU atau barcode duplikat | Ditolak dengan pesan spesifik, data lama tetap |
| U02 | Beli 10 DUS isi 120 PCS | Stok bertambah 1.200 PCS dan nilai perolehan sesuai dokumen |
| U03 | Jual 2 DUS dan 5 PCS | Stok berkurang 245 PCS; struk mempertahankan satuan jual |
| U04 | Tier 11, 12, 59 dan 60 PCS | Harga memilih tepat pada masing masing ambang |
| U05 | Pembelian 100 PCS biaya 1 juta lalu 50 PCS biaya 600 ribu | Nilai stok 1,6 juta dan biaya rata rata sesuai contoh HPP |
| U06 | Jual 30 PCS pada contoh HPP | HPP 320 ribu, stok 120 PCS bernilai 1,28 juta |
| U07 | Dua kasir membeli sisa 1 PCS bersamaan | Tepat satu berhasil, lainnya gagal tanpa pembayaran atau mutasi parsial |
| U08 | Klik checkout dua kali atau retry request sama | Satu penjualan dan satu rangkaian mutasi |
| U09 | Timeout setelah commit | Pencarian request ID menemukan transaksi, retry tidak menambah stok keluar |
| U10 | Jual tempo Rp1 juta dan terima Rp400 ribu | Piutang Rp600 ribu, penerimaan Rp400 ribu, penjualan Rp1 juta |
| U11 | Dua transaksi kredit mendekati limit bersamaan | Exposure tidak melebihi limit tanpa approval |
| U12 | Retur 3 dari 10 PCS lalu mencoba retur 8 PCS | Retur kedua ditolak; maksimum tersisa 7 PCS |
| U13 | Harga beli berubah setelah penjualan lalu retur | Retur memakai HPP penjualan asal, bukan biaya terbaru |
| U14 | Retur barang rusak | Masuk karantina, tidak bisa dijual; write off menghasilkan beban sekali |
| U15 | Retur penjualan sudah lunas | Terbentuk kewajiban refund atau kredit; kas berubah saat refund dibayar |
| U16 | Invoice pemasok dikaitkan ke penerimaan | Stok tidak bertambah lagi dan kewajiban tidak ganda |
| U17 | Pembayaran utang supplier | Kas dan utang turun, HPP penjualan tidak berubah |
| U18 | Invoice berbeda biaya setelah stok terjual | Edit biasa ditolak; koreksi valuasi membagi dampak stok dan HPP secara terlacak |
| U19 | Opname lokasi terkunci | Semua mutasi lokasi ditolak hingga sesi selesai atau dibatalkan |
| U20 | User kasir membuka API HPP atau ekspor laba | Akses ditolak dan nilai tidak bocor pada payload |
| U21 | Tutup shift dengan nontunai dan kembalian | Kas fisik sesuai rumus tanpa menghitung nontunai atau kembalian dua kali |
| U22 | Cetak gagal setelah transaksi sah | Bisa reprint, tidak membuat penjualan baru |
| U23 | Biaya diakui bulan ini dibayar bulan depan | Laba bulan ini terpengaruh; kas bulan depan berubah tanpa beban ganda |
| U24 | Transfer kas internal | Akun asal tujuan berubah, total arus kas usaha tidak bertambah |
| U25 | Arsip produk berhistori | Transaksi lama tetap utuh, penjualan baru ditolak |
| U26 | Ubah faktor satuan yang pernah dipakai | Ditolak; versi baru tidak mengubah histori |
| U27 | Laporan pada tanggal sebelum pelunasan | Piutang historis tetap menampilkan saldo sebelum pelunasan |
| U28 | Periode tertutup dikoreksi | Posting mundur ditolak; pembalik periode berjalan tertaut |
| U29 | Impor memiliki satu baris invalid | Tidak ada batch parsial tanpa pemberitahuan; kesalahan per baris terlihat |
| U30 | Dashboard dan ekspor dengan filter sama | Total cocok dengan detail dan ledger sampai aturan pembulatan |
| U31 | Retur penuh transaksi dengan diskon invoice | Akumulasi nilai retur sama dengan nilai asal, tanpa sisa pembulatan |
| U32 | Restore backup | Database lampiran akses dan dokumen sumber pulih sesuai target uji |

QA juga wajib mencakup error server di tengah posting, race condition pembayaran, input jumlah besar, Unicode, nol di depan barcode, file upload berbahaya, batas tanggal WIB, stok nol, HPP nol bertanda barang gratis, transaksi lintas shift, approval yang berubah, serta ekspor tanpa izin.

Definisi selesai: seluruh P0 mempunyai bukti uji dan persetujuan user terkait, tidak ada defect kritis yang dapat menggandakan transaksi atau merusak stok dan uang, saldo pembukaan terverifikasi, backup teruji, serta SOP dan pelatihan tersedia.

## 22 Migrasi dan persiapan go live

1. Bersihkan master SKU, barcode, kategori, konversi, pemasok, pelanggan dan harga; tetapkan pemilik data.
2. Tetapkan tanggal cut off dan hentikan pencatatan sumber lama pada waktu yang disepakati.
3. Hitung fisik stok dan tentukan nilai perolehan pembukaan per SKU lokasi. Nilai tidak diisi asal nol.
4. Impor saldo awal kas bank, invoice piutang dan utang terbuka per mitra, jatuh tempo, serta kewajiban relevan.
5. Saldo pembukaan memakai jenis khusus sehingga tidak menjadi penjualan atau biaya periode baru.
6. Cocokkan total qty, nilai persediaan, kas, piutang dan utang dengan sumber yang disetujui Owner dan Finance.
7. Uji scanner, printer, akses, shift, checkout, retur, pembayaran, laporan dan backup di staging.
8. Latih pengguna dengan transaksi latihan, termasuk saat jaringan atau printer gagal.
9. Pilot satu terminal atau lokasi, pantau rekonsiliasi harian, lalu perluas setelah bukti sesuai.
10. Siapkan rencana rollback: hentikan transaksi baru, simpan seluruh transaksi sejak cut off, rekonsiliasi dan migrasikan kembali bila perlu. Restore snapshot lama tanpa memindahkan transaksi baru tidak diizinkan.

SOP minimum: membuat produk, mengganti kemasan dan harga, menerima barang, menjual tunai dan tempo, memverifikasi transfer, retur, refund, opname, tutup shift, koreksi, tutup periode, ekspor, dan pelaporan gangguan.

## 23 Tahapan pelaksanaan dan keluaran

| Tahap | Keluaran dan syarat lanjut |
|---|---|
| Discovery | Peta proses aktual, sampel nota, satuan, aturan harga, kredit, pajak dan keputusan baseline |
| Desain | Wireframe POS serta backoffice, model data, kontrak posting, definisi KPI, skenario UAT |
| Fondasi | Akses, master, impor, ledger stok, stok awal dan audit |
| Barang masuk | Pembelian penerimaan invoice pemasok pembayaran dan valuasi |
| Penjualan | POS harga kredit shift pembayaran struk dan concurrency |
| Koreksi dan pelaporan | Retur opname biaya dashboard laporan periode dan rekonsiliasi |
| Verifikasi | UAT integrasi, beban, keamanan, backup, migrasi percobaan |
| Go live | Sign off, saldo awal, pelatihan, pilot dan pemantauan |

Peran yang dibutuhkan: penanggung jawab bisnis, BA atau PM, UI UX, backend, frontend, QA, dan DevOps paruh waktu. Satu orang boleh merangkap sesuai skala, tetapi verifikasi stok dan uang perlu review independen. Estimasi durasi dan biaya baru dibuat setelah pilihan fitur, data, perangkat dan integrasi dikunci.

## 24 Risiko dan mitigasi produk

| Risiko | Mitigasi yang masuk persyaratan |
|---|---|
| Isi kemasan berubah | Versi satuan, snapshot dan larangan edit faktor historis |
| Stok terakhir dijual dua kali | Database transaction, lock, pemeriksaan saldo dan uji concurrency |
| Margin salah karena ongkir atau invoice terlambat | Alokasi biaya perolehan dan koreksi valuasi terkendali |
| Refund menurunkan kas dua kali | Pisahkan pengakuan kredit retur dengan pembayaran refund |
| Kecurangan diskon dan adjustment | Limit permission, approval terikat isi, dan audit |
| Omzet dianggap uang tersedia | Dashboard memisahkan penjualan, laba, piutang dan kas |
| Data pembukaan buruk | Validasi master, opname cut off, rekonsiliasi dan sign off |
| Koneksi putus ketika pembayaran | Request ID, pemeriksaan hasil dan retry idempotent |
| Laporan cepat tetapi saldo tidak mutakhir | Waktu refresh jelas, validasi checkout langsung ke data transaksi |
| Backup ada tetapi tidak bisa dipakai | Uji restore dan bukti RPO serta RTO |

## 25 Keputusan yang perlu dikonfirmasi saat discovery

Dokumen tetap dapat dipakai untuk merancang sistem dengan baseline di atas. Keputusan berikut harus disahkan sebelum modul terkait dikembangkan atau dipakai operasional.

| Pertanyaan | Default rancangan |
|---|---|
| Jenis grosir dan karakter barang | Barang kemasan; belum memakai timbang batch atau expired |
| Jumlah toko gudang kasir dan transaksi | Satu usaha dengan lokasi terpisah di data, kapasitas uji pada bagian nonfungsional |
| Penjualan dan harga | Tunai serta tempo, golongan pelanggan dan tier per SKU satuan |
| Penyerahan barang | Langsung saat checkout; pengiriman terpisah P1 |
| Metode HPP | Moving weighted average per SKU lokasi |
| Kondisi invoice pemasok terlambat | Biaya penerimaan disetujui, selisih melalui koreksi terkendali |
| Pajak dan biaya tambahan | Parameter ditetapkan Finance sebelum pilot; tarif tidak dihardcode |
| Limit kredit diskon dan approval | Ditentukan nominal serta role sebelum UAT |
| Pembayaran digital | Manual terverifikasi pada P0; otomatis melalui integrasi terpisah |
| Perangkat | Browser scanner keyboard dan printer yang diuji pada pilot |
| Persediaan saat opname | Lokasi dikunci pada P0 |
| Pemeliharaan data dan retensi | Disepakati pemilik usaha dan penanggung jawab operasional |

## 26 Glosarium

| Istilah | Makna |
|---|---|
| SKU | Identitas unik produk |
| Satuan dasar | Unit untuk menyimpan saldo dan menghitung biaya |
| POS | Layar kasir untuk transaksi penjualan |
| HPP | Harga pokok barang yang diakui ketika barang terjual |
| Moving average | Biaya rata rata persediaan yang diperbarui saat barang masuk bernilai |
| Posting | Pengesahan dokumen yang menimbulkan mutasi resmi |
| Reversal | Dokumen pembalik atas dokumen sah |
| Piutang | Hak tagih kepada pelanggan |
| Utang | Kewajiban pembayaran kepada pemasok atau pihak terkait |
| Karantina | Persediaan yang belum boleh dijual |
| Idempotency | Permintaan yang diulang tetap menghasilkan satu efek bisnis |
| RPO | Batas kehilangan data yang ditargetkan saat pemulihan |
| RTO | Batas waktu pemulihan layanan yang ditargetkan |

Pemilik produk menyetujui aturan bisnis, Finance menyetujui definisi biaya dan laporan, Gudang menyetujui mutasi fisik, dan kasir menyetujui alur kerja POS. Perubahan sesudah baseline disahkan harus dicatat dengan dampak fitur, data, UAT, biaya dan jadwal.
