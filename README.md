# Paket Netlify — AI Office + ExpertAI

Situs: **https://office-ai-addins.netlify.app** · Bot pembelian: **@expertapibot**

## Isi paket

```
netlify.toml                       ← konfigurasi Netlify
site/                              ← semua yang tampil di situs (folder ini yang dipublikasikan)
  index.html                       ← dashboard: unduh, fitur, ExpertAI, panduan, FAQ
  taskpane.html                    ← panel add-in (HASIL BUILD dari src/, jangan diedit langsung)
  commands.html                    ← perintah ribbon & klik kanan (hasil build dari src/taskpane.html)
  dialog.html                      ← jendela kecil untuk "Tanya AI…", "Buat rumus…", dan hasil
  lib/polyfills.js                 ← pelengkap untuk Office 2016/2019 (EdgeHTML)
  manifest.xml                     ← sudah berisi alamat office-ai-addins.netlify.app
  config.json                      ← username bot, link & label tombol beli, teks harga
  assets/                          ← ikon
  download/AIOffice-Setup.exe      ← installer Windows (alamat sudah tertanam)
src/                               ← SUMBER panel (taskpane.html) dan dashboard (index.html); edit di sini
build/                             ← skrip build (transpile ke Office 2016/2019) dan polyfill
build_manifest.py                  ← membuat site/manifest.xml dan installer/manifest-template.xml
installer/                         ← sumber installer, untuk build ulang
untuk-server-apikeybot/            ← 2 file perbaikan untuk server andrieko.my.id/apikeybot
```

## 1. Unggah ke Netlify

Karena tidak ada lagi server lisensi, cara paling mudah sudah cukup:
Netlify → situs **office-ai-addins** → **Deploys** → seret folder **`site`** ke kotak *Drag and drop your site output folder here*.

Kalau situs terhubung ke GitHub, unggah seluruh isi paket ini ke repo; `netlify.toml` otomatis mempublikasikan folder `site/`.

## 2. Pasang perbaikan di server apikeybot (penting)

Salin isi folder `untuk-server-apikeybot/` ke folder `apikeybot` di hosting, menimpa file lama:

| File | Perubahan |
|---|---|
| `api/v1/chat/completions.php` | Mode streaming dari klien dimatikan di server. Sebelumnya, permintaan dengan `"stream": true` membuat klien menerima `null` dan pemakaian token tidak tercatat di `usage_logs`. Jawaban provider yang tidak terbaca kini dikembalikan sebagai pesan error yang jelas. |
| `api/v1/chat/completions.php` (rute baru `GET /api/v1/fulltext?url=…`) | Dipakai fitur **Telusuri isi referensi**: server mengunduh PDF/halaman artikel **akses terbuka** untuk pemegang token aktif, lalu panel membaca teksnya. Hanya http/https ke alamat publik (alamat internal/lokal ditolak), maksimal 25 MB, redirect diperiksa satu per satu. Tidak memakai kuota provider AI. |
| `.htaccess` | Memblokir akses browser ke `.env`, file `.sql`, `.log`, cadangan, `composer.*`, serta folder `.git`, `.opencode-backups`, `sql`, `vendor`, `includes`, `config`. |

Setelah dipasang, cek di browser bahwa alamat berikut menampilkan **403 Forbidden** (bukan isi file):
- `https://andrieko.my.id/apikeybot/.env`
- `https://andrieko.my.id/apikeybot/sql/schema.sql`
- `https://andrieko.my.id/apikeybot/.git/config`

## 3. Mengubah tombol beli atau harga

Edit `site/config.json`:

| Kunci | Fungsi |
|---|---|
| `telegramBot` | Username bot tanpa `@` (saat ini `expertapibot`) |
| `purchaseUrl` | Tujuan tombol beli (saat ini `https://t.me/expertapibot`) |
| `purchaseLabel` | Tulisan tombol |
| `priceText` | Teks harga, mis. `Mulai Rp10.000/minggu`. Kosongkan untuk menyembunyikan. |
| `premiumExperts` | Daftar mode ahli yang tampil di dashboard |

## Cara kerja ExpertAI di panel

