# POS Wartin

Aplikasi point of sale untuk warung/toko kecil. Frontend Vue 3 + Vite dan Tailwind CSS, backend Laravel 13 dan SQLite. Bootstrap Grid dipakai khusus pada form Pengaturan Toko.

## Menjalankan (PowerShell)

Prasyarat: **Node.js 20.19+ atau 22.12+**, **PHP 8.3+** dengan `pdo_sqlite` dan `sodium`, serta **Composer**.

```powershell
cd C:\Users\<nama>\POS-Wartin
npm install
composer install --working-dir=backend-laravel
npm run build
npm start
```

Buka **http://127.0.0.1:3001** di browser. Server hanya mendengar di `127.0.0.1`,
jadi tidak bisa diakses dari komputer lain.

Jika Composer belum membaca `sodium`, aktifkan `extension=sodium` di `php.ini` yang ditampilkan `php --ini`. Untuk pindah dari Spring Boot atau Node, hentikan server lama dulu. Jangan jalankan dua backend pada file SQLite yang sama.

Database toko baru memerlukan `WARTIN_OWNER_PASSWORD` (minimal 8 karakter) saat pertama kali dijalankan. Database toko yang sudah berisi akun tetap memakai akun dan kata sandi lama.

Untuk pengembangan dengan hot reload (server API + Vite jalan bersamaan):

```powershell
npm run dev:full
```

Lalu buka **http://127.0.0.1:5173**.

## Demo 4 peran

```powershell
npm run dev:demo
```

Buka **http://127.0.0.1:5174**. Untuk perangkat lain di Wi-Fi yang sama, jalankan
`npm run dev:demo -- --host <IP-komputer>` dan buka alamat tersebut di port `5174`.
Demo memakai API di port `3002` dan database terpisah di `data/demo/wartin.sqlite`.
Tombol Quick Access mengisi akun di bawah ini. Jika sandinya sudah diganti, masukkan
sandi baru. Login toko biasa tetap memakai username dan kata sandi akun toko.

| Peran | Username | Password | Akses |
|---|---|---|---|
| Owner | `owner` | `wartin123` | Semua, termasuk dashboard keuangan dan pengelolaan owner |
| Admin | `admin` | `wartin123` | Akses Kasir dan Staf Gudang, ditambah pengelolaan menu, kategori, promo, karyawan, dan toko |
| Kasir | `kasir` | `wartin123` | Kasir, Menu, Promo, Riwayat, Profil |
| Staf Gudang | `staf-gudang` | `wartin123` | Stok, Barang masuk, Opname, Profil |

Promo bisa dibuat dengan cakupan **Semua Menu**, kategori, atau **nama menu tertentu**
(misalnya `Kopi Susu Gula Aren`). Diskon kupon hanya memotong menu yang cocok.
Kode promo dimasukkan **saat pembayaran**, bukan di beranda kasir; di modal bayar
tersedia input kode dan pilihan promo aktif. Diskon menu dan diskon kupon
ditampilkan terpisah di keranjang.

Fitur tambahan per peran:

- **Owner:** halaman awal `#/dashboard`, penjualan lunas hari ini, barang diterima,
  selisih tercatat, tagihan belum lunas, dan riwayat harian (7 hari, 30 hari, semua).
  Selisih bukan laba bersih atau saldo kas. Belum ada HPP, gaji, biaya operasional,
  atau pencatatan pembayaran supplier. Dashboard memerlukan server toko.
- **Admin:** halaman awal `#/menu`. Admin dan Owner punya akses `#/pengguna` (tambah/ubah akun, atur peran, aktifkan/nonaktifkan,
  reset kata sandi) dan `#/pengaturan` (identitas toko yang dipakai di struk).
  Admin tidak boleh membuat, mengubah, mereset sandi, atau menonaktifkan owner.
- **Kasir:** ringkasan pendapatan hari ini dan transaksi terbaru di layar kasir.
- **Staf Gudang:** panel "Perlu perhatian" di Stok & Bahan plus akses cepat opname.
- **Semua peran:** masuk, keluar, dan ganti kata sandi lewat `#/profil` saat memakai server.

Halaman terlarang tetap ditolak: frontend mengalihkan sesuai role, dan API
mengembalikan 403 untuk endpoint yang tidak diizinkan. Akun nonaktif tidak bisa masuk.
Minimal satu owner aktif harus selalu ada.

Saat DB lama pertama dibuka setelah pembaruan, admin aktif dengan ID terkecil
menjadi owner. Username dan password tetap, admin lainnya tetap admin. Tidak ada
akun owner baru dengan password default yang disisipkan ke DB lama. Akun demo
`owner` di tabel hanya dibuat untuk DB baru. Login memakai username lama untuk
DB hasil migrasi, lalu owner dapat membuat admin operasional dari Kelola Akun.

**Ganti kata sandi default sebelum dipakai nyata.** Endpoint:
`POST /api/change-password` dengan body `{ "current": "wartin123", "next": "..." }`
(melalui browser: bisa ditambahkan ke halaman pengaturan). Setelah ganti, sesi
lama otomatis berakhir.

## Database

