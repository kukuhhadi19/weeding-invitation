# SOFTWARE REQUIREMENTS SPECIFICATION (SRS)
## Platform Undangan Pernikahan Digital (*Wedding Invitation Platform / UndanganKu*)

> **Standar Acuan:** IEEE Std 830 / ISO/IEC/IEEE 29148  
> **Tanggal Penyusunan:** 2 Desember 2026  
> **Sumber Analisis:** Audit Menyeluruh *Codebase* Aktual Workspace `weeding-invitation`  
> **Status Implementasi Sistem:** Tahap Pengembangan Bertahap (Modul Autentikasi, Langganan & Midtrans Snap, Riwayat Transaksi, Admin Dashboard & Kategori Template telah aktif; Modul Katalog Template Dinamis, Wizard Undangan, Halaman Publik, & Buku Tamu masih berstatus `[WIP / Draft]` / belum tersedia pada *codebase* saat ini)

---

## DAFTAR ISI

1. [Pendahuluan](#1-pendahuluan)
2. [Deskripsi Umum Sistem](#2-deskripsi-umum-sistem)
3. [Kebutuhan Fungsional (Functional Requirements)](#3-kebutuhan-fungsional-functional-requirements)
4. [Kebutuhan Data & Struktur Basis Data](#4-kebutuhan-data--struktur-basis-data)
5. [Kebutuhan Antarmuka Eksternal (External Interfaces)](#5-kebutuhan-antarmuka-eksternal-external-interfaces)
6. [Kebutuhan Non-Fungsional (Non-Functional Requirements)](#6-kebutuhan-non-fungsional-non-functional-requirements)

---

## 1. PENDAHULUAN

### 1.1 Tujuan Dokumen

Dokumen **Software Requirements Specification (SRS)** ini disusun untuk mendefinisikan secara lengkap, presisi, dan terukur seluruh kebutuhan fungsional, aturan bisnis, struktur basis data, antarmuka eksternal, serta kebutuhan non-fungsional dari aplikasi **Platform Undangan Pernikahan Digital** berdasarkan fakta kode aktual di dalam *repository* `weeding-invitation`.

Target pembaca dokumen ini meliputi:
- **Tim Pengembang (*Backend* & *Frontend Developers*):** Sebagai acuan tunggal kontrak logika bisnis, validasi input, skema data, integrasi API, dan penandaan komponen `[WIP / Draft]` untuk pengembangan lanjutan.
- **Tim *Quality Assurance* (QA):** Sebagai dasar perancangan *test case*, verifikasi *acceptance criteria*, pengujian regresi, dan validasi keamanan.
- ***Stakeholder* / *Product Owner*:** Sebagai dokumen validasi keselarasan antara fitur yang telah terimplementasi di kode dengan kebutuhan bisnis dan ruang lingkup rilis.
- ***System Architect* & *DevOps Engineer*:** Sebagai referensi arsitektur sistem, ketergantungan layanan eksternal, dan konfigurasi infrastruktur produksi.

### 1.2 Ruang Lingkup Sistem

- **Nama Sistem:** Pada kode aplikasi, sistem ini tampil dengan merek antarmuka **UndanganKu** (pada `resources/views/livewire/layout/navigation.blade.php`), fallback judul halaman **`Wedding Invitation`** (pada `resources/views/layouts/app.blade.php`, `resources/views/layouts/guest.blade.php`, dan subjek email `MagicLoginNotification`), serta `APP_NAME=Laravel` pada konfigurasi lingkungan bawaan (`.env.example` / `.env`). Repository proyek bernama `weeding-invitation`.
- **Tujuan Bisnis:** Menyediakan platform web *Software as a Service* (SaaS) *self-service* untuk pembuatan dan pengelolaan undangan pernikahan digital di pasar Indonesia dengan model monetisasi **4-tier langganan** (`Free`, `Basic`, `Premium`, `Enterprise`), mata uang **IDR (`Rp`)**, dan pemrosesan pembayaran otomatis melalui **Midtrans Snap**.
- **Cakupan Modul Aktual dalam *Codebase*:**
  1. **Modul Autentikasi, Verifikasi Email & Manajemen Sesi (`AUTH`)** — Registrasi, verifikasi email bertautan *signed URL*, login kata sandi dengan *rate limiting*, login tanpa kata sandi (*Magic Link* dengan normalisasi titik Gmail), lupa/reset kata sandi dengan invalidasi sesi, konfirmasi kata sandi, dan logout.
  2. **Modul Manajemen Profil & Akun (`PROF`)** — Ringkasan profil dan paket aktif, pembaruan nama & email (dengan reset status verifikasi jika email berubah), pembaruan kata sandi, dan penghapusan akun permanen.
  3. **Modul Dashboard Pengguna & Showcase Awal (`DASH`)** — Ringkasan status kuota paket aktif, banner peringatan kuota penuh, serta *showcase* pratinjau desain template statis `[WIP / Draft]`.
  4. **Modul Langganan, Penegakan Kuota & Checkout Midtrans Snap (`SUB`)** — Pengaturan 4-tier berbasis database, resolusi tier efektif dan fallback kedaluwarsa, perbandingan paket, inisiasi transaksi & Snap Token Midtrans, serta pemrosesan *webhook* notifikasi pembayaran secara idempoten.
  5. **Modul Riwayat Transaksi Pengguna (`TRX`)** — Daftar transaksi milik pengguna dengan filter status, pencarian *Order ID*, ringkasan pengeluaran, kelanjutan pembayaran tertunda (`Lanjutkan Bayar`), dan modal detail transaksi.
  6. **Modul Panel Admin & Manajemen Kategori (`ADM`)** — Dashboard metrik platform (pengguna, pelanggan berbayar, pendapatan, distribusi tier), tabel monitoring 20 transaksi terbaru, serta CRUD lengkap Kategori Template beserta pengurutan, arsip/aktivasi, dan unggah ikon kustom.
  7. **Komponen Persiapan & *Placeholder* Roadmap (`WIP`) `[WIP / Draft]`** — *Middleware* `EnsureWithinInvitationQuota`, metode layanan kuota untuk tabel `invitations`/`templates`, halaman awal `welcome.blade.php`, menu bertanda `"Segera"` di sidebar, dan 6 prototipe HTML statis di folder `templates/`.

> [!NOTE]
> Berdasarkan audit kode, modul berikut **belum diimplementasikan** di dalam kode aktif (belum ada migrasi tabel, model, controller, maupun route): CRUD Template Admin (tabel `templates`), Katalog Template Dinamis `/templates`, Wizard & Editor Undangan (`invitations`), Jadwal Acara Akad/Resepsi (`events`), *Love Story* (`love_stories`), Galeri Foto WebP (`gallery_photos`), Halaman Publik Undangan (`/{slug}`), dan *Wall of Wishes* (`wishes`). Rencana fitur tersebut hanya tercatat sebagai dokumen spesifikasi di `docs/PRD-Wedding-Invitation-Platform.md` dan `scripts/recreate-issues-1-to-14.ps1`.

### 1.3 Definisi, Akronim, dan Singkatan

| Istilah / Akronim | Definisi |
|---|---|
| **SRS** | *Software Requirements Specification* — Dokumen spesifikasi kebutuhan perangkat lunak sesuai standar IEEE 830 / ISO/IEC/IEEE 29148. |
| **RBAC** | *Role-Based Access Control* — Pengendalian hak akses pengguna berdasarkan peran (`user` dan `admin`). |
| **SaaS** | *Software as a Service* — Model distribusi perangkat lunak berbasis langganan melalui web. |
| **Tier / Paket Langganan** | Tingkatan paket layanan (`Free`, `Basic`, `Premium`, `Enterprise`) yang menentukan kuota undangan aktif, foto galeri, akses fitur, dan harga bulanan dalam IDR. |
| **Midtrans Snap** | Layanan *payment gateway* pihak ketiga di Indonesia yang menyediakan pop-up antarmuka pembayaran multi-metode (QRIS, GoPay, Virtual Account, Kartu Kredit, dll.). |
| **Snap Token** | Token sesi transaksi sementara yang dihasilkan oleh Midtrans Snap REST API untuk membuka pop-up pembayaran `snap.js` di sisi klien. |
| **Webhook** | Mekanisme *HTTP POST callback* server-ke-server dari Midtrans ke endpoint `/api/midtrans/notification` untuk mengirimkan pembaruan status pembayaran. |
| **Signature Key** | Tanda tangan kriptografi `SHA-512` (`order_id + status_code + gross_amount + server_key`) untuk memvalidasi keaslian *webhook* Midtrans. |
| **Idempotency** | Properti pemrosesan *webhook* yang memastikan notifikasi pembayaran berulang dengan status sukses tidak menggandakan aktivasi atau perpanjangan masa langganan. |
| **Magic Link** | Tautan masuk satu kali pakai berbasis *temporary signed URL* (berlaku 15 menit) yang dikirim ke email terdaftar untuk login tanpa kata sandi. |
| **Gmail Dot-Normalization** | Logika pencocokan email khusus domain `@gmail.com` yang mengabaikan karakter titik (`.`) pada *local-part* alamat email saat permintaan *Magic Link*. |
| **Signed URL** | URL yang dibubuhi tanda tangan kriptografi Laravel dan waktu kedaluwarsa (`URL::temporarySignedRoute`) untuk mencegah manipulasi parameter tautan. |
| **Slug** | Pengenal URL ramah manusia berbasis huruf kecil, angka, dan tanda hubung (`-`), misal `adat-tradisional`. |
| **Livewire Volt** | Pustaka *Single File Component* (SFC) di atas Laravel Livewire untuk menyatukan logika PHP reaktif dan templat Blade dalam satu berkas. |
| **Sentinel `-1`** | Nilai bilangan bulat `-1` pada kolom batas kuota (`max_active_invitations`, `max_gallery_photos`) yang menandakan kapasitas tidak terbatas (*unlimited*). |
| **`[WIP / Draft]`** | Penanda untuk kode, *middleware*, antarmuka *placeholder*, atau prototipe statis yang sudah ada sebagian di *workspace* namun belum aktif sepenuhnya atau belum terhubung ke alur pengguna akhir. |

### 1.4 Referensi

Seluruh spesifikasi teknis pada dokumen ini merujuk langsung pada berkas konfigurasi dan dokumentasi aktual berikut:
1. `composer.json` — PHP `^8.3`, `laravel/framework` `^13.17`, `livewire/livewire` `^3.6.4`, `livewire/volt` `^1.7.0`, `laravel/breeze` `*`, `laravel/tinker` `^3.0`, `pestphp/pest` `^5.3`, `pestphp/pest-plugin-laravel` `^5.0`, `laravel/pint` `^1.27`.
2. `package.json` — `tailwindcss` `^3.1.0`, `@tailwindcss/forms` `^0.5.2`, `vite` `^8.0.0`, `laravel-vite-plugin` `^3.1`, `postcss` `^8.4.31`, `autoprefixer` `^10.4.2`, `@tailwindcss/vite` `^4.0.0`.
3. `config/app.php`, `config/auth.php`, `config/database.php`, `config/filesystems.php`, `config/logging.php`, `config/mail.php`, `config/midtrans.php`, `config/queue.php`, `config/session.php`, `config/cache.php`, `config/services.php`.
4. `.env.example` & `phpunit.xml` — Konfigurasi environment PostgreSQL (`pgsql`, port `5432`) untuk lokal/produksi dan SQLite `:memory:` untuk pengujian otomatis.
5. `tailwind.config.js` — Konfigurasi *design tokens* warna dan tipografi `Lexend Deca`.
6. `AGENTS.md` & `CLAUDE.md` — Konvensi arsitektur, aturan bisnis *locked `themeConfig`*, dan standar pengembangan proyek.
7. `docs/PRD-Wedding-Invitation-Platform.md` — Dokumen *Product Requirements Document* versi 1.0 (referensi konteks produk).

---

## 2. DESKRIPSI UMUM SISTEM

### 2.1 Perspektif Produk & Arsitektur

Sistem dibangun dengan arsitektur **Monolithic Full-Stack Server-Rendered Web Application** berbasis **Laravel MVC** yang dipadukan dengan **Livewire Volt** (*reactive server-driven components*) dan **Alpine.js** (*client-side interactivity*). Selain halaman web berbasis sesi HTTP, sistem menyediakan satu *stateless REST API endpoint* (`POST /api/midtrans/notification`) untuk menerima notifikasi *webhook* dari Midtrans.

Alur arsitektur aktual sistem digambarkan pada diagram berikut:

```mermaid
flowchart TD
    subgraph Client["Browser Pengguna & Admin"]
        GUEST_UI["Halaman Publik / Auth\n(Blade + Livewire Volt + Alpine.js)"]
        APP_UI["Dashboard User & Admin Studio\n(Blade + Livewire Volt + Alpine.js)"]
        SNAP_JS["Midtrans Snap.js Pop-up\n(Client SDK)"]
    end

    subgraph WebApp["Aplikasi Laravel 13 (Monolith)"]
        ROUTER["Routing Layer\n(web.php, auth.php, api.php)"]
        MW["Middleware Pipeline\n(auth, verified, role:admin, signed, throttle)"]
        CTRL["HTTP Controllers\n(MagicLogin, VerifyEmail, Checkout, Webhook)"]
        VOLT["Livewire Volt Components\n(Auth, Profile, Subscription, Transactions, Categories)"]
        SVC["Service Layer\n(MidtransService, SubscriptionCheckoutService, SubscriptionLimitService)"]
        MDL["Eloquent Models\n(User, SubscriptionTier, Transaction, Category)"]
    end

    subgraph DataLayer["Persistensi & Storage Lokal"]
        PG[("PostgreSQL / SQLite\n(Data Bisnis, Sessions, Cache, Jobs)")]
        DISK["Public Local Disk\n(storage/app/public/categories/icons)"]
        LOG["Monolog Log File\n(storage/logs/laravel.log)"]
    end

    subgraph External["Layanan Eksternal"]
        MT_API["Midtrans Snap API\n(/snap/v1/transactions)"]
        MAIL["Mail Transport\n(Log / SMTP / Mailer)"]
    end

    GUEST_UI -->|HTTP & Livewire Wire| ROUTER
    APP_UI -->|HTTP & Livewire Wire| ROUTER
    APP_UI -->|snapToken| SNAP_JS
    ROUTER --> MW
    MW --> CTRL
    MW --> VOLT
    CTRL --> SVC
    VOLT --> SVC
    VOLT --> MDL
    SVC --> MDL
    MDL --> PG
    VOLT -->|Upload Ikon| DISK
    SVC -->|Error Log| LOG
    SVC -->|HTTP Basic Auth POST| MT_API
    MT_API -->|Webhook JSON POST| ROUTER
    VOLT -->|Notifications| MAIL
```

### 2.2 Ringkasan Fungsi Utama

1. **Manajemen Autentikasi & Identitas (`AUTH`):** Menyediakan pendaftaran akun baru dengan penetapan peran default `user` dan paket `Free`, verifikasi email wajib, masuk dengan kata sandi (*rate-limited*) atau *Magic Link*, pemulihan kata sandi dengan pemutusan seluruh sesi aktif, serta konfirmasi kata sandi.
2. **Manajemen Akun & Profil (`PROF`):** Memungkinkan pengguna melihat ringkasan identitas, peran, serta paket aktif; mengubah nama dan alamat email; mengganti kata sandi; dan menghapus akun secara permanen.
3. **Dashboard & Informasi Kuota (`DASH`):** Menampilkan ringkasan penggunaan kuota undangan aktif terhadap batas paket saat ini, memblokir tombol pembuatan undangan saat kuota penuh, serta menyediakan *showcase* pratinjau desain template statis (`[WIP / Draft]`).
4. **Manajemen Langganan & Pembayaran Midtrans (`SUB`):** Menyajikan perbandingan 4 tier langganan dari basis data, memvalidasi batas fitur/kuota lewat `SubscriptionLimitService`, membuat transaksi dan meminta `snap_token` ke Midtrans Snap API, serta menerima *webhook* Midtrans untuk memperbarui status pembayaran dan mengaktifkan/memperpanjang masa berlaku langganan pengguna secara otomatis.
5. **Riwayat Transaksi (`TRX`):** Memungkinkan pengguna memantau status pembayaran, menyaring transaksi berdasarkan status, mencari *Order ID*, melihat rincian kanal pembayaran, serta melanjutkan pembayaran tertunda (`pending`).
6. **Panel Administrasi & Kategori Template (`ADM`):** Menyediakan ringkasan metrik bisnis platform (pengguna, pelanggan berbayar, pendapatan, distribusi tier), pemantauan 20 transaksi terbaru lintas pengguna, serta CRUD lengkap kategori template beserta pengurutan, arsip, dan unggah ikon gambar.

### 2.3 Karakteristik Pengguna & Matriks Hak Akses (RBAC)

Berdasarkan `App\Models\User`, `App\Http\Middleware\EnsureUserHasRole`, `routes/web.php`, `routes/auth.php`, `routes/api.php`, dan `database/seeders/AdminUserSeeder.php`, terdapat **5 entitas aktor** pada sistem:

| Aktor / Role | Nilai `users.role` & Status | Deskripsi & Karakteristik |
|---|---|---|
| **Guest (Pengunjung)** | Tidak terautentikasi | Pengunjung umum yang belum masuk ke sistem; hanya dapat mengakses halaman depan, registrasi, login, lupa/reset kata sandi, dan tautan *Magic Link* yang bertanda tangan sah. |
| **Unverified User** | `user` / `admin` (`email_verified_at IS NULL`) | Pengguna yang baru mendaftar atau baru mengubah alamat emailnya. Belum diizinkan mengakses `/dashboard`, `/subscription`, `/transactions`, atau `/admin/*`, tetapi masih dapat mengakses `/verify-email`, `/profile`, `/confirm-password`, dan logout. |
| **User (Pengguna Terverifikasi)** | `user` (`email_verified_at IS NOT NULL`) | Calon pengantin atau *Wedding Organizer* yang telah memverifikasi email. Memiliki akses penuh ke dashboard pengguna, manajemen profil, langganan, checkout Midtrans, dan riwayat transaksi pribadi. |
| **Admin (Administrator Platform)** | `admin` (`email_verified_at IS NOT NULL`) | Pengelola internal platform (akun bawaan: `admin@admin.com`). Memiliki seluruh akses User ditambah akses khusus panel `/admin/dashboard` dan `/admin/categories` melalui middleware `role:admin`. |
| **Midtrans Webhook Client** | Sistem Eksternal (Tanpa sesi) | Server Midtrans yang mengirimkan notifikasi status transaksi secara asinkron ke `/api/midtrans/notification` menggunakan verifikasi tanda tangan `SHA-512`. |

#### Matriks Hak Akses (RBAC Matrix)

Keterangan Aksi: **C** (*Create*), **R** (*Read/View*), **U** (*Update*), **D** (*Delete*), **X** (*Execute/Trigger*).

| Modul / Fitur | Guest | Unverified User | Verified User (`user`) | Verified Admin (`admin`) | Midtrans Server |
|---|:---:|:---:|:---:|:---:|:---:|
| **Landing Page (`/`) `[WIP / Draft]`** | R | R | R | R | - |
| **Registrasi (`GET/POST /register`)** | C | - (guest middleware) | - | - | - |
| **Login Password & Magic Link Request (`/login`)** | X | - | - | - | - |
| **Eksekusi Magic Link (`/login/magic/{user}`)** | X | X | X | X | - |
| **Lupa & Reset Password (`/forgot-password`, `/reset-password`)** | X, U | - | - | - | - |
| **Verifikasi Email & Resend (`/verify-email`)** | - | R, X | R (redirect) | R (redirect) | - |
| **Konfirmasi Password (`/confirm-password`)** | - | X | X | X | - |
| **Profil & Keamanan Akun (`/profile`)** | - | R, U, D | R, U, D | R, U, D | - |
| **Dashboard User (`/dashboard`)** | - | - (redirect verify) | R | R | - |
| **Perbandingan Paket (`/subscription`)** | - | - | R | R | - |
| **Checkout Snap Token (`POST /subscription/checkout` & Volt)** | - | - | C, X | C, X | - |
| **Webhook Pembayaran (`POST /api/midtrans/notification`)** | - | - | - | - | X (Update Transaksi & Tier) |
| **Riwayat Transaksi Pribadi (`/transactions`)** | - | - | R, X (Lanjutkan Bayar) | R, X | - |
| **Admin Overview & Monitoring Transaksi (`/admin/dashboard`)** | - | - | - (403 Forbidden) | R (Lintas User) | - |
| **Admin CRUD Kategori Template (`/admin/categories`)** | - | - | - (403 Forbidden) | C, R, U, D, Arsip, Urutkan | - |

### 2.4 Batasan Sistem (Constraints)

Batasan teknis aktual yang ditemukan dalam kode dan konfigurasi:
1. **Kebijakan Kata Sandi (`App\Providers\AppServiceProvider`):** Minimal **8 karakter**, wajib mengandung campuran huruf besar dan huruf kecil (`mixedCase()`), serta minimal satu angka (`numbers()`).
2. **Pembatasan Laju (*Rate Limiting*):**
   - **Login Kata Sandi (`LoginForm`):** Maksimal **5 percobaan gagal** per kombinasi `email` (huruf kecil, *transliterated*) dan alamat IP dalam rentang **15 menit** (`900` detik).
   - **Kirim Ulang Verifikasi Email (`verify-email.blade.php`):** Maksimal **3 permintaan** per `user_id` dalam **1 jam** (`3600` detik). *(Catatan: Metode `sendVerification()` pada `update-profile-information-form.blade.php` tidak menerapkan `RateLimiter` tersendiri).*
   - **Eksekusi Signed URL (`verification.verify`, `login.magic`):** Middleware `throttle:6,1` (maksimal **6 permintaan per menit**).
   - **Webhook Midtrans (`/api/midtrans/notification`):** Middleware `throttle:60,1` (maksimal **60 permintaan per menit**).
3. **Masa Berlaku Token & Tautan:**
   - Tautan *Magic Login*: **15 menit** (`now()->addMinutes(15)`).
   - Token *Reset Password*: **60 menit** dengan jeda permintaan ulang **60 detik** (`config/auth.php`).
   - *Session Lifetime*: **120 menit** (2 jam) sesuai `SESSION_LIFETIME=120` di `.env.example`/`.env` (cookie `http_only = true`, `same_site = lax`, serialisasi `json`).
4. **Batasan Unggah File (Ikon Kategori):**
   - Tipe file: gambar valid (`image`) dengan format **PNG, JPG, JPEG, atau WebP** (`mimes:png,jpg,jpeg,webp`).
   - Ukuran maksimal: **1024 KB (1 MB)**.
   - Lokasi simpan: disk `public` (`storage/app/public/categories/icons`), bergantung pada ketersediaan direktori dan *symlink* `public/storage`.
5. **Batasan Mata Uang & Nilai Kuota:**
   - Mata uang hanya **IDR (`Rp`)** dalam bilangan bulat positif (`unsignedInteger` pada `transactions.amount`, `integer` pada `subscription_tiers.price_monthly`).
   - Nilai `-1` pada kuota tier merepresentasikan tak terbatas (*unlimited*).
6. **Ketergantungan Versi & Bahasa:**
   - Membutuhkan PHP `^8.3`, Laravel `^13.17`, Livewire `^3.6.4`, Livewire Volt `^1.7.0`, Tailwind CSS `^3.1.0`, dan Vite `^8.0.0`.
   - Bahasa antarmuka utama adalah Bahasa Indonesia, namun halaman bawaan Breeze tertentu (`forgot-password`, `reset-password`, `confirm-password`), pesan error `EnsureUserHasRole` (`Unauthorized.`), serta konfigurasi default `APP_LOCALE=en` masih menghasilkan teks/pesan validasi standar berbahasa Inggris.

### 2.5 Asumsi dan Ketergantungan

1. **Basis Data Relasional:** Lingkungan lokal/produksi diasumsikan menggunakan **PostgreSQL** (`DB_CONNECTION=pgsql`, port `5432`), sedangkan pengujian otomatis dijalankan pada **SQLite `:memory:`** (`phpunit.xml`).
2. **Midtrans Snap API & SDK:** Fitur pembayaran memerlukan kredensial valid (`MIDTRANS_SERVER_KEY`, `MIDTRANS_CLIENT_KEY`) pada `.env`. Mode Sandbox (`MIDTRANS_IS_PRODUCTION=false`) mengarah ke `https://app.sandbox.midtrans.com`, dan mode Production (`true`) mengarah ke `https://app.midtrans.com`.
3. **Layanan Pengiriman Email (`MAIL_MAILER`):** Pengiriman email verifikasi, reset kata sandi, dan *Magic Link* bergantung pada konfigurasi *mailer* (`smtp`, `ses`, `postmark`, `resend`, `sendmail`, atau `log` pada pengembangan lokal).
4. **Kompilasi Aset Frontend (`Vite`):** Seluruh halaman yang menggunakan `@vite(['resources/css/app.css', 'resources/js/app.js'])` membutuhkan keberadaan berkas hasil kompilasi `public/build/manifest.json` (`npm run build`).
5. **Sumber Daya CDN Eksternal:** Tampilan antarmuka bergantung pada akses jaringan ke Google Fonts (`fonts.googleapis.com` untuk font `Lexend Deca`), Unsplash (gambar hero pada `layouts/guest.blade.php`), dan skrip `snap.js` Midtrans.

---

## 3. KEBUTUHAN FUNGSIONAL (FUNCTIONAL REQUIREMENTS)

### Modul 1: Autentikasi, Verifikasi Email, & Manajemen Sesi (`AUTH`)

#### `FR-AUTH-001`: Registrasi Pengguna Baru
- **Deskripsi & Tujuan:** Memungkinkan pengunjung membuat akun pengguna baru dan secara otomatis memperoleh paket langganan awal `Free` serta menerima email verifikasi akun.
- **Aktor:** Guest.
- **Pre-condition:** Pengguna belum login (*guest* middleware) dan belum memiliki akun dengan alamat email yang didaftarkan.
- **Alur Utama (Main Flow):**
  1. Pengguna membuka halaman `GET /register` (`pages.auth.register`).
  2. Pengguna mengisi `name`, `email`, `password`, dan `password_confirmation`, lalu menekan tombol **Daftar Sekarang**.
  3. Sistem memvalidasi seluruh input.
  4. Sistem melakukan *hashing* kata sandi menggunakan `Hash::make()`.
  5. Sistem mencari tier langganan dengan `slug = 'free'` pada tabel `subscription_tiers`.
  6. Sistem menyimpan baris baru di tabel `users` dengan `role = 'user'`, `subscription_tier_id = $freeTier?->id`, dan `email_verified_at = null`.
  7. Sistem memicu `event(new Registered($user))` yang mengirimkan notifikasi email verifikasi akun.
  8. Sistem meloginkan pengguna (`Auth::login($user)`) dan mengarahkan ke rute `verification.notice` (`/verify-email`).
- **Alur Alternatif & Penanganan Error (Exception Flow):**
  - Jika validasi gagal (format email salah, email sudah terdaftar, kata sandi tidak memenuhi syarat kompleksitas, atau konfirmasi tidak cocok), sistem mengembalikan pesan error pada kolom terkait tanpa membuat akun.
  - Jika tier `free` belum di-*seed* ke database, `subscription_tier_id` tersimpan sebagai `null` (dan `SubscriptionLimitService` tetap melakukan fallback ke konfigurasi `Free` saat runtime).
- **Aturan Bisnis & Validasi Data:**
  - `name`: `required | string | max:255`.
  - `email`: `required | string | lowercase | email | max:255 | unique:users`.
  - `password`: `required | string | confirmed | Password::min(8)->mixedCase()->numbers()`.
  - `role` tidak dapat dipilih dari formulir; sistem memaksa nilai `'user'`.
- **Post-condition:** Baris pengguna baru tercipta dengan status belum terverifikasi, sesi login aktif terbentuk, dan pengguna berada di halaman `/verify-email`.

#### `FR-AUTH-002`: Verifikasi Alamat Email & Kirim Ulang Tautan Verifikasi
- **Deskripsi & Tujuan:** Memastikan kepemilikan alamat email yang valid sebelum pengguna dapat mengakses fitur utama platform.
- **Aktor:** Unverified User.
- **Pre-condition:** Pengguna telah terautentikasi (`auth` middleware) dan status `email_verified_at` masih bernilai `null`.
- **Alur Utama (Main Flow):**
  1. Pengguna mengakses halaman `/verify-email` (`pages.auth.verify-email`).
  2. Untuk meminta ulang tautan, pengguna menekan tombol **Kirim Ulang Email Verifikasi** (`sendVerification()`).
  3. Sistem memeriksa *rate limiter* dengan kunci `resend-verification:{user_id}` (maksimal 3 kali per 3600 detik), mencatat hit, memanggil `$user->sendEmailVerificationNotification()`, dan menampilkan status `verification-link-sent`.
  4. Pengguna mengklik tautan verifikasi `GET /verify-email/{id}/{hash}` (`VerifyEmailController`) yang memiliki tanda tangan *signed URL* sah.
  5. `EmailVerificationRequest` memvalidasi kesesuaian `id` dan `sha1($user->email)`.
  6. Sistem menandai `email_verified_at = now()` (`markEmailAsVerified()`), memicu `event(new Verified($user))`, dan mengarahkan pengguna ke `/admin/dashboard?verified=1` (jika `isAdmin()`) atau `/dashboard?verified=1`.
- **Alur Alternatif & Penanganan Error (Exception Flow):**
  - Jika pengguna telah terverifikasi saat menekan *resend*, sistem langsung mengarahkan ke `dashboard`.
  - Jika jumlah permintaan *resend* melebihi 3 kali dalam 1 jam, sistem membatalkan pengiriman dan menampilkan pesan error: `"Terlalu banyak permintaan kirim ulang. Silakan coba lagi dalam :minutes menit."`.
  - Jika *signature* URL tidak valid atau `hash` email tidak cocok (`verify-email/{id}/{hash}`), middleware `signed` atau `EmailVerificationRequest` menolak permintaan (HTTP `403`), dan `email_verified_at` tetap `null`.
  - Jika pengguna sudah terverifikasi sebelumnya lalu membuka ulang tautan `verification.verify`, `VerifyEmailController` mengarahkan ke `route('dashboard') . '?verified=1'`.
- **Aturan Bisnis & Validasi Data:**
  - Rute `verification.verify` dilindungi middleware `signed` dan `throttle:6,1`.
  - Batas *resend*: 3 percobaan / 3600 detik per `Auth::id()`.
- **Post-condition:** Kolom `users.email_verified_at` terisi timestamp verifikasi dan pengguna memperoleh akses penuh ke rute yang dilindungi middleware `verified`.

#### `FR-AUTH-003`: Login Menggunakan Email & Kata Sandi
- **Deskripsi & Tujuan:** Mengautentikasi pengguna terdaftar menggunakan kredensial email dan kata sandi dengan proteksi *brute-force*.
- **Aktor:** Guest.
- **Pre-condition:** Pengguna memiliki akun di tabel `users` dan belum berada dalam sesi login.
- **Alur Utama (Main Flow):**
  1. Pengguna membuka halaman `GET /login` (`pages.auth.login`).
  2. Pengguna memasukkan `form.email`, `form.password`, dan opsional mencentang `form.remember`.
  3. Pengguna menekan tombol **Masuk dengan Kata Sandi** (`login()`).
  4. `LoginForm::authenticate()` memastikan IP+email tidak sedang terblokir *rate limit*, lalu memanggil `Auth::attempt(['email' => ..., 'password' => ...], $remember)`.
  5. Jika berhasil, sistem menghapus hitungan *rate limit* (`RateLimiter::clear`), meregenerasi ID sesi (`Session::regenerate()`), lalu memeriksa status verifikasi email dan peran pengguna:
     - Belum verifikasi email → arahkan ke `verification.notice`.
     - Terverifikasi & `isAdmin()` → arahkan ke *intended URL* atau `admin.dashboard`.
     - Terverifikasi & `user` → arahkan ke *intended URL* atau `dashboard`.
- **Alur Alternatif & Penanganan Error (Exception Flow):**
  - Jika kredensial salah, sistem mencatat hitungan gagal dengan kunci `Str::transliterate(Str::lower($email).'|'.request()->ip())` berdurasi `900` detik (15 menit) dan menampilkan pesan `trans('auth.failed')` pada `form.email`.
  - Jika percobaan gagal mencapai 5 kali, sistem memicu `event(new Lockout(request()))` dan menolak percobaan berikutnya dengan pesan `trans('auth.throttle', ['seconds' => ..., 'minutes' => ceil($seconds / 60)])`.
- **Aturan Bisnis & Validasi Data:**
  - `form.email`: `required | string | email`.
  - `form.password`: `required | string`.
  - `form.remember`: `boolean`.
- **Post-condition:** Sesi terautentikasi tersimpan pada tabel `sessions`, atau penghitung *rate limit* bertambah jika gagal.

#### `FR-AUTH-004`: Login Tanpa Kata Sandi via Magic Link
- **Deskripsi & Tujuan:** Memungkinkan pengguna masuk dengan aman melalui tautan sekali pakai yang dikirim ke email tanpa mengetikkan kata sandi.
- **Aktor:** Guest.
- **Pre-condition:** Alamat email (atau padanan titik Gmail-nya) terdaftar pada tabel `users`.
- **Alur Utama (Main Flow):**
  1. Pada halaman `GET /login`, pengguna mengisi kolom email (`form.email`) dan menekan tombol **Kirim Tautan Masuk ke Email (Magic Link)** (`sendMagicLink()`).
  2. Sistem memotong spasi (`trim`) dan mencari kecocokan tepat di tabel `users`. Jika tidak ditemukan dan email berakhiran `@gmail.com`, sistem mencari pengguna dengan mencocokkan `LOWER(REPLACE(email, '.', ''))` terhadap alamat email tanpa titik.
  3. Sistem membuat URL bertanda tangan sementara (`URL::temporarySignedRoute('login.magic', now()->addMinutes(15), ['user' => $user->id])`).
  4. Sistem mengirim `MagicLoginNotification` ke email pengguna dan menampilkan pesan flash sukses.
  5. Pengguna membuka tautan `GET /login/magic/{user}` (`MagicLoginController`).
  6. Middleware `signed` dan `throttle:6,1` memvalidasi tautan; controller memeriksa `$request->hasValidSignature()`.
  7. Jika email pengguna belum terverifikasi, sistem otomatis memverifikasinya (`$user->markEmailAsVerified()`).
  8. Sistem memanggil `Auth::login($user)`, meregenerasi sesi, dan mengarahkan ke *intended URL* atau `admin.dashboard`/`dashboard`.
- **Alur Alternatif & Penanganan Error (Exception Flow):**
  - Jika `form.email` kosong → error validasi: `'Silakan masukkan alamat email Anda terlebih dahulu.'`.
  - Jika pengguna tidak ditemukan → error validasi: `'Alamat email ini tidak ditemukan di database.'`.
  - Jika tanda tangan tautan tidak sah atau sudah melewati 15 menit → `abort(403, 'Tautan masuk tidak valid atau sudah kedaluwarsa.')`.
- **Aturan Bisnis & Validasi Data:**
  - Masa berlaku tautan: `15` menit.
  - Rute dilindungi middleware `signed` dan `throttle:6,1`.
  - *Magic Link* sekaligus mengaktifkan status `email_verified_at` apabila sebelumnya masih `null`.
- **Post-condition:** Pengguna masuk ke sistem dengan sesi terautentikasi dan status email terverifikasi.

#### `FR-AUTH-005`: Lupa Kata Sandi & Reset Kata Sandi
- **Deskripsi & Tujuan:** Memulihkan akses akun apabila pengguna lupa kata sandi serta memutus seluruh sesi login lama demi keamanan.
- **Aktor:** Guest.
- **Pre-condition:** Email pengguna terdaftar pada sistem.
- **Alur Utama (Main Flow):**
  1. Pengguna mengakses `GET /forgot-password` (`pages.auth.forgot-password`), mengisi `email`, dan menekan **Email Password Reset Link**.
  2. Sistem memanggil `Password::sendResetLink(['email' => $email])`, mereset input email, dan menampilkan status `session('status')`.
  3. Pengguna membuka tautan `GET /reset-password/{token}` (`pages.auth.reset-password`). Parameter `token` dikunci dengan atribut Livewire `#[Locked]` dan `email` diisi dari query string.
  4. Pengguna mengisi `email`, `password`, dan `password_confirmation`, lalu menekan **Reset Password**.
  5. Sistem menjalankan `Password::reset(...)`: meng-hash password baru (`Hash::make`), memperbarui `remember_token` (`Str::random(60)`), menghapus seluruh sesi pengguna pada tabel `sessions` (`where('user_id', $user->id)->delete()`), memicu `event(new PasswordReset($user))`, dan mengarahkan ke `/login` dengan pesan status.
- **Alur Alternatif & Penanganan Error (Exception Flow):**
  - Jika token tidak valid/kedaluwarsa atau email tidak cocok, `Password::reset` mengembalikan status gagal dan sistem menambahkan error pada kolom `email`.
  - Jika kata sandi baru melanggar `Password::defaults()` atau tidak cocok dengan konfirmasi, penyimpanan dibatalkan.
- **Aturan Bisnis & Validasi Data:**
  - *Forgot password*: `email` (`required | string | email`).
  - *Reset password*: `token` (`required`), `email` (`required | string | email`), `password` (`required | string | confirmed | Password::defaults()`).
  - Masa berlaku token reset: `60` menit (`config/auth.php`).
- **Post-condition:** Kata sandi diperbarui, `remember_token` dirotasi, dan seluruh sesi aktif sebelumnya di tabel `sessions` terhapus.

#### `FR-AUTH-006`: Konfirmasi Kata Sandi & Logout
- **Deskripsi & Tujuan:** Memverifikasi ulang identitas untuk area sensitif serta mengakhiri sesi pengguna secara aman.
- **Aktor:** Unverified User, Verified User, Admin.
- **Pre-condition:** Pengguna sedang login.
- **Alur Utama (Main Flow):**
  - **Konfirmasi Kata Sandi (`GET /confirm-password`):** Pengguna memasukkan `password`; sistem memvalidasi dengan `Auth::guard('web')->validate(['email' => Auth::user()->email, 'password' => $password])`; bila valid, menyimpan timestamp `auth.password_confirmed_at` pada sesi dan mengarahkan ke *intended route* atau `dashboard`.
  - **Logout (`App\Livewire\Actions\Logout`):** Dipicu dari tombol **Keluar** di header (`logout-requested` ke `layout.navigation`), halaman `/profile` (`delete-user-form`), atau halaman `/verify-email`. Sistem memanggil `Auth::guard('web')->logout()`, `Session::invalidate()`, `Session::regenerateToken()`, dan mengarahkan ke `/`.
- **Alur Alternatif & Penanganan Error (Exception Flow):**
  - Jika kata sandi konfirmasi salah, dilempar `ValidationException` dengan pesan `__('auth.password')`.
- **Aturan Bisnis & Validasi Data:**
  - `password`: `required | string`.
  - Timeout konfirmasi default: `10800` detik / 3 jam (`config/auth.php`).
- **Post-condition:** Timestamp konfirmasi tersimpan di sesi (untuk konfirmasi) atau sesi diinvalidasi sepenuhnya (untuk logout).

---

### Modul 2: Manajemen Profil & Akun Pengguna (`PROF`)

#### `FR-PROF-001`: Tampilan Ringkasan Akun, Role, & Ringkasan Paket
- **Deskripsi & Tujuan:** Menampilkan identitas profil pengguna, status peran, informasi kuota paket saat ini, serta daftar singkat 4 paket langganan di halaman `/profile`.
- **Aktor:** Unverified User, Verified User, Admin.
- **Pre-condition:** Pengguna terautentikasi (`auth` middleware).
- **Alur Utama (Main Flow):**
  1. Pengguna mengakses `GET /profile` (`resources/views/profile.blade.php`).
  2. Sistem menghitung inisial 2 huruf dari `$user->name`, memuat ringkasan kuota dari `SubscriptionLimitService::getQuotaSummary($user)`, dan seluruh paket dari `SubscriptionTier::orderBy('price_monthly')->get()`.
  3. Halaman menampilkan bagian *Profile Overview* (inisial, badge role `USER`/`ADMIN`, email, status paket aktif, bulan bergabung), komponen `<x-subscription-quota-card>`, grid *Langganan & Penagihan* (4 kartu paket tertaut ke `/subscription`), serta 3 komponen formulir manajemen akun.
- **Alur Alternatif & Penanganan Error (Exception Flow):**
  - Pengguna belum login diarahkan ke `/login`.
  - *(Catatan `[WIP / Draft]`)*: Ikon kamera dekoratif pada lingkaran avatar inisial bersifat statis (`aria-hidden="true"`); belum ada fitur unggah foto profil.
- **Aturan Bisnis & Validasi Data:**
  - Nama pengguna pada overview dan header diperbarui secara reaktif oleh event browser `profile-updated`.
- **Post-condition:** Halaman profil tampil akurat sesuai kondisi database terbaru.

#### `FR-PROF-002`: Pembaruan Informasi Profil & Reset Status Verifikasi Email
- **Deskripsi & Tujuan:** Mengizinkan pengguna mengubah nama tampilan dan alamat email akunnya.
- **Aktor:** Unverified User, Verified User, Admin.
- **Pre-condition:** Pengguna berada di halaman `/profile` (`profile.update-profile-information-form`).
- **Alur Utama (Main Flow):**
  1. Pengguna mengubah nilai `name` dan/atau `email` lalu menekan **Simpan Perubahan** (`updateProfileInformation()`).
  2. Sistem memvalidasi input.
  3. Jika kolom `email` berubah (`$user->isDirty('email')`), sistem mengosongkan `$user->email_verified_at = null`.
  4. Sistem menyimpan perubahan ke tabel `users` dan memancarkan event `profile-updated` berisi `name` baru.
  5. Jika akun berstatus belum terverifikasi, tampil kotak peringatan dengan tombol **Klik di sini untuk mengirim ulang email verifikasi** (`sendVerification()`).
- **Alur Alternatif & Penanganan Error (Exception Flow):**
  - Jika email baru sudah digunakan oleh akun lain, validasi `Rule::unique` menolak penyimpanan.
  - Pada pemanggilan `sendVerification()` di komponen ini, apabila email ternyata sudah terverifikasi, pengguna diarahkan ke `dashboard`.
- **Aturan Bisnis & Validasi Data:**
  - `name`: `required | string | max:255`.
  - `email`: `required | string | lowercase | email | max:255 | Rule::unique(User::class)->ignore($user->id)`.
- **Post-condition:** Data profil di `users` diperbarui; apabila email diubah, pengguna wajib memverifikasi ulang email baru untuk mengakses fitur berproteksi `verified`.

#### `FR-PROF-003`: Pembaruan Kata Sandi Akun
- **Deskripsi & Tujuan:** Mengizinkan pengguna yang sedang masuk untuk mengganti kata sandinya dengan verifikasi kata sandi saat ini.
- **Aktor:** Unverified User, Verified User, Admin.
- **Pre-condition:** Pengguna berada di halaman `/profile` (`profile.update-password-form`).
- **Alur Utama (Main Flow):**
  1. Pengguna mengisi `current_password`, `password`, dan `password_confirmation`, lalu menekan **Perbarui Kata Sandi**.
  2. Sistem memvalidasi kata sandi saat ini dan kekuatan kata sandi baru.
  3. Sistem menyimpan `Hash::make($validated['password'])`, mereset seluruh kolom form, dan memancarkan event `password-updated`.
- **Alur Alternatif & Penanganan Error (Exception Flow):**
  - Jika `current_password` salah atau `password` gagal validasi, blok `catch (ValidationException $e)` mereset seluruh field (`current_password`, `password`, `password_confirmation`) lalu melempar ulang error validasi ke UI.
- **Aturan Bisnis & Validasi Data:**
  - `current_password`: `required | string | current_password`.
  - `password`: `required | string | Password::defaults() | confirmed`.
- **Post-condition:** Kata sandi pengguna di database terbarui.

#### `FR-PROF-004`: Penghapusan Akun Permanen
- **Deskripsi & Tujuan:** Memberikan hak bagi pengguna untuk menghapus akunnya secara permanen beserta data transaksinya.
- **Aktor:** Unverified User, Verified User, Admin.
- **Pre-condition:** Pengguna berada di halaman `/profile` (`profile.delete-user-form`).
- **Alur Utama (Main Flow):**
  1. Pengguna menekan tombol **Hapus Akun** untuk membuka modal `confirm-user-deletion`.
  2. Pengguna memasukkan `password` saat ini lalu menekan **Ya, Hapus Akun Saya** (`deleteUser()`).
  3. Sistem memvalidasi kata sandi menggunakan aturan `current_password`.
  4. Sistem mengeksekusi logout (`Auth::guard('web')->logout()`, invalidasi sesi, regenerasi token) lalu memanggil `delete()` pada model `User`.
  5. Sistem mengarahkan browser ke `/`.
- **Alur Alternatif & Penanganan Error (Exception Flow):**
  - Jika `password` salah atau kosong, modal tetap terbuka (`:show="$errors->isNotEmpty()"`) dan menampilkan error pada kolom kata sandi; akun tidak dihapus.
- **Aturan Bisnis & Validasi Data:**
  - `password`: `required | string | current_password`.
  - Penghapusan baris `users` otomatis menghapus baris terkait pada tabel `transactions` sesuai constraint database `cascadeOnDelete()`.
- **Post-condition:** Akun pengguna dan riwayat transaksinya terhapus permanen dari basis data dan sesi diakhiri.

---

### Modul 3: Dashboard Pengguna & Showcase Awal (`DASH`)

#### `FR-DASH-001`: Dashboard Utama & Penegakan Visual Kuota Undangan
- **Deskripsi & Tujuan:** Menyajikan ringkasan kuota paket aktif pengguna serta menegakkan kontrol UI ketika batas undangan aktif tercapai.
- **Aktor:** Verified User, Admin (melalui tautan *Dashboard User*).
- **Pre-condition:** Pengguna telah login dan memverifikasi email (`['auth', 'verified']`).
- **Alur Utama (Main Flow):**
  1. Pengguna mengakses `GET /dashboard` (`resources/views/dashboard.blade.php`).
  2. Sistem memanggil `SubscriptionLimitService::getQuotaSummary($user)` dan `canUseTemplate($user, true)`.
  3. Sistem merender *Hero Banner* yang menampilkan nama paket aktif dan rasio kuota (`used/limit` atau `Unlimited`).
  4. Jika `$quota['limit_reached'] === false`, tombol **Buat Undangan** aktif (saat ini membuka modal informasi `[WIP / Draft]`) bersama tombol **Lihat Paket** menuju `/subscription`.
  5. Jika `$quota['limit_reached'] === true`, tombol **Buat Undangan** berstatus `disabled` (`aria-disabled="true"`), tampil tombol utama **Upgrade Paket →**, serta muncul banner peringatan merah *"Batas Undangan Aktif Tercapai"*.
  6. Di bagian bawah tampil komponen `<x-subscription-quota-card :quota="$quota" />` dengan bilah progres pemakaian dan informasi tanggal kedaluwarsa paket berbayar.
- **Alur Alternatif & Penanganan Error (Exception Flow):**
  - Jika pengguna belum memverifikasi email, diarahkan ke `/verify-email`.
- **Aturan Bisnis & Validasi Data:**
  - Lihat perhitungan kuota dan fallback pada `FR-SUB-001`.
- **Post-condition:** Pengguna memperoleh visibilitas penuh terhadap sisa kuota dan akses cepat ke halaman upgrade paket.

#### `FR-DASH-002`: Showcase Pratinjau Desain Template Statis `[WIP / Draft]`
- **Deskripsi & Tujuan:** Menyediakan pratinjau katalog awal desain undangan dengan filter kategori dan pencarian di sisi klien sebelum katalog dinamis dari database diimplementasikan.
- **Aktor:** Verified User, Admin.
- **Pre-condition:** Pengguna berada pada `/dashboard`.
- **Alur Utama (Main Flow):**
  1. Halaman memuat 4 desain hardcoded (`$showcaseTemplates`): *Classic Floral Ivory* (`floral`, Gratis), *Kirana Adat Jawa* (`adat`, Premium), *Modern Minimalist* (`minimalis`, Gratis), dan *Rustic Botanical* (`rustic`, Premium).
  2. Pengguna dapat menyaring daftar menggunakan pil kategori (`all`, `floral`, `adat`, `minimalis`, `rustic`) dan input pencarian teks (`searchQuery`) via Alpine.js `matchesFilter()`.
  3. Mengklik kartu atau tombol pratinjau membuka modal detail desain (`previewItem`).
  4. Modal menampilkan tombol kontekstual: jika `limitReached` → CTA **Kuota Penuh — Upgrade Paket**; jika template Premium dan `!canUsePremium` → CTA **Upgrade untuk Akses Template Premium**; selain itu → tombol **Gunakan Desain Ini** yang membuka modal informasi *wizard* (`wizardInfoOpen`).
- **Alur Alternatif & Penanganan Error (Exception Flow):**
  - Karena modul Issue #7 & #8 belum dibuat, menekan **Buat Undangan** atau **Gunakan Desain Ini** hanya memunculkan modal pemberitahuan roadmap (`wizardInfoOpen`).
- **Aturan Bisnis & Validasi Data:**
  - `canUseTemplate($user, true)` bernilai `false` hanya apabila tier efektif user ber-slug `'free'`.
- **Post-condition:** Tidak ada perubahan database; navigasi mengarah ke `/subscription` jika pengguna memilih CTA upgrade.

---

### Modul 4: Sistem Langganan, Penegakan Kuota & Pembayaran Midtrans Snap (`SUB`)

#### `FR-SUB-001`: Resolusi Paket Efektif & Perhitungan Kuota Tier
- **Deskripsi & Tujuan:** Menentukan tier aktif pengguna dan menghitung seluruh batasan kuota secara terpusat dan *database-driven*.
- **Aktor:** Sistem (`App\Services\SubscriptionLimitService`).
- **Pre-condition:** Objek `User` tersedia.
- **Alur Utama (Main Flow):**
  1. `resolveTier($user)` mengambil relasi `$user->subscriptionTier`.
  2. Jika tier berbayar (`price_monthly > 0`) dan `subscription_expires_at` sudah lampau (`isPast()`), sistem menggugurkan tier berbayar tersebut (`$tier = null`).
  3. Jika `$tier` null, sistem mengambil tier `slug = 'free'` dari tabel `subscription_tiers` (atau instansiasi in-memory default `Free` jika tabel kosong).
  4. `countActiveInvitations($user)` mengecek apakah tabel `invitations` sudah ada (`Schema::hasTable('invitations')`); jika ada, menghitung jumlah baris milik user dengan `status != 'archived'`; jika belum ada, mengembalikan `0`.
  5. `getQuotaSummary($user)` mengembalikan paket efektif, jumlah terpakai (`used`), batas (`limit`), sisa (`remaining`), flag `is_unlimited`, persentase (`usage_percentage`), `limit_reached`, `max_gallery_photos`, `remove_watermark`, `custom_slug`, `priority_support`, dan `analytics_level`.
- **Alur Alternatif & Penanganan Error (Exception Flow):**
  - Bila tabel `invitations` belum ada (kondisi saat ini), `countActiveInvitations()` aman mengembalikan `0` tanpa melempar error SQL.
- **Aturan Bisnis & Validasi Data:**
  - Rumus `usage_percentage`: `0` jika `limit === -1`; jika `limit > 0`, `min(100, (int) round(($used / $limit) * 100))`; selainnya `100`.
  - `canCreateInvitation`: `true` jika `max_active_invitations === -1` atau `$used < $limit`.
  - `canUploadGalleryPhoto`: `true` jika `max_gallery_photos === -1` atau `$currentPhotoCount < $max_gallery_photos`.
  - `canUseCustomSlug`: `(bool) $tier->custom_slug`.
  - `canUseTemplate`: `true` jika `!$isPremiumTemplate` atau `$tier->slug !== 'free'`.
- **Post-condition:** Ringkasan hak akses dan kuota dikembalikan dengan konsisten ke seluruh komponen UI dan controller.

#### `FR-SUB-002`: Halaman Perbandingan Paket Langganan
- **Deskripsi & Tujuan:** Menampilkan perbandingan 4 paket langganan beserta fitur dan harganya agar pengguna dapat memilih paket untuk dibeli atau diperpanjang.
- **Aktor:** Verified User, Admin.
- **Pre-condition:** Pengguna login dan terverifikasi email (`['auth', 'verified']`).
- **Alur Utama (Main Flow):**
  1. Pengguna membuka `GET /subscription` (`pages.subscription`).
  2. Sistem memuat seluruh baris `subscription_tiers` terurut berdasarkan `price_monthly` menaik, ringkasan kuota pengguna, dan status `MidtransService::isConfigured()`.
  3. Jika kredensial Midtrans belum diisi di `.env`, tampil banner peringatan kuning.
  4. Sistem merender kartu kuota saat ini (`<x-subscription-quota-card :show-manage-button="false" />`) dan 4 kartu paket perbandingan (`Free`, `Basic`, `Premium` dengan lencana `"Paling Populer"`, `Enterprise`).
  5. Pengguna menekan tombol pemilihan paket pada paket berbayar untuk membuka modal `"Konfirmasi Pilihan Paket"`.
- **Alur Alternatif & Penanganan Error (Exception Flow):**
  - Paket `Free` selalu memiliki tombol berstatus `disabled` (*Paket Anda Saat Ini* atau *Paket Gratis Dasar*).
  - Paket berbayar yang sedang aktif menampilkan tombol **"Paket Anda Saat Ini (Perpanjang)"**.
- **Aturan Bisnis & Validasi Data:**
  - Label analitik yang dipetakan dari `analytics_level`: `'basic'` → *Statistik Tamu Basic*, `'full'` → *Analytics Tamu Lengkap*, `'full_export'` → *Analytics Lengkap + Export*, selainnya → *Tanpa Statistik Tamu*.
- **Post-condition:** Modal konfirmasi paket terbuka dengan `selectedTier` yang dipilih.

#### `FR-SUB-003`: Inisiasi Checkout & Pembuatan Midtrans Snap Token
- **Deskripsi & Tujuan:** Membuat record transaksi tertunda di basis data dan memperoleh `snap_token` dari Midtrans Snap API untuk membuka pop-up pembayaran.
- **Aktor:** Verified User, Admin.
- **Pre-condition:** Paket terpilih memiliki `price_monthly > 0`, serta `MIDTRANS_SERVER_KEY` dan `MIDTRANS_CLIENT_KEY` terkonfigurasi.
- **Alur Utama (Main Flow):**
  1. Pengguna menekan **Bayar dengan Midtrans Snap** di modal (`proceedCheckout()` di `pages.subscription`) atau aplikasi mengirim permintaan ke `POST /subscription/checkout` (`SubscriptionCheckoutController`).
  2. Pada controller HTTP, sistem memvalidasi `subscription_tier_id` (`required | integer | exists:subscription_tiers,id`).
  3. `SubscriptionCheckoutService::initiateCheckout()` memverifikasi harga tier `> 0` dan `MidtransService::isConfigured()`.
  4. Sistem membuat record baru pada `transactions` dengan `midtrans_order_id` berformat `SUB-{user_id}-{YmdHis}-{RANDOM6}`, `amount = (int) $tier->price_monthly`, dan `status = 'pending'`.
  5. `MidtransService::createSnapToken()` mengirim permintaan HTTP POST (Basic Auth menggunakan `server_key`, timeout 15 detik) ke `config('midtrans.snap_api_url')` dengan `transaction_details`, `item_details`, `customer_details`, `credit_card.secure = true`, dan `callbacks.finish = route('transactions.index', ['order' => ...])`.
  6. Setelah `token` diterima, sistem memperbarui kolom `transactions.snap_token`.
  7. Pada komponen Volt, sistem menutup modal dan memancarkan event browser `open-midtrans-snap` (`snapToken`, `orderId`). Pada controller API web, mengembalikan HTTP `201` berisi `transaction_id`, `order_id`, `snap_token`, `amount`.
  8. Komponen `x-midtrans-snap-script` memanggil `window.snap.pay(snapToken, ...)` dan mengarahkan browser ke `/transactions?order={orderId}&snap_result={success|pending|error|closed}` setelah interaksi pengguna pada pop-up Snap.
- **Alur Alternatif & Penanganan Error (Exception Flow):**
  - Jika pengguna memilih paket gratis (`price_monthly <= 0`): `InvalidArgumentException` (`'Paket gratis tidak memerlukan transaksi pembayaran.'`), HTTP `422` atau `$checkoutError` di modal.
  - Jika kredensial Midtrans belum diatur: `RuntimeException`, HTTP `503` atau `$checkoutError`.
  - Jika panggilan HTTP ke Midtrans API gagal atau tidak mengembalikan `token`: sistem memperbarui status transaksi menjadi `'failed'`, mencatat error melalui `Log::error('Midtrans Snap token generation failed', ...)`, dan mengembalikan HTTP `503` / `$checkoutError`.
  - Jika `window.snap` tidak tersedia di browser saat event dipancarkan: event `snap-unavailable` dipicu dan menampilkan pesan peringatan di UI.
- **Aturan Bisnis & Validasi Data:**
  - Format `midtrans_order_id`: `SUB-%d-%s-%s` (ID user, timestamp `YmdHis`, 6 karakter acak huruf kapital).
  - Nama item yang dikirim ke Midtrans dipotong maksimal 50 karakter: `Str::limit('Paket '.$tier->name.' (1 Bulan)', 50, '')`.
- **Post-condition:** Transaksi `pending` beserta `snap_token` (atau `failed` bila gagal API) tersimpan di tabel `transactions`.

#### `FR-SUB-004`: Pemrosesan Webhook Notifikasi Pembayaran Midtrans
- **Deskripsi & Tujuan:** Menerima notifikasi status pembayaran resmi dari Midtrans secara aman dan idempoten untuk memperbarui status transaksi serta mengaktifkan/memperpanjang paket langganan pengguna.
- **Aktor:** Midtrans Server (`POST /api/midtrans/notification`).
- **Pre-condition:** Transaksi dengan `midtrans_order_id` terkait sudah tercatat di tabel `transactions` dan `MIDTRANS_SERVER_KEY` terkonfigurasi.
- **Alur Utama (Main Flow):**
  1. Midtrans mengirim HTTP POST JSON ke `/api/midtrans/notification` (`MidtransWebhookController`).
  2. Controller memvalidasi keberadaan field wajib payload.
  3. `SubscriptionCheckoutService::handleNotification()` memverifikasi tanda tangan SHA-512 melalui `MidtransService::isValidSignature($orderId, $statusCode, $grossAmount, $signatureKey)`.
  4. Di dalam `DB::transaction()`, sistem mengambil baris `Transaction` berdasarkan `midtrans_order_id` dengan kunci pesimistik `lockForUpdate()`.
  5. Sistem mencocokkan nominal: `(int) round((float) $grossAmount) === (int) $transaction->amount`.
  6. Sistem memetakan `transaction_status` dan `fraud_status` ke status internal (`pending`, `success`, `failed`, `expired`).
  7. Sistem memperbarui `midtrans_transaction_id`, `payment_type`, dan `midtrans_payload`.
  8. Jika transaksi **belum pernah** berstatus `success`: sistem memperbarui `status` dan jika hasil pemetaan adalah `success`, mengisi `paid_at = now()`, lalu memanggil `activateUserSubscription($transaction)`.
  9. `activateUserSubscription()` mengunci baris `User` (`lockForUpdate()`), menetapkan `subscription_tier_id = $transaction->subscription_tier_id`, dan menetapkan `subscription_expires_at`:
     - Jika user sudah berada di tier yang sama **dan** masa berlakunya masih di masa depan (`isFuture()`), tambah `1 bulan` dari `subscription_expires_at`.
     - Selainnya, set `now()->addMonth()`.
  10. Endpoint mengembalikan JSON HTTP `200` berisi `message`, `order_id`, dan `status`.
- **Alur Alternatif & Penanganan Error (Exception Flow):**
  - Payload tidak lengkap → HTTP `422 Validation Error`.
  - Signature tidak valid → `abort(403, 'Signature Midtrans tidak valid.')`.
  - Transaksi tidak ditemukan → `abort(404, 'Transaksi tidak ditemukan.')`.
  - Nominal tidak cocok → `abort(422, 'Nominal transaksi tidak sesuai.')`.
  - Notifikasi ulang (*replay*) untuk transaksi yang sudah berstatus `success` → status, `paid_at`, dan `subscription_expires_at` tidak diubah/digandakan (*idempotent*).
- **Aturan Bisnis & Validasi Data:**
  - Validasi payload: `order_id` (`required|string`), `status_code` (`required`), `gross_amount` (`required`), `signature_key` (`required|string`), `transaction_status` (`required|string`).
  - Rumus Signature: `hash('sha512', $orderId . $statusCode . $grossAmount . $serverKey)`, dibandingkan dengan `hash_equals()`.
  - Pemetaan Status:
    - `settlement` → `success`
    - `capture`: `fraud_status = 'challenge'` → `pending`; `'deny'` → `failed`; default/lainnya → `success`
    - `pending` → `pending`
    - `expire` → `expired`
    - `deny`, `cancel`, `failure` → `failed`
    - default tidak dikenal → `pending`
- **Post-condition:** Status transaksi ter-sinkron dengan Midtrans, dan jika lunas, paket langganan pengguna aktif/diperpanjang 1 bulan.

#### `FR-SUB-005`: Middleware Penegak Batas Kuota Undangan (`invitation.quota`) `[WIP / Draft]`
- **Deskripsi & Tujuan:** Memblokir permintaan pembuatan undangan baru di sisi server apabila kuota undangan aktif pengguna telah penuh.
- **Aktor:** Sistem (`App\Http\Middleware\EnsureWithinInvitationQuota`).
- **Pre-condition:** Middleware terdaftar sebagai alias `'invitation.quota'` di `bootstrap/app.php` (saat ini belum dipasang pada rute produksi karena modul undangan belum ada, namun terverifikasi melalui test suite).
- **Alur Utama (Main Flow):**
  1. Memeriksa pengguna terautentikasi; jika tidak ada, `abort(403, 'Unauthorized.')`.
  2. Memanggil `SubscriptionLimitService::hasReachedInvitationLimit($user)`.
  3. Jika masih di bawah kuota, meneruskan request ke handler berikutnya.
- **Alur Alternatif & Penanganan Error (Exception Flow):**
  - Jika kuota penuh: untuk permintaan JSON (`expectsJson()`), kembalikan HTTP `403` JSON; untuk permintaan web biasa, arahkan ke `route('subscription.index')` dengan flash `error`.
- **Aturan Bisnis & Validasi Data:**
  - Pesan error standar: `'Kuota undangan aktif Anda sudah penuh. Silakan upgrade paket langganan untuk membuat lebih banyak undangan.'`.
- **Post-condition:** Pembuatan undangan melebihi batas paket dicegah pada tingkat middleware.

---

### Modul 5: Riwayat Transaksi Pengguna (`TRX`)

#### `FR-TRX-001`: Daftar, Filter, Pencarian, & Ringkasan Transaksi Pribadi
- **Deskripsi & Tujuan:** Menampilkan seluruh transaksi langganan milik pengguna yang sedang masuk beserta total belanja sukses dan jumlah transaksi tertunda.
- **Aktor:** Verified User, Admin.
- **Pre-condition:** Pengguna login dan terverifikasi email (`['auth', 'verified']`).
- **Alur Utama (Main Flow):**
  1. Pengguna membuka `GET /transactions` (`pages.transactions`).
  2. Sistem memfilter query `auth()->user()->transactions()->with('subscriptionTier')->latest()`.
  3. Jika parameter URL `snap_result` dan `order` ada (hasil pengalihan dari `snap.js`), sistem menampilkan banner informasi kontekstual (`success`, `pending`, `error`, atau default penutupan jendela).
  4. Pengguna dapat memfilter status (`all`, `pending`, `success`, `failed`, `expired`) dan mencari berdasarkan `midtrans_order_id` (*live debounce 300ms*).
  5. Halaman menampilkan 3 kartu ringkasan (`totalSpent`, `pendingCount`, CTA ke `/subscription`) dan tabel transaksi terpaginasi `10` baris per halaman.
- **Alur Alternatif & Penanganan Error (Exception Flow):**
  - Jika hasil query kosong, sistem menampilkan *empty state* beserta tombol **Lihat Pilihan Paket**.
  - Mengganti filter status atau kata kunci pencarian otomatis mereset halaman pagination (`resetPage()`).
- **Aturan Bisnis & Validasi Data:**
  - Isolasi data ketat: hanya menampilkan transaksi di mana `transactions.user_id = auth()->id()`.
  - Nilai `status` filter di-whitelist terhadap `['all', 'pending', 'success', 'failed', 'expired']`.
- **Post-condition:** Daftar transaksi terpaginasi milik pengguna tampil akurat.

#### `FR-TRX-002`: Lanjutkan Pembayaran Tertunda & Modal Detail Transaksi
- **Deskripsi & Tujuan:** Memungkinkan pengguna membuka kembali pop-up Snap untuk transaksi `pending` dan meninjau rincian transaksi.
- **Aktor:** Verified User, Admin.
- **Pre-condition:** Transaksi milik pengguna yang sedang login.
- **Alur Utama (Main Flow):**
  - **Lanjutkan Bayar (`continuePayment($transactionId)`):** Tersedia hanya apabila `$trx->isPending() && $trx->snap_token`. Sistem mengambil transaksi milik user, memverifikasi masih `pending` dan memiliki `snap_token`, lalu memancarkan event `open-midtrans-snap`.
  - **Detail (`inspectTransaction($transactionId)`):** Mengambil transaksi milik user dengan relasi `subscriptionTier`, lalu membuka modal menampilkan *Order ID*, *ID Midtrans*, *Paket Langganan*, *Metode Pembayaran* (diterjemahkan via `paymentTypeLabel()`), *Total Pembayaran*, *Status*, dan waktu *Dibayar Pada* (`paid_at`).
- **Alur Alternatif & Penanganan Error (Exception Flow):**
  - Jika `continuePayment` dipanggil untuk transaksi yang bukan miliknya, tidak berstatus `pending`, atau tidak memiliki `snap_token`, sistem membatalkan aksi dan memunculkan flash `error`: `'Transaksi tidak lagi tersedia untuk dilanjutkan.'`.
- **Aturan Bisnis & Validasi Data:**
  - Pemetaan label metode pembayaran (`Transaction::paymentTypeLabel()`): `qris` → `QRIS`, `gopay` → `GoPay`, `shopeepay` → `ShopeePay`, `bank_transfer` → `Transfer Bank (VA)`, `echannel` → `Mandiri Bill (VA)`, `permata` → `Permata VA`, `bca_klikpay`/`bca_klikbca` → `BCA Online`, `credit_card` → `Kartu Kredit / Debit`, `cstore` → `Gerai Retail`, null → `Menunggu Pilihan`.
- **Post-condition:** Pop-up Snap terbuka kembali atau modal detail transaksi ditampilkan.

---

### Modul 6: Panel Admin & Manajemen Kategori Template (`ADM`)

#### `FR-ADM-001`: Admin Dashboard & Monitoring Transaksi Platform
- **Deskripsi & Tujuan:** Menyediakan pusat kendali administratif untuk memantau metrik pengguna, distribusi tier, pendapatan Midtrans, kesiapan kategori, dan 20 transaksi terbaru lintas seluruh pengguna.
- **Aktor:** Admin (`role:admin`, verified).
- **Pre-condition:** Pengguna terautentikasi, email terverifikasi, dan memiliki `role = 'admin'`.
- **Alur Utama (Main Flow):**
  1. Admin mengakses `GET /admin/dashboard` (`resources/views/admin/dashboard.blade.php`).
  2. Sistem menghitung metrik agregat:
     - `totalUsers` dan `verifiedUsers` (`email_verified_at IS NOT NULL`).
     - `paidUsers`: pengguna yang terhubung ke tier dengan `price_monthly > 0`.
     - `successfulRevenue`: jumlah `amount` transaksi berstatus `success` beserta `successTransactions` count.
     - `activeCategoriesCount` dan `totalCategoriesCount` (dilindungi pengecekan `Schema::hasTable('categories')`).
     - `tierDistributions`: daftar `SubscriptionTier` dengan `withCount('users')`.
     - `recentTransactions`: 20 transaksi terbaru (`latest()->take(20)`) beserta relasi `user` dan `subscriptionTier`.
  3. Admin dapat memfilter 20 transaksi di sisi klien berdasarkan status (`all`, `success`, `pending`, `failed`, `expired`) dan mencari berdasarkan `midtrans_order_id`, nama user, atau email user melalui Alpine.js `matchesRow()`.
- **Alur Alternatif & Penanganan Error (Exception Flow):**
  - Jika pengguna ber-role `user` mengakses `/admin/dashboard`, middleware `EnsureUserHasRole` menghentikan permintaan dengan HTTP `403 Forbidden`.
- **Aturan Bisnis & Validasi Data:**
  - Tombol **Kelola Template** pada hero banner Admin saat ini berstatus `[WIP / Draft]` dan memicu modal informasi Issue #6 (`open-soon-modal`).
- **Post-condition:** Metrik platform dan daftar transaksi lintas pengguna tampil di panel admin.

#### `FR-ADM-002`: Daftar, Filter, Pencarian, & Diagnostik Storage Kategori Template
- **Deskripsi & Tujuan:** Menampilkan daftar kategori template undangan beserta filter status, pencarian, jumlah template terhubung, dan status kesiapan disk penyimpanan publik.
- **Aktor:** Admin (`role:admin`, verified).
- **Pre-condition:** Pengguna login, email terverifikasi, `role = 'admin'`.
- **Alur Utama (Main Flow):**
  1. Admin membuka `GET /admin/categories` (`pages.admin.categories`).
  2. Sistem memuat daftar kategori terurut menggunakan scope `Category::ordered()` (`orderBy('sort_order')->orderBy('name')`).
  3. Admin dapat menyaring berdasarkan parameter URL `status` (`all`, `active`, `archived`) dan mencari teks (`search` debounce 250ms pada kolom `name`, `slug`, `description`).
  4. Untuk setiap kartu kategori, sistem menampilkan ikon (gambar unggahan jika ada, atau ikon vektor SVG dari `<x-category-icon>`), status (`Aktif`/`Diarsipkan`), slug, jumlah template terkait (`templatesCount()`), deskripsi, dan posisi urutan (`#sort_order`).
  5. Bagian bawah menampilkan kartu *Pipeline Upload Ikon & Preview* serta diagnostik *Kesiapan Storage Publik* (`$storageWritable` dan `$symlinkReady`).
- **Alur Alternatif & Penanganan Error (Exception Flow):**
  - Akses oleh role selain `admin` ditolak `403 Forbidden`.
  - Jika tabel `templates` belum ada, `templatesCount()` aman mengembalikan `0`.
- **Aturan Bisnis & Validasi Data:**
  - Pemeriksaan kesiapan storage mengecek `is_dir($publicRoot) && is_writable($publicRoot)` pada disk `public` serta `file_exists(public_path('storage'))`.
- **Post-condition:** Admin mendapatkan daftar kategori terstruktur beserta status storage publik.

#### `FR-ADM-003`: Tambah & Ubah Kategori Template + Upload Ikon
- **Deskripsi & Tujuan:** Mengizinkan admin membuat kategori template baru atau mengubah kategori yang ada, termasuk penentuan slug unik, urutan tampil, dan ikon bawaan atau gambar unggahan.
- **Aktor:** Admin (`role:admin`, verified).
- **Pre-condition:** Admin membuka modal formulir kategori (`openCreateModal()` atau `openEditModal($categoryId)`).
- **Alur Utama (Main Flow):**
  1. Saat membuat baru (`openCreateModal`), `sort_order` otomatis diisi `Category::max('sort_order') + 1`.
  2. Saat admin mengetik `name` pada mode tambah (dan slug belum disunting manual), `slug` terisi otomatis menggunakan `Str::slug($value)`.
  3. Admin mengisi/mengubah `name`, `slug`, `description`, memilih ikon preset (`crown`, `sparkles`, `flower`, `layout`, `landmark`, `heart`) atau mengunggah gambar (`iconUpload`), mengatur `sort_order` dan status `is_active`, lalu menekan **Buat Kategori** / **Simpan Perubahan** (`save()`).
  4. Sistem menormalkan `slug` (`Str::slug`), menjalankan validasi lengkap dengan pesan kustom Bahasa Indonesia, dan menentukan nilai `icon` via `resolveIconForSave()`:
     - Jika ada unggahan baru (`iconUpload`), hapus gambar lama dari disk `public` (jika ada), lalu simpan file baru ke direktori `categories/icons` di disk `public`.
     - Jika mempertahankan gambar unggahan lama (`existingUploadedIcon`), simpan path lama.
     - Jika menggunakan ikon preset (atau gambar lama dihapus lewat `removeUploadedIcon()`), hapus gambar lama dari disk `public` dan simpan kunci ikon preset.
  5. Sistem menyimpan/memperbarui baris di tabel `categories`, menutup modal, dan menampilkan banner `$feedbackMessage`.
- **Alur Alternatif & Penanganan Error (Exception Flow):**
  - Validasi gagal (nama kosong, slug duplikat/format salah, file bukan gambar, format bukan PNG/JPG/JPEG/WebP, ukuran > 1 MB) menampilkan pesan error kustom Bahasa Indonesia per field dan modal tetap terbuka.
- **Aturan Bisnis & Validasi Data:**
  - `name`: `required | string | max:100`
  - `slug`: `required | string | max:120 | regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/ | unique:categories,slug` (mengabaikan `$this->editingId` saat edit)
  - `description`: `nullable | string | max:500`
  - `icon`: `required | string | Rule::in(['crown', 'sparkles', 'flower', 'layout', 'landmark', 'heart'])`
  - `sort_order`: `required | integer | min:0 | max:9999`
  - `is_active`: `boolean`
  - `iconUpload`: `nullable | image | mimes:png,jpg,jpeg,webp | max:1024`
- **Post-condition:** Data kategori baru atau terbarui beserta aset ikonnya tersimpan di database dan disk `public`.

#### `FR-ADM-004`: Pengurutan, Arsip/Aktivasi, & Penghapusan Kategori
- **Deskripsi & Tujuan:** Mengatur urutan tampilan kategori, mengarsipkan/mengaktifkan kategori, dan menghapus kategori yang tidak lagi digunakan secara aman.
- **Aktor:** Admin (`role:admin`, verified).
- **Pre-condition:** Kategori target ada di tabel `categories`.
- **Alur Utama (Main Flow):**
  - **Ubah Urutan (`moveUp` / `moveDown` → `shiftOrder`):** Menukar posisi kategori target dengan kategori sebelum (`-1`) atau sesudahnya (`+1`) pada koleksi terurut `Category::ordered()`, lalu menuliskan ulang `sort_order = index + 1` secara berurutan pada seluruh item.
  - **Arsipkan / Aktifkan (`toggleStatus`):** Membalik nilai `is_active` dan menampilkan pesan status.
  - **Hapus (`confirmDelete` → `deleteCategory`):** Membuka modal konfirmasi; saat dikonfirmasi, mengecek `$category->templatesCount()`. Jika `0`, menghapus file ikon unggahan (bila ada) di disk `public`, menghapus record kategori, dan menampilkan pesan sukses.
- **Alur Alternatif & Penanganan Error (Exception Flow):**
  - Jika `$category->templatesCount() > 0`, penghapusan dibatalkan, modal ditutup, dan sistem menampilkan `$feedbackError`: `"Kategori \"{name}\" tidak dapat dihapus karena masih memiliki template terdaftar."`.
  - Jika `moveUp` pada item paling atas atau `moveDown` pada item paling bawah, operasi diabaikan tanpa error.
- **Aturan Bisnis & Validasi Data:**
  - Kategori yang diarsipkan (`is_active = false`) tetap tersimpan di panel admin tetapi dikecualikan dari query scope `Category::active()`.
- **Post-condition:** Urutan, status aktif, atau penghapusan kategori terpersistensi pada tabel `categories` dan file yatim pada storage dibersihkan.

---

### Modul 7: Fitur *Placeholder* & Rangka Infrastruktur `[WIP / Draft]` (`WIP`)

#### `FR-WIP-001`: Halaman Depan / Landing Page Publik (`GET /`) `[WIP / Draft]`
- **Deskripsi & Tujuan:** Rute beranda saat ini (`resources/views/welcome.blade.php` dan `livewire/welcome/navigation.blade.php`) berfungsi sebagai gerbang navigasi awal.
- **Aktor:** Guest, Authenticated User.
- **Kondisi Aktual Kode:** Masih menampilkan templat bawaan Laravel (dokumentasi, Laracasts, Laravel News, ekosistem) yang dimodifikasi menggunakan font `Lexend Deca`, disertai navigasi `Log in`, `Register`, atau `Dashboard` (jika sudah login). Prototipe desain landing page target (`ForeverUs`) sudah ada sebagai berkas statis terpisah di `templates/landing-page.html` namun belum diintegrasikan ke `welcome.blade.php`.

#### `FR-WIP-002`: Menu Navigasi Sidebar & Tombol *Placeholder* Roadmap `[WIP / Draft]`
- **Deskripsi & Tujuan:** Menyediakan penanda navigasi fitur-fitur mendatang agar struktur menu konsisten dengan prototipe antarmuka.
- **Aktor:** Verified User, Admin.
- **Kondisi Aktual Kode:** Pada `resources/views/livewire/layout/navigation.blade.php` dan `resources/views/admin/dashboard.blade.php`, tombol menu berikut berlabel lencana **`Segera`** dan memancarkan event Alpine `open-soon-modal` yang membuka modal informasi di `layouts/app.blade.php`:
  - **Menu Admin:** `Template` (Issue #6), `Upload Media` (Issue #6 & #11), `Pengaturan` (Mendatang).
  - **Menu User:** `Template` (Issue #6 & #7), `Undangan Saya` (Issue #8), `Statistik` (Issue #14), `Daftar Tamu` (Issue #10 & #13), `Pengaturan` (Mendatang).

---

## 4. KEBUTUHAN DATA & STRUKTUR BASIS DATA

### 4.1 Entity Relationship Diagram (ERD)

Diagram berikut menggambarkan seluruh tabel yang **benar-benar memiliki skema migrasi** pada direktori `database/migrations/` beserta relasi *foreign key* dan indeks aktualnya. Tabel `templates` dan `invitations` belum dimigrasikan pada kode saat ini (hanya dicek keberadaannya melalui `Schema::hasTable()`).

```mermaid
erDiagram
    subscription_tiers {
        bigint id PK
        string name
        string slug UK
        integer price_monthly
        integer max_active_invitations
        integer max_gallery_photos
        boolean remove_watermark
        boolean custom_slug
        boolean priority_support
        string analytics_level
        json features_json
        timestamp created_at
        timestamp updated_at
    }

    users {
        bigint id PK
        string name
        string email UK
        timestamp email_verified_at
        string password
        string remember_token
        string role
        bigint subscription_tier_id FK
        timestamp subscription_expires_at
        timestamp created_at
        timestamp updated_at
    }

    transactions {
        bigint id PK
        bigint user_id FK
        bigint subscription_tier_id FK
        string midtrans_order_id UK
        string midtrans_transaction_id
        unsignedInteger amount
        string status
        string payment_type
        string snap_token
        json midtrans_payload
        timestamp paid_at
        timestamp created_at
        timestamp updated_at
    }

    categories {
        bigint id PK
        string name
        string slug UK
        text description
        string icon
        integer sort_order
        boolean is_active
        timestamp created_at
        timestamp updated_at
    }

    sessions {
        string id PK
        bigint user_id FK
        string ip_address
        text user_agent
        longText payload
        integer last_activity
    }

    password_reset_tokens {
        string email PK
        string token
        timestamp created_at
    }

    cache {
        string key PK
        mediumText value
        bigInteger expiration
    }

    cache_locks {
        string key PK
        string owner
        bigInteger expiration
    }

    jobs {
        bigint id PK
        string queue
        longText payload
        unsignedSmallInteger attempts
        unsignedInteger reserved_at
        unsignedInteger available_at
        unsignedInteger created_at
    }

    job_batches {
        string id PK
        string name
        integer total_jobs
        integer pending_jobs
        integer failed_jobs
        longText failed_job_ids
        mediumText options
        integer cancelled_at
        integer created_at
        integer finished_at
    }

    failed_jobs {
        bigint id PK
        string uuid UK
        string connection
        string queue
        longText payload
        longText exception
        timestamp failed_at
    }

    subscription_tiers ||--o{ users : "assigned_to (nullOnDelete)"
    users ||--o{ transactions : "owns (cascadeOnDelete)"
    subscription_tiers ||--o{ transactions : "purchased_tier (restrictOnDelete)"
    users ||--o{ sessions : "has_active_sessions"
```

### 4.2 Kamus Data (Data Dictionary)

#### A. Tabel `users` (`0001_01_01_000000` & `2026_11_20_000002`)

| Nama Kolom | Tipe Data | Constraint | Deskripsi Bisnis |
|---|---|---|---|
| `id` | `bigint` (auto increment) | `PK`, `NOT NULL` | Pengenal unik pengguna. |
| `name` | `string` (255) | `NOT NULL` | Nama lengkap atau nama tampilan pengguna. |
| `email` | `string` (255) | `NOT NULL`, `UNIQUE` | Alamat email unik pengguna untuk login, verifikasi, dan notifikasi. |
| `email_verified_at` | `timestamp` | `NULLABLE` | Waktu verifikasi email; bernilai `NULL` hingga tautan verifikasi atau *Magic Link* diklik. |
| `password` | `string` (255) | `NOT NULL` | Kata sandi terenkripsi (*hashed* dengan Bcrypt). |
| `remember_token` | `string` (100) | `NULLABLE` | Token *remember me* untuk menjaga sesi login persisten. |
| `role` | `string` (255) | `NOT NULL`, `DEFAULT 'user'` | Peran akses pengguna (`'user'` atau `'admin'`). |
| `subscription_tier_id` | `bigint` | `FK -> subscription_tiers.id`, `NULLABLE`, `ON DELETE SET NULL` | Referensi tier langganan saat ini (saat registrasi diarahkan ke tier `free`). |
| `subscription_expires_at` | `timestamp` | `NULLABLE` | Tanggal berakhirnya paket berbayar; `NULL` untuk paket `Free`. |
| `created_at` | `timestamp` | `NULLABLE` | Waktu pembuatan akun. |
| `updated_at` | `timestamp` | `NULLABLE` | Waktu pembaruan terakhir akun. |

> **Data Seed Bawaan (`AdminUserSeeder`):** Akun admin dengan email `admin@admin.com`, `name = 'admin'`, `role = 'admin'`, `email_verified_at = now()`, dan `subscription_tier_id` merujuk ke tier `enterprise`.

#### B. Tabel `subscription_tiers` (`2026_11_20_000001`)

| Nama Kolom | Tipe Data | Constraint | Deskripsi Bisnis |
|---|---|---|---|
| `id` | `bigint` (auto increment) | `PK`, `NOT NULL` | Pengenal unik paket langganan. |
| `name` | `string` (255) | `NOT NULL` | Nama paket (`Free`, `Basic`, `Premium`, `Enterprise`). |
| `slug` | `string` (255) | `NOT NULL`, `UNIQUE` | Pengenal unik URL/kode paket (`free`, `basic`, `premium`, `enterprise`). |
| `price_monthly` | `integer` | `NOT NULL`, `DEFAULT 0` | Harga langganan bulanan dalam satuan IDR penuh (`0`, `49000`, `99000`, `249000`). |
| `max_active_invitations` | `integer` | `NOT NULL`, `DEFAULT 1` | Batas jumlah undangan non-arsip; `-1` berarti *unlimited*. |
| `max_gallery_photos` | `integer` | `NOT NULL`, `DEFAULT 5` | Batas maksimal foto galeri per undangan; `-1` berarti *unlimited*. |
| `remove_watermark` | `boolean` | `NOT NULL`, `DEFAULT false` | Hak untuk menghilangkan watermark platform pada undangan. |
| `custom_slug` | `boolean` | `NOT NULL`, `DEFAULT false` | Hak untuk menggunakan *custom slug* URL undangan sendiri. |
| `priority_support` | `boolean` | `NOT NULL`, `DEFAULT false` | Hak atas layanan dukungan prioritas. |
| `analytics_level` | `string` (255) | `NOT NULL`, `DEFAULT 'none'` | Tingkat analitik tamu (`none`, `basic`, `full`, `full_export`). |
| `features_json` | `json` | `NULLABLE` | Metadata JSON ringkasan fitur tier (di-cast sebagai `array` pada model). |
| `created_at` | `timestamp` | `NULLABLE` | Waktu pembuatan data tier. |
| `updated_at` | `timestamp` | `NULLABLE` | Waktu pembaruan data tier. |

**Data Seed Bawaan (`SubscriptionTierSeeder`):**

| `name` | `slug` | `price_monthly` (IDR) | `max_active_invitations` | `max_gallery_photos` | `remove_watermark` | `custom_slug` | `priority_support` | `analytics_level` |
|---|---|---:|---:|---:|:---:|:---:|:---:|---|
| `Free` | `free` | `0` | `1` | `5` | `false` | `false` | `false` | `none` |
| `Basic` | `basic` | `49000` | `3` | `15` | `true` | `false` | `false` | `basic` |
| `Premium` | `premium` | `99000` | `10` | `30` | `true` | `true` | `false` | `full` |
| `Enterprise` | `enterprise` | `249000` | `-1` (Unlimited) | `-1` (Unlimited) | `true` | `true` | `true` | `full_export` |

#### C. Tabel `transactions` (`2026_11_25_000001`)

| Nama Kolom | Tipe Data | Constraint | Deskripsi Bisnis |
|---|---|---|---|
| `id` | `bigint` (auto increment) | `PK`, `NOT NULL` | Pengenal unik record transaksi internal. |
| `user_id` | `bigint` | `FK -> users.id`, `NOT NULL`, `ON DELETE CASCADE` | Pemilik transaksi yang melakukan checkout paket. |
| `subscription_tier_id` | `bigint` | `FK -> subscription_tiers.id`, `NOT NULL`, `ON DELETE RESTRICT` | Paket berbayar yang dibeli. |
| `midtrans_order_id` | `string` (255) | `NOT NULL`, `UNIQUE` | Nomor order unik yang dikirim ke Midtrans (`SUB-{user_id}-{YmdHis}-{6CHARS}`). |
| `midtrans_transaction_id` | `string` (255) | `NULLABLE`, `INDEX` | ID transaksi internal dari Midtrans yang diisi saat menerima *webhook*. |
| `amount` | `unsignedInteger` | `NOT NULL` | Nominal tagihan dalam IDR sesuai `price_monthly` paket saat checkout. |
| `status` | `string` (255) | `NOT NULL`, `DEFAULT 'pending'`, `INDEX` | Status internal transaksi (`pending`, `success`, `failed`, `expired`). |
| `payment_type` | `string` (255) | `NULLABLE` | Kanal pembayaran yang dipilih pengguna di Snap (misal: `qris`, `gopay`, `bank_transfer`, `credit_card`). |
| `snap_token` | `string` (255) | `NULLABLE` | Token Midtrans Snap untuk memanggil pop-up `window.snap.pay()`. |
| `midtrans_payload` | `json` | `NULLABLE` | Salinan payload JSON lengkap terakhir yang diterima dari *webhook* Midtrans. |
| `paid_at` | `timestamp` | `NULLABLE` | Timestamp saat transaksi terverifikasi lunas (`status = 'success'`). |
| `created_at` | `timestamp` | `NULLABLE` | Waktu inisiasi transaksi. |
| `updated_at` | `timestamp` | `NULLABLE` | Waktu pembaruan terakhir transaksi. |

#### D. Tabel `categories` (`2026_11_25_000002`)

| Nama Kolom | Tipe Data | Constraint | Deskripsi Bisnis |
|---|---|---|---|
| `id` | `bigint` (auto increment) | `PK`, `NOT NULL` | Pengenal unik kategori template. |
| `name` | `string` (255) | `NOT NULL` | Nama kategori (validasi form maks `100` karakter). |
| `slug` | `string` (255) | `NOT NULL`, `UNIQUE` | Slug URL kategori (validasi form maks `120` karakter, pola `^[a-z0-9]+(?:-[a-z0-9]+)*$`). |
| `description` | `text` | `NULLABLE` | Deskripsi karakter visual kategori (validasi form maks `500` karakter). |
| `icon` | `string` (255) | `NULLABLE` | Menyimpan kunci ikon preset (`crown`, `sparkles`, `flower`, `layout`, `landmark`, `heart`) atau path relatif gambar unggahan pada disk `public`. |
| `sort_order` | `integer` | `NOT NULL`, `DEFAULT 0`, `INDEX` | Urutan tampilan kategori (`0` s.d. `9999`). |
| `is_active` | `boolean` | `NOT NULL`, `DEFAULT true`, `INDEX` | Status aktif kategori (`true` = Aktif, `false` = Diarsipkan). |
| `created_at` | `timestamp` | `NULLABLE` | Waktu pembuatan kategori. |
| `updated_at` | `timestamp` | `NULLABLE` | Waktu pembaruan terakhir kategori. |

> **Data Seed Bawaan (`CategorySeeder`):** `Klasik` (`klasik`, ikon `crown`, urutan `1`), `Modern` (`modern`, ikon `sparkles`, urutan `2`), `Floral` (`floral`, ikon `flower`, urutan `3`), `Minimalis` (`minimalis`, ikon `layout`, urutan `4`), dan `Adat Tradisional` (`adat-tradisional`, ikon `landmark`, urutan `5`).

#### E. Tabel Pendukung Autentikasi, Sesi, Cache, & Antrean (Infrastruktur Laravel)

| Tabel | Kolom Kunci & Tipe | Constraint | Deskripsi Bisnis |
|---|---|---|---|
| `password_reset_tokens` | `email` (`string`), `token` (`string`), `created_at` (`timestamp` nullable) | `PK(email)` | Menyimpan token reset kata sandi sementara (kedaluwarsa 60 menit). |
| `sessions` | `id` (`string`), `user_id` (`bigint` nullable), `ip_address` (`string(45)` nullable), `user_agent` (`text` nullable), `payload` (`longText`), `last_activity` (`integer`) | `PK(id)`, `INDEX(user_id)`, `INDEX(last_activity)` | Menyimpan data sesi HTTP ter-serialisasi JSON dan memungkinkan invalidasi sesi saat reset password. |
| `cache` | `key` (`string`), `value` (`mediumText`), `expiration` (`bigInteger`) | `PK(key)`, `INDEX(expiration)` | Penyimpanan cache aplikasi & *rate limiter* berbasis database (`CACHE_STORE=database`). |
| `cache_locks` | `key` (`string`), `owner` (`string`), `expiration` (`bigInteger`) | `PK(key)`, `INDEX(expiration)` | Penguncian atomik untuk mekanisme cache database. |
| `jobs` | `id` (`bigint`), `queue` (`string`), `payload` (`longText`), `attempts` (`unsignedSmallInteger`), `reserved_at`, `available_at`, `created_at` | `PK(id)`, `INDEX(queue)` | Antrean pekerjaan asinkron (`QUEUE_CONNECTION=database`). |
| `job_batches` | `id` (`string`), `name` (`string`), `total_jobs`, `pending_jobs`, `failed_jobs`, `failed_job_ids`, `options`, `cancelled_at`, `created_at`, `finished_at` | `PK(id)` | Pelacakan *batch job* Laravel. |
| `failed_jobs` | `id` (`bigint`), `uuid` (`string`), `connection`, `queue`, `payload`, `exception`, `failed_at` | `PK(id)`, `UNIQUE(uuid)`, `INDEX(connection, queue, failed_at)` | Log job antrean yang gagal dieksekusi. |

---

## 5. KEBUTUHAN ANTARMUKA EKSTERNAL (EXTERNAL INTERFACES)

### 5.1 Antarmuka Pengguna (User Interfaces)

Sistem menggunakan **Tailwind CSS v3** (`tailwind.config.js`) dengan tipografi **`Lexend Deca`** dan palet warna utama: `primary` (`#165DFF`), `primary-hover` (`#0E4BD9`), `foreground` (`#080C1A`), `secondary` (`#6A7686`), `muted` (`#EFF2F7`), `border` (`#F3F4F3`), `card-grey` (`#F1F3F6`), `success` (`#30B22D`), `error` (`#ED6B60`), dan `warning` (`#FED71F`).

#### Daftar Layar & Komponen UI Aktif

| URI / File View | Layout | Aktor | Elemen Interaksi & Navigasi Utama |
|---|---|---|---|
| `/` (`welcome.blade.php`) `[WIP / Draft]` | Standalone | Guest / Auth | Navigasi kanan atas (`Log in`, `Register`, atau `Dashboard`), kartu dokumentasi bawaan Laravel. |
| `/register` (`pages/auth/register.blade.php`) | `layouts.guest` | Guest | Split-screen hero, input Nama, Email, Kata Sandi (toggle *show/hide* Alpine.js), Konfirmasi Kata Sandi, tautan ke `/login`. |
| `/login` (`pages/auth/login.blade.php`) | `layouts.guest` | Guest | Split-screen hero, input Email, Kata Sandi (toggle *show/hide*), tautan `/forgot-password`, custom checkbox `Ingat saya`, tombol Login Password, dan tombol `Kirim Tautan Masuk ke Email (Magic Link)`. |
| `/forgot-password` (`pages/auth/forgot-password.blade.php`) | `layouts.guest` | Guest | Input Email, tombol `Email Password Reset Link`, tautan kembali ke `/login`. |
| `/reset-password/{token}` (`pages/auth/reset-password.blade.php`) | `layouts.guest` | Guest | Input Email, New password, Confirm new password, tombol `Reset Password`. |
| `/verify-email` (`pages/auth/verify-email.blade.php`) | `layouts.guest` | Unverified User | Alert status kirim ulang / batas rate limit, tombol `Kirim Ulang Email Verifikasi`, tombol `Keluar (Log Out)`. |
| `/confirm-password` (`pages/auth/confirm-password.blade.php`) | `layouts.guest` | Auth | Input Password, tombol `Confirm`. |
| `/dashboard` (`dashboard.blade.php`) | `layouts.app` | Verified User / Admin | Sidebar fixed 280px (`livewire.layout.navigation`), sticky header dengan pill identitas & tombol `Keluar`, hero banner kuota, alert batas tercapai, filter/pencarian showcase template statis `[WIP / Draft]`, modal pratinjau & modal info wizard, serta `<x-subscription-quota-card>`. |
| `/subscription` (`pages/subscription.blade.php`) | `layouts.app` | Verified User / Admin | Banner peringatan jika Midtrans belum dikonfigurasi, `<x-subscription-quota-card>`, tautan `/transactions`, grid 4 kartu perbandingan paket, modal konfirmasi checkout + pemicu `snap.js`. |
| `/transactions` (`pages/transactions.blade.php`) | `layouts.app` | Verified User / Admin | Banner callback `snap_result`, 3 kartu ringkasan, pil filter status, kolom pencarian `Order ID`, tabel transaksi berpaginasi (10/hal) dengan aksi `Lanjutkan Bayar` & `Detail`, serta modal detail transaksi. |
| `/profile` (`profile.blade.php`) | `layouts.app` | Auth (User / Admin) | Kartu ringkasan profil (inisial, badge role, badge tier, tanggal gabung), `<x-subscription-quota-card>`, grid 4 tier ringkas, form *Informasi Profil*, form *Ubah Kata Sandi*, dan kartu *Tindakan Akun* (Keluar & Hapus Akun + modal konfirmasi). |
| `/admin/dashboard` (`admin/dashboard.blade.php`) | `layouts.app` | Verified Admin | Sidebar Admin Studio (`Overview`, `Kategori`, placeholder `Template` & `Upload Media`, `Akun`, `Dashboard User`), hero banner admin, 4 kartu metrik utama, 4 kartu distribusi user per tier, serta tabel monitoring 20 transaksi terbaru dengan filter status & pencarian Alpine.js. |
| `/admin/categories` (`pages/admin/categories.blade.php`) | `layouts.app` | Verified Admin | Header aksi `+ Kategori Baru`, pil filter status (`Semua`, `Aktif`, `Diarsipkan`) + pencarian, grid kartu kategori dengan tombol `Edit`, `Arsipkan`/`Aktifkan`, `Hapus`, pengatur urutan naik/turun, kartu kesiapan storage publik, modal Form Kategori, dan modal Konfirmasi Hapus. |

#### Prototipe UI Statis di Luar Routing `[WIP / Draft]`
Folder `templates/` menyimpan 6 berkas referensi HTML statis berbasis CDN Tailwind CSS v4 dan Lucide Icons yang belum dihubungkan ke rute Laravel: `sign-in.html`, `dashboard-account.html`, `dashboard-template.html`, `create-edit-invitation.html`, `landing-page.html`, dan `public-invitation.html`.

---

### 5.2 Antarmuka Perangkat Lunak & API (Software/API Interfaces)

#### A. Daftar Rute Web & API Aplikasi

| Method | URI | Nama Route | Middleware | Handler / Komponen | Input / Parameter & Output |
|---|---|---|---|---|---|
| `GET/HEAD` | `/` | — | `web` | View `welcome` | Mengembalikan HTML halaman depan (`200 OK`). |
| `GET/HEAD` | `/register` | `register` | `web`, `guest` | Volt `pages.auth.register` | Halaman & aksi pendaftaran user baru (`-> /verify-email`). |
| `GET/HEAD` | `/login` | `login` | `web`, `guest` | Volt `pages.auth.login` | Halaman & aksi login password / request Magic Link. |
| `GET/HEAD` | `/login/magic/{user}` | `login.magic` | `web`, `signed`, `throttle:6,1` | `MagicLoginController` | Param path `{user}` (User ID) + signature query. Redirect ke dashboard atau `403`. |
| `GET/HEAD` | `/forgot-password` | `password.request` | `web`, `guest` | Volt `pages.auth.forgot-password` | Halaman & kirim link reset kata sandi. |
| `GET/HEAD` | `/reset-password/{token}` | `password.reset` | `web`, `guest` | Volt `pages.auth.reset-password` | Param path `{token}` + query `email`. Reset password & redirect ke `/login`. |
| `GET/HEAD` | `/verify-email` | `verification.notice` | `web`, `auth` | Volt `pages.auth.verify-email` | Halaman notifikasi verifikasi & tombol resend. |
| `GET/HEAD` | `/verify-email/{id}/{hash}` | `verification.verify` | `web`, `auth`, `signed`, `throttle:6,1` | `VerifyEmailController` | Param `{id}`, `{hash}`. Memverifikasi email & redirect dengan `?verified=1`. |
| `GET/HEAD` | `/confirm-password` | `password.confirm` | `web`, `auth` | Volt `pages.auth.confirm-password` | Validasi kata sandi user aktif. |
| `GET/HEAD` | `/dashboard` | `dashboard` | `web`, `auth`, `verified` | View `dashboard` | Halaman dashboard user terverifikasi (`200 OK`). |
| `GET/HEAD` | `/subscription` | `subscription.index` | `web`, `auth`, `verified` | Volt `pages.subscription` | Halaman perbandingan paket & checkout modal. |
| `POST` | `/subscription/checkout` | `subscription.checkout` | `web`, `auth`, `verified` | `SubscriptionCheckoutController` | Body JSON/Form: `{ "subscription_tier_id": int }`. Output `201`: `{ "transaction_id", "order_id", "snap_token", "amount" }`; `422` (paket gratis/validasi); `503` (Midtrans error/unconfigured). |
| `GET/HEAD` | `/transactions` | `transactions.index` | `web`, `auth`, `verified` | Volt `pages.transactions` | Query opsional: `status`, `order`, `snap_result`. |
| `GET/HEAD` | `/profile` | `profile` | `web`, `auth` | View `profile` | Halaman manajemen profil & akun. |
| `GET/HEAD` | `/admin/dashboard` | `admin.dashboard` | `web`, `auth`, `verified`, `role:admin` | View `admin.dashboard` | Panel admin overview & 20 transaksi terbaru; `403` jika bukan admin. |
| `GET/HEAD` | `/admin/categories` | `admin.categories.index` | `web`, `auth`, `verified`, `role:admin` | Volt `pages.admin.categories` | Panel admin CRUD kategori template; `403` jika bukan admin. |
| `POST` | `/api/midtrans/notification` | `api.midtrans.notification` | `api`, `throttle:60,1` | `MidtransWebhookController` | Payload JSON Midtrans (`order_id`, `status_code`, `gross_amount`, `signature_key`, `transaction_status`, opsional `fraud_status`, `transaction_id`, `payment_type`). Output `200`: `{ "message", "order_id", "status" }`; `403` (signature invalid); `404` (order tidak ditemukan); `422` (validasi/nominal tidak cocok). |
| `GET/HEAD` | `/up` | — | — | Laravel HealthCheck | Endpoint pengecekan kesehatan aplikasi bawaan Laravel (`bootstrap/app.php`). |

*(Selain rute di atas, Livewire mendaftarkan endpoint internal `/livewire/livewire.js`, `/livewire/update`, `/livewire/upload-file`, dan `/livewire/preview-file/{filename}`, serta Laravel Filesystem mendaftarkan `storage/{path}` untuk disk lokal).*

#### B. Antarmuka Integrasi Eksternal — Midtrans Snap REST API & Snap.js

1. **Pembuatan Snap Token (*Outbound Server-to-Server*):**
   - **Endpoint Target:** `https://app.sandbox.midtrans.com/snap/v1/transactions` (jika `MIDTRANS_IS_PRODUCTION=false`) atau `https://app.midtrans.com/snap/v1/transactions` (jika `true`).
   - **Metode & Autentikasi:** `POST`, HTTP Basic Auth (`username = MIDTRANS_SERVER_KEY`, `password = ''`), header `Accept: application/json`, `Content-Type: application/json`, timeout `15` detik.
   - **Struktur Request Payload (`MidtransService::createSnapToken`):**
     ```json
     {
       "transaction_details": {
         "order_id": "SUB-1-20261202134500-ABCDEF",
         "gross_amount": 99000
       },
       "item_details": [
         {
           "id": "premium",
           "price": 99000,
           "quantity": 1,
           "name": "Paket Premium (1 Bulan)"
         }
       ],
       "customer_details": {
         "first_name": "Nama Pengguna",
         "email": "user@example.com"
       },
       "credit_card": {
         "secure": true
       },
       "callbacks": {
         "finish": "http://localhost:8000/transactions?order=SUB-1-20261202134500-ABCDEF"
       }
     }
     ```
   - **Response yang Diharapkan:** JSON berisi field `"token"` (string non-kosong).

2. **Antarmuka Klien Midtrans Snap.js (`components/midtrans-snap-script.blade.php`):**
   - **Script URL:** `https://app.sandbox.midtrans.com/snap/snap.js` (Sandbox) atau `https://app.midtrans.com/snap/snap.js` (Production), dengan atribut `data-client-key="{{ config('midtrans.client_key') }}"` dan `data-navigate-once`.
   - **Mekanisme Pemicu:** Mendengarkan event `window` bernama `open-midtrans-snap` dan memanggil `window.snap.pay(snapToken, { onSuccess, onPending, onError, onClose })`, yang mengarahkan halaman ke `/transactions?order=...&snap_result=...`.

### 5.3 Antarmuka Komunikasi

1. **HTTP / HTTPS Web & AJAX (Livewire Wire Protocol):** Komunikasi browser-ke-server untuk halaman HTML dan pembaruan reaktif Livewire (`/livewire/update`) menggunakan JSON di atas HTTP/HTTPS dengan proteksi token CSRF.
2. **REST / JSON Webhook (Midtrans → Server):** Midtrans mengirimkan notifikasi HTTP POST berformat `application/json` ke `/api/midtrans/notification`. Autentikasi pesan mengandalkan parameter `signature_key` berbasis hash `SHA-512`.
3. **Protokol Email (`MAIL_MAILER`):** Sistem mendukung driver `smtp`, `ses`, `postmark`, `resend`, `sendmail`, `failover`, `roundrobin`, `array` (pengujian), serta `log` (default `.env` lokal) untuk mengirimkan email verifikasi, reset kata sandi, dan tautan *Magic Link*.
4. **HTTPS CDN:** Pemuatan aset eksternal (`fonts.googleapis.com`, `images.unsplash.com`, dan `app[.sandbox].midtrans.com/snap/snap.js`).

---

## 6. KEBUTUHAN NON-FUNGSIONAL (NON-FUNCTIONAL REQUIREMENTS)

### 6.1 Keamanan (Security)

1. **Autentikasi & Perlindungan Sesi:**
   - Guard sesi `web` menggunakan driver penyimpanan `database` (`sessions`), cookie `http_only = true`, `same_site = lax`, dan `serialization = 'json'` (`config/session.php`) untuk mencegah serangan *XSS cookie theft* dan *PHP object injection*.
   - Sesi diregenerasi (`Session::regenerate()`) saat login password maupun *Magic Link*, serta diinvalidasi seluruhnya (`Session::invalidate()` + `Session::regenerateToken()`) saat logout dan hapus akun.
   - Saat reset kata sandi berhasil, seluruh sesi aktif milik user dihapus dari tabel `sessions`.
2. **Hashing & Enkripsi:**
   - Kata sandi di-hash menggunakan **Bcrypt** dengan *cost factor* `BCRYPT_ROUNDS=12` (`.env` & `.env.example`, diturunkan menjadi `4` hanya saat *testing* di `phpunit.xml`).
   - Enkripsi aplikasi menggunakan cipher `AES-256-CBC` (`config/app.php`).
   - Kebijakan kekuatan kata sandi ditegakkan secara global melalui `AppServiceProvider`: minimal 8 karakter, campuran huruf besar/kecil, dan angka.
3. **Otorisasi & Isolasi Kepemilikan Data:**
   - Seluruh rute dashboard pengguna, langganan, dan transaksi dilindungi middleware `['auth', 'verified']`.
   - Seluruh rute admin (`/admin/*`) dilindungi tambahan `role:admin` (`EnsureUserHasRole`).
   - Aksi transaksi pengguna (`continuePayment`, `inspectTransaction`, daftar transaksi) membatasi query melalui relasi `auth()->user()->transactions()` sehingga pengguna tidak dapat mengakses atau memicu pembayaran transaksi pengguna lain (*IDOR prevention*).
   - Properti `$token` pada komponen `reset-password` dikunci dengan atribut Livewire `#[Locked]` untuk mencegah manipulasi state dari sisi klien.
4. **Proteksi *Brute-Force* & Penyalahgunaan Endpoint:**
   - *Rate limiting* login 5 kali/15 menit, *resend* verifikasi 3 kali/jam, *signed URL* `6` kali/menit, dan webhook Midtrans `60` kali/menit.
5. **Keamanan Pembayaran & Validasi Input/Upload:**
   - Webhook Midtrans wajib lolos validasi tanda tangan `SHA-512` menggunakan perbandingan *constant-time* `hash_equals()` dan validasi kesesuaian nominal `gross_amount`.
   - Aplikasi tidak menyimpan data kartu kredit; dukungan 3DS (`is_3ds = true`) diaktifkan pada payload Snap.
   - Pencegahan *SQL Injection* melalui *Eloquent ORM parameterized queries* dan *XSS* melalui auto-escaping Blade (`{{ ... }}`).
   - Unggahan file ikon kategori dibatasi pada tipe MIME gambar valid (`png`, `jpg`, `jpeg`, `webp`) dengan ukuran maksimal `1 MB`.
6. ***Audit Trail* & Pencatatan (*Logging*):**
   - Belum tersedia tabel *audit log* atau *activity trail* terpisah pada database. Namun demikian, kegagalan pembuatan token Midtrans dicatat melalui `Log::error(...)` ke `storage/logs/laravel.log`, dan payload mentah *webhook* Midtrans disimpan pada kolom `transactions.midtrans_payload` (JSON) disertai stempel waktu `paid_at`.

### 6.2 Keandalan & Ketersediaan (Reliability)

1. **Atomisitas Transaksi Basis Data & *Idempotency*:**
   - `SubscriptionCheckoutService::handleNotification()` membungkus pembaruan status transaksi dan pembaruan paket pengguna di dalam `DB::transaction()` menggunakan penguncian baris pesimistik `lockForUpdate()` pada tabel `transactions` dan `users`.
   - Pemeriksaan `$wasAlreadySuccess` menjamin notifikasi ulang (*retry*) dari Midtrans bersifat **idempoten** tanpa memperpanjang tanggal kedaluwarsa secara ganda.
2. **Penanganan Kegagalan & Mekanisme *Fallback*:**
   - `MidtransService::createSnapToken()` menetapkan batas waktu permintaan HTTP (`timeout(15)` detik); apabila API Midtrans gagal, status transaksi otomatis ditandai `failed` sebelum exception diteruskan.
   - `SubscriptionLimitService::resolveTier()` menerapkan fallback otomatis ke tier `Free` apabila pengguna belum memiliki tier atau masa aktif tier berbayarnya telah kedaluwarsa (`subscription_expires_at->isPast()`).
   - Layanan kuota dan model kategori menjaga kompatibilitas (*defensive checks*) dengan memeriksa `Schema::hasTable('invitations')`, `Schema::hasTable('templates')`, dan `Schema::hasTable('categories')` sebelum melakukan query ke tabel yang belum/mungkin belum ada.
3. ***Error Logging* & Pemantauan Kesehatan:**
   - Konfigurasi Monolog (`config/logging.php`) mendukung channel `stack` (`single` ke `storage/logs/laravel.log`, serta opsi `daily`, `monthly`, `slack`, `papertrail`, `stderr`, `syslog`).
   - Endpoint *healthcheck* `/up` aktif melalui `bootstrap/app.php` untuk pemantauan ketersediaan aplikasi.
   - Exception handler dikonfigurasi pada `bootstrap/app.php` untuk merender respons JSON secara otomatis bagi permintaan `api/*` atau `expectsJson()`.
4. **Antrean (*Queue*) & *Soft Deletes*:**
   - Infrastruktur antrean (`QUEUE_CONNECTION=database`) memiliki tabel `jobs`, `job_batches`, dan `failed_jobs` dengan `retry_after = 90` detik (`config/queue.php`). *(Catatan: `MagicLoginNotification` menggunakan trait `Queueable`, namun belum mengimplementasikan interface `ShouldQueue` sehingga saat ini dikirim secara sinkron).*
   - Seluruh model bisnis saat ini (`User`, `SubscriptionTier`, `Transaction`, `Category`) **tidak menggunakan `SoftDeletes`**; pengarsipan kategori menggunakan flag boolean `is_active = false`, sedangkan penghapusan akun atau kategori menghapus baris secara permanen.

### 6.3 Kinerja & Kapasitas (Performance)

1. **Paginasi & Pembatasan Data:**
   - Daftar riwayat transaksi pengguna menggunakan paginasi `10` baris per halaman (`paginate(10)`).
   - Tabel monitoring transaksi pada Admin Dashboard dibatasi pada `20` transaksi terbaru (`take(20)`).
2. **Optimasi Interaksi Klien & Query:**
   - Pencarian Livewire menggunakan *debouncing* (`300ms` pada `transactions.blade.php`, `250ms` pada `categories.blade.php`) guna menekan frekuensi permintaan server.
   - Relasi di-load secara *eager loading* (`with(['user', 'subscriptionTier'])`) pada tabel transaksi pengguna dan admin untuk mencegah masalah *N+1 query*.
   - Perpindahan halaman di dashboard menggunakan `wire:navigate` dan skrip `midtrans-snap-script` memakai atribut `data-navigate-once` agar skrip SDK tidak dimuat ulang berulang kali.
3. **Pengindeksan Basis Data (*Indexing*):**
   - Indeks unik (`UNIQUE`): `users.email`, `subscription_tiers.slug`, `transactions.midtrans_order_id`, `categories.slug`, `failed_jobs.uuid`.
   - Indeks pencarian/filter: `transactions.midtrans_transaction_id`, `transactions.status`, `categories.sort_order`, `categories.is_active`, `sessions.user_id`, `sessions.last_activity`, `cache.expiration`, `cache_locks.expiration`, `jobs.queue`, serta composite index `failed_jobs(connection, queue, failed_at)`.
4. **Penyimpanan & Kapasitas Unggahan:**
   - Aset CSS/JS dikompilasi dan diminifikasi melalui Vite (`npm run build`).
   - Ukuran unggah ikon kategori dibatasi maksimal `1 MB` (`1024 KB`).

### 6.4 Pemeliharaan (Maintainability)

1. **Pemisahan Tanggung Jawab (*Layered Architecture*):**
   - **Routing & Middleware:** `routes/web.php`, `routes/auth.php`, `routes/api.php`, dan alias middleware terpusat pada `bootstrap/app.php`.
   - **Controllers & Livewire Volt SFC:** Menangani permintaan HTTP, state UI, serta validasi input, dan mendelegasikan logika domain kompleks ke *Service Layer*.
   - **Service Layer:** `MidtransService` (komunikasi & kriptografi Midtrans), `SubscriptionCheckoutService` (orkestrasi checkout & *webhook* transaksional), dan `SubscriptionLimitService` (perhitungan kuota & otorisasi fitur tier).
   - **Form & Action Objects:** `LoginForm` dan `Logout` terpisah untuk dipakai ulang lintas komponen.
   - **UI Components:** Komponen Blade reusable (`<x-subscription-quota-card>`, `<x-midtrans-snap-script>`, `<x-category-icon>`) serta layout terstandar (`AppLayout`, `GuestLayout`).
2. **Standar Kode & Pengujian Otomatis:**
   - Pemformatan kode PHP mengikuti standar **Laravel Pint** (`./vendor/bin/pint`) dan konsistensi editor lewat `.editorconfig`.
   - Rangkaian pengujian otomatis menggunakan **Pest** (`tests/Feature/` dan `tests/Unit/`) dengan `RefreshDatabase` aktif untuk seluruh `Feature` test pada SQLite `:memory:` (`tests/Pest.php`). Hasil eksekusi terakhir `php artisan test` mencatatkan **72 test lulus (360 assertions)**.
3. **Manajemen Konfigurasi Lingkungan:**
   - Seluruh kredensial sensitif, mode Sandbox/Production Midtrans (`MIDTRANS_IS_PRODUCTION`), koneksi database, driver cache/session/queue, dan pengirim email diisolasi melalui variabel lingkungan `.env` dan templat `.env.example`.