- Provider **ExpertAI** ada di urutan pertama dan menjadi bawaan. Base URL: `https://andrieko.my.id/apikeybot/api/v1`.
- Pengguna cukup menempelkan token `eak_…` dari bot. Model boleh kosong; server memakai model bawaan provider yang dipilih load balancer.
- Panel memanggil `GET /api/v1/key` untuk menampilkan paket dan masa aktif (tidak memakai kuota), saat token disimpan, lewat tombol **Cek masa aktif**, dan otomatis tiap 6 jam.
- **Mode ahli** (Reviewer Artikel Ilmiah, Ahli Metodologi, Modul Ajar, Soal & Rubrik, Analis Data, Desainer Presentasi, Penulis Abstrak) terbuka hanya bila provider ExpertAI dipakai dengan token aktif. Dengan provider lain, mode ahli tampil terkunci dengan tombol beli.
- Jika server menolak token (401), panel menampilkan ajakan memperpanjang lewat @expertapibot.

Catatan: prompt mode ahli kini ada di file panel (publik). Yang dijual adalah akses AI-nya melalui token. Seseorang yang membaca kode bisa menyalin prompt, tetapi tetap butuh token untuk memakai server ExpertAI.

## Fitur desain PowerPoint & grafik Excel (versi 1.4)

**Tampilan panel:** dua tombol di atas. **ExpertAI** membuka kotak beli token dan isian token; setelah token disimpan dan valid, kotak menutup sendiri. **Lainnya** membuka pengaturan provider lain, model, dan opsi lanjutan.

**Desainer Presentasi** (mode ahli ExpertAI, khusus PowerPoint). Aksi bertanda ✦ langsung mengubah file:
- **Buat presentasi berdesain**: AI menyusun isi dan memilih tata letak, lalu panel menyisipkan slide jadi (judul, bagian, poin, dua kolom, langkah bernomor, kutipan, penutup) dengan gaya *Akademik formal*, *Modern minimalis*, *Ceria*, atau *Kustom* (palet dari deskripsi). Naskah bicara masuk ke Notes.
- **Desain ulang presentasi ini**: sama, dengan isi diambil dari presentasi yang sedang dibuka.
- **Rapikan desain slide**: meratakan posisi, menyamakan ukuran dan jenis huruf, membetulkan objek yang keluar slide. Isi teks tidak diubah, gambar tetap proporsional.
- **Terapkan tema**: menyeragamkan huruf dan warna semua slide. Warna latar slide tidak bisa diubah add-in (atur lewat Design → Format Background).
- **Saran desain**: laporan per slide tanpa mengubah apa pun.

**Grafik Excel** (gratis, juga ada di mode Analis Data): seleksi tabel lalu klik ✦ Buat grafik. AI memilih jenis grafik, kolom label, dan kolom angka, lalu grafik dibuat di samping data. Jenis grafik bisa dipaksa lewat pilihan "Jenis grafik".

Kebutuhan: Microsoft 365 terbaru atau Office di web. Pustaka desain (`site/lib/pptxgen.bundle.js`) disajikan dari situs ini, jadi jangan dihapus.

## Chat & Referensi karya ilmiah (versi 1.5)

Panel kini punya tiga tab: **Perintah**, **Chat**, dan **Referensi**.

**Chat**: diskusi bebas multi-giliran. Pilih konteks (tanpa dokumen, yang diseleksi, atau seluruh dokumen) dan centang *Pakai referensi* bila perlu. Setiap jawaban punya tombol **Salin** dan **Sisipkan** ke dokumen. Riwayat tersimpan per aplikasi; tombol *Percakapan baru* menghapusnya. Hanya pertanyaan dan jawaban yang diingat antarpesan; konteks dokumen dan referensi dikirim ulang hanya pada pesan yang memintanya, supaya hemat token.

**Referensi**:
- Tambah sumber dengan **seret file / pilih file** (PDF, DOCX, TXT, MD, .bib, .ris, banyak sekaligus) atau **ketik/tempel** (satu sumber per baris gaya APA/Harvard, BibTeX, RIS, atau daftar DOI).
- Identitas sumber dikenali otomatis: DOI → metadata resmi dari Crossref; tanpa DOI → AI membaca halaman awal; bila tidak ada provider, judul ditebak dari isi. Semua bisa dikoreksi lewat **Edit**.
- Centang/lepas sumber untuk memilih mana yang dipakai. Gaya sitasi: APA 7, IEEE, Harvard, Vancouver, Chicago (author-date).
- Saat *Pakai referensi* aktif, panel mengirim daftar sumber beserta label sitasinya dan **bagian isi yang paling relevan** dengan perintah (dipilih otomatis, termasuk nomor halaman PDF). AI diminta hanya mengutip sumber tersebut dan menulis **[perlu referensi]** bila klaim tidak didukung.
- **Sisipkan daftar pustaka** membuat daftar pustaka langsung dari data sumber (bukan ditulis AI), dengan indentasi gantung di Word.
- Aksi cepat: Tulis kajian pustaka, Tabel sintesis literatur, Parafrase + sitasi, Perkuat dengan sitasi, Cek klaim tanpa sitasi, Diskusikan di Chat.
- Isi file disimpan di perangkat pengguna (IndexedDB), tidak diunggah ke situs. File dikirim ke AI hanya potongan yang relevan.

