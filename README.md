# RelasiKu CRM

> **Satu ruang kerja untuk setiap percakapan pelanggan.**  
> Dari pesan WhatsApp yang masuk sampai pesanan selesai — semua tercatat, terhubung, dan bisa diaudit.

![Laravel](https://img.shields.io/badge/Laravel-12-FF2D20?style=flat-square&logo=laravel&logoColor=white)
![PHP](https://img.shields.io/badge/PHP-8.2+-777BB4?style=flat-square&logo=php&logoColor=white)
![MySQL](https://img.shields.io/badge/MySQL-8-4479A1?style=flat-square&logo=mysql&logoColor=white)
![Tailwind](https://img.shields.io/badge/Tailwind-v4-06B6D4?style=flat-square&logo=tailwindcss&logoColor=white)
![Tests](https://img.shields.io/badge/tests-88%20passed-2EA043?style=flat-square&logo=github)

CRM internal untuk jasa **desain & percetakan acara**. Fokus utamanya: **permintaan masuk → verifikasi identitas → penawaran → pesanan → penanganan keluhan**, denganInbox WhatsApp sebagai pusat kerja harian.

> **Bukan:** sistem pembayaran, manajemen produksi/persediaan, atau pengirim pesan WhatsApp otomatis dari CRM. Harga, bahan, tenggat, pembayaran, dan kebijakan lain tetap dikonfirmasi CS.

---

## 1. Peta alur sistem

```mermaid
flowchart LR
    P[Pelanggan] -->|Form /inquiry atau bot WA| Q[Inquiry baru]
    Q --> A{Owner / Admin menugaskan}
    A -->|CS aktif| V[CS verifikasi identitas]
    V --> C[Kontak terverifikasi]
    C --> O[Penawaran & tugas tindak lanjut]
    O -->|SETUJU & harga disepakati| ORD[Pesanan]
    ORD --> S[Selesai]
    ORD --> X[Dibatalkan + alasan]

    Q -->|intent keluhan| T[Tiket keluhan]
    T --> H[CS menangani]
    H --> TC[Tiket selesai / ditutup]

    Q -.-> I[Inbox WhatsApp]
    T -.-> I
    ORD -.-> R[Laporan Owner]
```

**Ide penting:** nomor WhatsApp **bukan** bukti identitas. Sebelum menghubungkan pengirim ke profil pelanggan atau membahas data pesanan, CS wajib verifikasi. Keluhan adalah pengecualian: CS boleh melakukan triase lewat tiket tanpa verifikasi, tetapi tetap harus verifikasi sebelum menautkan kontak.

---

## 2. Siapa melakukan apa

| Peran | Bisa melakukan | Tidak bisa |
|---|---|---|
| **Admin** | Kelola akun & layanan, lihat data, tugaskan inquiry belum terverifikasi, kelola FAQ bot | Verifikasi inquiry, ubah data bisnis, buka laporan, tutup tiket |
| **Owner** | Lihat seluruh data, tugaskan inquiry & antrean WA, alihkan penanggung jawab kontak, batalkan pesanan, buka laporan | — ( Scope penuh sesuai kebijakan aplikasi ) |
| **CS** | Mengelola pelanggan & pekerjaan yang menjadi cakupannya, mengambil tiket keluhan WA, verifikasi inquiry, konfirmasi pesanan | Memindahkan kepemilikan kontak, melihat data CS lain, mengakses admin/laporan |

Semua halaman internal dilindungi middleware `auth` + `crm.role`. Akun nonaktif ditolak, termasuk sesi yang masih berlaku.

---

## 3. Alur hidup satu permintaan

1. **Masuk** — pelanggan mengirim `/inquiry` atau menjalani bot WhatsApp (`MENU`). Inquiry dibuat **hanya setelah `SETUJU`**.
2. **Antrean** — inquiry muncul di **Inbox WhatsApp** dengan status `baru`. Owner/Admin menugaskan CS aktif bila perlu.
3. **Verifikasi** — CS memastikan identitas, lalu memilih kontak lama atau membuat kontak baru. Kontak belum otomatis dibuat saat inquiry masuk.
4. **Penawaran** — CS mencatat kebutuhan, peluang, dan tugas tindak lanjut. Harga disepakati di luar CRM (WhatsApp/telepon).
5. **Konfirmasi** — dari detail inquiry, CS menekan **Konfirmasi pesanan** dengan nilai akhir & persetujuan. Satu inquiry → satu pesanan; konfirmasi ulang tidak mengubah harga.
6. **Pemenuhan** — pesanan berstatus `baru → diproses → selesai`, atau `dibatalkan` oleh Owner dengan alasan.
7. **Keluhan** — untuk intent keluhan, sistem otomatis membuat tiket. Status tiket (`baru → ditangani → selesai → ditutup`) menjadi acuan selesai; inquiry keluar dari antrean hanya jika semua tiketnya selesai.

> Penugasan antrean WA dan penugasan inquiry adalah **dua operasi terpisah** dan diberi label eksplisit di UI.

---

## 4. Modul & halaman utama

| Halaman | Route | Fungsi utama | Akses |
|---|---|---|---|
| Inbox WhatsApp | `/inbox` | Permintaan pelanggan + serah-terima WA, filter penanganan | CS, Owner, Admin (baca) |
| Dashboard | `/dashboard` | Ringkasan peran, beban kerja CS, aktivitas terbaru, pipeline | Semua staf aktif |
| Pelanggan | `/contacts` | Data kontak, pencarian, filter tahap, detail & riwayat interaksi | CS, Owner, Admin (baca) |
| Permintaan | `/inquiries` | Daftar & detail inquiry, verifikasi, konfirmasi pesanan | CS, Owner, Admin (baca) |
| Pesanan | `/orders` | Kartu status + tabel pesanan, filter status | CS, Owner, Admin (baca) |
| Keluhan | `/tickets` | Antrean tiket, filter status, penyelesaian | CS, Owner, Admin (baca) |
| Laporan | `/reports` | Metrik konversi, tren permintaan, filter periode/petugas/layanan | Owner |
| Admin | `/admin/users`, `/admin/services`, `/admin/faqs` | Akun, katalog layanan, FAQ bot | Admin |
| Form publik | `/inquiry`, `/konsultasi` | Intake pelanggan dengan persetujuan | Publik |
| Webhook WA | `/webhooks/whatsapp` | Verifikasi token & tanda tangan Meta Cloud | Publik (tertandatangani) |

Modul **Peluang** (`/opportunities`) dan **Tugas** (`/tasks`) tetap tersedia untuk data historis, ditandai sebagai *legacy* dan tidak lagi di navigasi utama.

---

## 5. Aturan emas operasional

> **Sebelum apa pun:** cadangkan database. Jangan pernah menjalankan `migrate:fresh` atau `db:seed` pada database yang sudah dipakai.

- `.env`, `baileys-demo/auth/`, QR, dan secret **tidak boleh** dibagikan atau di-upload.
- `APP_DEBUG=true` hanya untuk lokal. Matikan saat aplikasi bisa diakses pihak lain.
- Endpoint Baileys **hanya loopback**. Jangan dipasang tunnel/proxy publik.
- `wa.me` hanya membuka WhatsApp — CRM tidak mengirim pesan otomatis.
- Jangan masukkan OTP, kata sandi, atau data kartu ke dalam catatan pelanggan.
- Password reset dengan `MAIL_MAILER=log` muncul di `storage/logs/laravel.log`, bukan email.
- Zona waktu aplikasi & laporan: **Asia/Jakarta**.

---

## 6. Mulai dalam 5 menit

### Prasyarat
PHP 8.2+, Composer, Node.js 20+, MySQL berjalan, Git.

```powershell
git clone https://github.com/Oxwazolsky/SistemCRM_Relasiku.git
cd SistemCRM_Relasiku/crm
composer install
npm ci
Copy-Item .env.example .env        # lewati jika .env sudah ada
php artisan key:generate
```

Sesuaikan koneksi di `.env`:

```env
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=relasiku_crm
DB_USERNAME=root
DB_PASSWORD=
```

Buat database sekali (`utf8mb4`), lalu:

```powershell
php artisan migrate                # aman untuk instalasi baru & pembaruan
php artisan db:seed                # HANYA untuk demo baru
npm run build
php artisan serve --host=127.0.0.1 --port=8000
```

Buka:

- **Form pelanggan:** <http://127.0.0.1:8000/inquiry>
- **Login staf:** <http://127.0.0.1:8000/login>

### Akun demo

| Peran | Email | Password |
|---|---|---|
| Admin | `admin@relasiku.test` | `DemoCRM2026!` |
| Owner | `owner@relasiku.test` | `DemoCRM2026!` |
| CS | `cs@relasiku.test` | `DemoCRM2026!` |
| CS 1 | `cs1@relasiku.test` | `DemoCRM2026!` |
| CS 2 | `cs2@relasiku.test` | `DemoCRM2026!` |

> `db:seed` **mengatur ulang password demo**. Ganti segera sebelum akun dibagikan.

### Isi katalog tanpa mengubah akun

```powershell
php artisan db:seed --class=ServiceFaqSeeder
```

Menambahkan 6 layanan & 12 FAQ dengan `firstOrCreate`: aman dijalankan ulang dan tidak menimpa editan pengguna. Jangan pakai `DatabaseSeeder` untuk pemeliharaan ini.

---

## 7. Bot WhatsApp: dua jalur

| Jalur | Status | Catatan |
|---|---|---|
| **Baileys (demo lokal)** | Nonaktif default | Node.js + WhatsApp Web → HTTP loopback → Laravel. Pakai nomor bot khusus, bukan nomor bisnis. Panduan: [`baileys-demo/README.md`](baileys-demo/README.md) |
| **Meta Cloud API** | Nonaktif default | Webhook `GET/POST /webhooks/whatsapp`, verifikasi token + signature, dedup ID pesan. Cek kesiapan: `php artisan whatsapp:check` |

Jangan mengaktifkan keduanya untuk nomor/alur yang sama — state percakapan masih berbasis nomor pengirim.

Menu bot: `1` konsultasi · `2` FAQ · `3` permintaan pesanan · `4` keluhan. `CS` mengambil antrean manusia; `MENU` melanjutkan bot, bukan membuka inquiry lama.

---

## 8. Pengujian & pemeriksaan

```powershell
# Siapkan database uji terpisah (jangan pakai database demo)
$env:DB_DATABASE='relasiku_crm_test'
php artisan migrate
Remove-Item Env:DB_DATABASE

php artisan test --compact
npm run build
```

Status terkini: **88 test / 1134 assertion lolos**, build produksi lolos. Pengujian browser otomatis (Playwright, 81 skenario per role) dan temuan audit tercatat di [`docs/CRM_AUDIT.md`](docs/CRM_AUDIT.md).

Pemeriksaan operasional lain:

```powershell
php artisan crm:audit-ownership     # audit kepemilikan, read-only
php artisan whatsapp:check          # kesiapan konfigurasi WA
php artisan migrate:status          # pastikan semua migrasi Ran
```

Tes otomatis **tidak** menggantikan uji WhatsApp end-to-end: coba `MENU → FAQ/konsultasi → SETUJU → inquiry CRM → penugasan & verifikasi CS`, serta `CS → Antrean WA`.

---

## 9. Status & batasan

- Migrasi terbaru `2026_11_28_000001_qa_followup_schema` sudah `Ran` pada database yang terkonfigurasi; terapkan bersama deploy kode.
- Aman untuk operasional internal harian. **Belum** dinyatakan production-ready untuk ekspos publik penuh: tersisa risiko proxy Baileys, concurrency lock, dependency advisory, dan pengujian beban/screen-reader.
- Belum ada pembayaran daring, stok produksi, penawaran multi-item berversi, sinkronisasi Instagram, atau inbox balas chat manual di CRM.
- Bot Baileys hanya bekerja selama komputer, internet, Node, Laravel, dan MySQL aktif.

## 10. Peta dokumen

| File | Isi |
|---|---|
| [`docs/CRM_AUDIT.md`](docs/CRM_AUDIT.md) | Audit menyeluruh, bug findings, perbaikan, regression test |
| [`CHANGELOG.md`](CHANGELOG.md) | Riwayat perubahan |
| [`baileys-demo/README.md`](baileys-demo/README.md) | Setup & pemulihan bot demo |
| `.env.example` | Semua variabel konfigurasi, termasuk WhatsApp |

---

**Singkatnya:** pelanggan masuk → inquiry → verifikasi → penawaran → pesanan, dengan keluhan lewat tiket. CS bekerja di Inbox, Owner mengawasi & melaporkan, Admin menjaga akses dan katalog. Semua angka di dashboard berasal dari database, bukan data contoh.