- File: `data/wartin.sqlite` (dibuat otomatis saat pertama kali jalan).
- Backup otomatis: `data/backups/`, menyimpan 7 snapshot Laravel terakhir tanpa menghapus backup backend lama.
- Tabel: `users`, `products`, `categories`, `discounts`, `ingredients`, `incoming`,
  `opname_meta`, `opname_rows`, `transactions`, `settings`, `meta`, `wartin_sessions`.
- Password disimpan sebagai hash scrypt + salt acak, bukan plaintext.
- Sesi memakai cookie `HttpOnly; SameSite=Strict` berlaku 8 jam. Database menyimpan hash token sesi. Mode demo memakai nama cookie yang berbeda.
- Login dibatasi 5 percobaan per 15 menit per alamat IP.
- Tidak ada service worker. Struk dan riwayat juga disimpan di localStorage browser.

Data demo hanya diisi saat database demo baru dibuat. Untuk demo kosong terpisah, arahkan `WARTIN_DEMO_DATA_DIR` ke folder baru saat menjalankan `npm run dev:demo`. Jangan hapus `data/` untuk mereset demo.

## Alur data

- `GET /api/bootstrap` memuat data sesuai peran. Kasir hanya menerima indikator stok untuk ketersediaan menu; Staf Gudang tidak menerima transaksi penjualan.
- `PUT /api/collection/:name` menyimpan satu koleksi secara transaksional.
- `POST /api/transactions` menyimpan struk; server menentukan nomor transaksi.
- `PUT /api/opname` menyimpan hasil opname dan stok bahan dalam satu transaksi SQLite.
- `POST /api/transactions/:id/status`,
  `POST /api/products/:id/availability` untuk aksi kasir/gudang.
- `GET /api/summary` untuk ringkasan shift (owner, admin, kasir).
- `GET /api/finance` khusus owner, ringkasan hari ini dan riwayat harian berdasarkan
  tanggal transaksi/penerimaan WIB. Transaksi batal dan belum lunas tidak dihitung
  sebagai penjualan. Barang berstatus Menunggu tidak dihitung sebagai belanja.
- `GET /api/transactions/:id/receipt` dan `GET /receipt/:id` untuk popup resi di
  Riwayat dan halaman cetak terpisah (owner, admin, kasir). Tombol **Lihat**
  membuka struk, tombol **Cetak di halaman baru** membuka tab berisi struk saja.
- `GET/POST /api/users`, `POST /api/users/:id`, `POST /api/users/:id/toggle`,
  serta `GET/PUT /api/settings` untuk admin dan owner, dengan proteksi akun owner.
- `POST /api/change-password` untuk semua peran (sesi otomatis berakhir).
- Frontend tetap bisa dipakai tanpa server (mode "Lokal") memakai data mock.

## Mode lokal dan aturan transaksi

- Hosting statis (termasuk Vercel tanpa API) memakai akun demo. Kelola akun dan
  ganti password memerlukan server toko; kredensial tidak disimpan di localStorage.
- Pengaturan toko, perubahan master data, riwayat, dan struk baru disimpan pada
  browser ini lewat `wartin-pos-data`. Data tidak dibagikan antar perangkat.
  Menghapus data browser menghapus salinan lokal. Gunakan server SQLite untuk
  operasional yang memerlukan backup dan pengelolaan akun.
- Checkout lokal memakai nomor terbesar ditambah satu dan akhiran UUID untuk
  mencegah bentrok antar perangkat. Checkout server tetap memakai nomor urut unik.
- Struk lama tanpa rincian hanya menampilkan ringkasan bertanda jelas. Rincian
  transaksi yang tidak pernah disimpan tidak dapat dipulihkan dari total saja.
- Promo harus aktif dan memenuhi minimum belanja. Validasi diulang di API saat checkout.
- Diskon tidak ditumpuk: setiap item mendapat potongan terbesar antara diskon
  menu dan promo transaksi. Promo persen memakai harga dasar normal tanpa add-on.
  Promo nominal menggantikan diskon menu dalam cakupannya jika lebih besar.
  Struk memisahkan diskon menu dan tambahan potongan promo.
- Teh Panas dan Es Teh diblokir bila bahan `BHK-019` habis atau tidak ditemukan.
  Relasi bahan menu lain belum tersedia; `ingredientCodes` menampung relasi resep
  saat sudah ditentukan. Belum ada pengurangan bahan per porsi tanpa takaran resep.
- Riwayat mendukung hari ini, 7 hari, rentang tanggal, dan semua tanggal. Ringkasan
  pendapatan mengikuti periode, bukan seluruh riwayat.

Pemeriksaan regresi setelah dependensi terpasang:

```powershell
npm test
npm run build
```

Tes API memakai SQLite sementara (`WARTIN_DATA_DIR`), bukan database toko.
Spring Boot (`backend/`) dan Node (`server/`) tetap tersedia untuk pembanding; keduanya bukan backend default.

## Dokumen lain

- `DESIGN.md` — arah estetika, font, palet, dan aturan komponen mobile.
- `docs/` — dataset dan kebijakan privasi (jika ada).