Catatan: PDF hasil scan (gambar) tidak bisa dibaca teksnya; tempel ringkasan/abstraknya lewat Ketik/tempel. Pustaka `site/lib/pdf.min.js` dan `pdf.worker.min.js` dipakai untuk membaca PDF.

## Telusuri isi referensi (versi 1.6)

- **Daftar pustaka dalam satu file** kini dipecah per sumber: RIS dari Mendeley/Zotero/EndNote/Publish or Perish/Scopus (termasuk format 1 spasi, tanpa `ER`, UTF-16), BibTeX, EndNote (.enw), serta **TXT berisi daftar pustaka** (APA/Harvard/IEEE, bernomor, baris terpotong hasil salin dari PDF). TXT berisi tulisan biasa tetap dianggap isi satu sumber.
- **Telusuri isi** (otomatis setelah menambah sumber, atau tombol *Telusuri isi semua* / *Telusuri* per sumber):
  1. Metadata dilengkapi dari Crossref dan **OpenAlex** (judul dicocokkan, DOI ditemukan bila belum ada).
  2. **Abstrak** diambil dari OpenAlex/Crossref (gratis, semua pengguna).
  3. **Teks lengkap akses terbuka** (PDF atau halaman artikel) diunduh lewat server ExpertAI lalu dibaca panel. Butuh token ExpertAI aktif dan rute `/fulltext` di server.
- Status tiap sumber terlihat di daftar: *isi lengkap* (hijau), *abstrak saja* (biru), *isi tidak ditemukan daring — unggah PDF-nya* (merah).
- Saat menulis, AI menerima label jenis isi tiap sumber. Sumber "hanya metadata" tidak boleh dipakai untuk klaim temuan/angka; sumber "abstrak" hanya sebatas abstraknya.
- Pencarian bagian relevan kini mencocokkan kata lintas bahasa secara sederhana (mis. *formatif* ~ *formative*) dan selalu menyertakan abstrak/bagian awal sumber yang belum terwakili.

Batasan: artikel berbayar (bukan akses terbuka) tidak bisa diunduh; unggah PDF-nya sendiri. Beberapa situs penerbit memblokir unduhan otomatis.

## Edit isi slide (versi 1.7)

Di PowerPoint, aksi ✦ **Edit isi slide** (gratis, ada di mode Asisten umum) mengubah teks di dalam slide sesuai instruksi bebas, misalnya *persingkat jadi 5 poin*, *ubah jadi bahasa formal*, *terjemahkan ke Inggris*, *sesuaikan untuk siswa SD*. Preset siap pakai: Perbaiki bahasa semua slide, Persingkat teks slide, Terjemahkan slide.

- **Cakupan**: slide yang dipilih (satu atau beberapa — Ctrl/Shift+klik di panel thumbnail), **nomor slide tertentu** (mis. `2-4, 7`), atau semua slide. Cakupan yang sama juga berlaku untuk Rapikan desain, Terapkan tema, dan Saran desain.
- **Pratinjau dulu** (bawaan): panel menampilkan teks lama (−) dan baru (+) per slide, lalu perubahan baru diterapkan setelah klik **Terapkan**. Bisa dimatikan untuk langsung menerapkan.
- Hanya kotak teks yang sudah ada yang diubah; posisi, gambar, dan desain tidak disentuh. Presentasi panjang diproses bertahap.
- Catatan: bila satu kotak berisi format campuran (sebagian kata tebal/berwarna), setelah diedit formatnya mengikuti format awal kotak tersebut.

Aksi desain (Buat presentasi berdesain, Desain ulang, Rapikan desain, Terapkan tema, Saran desain) kini selalu terlihat di PowerPoint. Tanpa token ExpertAI aktif tampil terkunci 🔒 dan mengarah ke pembelian token.

## Panel PowerPoint ringkas (versi 1.8)

Di PowerPoint, tab Perintah kini hanya berisi tiga pilihan bertingkat:

