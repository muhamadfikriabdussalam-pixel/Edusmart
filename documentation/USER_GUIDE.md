# EduSmart — Panduan Penggunaan Sistem (Admin, Guru, Siswa)

Panduan ringkas operasional untuk seluruh peran pengguna EduSmart sesuai spesifikasi fungsional.

---

## 1. Panduan Admin Sekolah (Web Admin Dashboard)

Akses melalui browser ke URL Admin Web Dashboard (contoh dev: `http://127.0.0.1:8080`).

1. **Login & Keamanan Awal:**
   - Masuk menggunakan email & password sementara yang dibuat dari `php database/seeds/seed_admin.php`.
   - Pada login pertama (`must_change_password = TRUE`), sistem mewajibkan Anda mengganti password terlebih dahulu sebelum dapat membuka menu lain.
2. **Pra-Registrasi & Manajemen Pengguna (`Pengguna`):**
   - Buat **Pra-Registrasi** (nama, NIP/NISN/identitas, email opsional, peran `teacher`/`student`) untuk menghasilkan **Invitation Code** sekali pakai.
   - Berikan kode undangan tersebut kepada Guru/Siswa untuk mendaftar via aplikasi Android.
   - Gunakan tombol **Cabut** jika kode disalahgunakan atau tidak jadi digunakan, atau **Issue Recovery** untuk membuat token pemulihan 1 jam bagi pengguna yang lupa password.
3. **Manajemen Kelas (`Kelas`):**
   - Buat kelas baru, tetapkan wali kelas (`homeroom_teacher_id`), dan tambahkan anggota kelas (`teacher` / `student`).
   - Kelas hanya bisa diakses oleh Guru dan Siswa yang menjadi anggota kelas tersebut.
4. **Monitoring Akademik, Presensi, Laporan & Audit (`Presensi`, `Tugas`, `Laporan`, `Audit Log`):**
   - Pantau rekap 5 status presensi (`present`, `late`, `absent`, `excused`, `sick`), statistik pengumpulan tugas, unduh laporan **CSV**, dan tinjau jejak aktivitas sistem pada `Audit Log`.
5. **Monitoring & Tata Kelola AI (`Monitoring AI`):**
   - Lihat metrik agregat EcoLens, percakapan Assistant (tanpa membaca isi chat pribadi pengguna), tambah & setujui dokumen Knowledge Base baru lalu jalankan **Index pgvector**, tinjau feedback AI (*Human-in-the-Loop*), dan setujui pengaktifan versi model di **AI Model Registry**.

---

## 2. Panduan Guru (Aplikasi Android EduSmart)

1. **Aktivasi Akun & Login:**
   - Buka menu **Registrasi** di aplikasi Flutter, masukkan nama lengkap, nomor identitas (NIP/NIDN), kode undangan dari Admin, email, dan password. Peran `teacher` otomatis ditetapkan dari data pra-registrasi.
2. **Kelas & Smart Attendance:**
   - Pilih kelas pada tab **Kelas** atau **Dashboard**.
   - Buka tab **Presensi** → **Buat Sesi Presensi** → pilih siswa dengan 5 status resmi (`present`, `late`, `absent`, `excused`, `sick`) secara manual, **atau** gunakan **Scan Wajah AI** pada siswa yang telah memberi persetujuan biometrik.
   - Hasil pengenalan wajah AI selalu menampilkan tingkat keyakinan dan **wajib dikonfirmasi oleh Guru** sebelum tersimpan permanen.
3. **Materi, Tugas, & Kuis:**
   - Tab **Belajar** (`Learning`): buat materi baru (umum atau khusus `class_id` tertentu), unggah file lampiran, dan buat kuis pilihan ganda lengkap dengan opsi benar & poin.
   - Tab **Tugas** (`Assignments`): buat tugas (`draft` → `published` → `closed`), unduh berkas pengumpulan siswa, berikan nilai (`grade`), catatan (`feedback`), atau kembalikan tugas (`return`) agar siswa dapat mengunggah revisi (`resubmission`).

---

## 3. Panduan Siswa (Aplikasi Android EduSmart)

1. **Registrasi & Privasi Biometrik:**
   - Daftar dengan kode undangan dari sekolah, lalu masuk.
   - Untuk memakai presensi wajah opsional, buka **Profil → Privasi Biometrik & Wajah**, baca kebijakan, berikan persetujuan (*Grant Consent*), dan unggah foto wajah yang jelas & terang. Anda dapat **Menarik Persetujuan (Withdraw)** kapan saja; template wajah aktif otomatis dinonaktifkan.
2. **Belajar, Kuis, & Eco Points:**
   - Buka tab **Belajar** untuk membaca materi kelas/umum dan menandai progres selesai (**+10 Eco Points**), serta mengerjakan kuis terpublikasi untuk mendapatkan skor & Eco Points.
3. **Tugas & Pengumpulan Ulang:**
   - Buka tab **Tugas**, baca instruksi, ketik jawaban dan/atau unggah hingga 5 berkas lampiran (`JPG`, `PNG`, `PDF`, `DOC`, `DOCX`). Jika Guru mengembalikan tugas (`returned`), Anda dapat mengirim versi revisi dan melihat riwayat nilai serta umpan balik.
4. **EcoLens AI (Klasifikasi Sampah):**
   - Buka tab **EcoLens**, unggah atau ambil foto sampah. AI mengklasifikasikan ke 6 kategori (`Cardboard`, `Glass`, `Metal`, `Paper`, `Plastic`, `Trash`) beserta definisi, cara pemilahan, manfaat daur ulang, dan peringatan bila keyakinan model rendah.
   - Jika hasil kurang tepat, gunakan tombol **Beri Feedback** untuk membantu evaluasi tim AI.
5. **AI Knowledge Assistant:**
   - Buka tab **Assistant**, mulai percakapan baru (atau lanjutkan dari hasil pindai EcoLens), dan ajukan pertanyaan seputar materi akademik atau pengelolaan sampah. Asisten hanya menjawab berdasarkan Knowledge Base resmi EduSmart disertai sitasi sumber, dan menyatakan secara jujur bila informasi belum tersedia.