| Pilihan 1 | Pilihan 2 | Yang terjadi |
|---|---|---|
| **Buat baru** | Teks | AI menulis isi; slide baru (judul + poin) dengan tampilan bawaan PowerPoint |
| | Teks + Desain | AI menulis isi dan membuat slide baru yang sudah didesain (naskah bicara di Notes) |
| | Desain | Isi slide yang ada (terpilih/beberapa/semua) dijadikan slide baru berdesain; slide asli tetap |
| **Edit slide** | Teks | Teks di slide diubah sesuai perintah; bisa pratinjau dulu |
| | Desain | Tata letak dirapikan, huruf diseragamkan; gaya bisa dipertahankan atau diganti tema. Opsi "hanya saran" |
| | Teks + Desain | Teks diubah, lalu desain dirapikan |

Pilihan slide untuk Edit (dan Buat baru · Desain): **Terpilih** (satu atau beberapa lewat Ctrl+klik di thumbnail), **Beberapa** (nomor, mis. `2-4, 7`), **Semua**.

Sejak versi 1.8.2, **di PowerPoint semua fitur terbuka untuk semua provider dan model**, termasuk semua mode ahli. Di Word dan Excel, mode ahli premium tetap memerlukan token ExpertAI. Unduhan teks lengkap referensi akses terbuka tetap lewat server ExpertAI karena memerlukan token di server.

## Daftar model (versi 1.8.6)

Setelah *Ambil daftar model*:
- **Model chat** diuji otomatis (permintaan sangat kecil) dan diberi tanda **✓ tersedia**.
- **Model khusus** (gambar, video, suara/TTS, transkripsi, embedding, moderasi) tetap tampil dengan label jenisnya. Bila dipilih untuk perintah teks/chat, panel memberi tahu bahwa model itu tidak cocok dan menawarkan tombol untuk beralih ke model chat yang tersedia.
- **Kuota 0 / tanpa akses** → tampil **nonaktif** (abu-abu) **untuk API key itu saja**. Ganti ke API key lain yang punya akses, model aktif kembali.
- **Sudah ditutup/tidak ada** di provider (404, "no longer available") → disembunyikan. Status ini dicek ulang setelah 7 hari.

## Desain hemat & perbaikan Excel (versi 1.9)

**PowerPoint · Edit · Desain / Teks + Desain** kini punya pilihan *Cara mendesain*:
- **Hemat (bawaan):** panel mengirim ringkasan singkat per slide (judul, jumlah poin, gambar). AI hanya membalas deskripsi desain (tata letak per slide, dan palet bila gaya Kustom) dalam **1 permintaan**. Panel lalu menghitung posisi, ukuran, huruf, dan menempatkan gambar (rasio tetap) dengan aturan tata letak yang konsisten. Contoh 20 slide: ±700 token vs ±4.000 token cara detail.
- **Detail:** AI mengatur koordinat setiap objek (cara lama), untuk slide dengan tata letak rumit.
- Setelah selesai muncul petunjuk **Designer** bawaan PowerPoint (Home → Designer) untuk variasi visual. Designer tidak bisa dijalankan otomatis oleh add-in (tidak tersedia di Office.js).

**Excel:**
- Seleksi satu kolom/baris penuh kini hanya membaca bagian yang berisi data.
- Untuk tugas analisis/rumus pada data besar, AI menerima **struktur data** (huruf kolom, judul, jumlah terisi, nilai unik/statistik, 15 baris contoh) dalam satu permintaan, bukan data dipecah per bagian.
- Rumus diambil dari jawaban AI (blok kode atau di dalam kalimat), rumus multi-baris digabung, pemisah `;` dan koma desimal gaya Indonesia diubah ke format Office.js.
- Rumus tidak menimpa data: bila seleksi berisi data, rumus ditulis 2 kolom di kanannya.
- Galat sementara dari provider ("internal error", HTTP 5xx) dicoba ulang otomatis 2 kali.

## Revisi hasil (versi 1.9.1)

Di bawah kotak hasil (tab Perintah) ada kolom **Revisi hasil** untuk memberi instruksi lanjutan bila hasil AI kurang pas, misalnya *fokuskan pada bagian metode*, *terlalu singkat*, *tambahkan contoh*.
- Tombol cepat: Lebih rinci, Lebih singkat, Fokus pada…, Tambah contoh, Lebih formal, Bahasa sederhana, Jadikan poin.
- AI menerima perintah awal, konteks dokumen ringkas, referensi (bila dipakai), jawaban sebelumnya, dan instruksi revisi, lalu menulis ulang jawaban lengkap.
- Setiap revisi disimpan sebagai versi baru (‹ Versi 2 dari 3 ›); versi mana pun bisa dipilih lalu ditulis ke dokumen.
- Di PowerPoint, revisi menjalankan ulang operasi terakhir dengan instruksi tambahan (terakumulasi). Untuk Edit · Teks dengan pratinjau, revisi menghasilkan usulan baru sebelum diterapkan.

## Donasi (versi 1.9.2)

Tombol **☕ Dukung pengembangan** ada di bawah panel (di atas nama pembuat) dan bagian **Donasi** di dashboard (menu atas, bagian sebelum footer, dan tautan di footer). Semuanya membuka halaman donasi PayHub **duit.andrieko.my.id/donasi.php?p=ai-office** (pilih nominal → QRIS/transfer → kembali ke situs AI Office setelah lunas).
Atur lewat `site/config.json`: `donateUrl` (kosongkan untuk menyembunyikan), `donateLabel`, `donateText`.

## Semua fitur untuk semua AI (versi 1.9.5)

Semua fitur dan mode ahli (Word, Excel, PowerPoint) kini bisa dipakai dengan provider dan model apa pun, termasuk API key sendiri. Token ExpertAI tetap menjadi pilihan siap pakai (tanpa atur model).
Unduhan teks lengkap referensi akses terbuka: panel mencoba mengunduh langsung dari situs sumber; bila situs menolak dan ada token ExpertAI aktif, unduhan lewat server ExpertAI (`/fulltext`) sebagai cadangan.

## Versi 1.13.1 — Alamat situs dinamis + satu repositori untuk Cloudflare, Netlify, GitHub Pages

**Nama proyek Cloudflare bebas.** Tidak ada lagi alamat yang tertanam:
- `manifest.xml` dibuat oleh `_worker.js` sesuai alamat situs yang dibuka; tombol unduh manifest di dashboard juga menyesuaikan sendiri (termasuk alamat bersubfolder seperti `nama.github.io/repo`).
- **Installer**: saat diunduh dari situs Cloudflare, `_worker.js` menempelkan `AIOHOST:<alamat situs>` di 256 byte terakhir file; installer membacanya dan langsung memakai alamat itu. Bila diunduh dari Netlify/GitHub Pages, installer membaca alamat unduhan yang dicatat Windows (Zone.Identifier) dan menampilkannya untuk dikonfirmasi. Bila keduanya tidak ada, pengguna mengetik alamatnya. Pemasangan massal tetap bisa: `AIOffice-Setup.exe /S /URL=https://alamat-situs`.
- Catatan: pemeriksaan CRC installer dimatikan agar alamat bisa ditempelkan.

### Bila proyek Cloudflare dibuat sebagai **Worker** (bukan Pages)
File `wrangler.jsonc` di akar repositori sudah mengatur semuanya: situs = folder `site`, `_worker.js` hanya berjalan untuk `/api/*`, `/manifest.xml`, dan installer; `site/.assetsignore` mencegah kode worker ikut terbit. Di pengaturan build Worker: *Build command* kosong, *Deploy command* `npx wrangler deploy`. Nama di `wrangler.jsonc` (`office-addins`) harus sama dengan nama Worker di Cloudflare. Alamatnya menjadi `https://office-addins.<nama-akun>.workers.dev`.

### Satu repositori GitHub → tiga situs
Unggah seluruh isi paket ini ke repositori GitHub **publik** (folder `site/` sudah berisi hasil build; tidak ada kunci rahasia).
1. **Cloudflare Pages (utama)**: Workers & Pages → Create application → Pages → **Import an existing Git repository** → pilih repositori → *Framework preset*: None, *Build command*: kosong, *Build output directory*: `site` → Save and Deploy. Setiap unggahan ke GitHub otomatis terbit. (Proyek "Drag and drop" tidak bisa diubah ke Git; buat proyek baru, atau hapus proyek lama bila ingin memakai nama yang sama.)
2. **Netlify (cadangan)**: Add new site → Import an existing project → GitHub → pilih repositori. `netlify.toml` sudah mengatur folder `site`.
3. **GitHub Pages (cadangan)**: Settings → Pages → Source: **GitHub Actions**. Workflow `.github/workflows/github-pages.yml` sudah tersedia.
Ketiganya berjalan sendiri-sendiri dengan alamat masing-masing. Proxy AI dan penempelan alamat installer hanya ada di Cloudflare; di Netlify/GitHub Pages provider yang memerlukan proxy (mis. NVIDIA) tidak bisa dipakai.

## Versi 1.13.0 — Pindah ke Cloudflare Pages + provider gratis

**Alamat baru: https://ai-office-addins.pages.dev** (Cloudflare Pages, gratis, tidak bergantung domain sendiri; permintaan file statis tidak dibatasi).
- Manifest & installer kini menunjuk ke alamat itu (tanpa akhiran .html: `/taskpane`, `/commands`). Pengguna lama perlu menjalankan installer baru sekali dan mengisi ulang API key (pengaturan tersimpan per alamat situs).
- Tombol "Unduh file manifest" di dashboard otomatis menyesuaikan alamat situs tempat dashboard dibuka. Bila nama proyek Cloudflare berbeda, jalankan `python3 build_manifest.py 1.13.0.0 https://ALAMAT-ANDA` lalu build ulang installer dengan `makensis -DHOST_URL=https://ALAMAT-ANDA installer/AIOffice-Setup.nsi`.
- File khusus Cloudflare di `site/`: `_worker.js` (proxy AI + melayani situs), `_routes.json` (proxy hanya untuk `/api/*`, file lain tetap gratis tanpa batas), `_headers` (pengganti header netlify.toml).
- **Proxy AI**: bila browser menolak panggilan langsung ke provider (CORS), add-in otomatis lewat `/api/proxy/<host>/…` di situs sendiri. Hanya host di daftar izin, hanya dari halaman situs ini, tidak menyimpan apa pun. Dihitung ke batas gratis Worker 100.000 permintaan/hari.

**Provider baru:** NVIDIA NIM, Puter (pakai token akun Puter), Meta Llama API, Cerebras, SambaNova, Hugging Face, Together AI, Cohere, Z.ai (GLM). Setiap provider menampilkan catatan singkat (gratis/berbayar) dan tombol "Buat API key ↗". Semua ikut dalam AI cadangan.

### Cara unggah ke Cloudflare (drag & drop)
1. Masuk ke dash.cloudflare.com → **Workers & Pages** → **Create application** → **Get started** pada Pages → **Drag and drop your files**.
2. Nama proyek bebas (alamatnya menjadi https://NAMA.pages.dev; manifest & installer menyesuaikan otomatis).
3. Seret file `AIOffice-cloudflare-upload.zip` (atau isi folder `site/`) → **Deploy site**.
4. Pembaruan berikutnya: buka proyek → **Create deployment** → seret zip/folder baru.

## Versi 1.12.1 — Model tidak aktif disembunyikan

Daftar model hanya menampilkan model yang bisa dipakai. Yang disembunyikan otomatis: model yang ditandai nonaktif/kedaluwarsa/dihentikan oleh provider (mis. `active: false`, tanggal kedaluwarsa lewat), model yang sudah ditutup (404/decommissioned saat diuji), dan model berkuota 0 atau tanpa akses untuk API key yang dipakai. Di bawah daftar ada tautan kecil "N model tidak aktif … · tampilkan" bila pengguna perlu melihatnya (mis. setelah meningkatkan paket API key). Model khusus (gambar, suara) tetap tampil dengan labelnya karena dipakai fitur lain.

## Versi 1.12.0 — AI cadangan

Bila AI yang dipakai habis atau error, add-in otomatis melanjutkan dengan AI berikutnya yang sudah diatur, tanpa kehilangan konteks.
- **Urutan:** AI utama → ExpertAI (bila tokennya aktif dan bukan AI utama) → provider lain yang pernah disimpan dengan API key (urutan seperti daftar provider). Urutannya terlihat di ⚙ Opsi lanjutan → "AI cadangan", dan fitur ini bisa dimatikan di sana.
- **Pemicu pindah:** kuota/batas harian habis, batas per menit yang terlalu lama, token/API key ditolak atau kedaluwarsa (401/402/403), model tidak tersedia (404), server bermasalah setelah dicoba ulang, atau server tidak bisa dihubungi. Tidak pindah bila pengguna menekan Berhenti.
- **Konteks dibawa utuh:** instruksi sistem, riwayat percakapan, isi dokumen/referensi, dan bagian jawaban yang sudah selesai dikirim ke AI berikutnya.
- **Tidak ada kalimat setengah jadi:** bila jawaban terputus (AI habis di tengah jalan atau terpotong batas panjang), kalimat yang belum selesai dibuang; AI berikutnya menulis kalimat itu dari awal lalu melanjutkan. Jawaban berupa JSON/kode ditulis ulang dari awal oleh AI berikutnya. Teks baru ditulis ke dokumen setelah jawabannya lengkap.
- AI yang habis diistirahatkan sementara (kuota harian ±6 jam, token ditolak 30 menit, gangguan 2 menit) supaya permintaan berikutnya langsung ke AI yang masih aktif; setelah itu dicoba lagi otomatis. Menyimpan ulang pengaturan provider menghapus status istirahatnya.
- Panel menampilkan catatan 🔁, mis. "Groq: kuota habis → dilanjutkan dengan Google Gemini (gemini-2.5-flash)." Bila semua AI habis, pesannya menyebut semuanya dan progres dokumen panjang tetap tersimpan.
- Berlaku untuk semua fitur: perintah, chat, rumus Excel, isi kolom, Mode Agen, desain slide, galeri (kata kunci), dan perintah klik kanan.
- Cara menambah AI cadangan: di Lainnya pilih provider, isi API key, Simpan; lalu pilih kembali AI utama dan Simpan.

## Versi 1.11.0 — Galeri gambar di panel

Permintaan gambar ("carikan gambar kucing", "sisipkan foto sekolah di slide 3") kini menampilkan **galeri langsung di panel**; **satu klik menyisipkan gambar** di posisi kursor (Word), sel terpilih (Excel), atau slide aktif (PowerPoint).
- Sumber tanpa key: **Openverse** (jutaan gambar CC dari Flickr, museum, dll.; konten dewasa disaring) dan **Wikimedia Commons**.
- Sumber dengan key gratis (opsional, isi di Lainnya → **Kunci galeri gambar**): **Pixabay**, **Pexels**, **Unsplash**. Bila diisi, sumber itu muncul sebagai tab dan ikut di "Semua".
- **Keterangan sumber otomatis** (bisa dimatikan): Word → paragraf kecil miring di bawah gambar + Teks Alt; Excel → Teks Alt gambar; PowerPoint → kotak teks kecil di kiri bawah slide.
- Tombol **↗** di tiap gambar membuka halaman sumbernya untuk memeriksa lisensi. Bila server gambar menolak diunduh, add-in otomatis memakai versi pratinjau (lebih kecil).
- Tombol ke Google Gambar, Flickr, Burst, Pixnio, Free-Images, dan CC Search dihapus (tidak bisa ditampilkan di dalam Office; Flickr & CC Search sudah tercakup lewat Openverse).
- Tetap ada: **Sisipkan gambar dari komputer…** dan **🎨 Buat gambar** (bila ada model penggambar).
- Catatan: Openverse tanpa key membatasi jumlah pencarian per jam; hasil Wikimedia tidak difilter konten dewasa.

## Versi 1.10.2 — Permintaan gambar (digantikan 1.11.0)

Perintah seperti "carikan gambar kucing", "sisipkan logo universitas", atau "tambahkan foto sekolah di slide 3" kini membuka kotak gambar:
1. AI menyusun kata kunci (Inggris, bisa diganti ke Indonesia dengan tombol **ID** atau diketik sendiri).
2. Tombol ke situs gambar bebas pakai: Openverse, CC Search, Wikimedia Commons, Flickr (filter CC), Pixabay, Pexels, Unsplash, Burst, Pixnio, Free-Images, dan Google Gambar (filter lisensi CC), langsung dengan kata kunci itu.
3. **Sisipkan gambar dari komputer…** untuk memasukkan gambar yang sudah diunduh ke posisi kursor (Word, Excel, PowerPoint; gambar besar diperkecil otomatis).
4. Bila daftar model di API key berisi model penggambar (OpenAI gpt-image/dall-e, Gemini image/Imagen, model gambar OpenRouter), tersedia tombol **🎨 Buat gambar** lalu **Sisipkan ke dokumen**.
5. Bila tidak ada model penggambar, panel hanya memberi petunjuk singkat cara memilih model penggambar di pengaturan (versi 1.10.3: arahan ke Nano Banana dihapus).

Perintah membuat presentasi/artikel yang menyebut "gambar" tetap memakai alur biasa. Tidak ada perubahan manifest.

## Versi 1.10.1 — Tampilan ringkas & sel tujuan rumus

- **Sel yang disebut di perintah selalu dipakai.** "buatkan rumus penjumlahan dan rata-rata di d6 dan d7" kini menulis ke D6 dan D7, walaupun kursor sedang di sel lain atau AI menyebut sel yang keliru. Perintah seperti "rata-rata D1:D5 taruh di E2" juga dikenali sebagai permintaan rumus.
- **Mode Agen menjadi bawaan** di Word dan Excel lewat pilihan **⚡ Langsung kerjakan / 👁 Lihat hasil dulu** di atas kotak perintah. Di PowerPoint bawaannya tetap **🎨 Panel desain**. Bila agen hanya menjawab tanpa mengubah dokumen, tombol untuk menuliskan jawabannya tetap muncul. Tombol cepat (mis. Perbaiki tata bahasa) memakai jalur biasa.
- **Menu lebih sederhana:** pilihan "AI membaca", "Tulis hasil ke", teks panjang, riwayat, referensi, dan Track Changes dipindah ke **⚙ Opsi lanjutan** (tertutup). Mode ahli dibuat satu baris.
- Tidak ada perubahan manifest, jadi tidak perlu memasang ulang. Cukup unggah folder `site/`.

## Versi 1.10 — Rumus Excel, Mode Agen, klik kanan, Office 2016+

**Penting setelah memperbarui:** manifest berubah (ada menu klik kanan dan tombol "Aksi cepat AI"). Pengguna perlu menjalankan ulang installer terbaru, atau mengunggah ulang `manifest.xml` di Office web, lalu menutup dan membuka lagi Word/Excel/PowerPoint.

- **Rumus Excel ditulis langsung.** Perintah seperti "buatkan rumus untuk menghitung rata-rata" dikenali otomatis. Panel membaca struktur sheet (judul kolom, rentang data, seleksi), AI menjawab dalam format terstruktur, lalu rumus ditulis ke sel kosong yang dipilih (atau sel kosong terdekat, tidak pernah menimpa data). Nama fungsi Indonesia (RATA-RATA, JUMLAH, JIKA…) dan pemisah `;` diubah otomatis. Setelah ditulis, hasilnya diperiksa; bila muncul #NAME?, #REF!, dan sejenisnya, AI memperbaikinya (maks. 2 kali). Rumus per baris disalin ke bawah. Di Excel lama, AI diminta tidak memakai fungsi baru (XLOOKUP, FILTER, LET…).
- **↶ Batalkan.** Excel lama tidak bisa Ctrl+Z untuk perubahan add-in, jadi panel menyimpan riwayatnya sendiri (juga untuk perubahan dari klik kanan, per file, 3 jam terakhir).
- **Isi kolom dengan AI** (Excel): proses setiap baris yang diseleksi (klasifikasi, ringkas, terjemahkan…) secara bertahap, hasil di kolom kosong pertama.
- **Mode Agen** (Word, Excel, PowerPoint): AI memakai alat (baca struktur, ubah paragraf, beri komentar, tulis rumus, buat grafik, ubah teks slide) langkah demi langkah, maks. 12 langkah. Model tanpa tool calling otomatis memakai mode alat berbasis teks, jadi tetap bisa dipakai semua AI.
- **Sadar konteks**: pilihan "AI membaca" kini default **Otomatis** (seleksi bila ada, selain itu seluruh dokumen/sheet), dan panel menampilkan apa yang sedang diseleksi.
- **Track Changes** (Word 2016+ dengan WordApi 1.4): perubahan AI ditandai dan bisa diterima/ditolak di Review.
- **Klik kanan & ribbon**: Word (Perbaiki tata bahasa, Parafrase, Jadikan formal, Ringkas, Lanjutkan, Terjemahkan, Tanya AI…) dan Excel (Buat rumus…, Isi kolom dengan AI…, Buat grafik, Jelaskan data, Tanya AI…). Memakai pengaturan AI yang sama dengan panel.
- **Kompatibilitas**: kode panel diturunkan ke ES2017 + polyfill sehingga berjalan di Office 2016/2019 (Windows 10 versi 1903 ke atas, webview EdgeHTML) maupun 2021/2024/Microsoft 365 (WebView2). Streaming dimatikan otomatis di webview lama. pdf.js versi legacy. Integrasi Copilot sengaja tidak dipakai. Windows 7/8.1 dengan Office 2016/2019 (webview Internet Explorer) tidak didukung.

### Mengubah panel

Edit `src/taskpane.html` atau `src/index.html`, lalu:
```
npm i esbuild@0.24 acorn@8 fast-text-encoding@1.0.6 pdfjs-dist@3.11.174
node build/build.js            # menulis site/taskpane.html, commands.html, index.html, lib/
python3 build_manifest.py 1.10.0.0
```

## Membangun ulang installer

```
makensis -DHOST_URL=https://office-ai-addins.netlify.app installer/AIOffice-Setup.nsi
```
Pindahkan `AIOffice-Setup.exe` ke `site/download/`.

---
Add-in ini dibuat oleh Dr. Andri Eko Prabowo, S.Pd., M.Pd.
