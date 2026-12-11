# EduSmart Database Schema Documentation (CP-02)

Dokumen ini mendokumentasikan seluruh struktur tabel, relasi, constraint, index, kebijakan *Row Level Security* (RLS), serta alasan penambahan setiap tabel pelengkap di luar skema baseline Dokumen 03.

---

## 1. Ekstensi PostgreSQL yang Diaktifkan

| Ekstensi | Versi | Fungsi |
| :--- | :--- | :--- |
| `pgcrypto` | 1.3 | `gen_random_uuid()` untuk UUID primary key |
| `vector` (`pgvector`) | 0.8.2 | Penyimpanan & pencarian cosine similarity (`HNSW`) untuk `knowledge_chunks.embedding` (RAG AI Knowledge Assistant) |

---

## 2. Daftar Tabel Inti (Migrasi `001_initial_core_schema.sql`)

| No | Tabel | Sumber / Perubahan Disetujui | Fungsi Utama |
| :--- | :--- | :--- | :--- |
| 1 | `users` | Dokumen 03 + `must_change_password`, `password_updated_at` | Akun Admin, Guru, dan Siswa dengan proteksi kewajiban ganti password awal. |
| 2 | `preregistrations` | Dokumen 03 | Identitas pra-registrasi oleh Admin untuk *Automatic Role Assignment*. |
| 3 | `auth_sessions` | Dokumen 03 + `refresh_token_hash`, `refresh_expires_at`, `rotated_from_id`, `device_info` | Manajemen sesi Bearer & refresh token rotation/revocation. |
| 4 | `classes` | Dokumen 03 | Data kelas, tingkat, tahun ajaran, dan wali kelas. |
| 5 | `class_members` | Dokumen 03 | Relasi keanggotaan Guru dan Siswa terhadap kelas (`UNIQUE(class_id, user_id)`). |
| 6 | `attendance_sessions` | Dokumen 03 | Sesi presensi yang dibuka Guru untuk kelas tertentu. |
| 7 | `attendance_records` | Dokumen 03 + **5 status final** (`present`, `late`, `absent`, `excused`, `sick`) | Catatan presensi siswa per sesi (`UNIQUE(session_id, student_id)`), verifikasi guru, dan metode `face`/`manual`. |
| 8 | `assignments` | Dokumen 03 | Tugas kelas dengan status `draft`, `published`, `closed`. |
| 9 | `assignment_files` | Dokumen 03 | Lampiran file tugas dari Guru. |
| 10 | `submissions` | Dokumen 03 + `assessment_status` (`pending_review`, `reviewed`, `graded`, `returned`) & field pengembalian/resubmission | Pengumpulan tugas siswa (`UNIQUE(assignment_id, student_id)`), memisahkan status pengumpulan dan status penilaian. |
| 11 | `submission_revisions` | **Tabel tambahan disetujui (Konfirmasi 1.2)** | Menyimpan arsip snapshot pengumpulan sebelumnya ketika tugas dikembalikan (`returned`) dan dikumpulkan ulang (*resubmission*), menjaga riwayat utuh tanpa melanggar `UNIQUE(assignment_id, student_id)`. |
| 12 | `submission_files` | Dokumen 03 | Berkas jawaban yang diunggah Siswa. |
| 13 | `grades` | Dokumen 03 | Nilai tugas (`score <= max_score`, `UNIQUE(submission_id)`). |
| 14 | `feedback` | Dokumen 03 | Umpan balik tertulis Guru atas pengumpulan tugas. |
| 15 | `ecolens_history` | Dokumen 03 | Riwayat analisis citra sampah EcoLens AI beserta versi model & confidence. |
| 16 | `conversations` | Dokumen 03 | Sesi percakapan AI Knowledge Assistant (dapat tertaut ke `ecolens_history`). |
| 17 | `chat_messages` | Dokumen 03 | Pesan user/assistant beserta `references_data` JSONB. |
| 18 | `materials` | Dokumen 03 + **nullable `class_id`** (Konfirmasi 1.3) | Materi pembelajaran (`NULL` = konten umum, non-`NULL` = khusus kelas). |
| 19 | `learning_progress` | Dokumen 03 | Progres belajar Siswa per materi (`UNIQUE(user_id, material_id)`). |
| 20 | `points_transactions` | Dokumen 03 | Buku besar transaksi Eco Points yang hanya boleh dicatat backend. |
| 21 | `quizzes` | Dokumen 03 + **nullable `class_id`** (Konfirmasi 1.3) | Kuis pembelajaran (`NULL` = umum, non-`NULL` = khusus kelas). |
| 22 | `quiz_questions` | Dokumen 03 | Daftar soal kuis (`multiple_choice`, `short_answer`). |
| 23 | `quiz_options` | Dokumen 03 | Pilihan jawaban untuk soal pilihan ganda. |
| 24 | `quiz_attempts` | Dokumen 03 | Percobaan pengerjaan kuis oleh pengguna. |
| 25 | `quiz_answers` | Dokumen 03 + `UNIQUE(attempt_id, question_id)` | Jawaban per soal pada satu percobaan kuis. |
| 26 | `audit_logs` | Dokumen 03 | Jejak audit aktivitas sensitif (tanpa password/token/API key). |

---

## 3. Tabel Tambahan AI, Biometrik, Knowledge Base & Recovery (`002_ai_biometrics_and_knowledge_schema.sql`)

| No | Tabel | Alasan Kebutuhan (Mengacu Dokumen 01, 04 & Konfirmasi 1.4) |
| :--- | :--- | :--- |
| 27 | `access_recovery_requests` | Mendukung `FR-ADM-010` (*Access Recovery*) dengan token sekali pakai ter-hash, masa berlaku, persetujuan aman, dan audit log tanpa menyimpan password plaintext. |
| 28 | `ai_models` | Memenuhi Dokumen 04 Bagian 7.5 (*Model Versioning*): menyimpan nama, versi, arsitektur, versi dataset, konfigurasi training/preprocessing, hasil evaluasi aktual, dan status deployment (`candidate`, `staging`, `active`, `deprecated`, `archived`). |
| 29 | `biometric_consents` | Memenuhi Dokumen 04 Bagian 3.9 (*Privasi & Keamanan Biometrik*): mencatat dasar persetujuan (siswa/orang tua-wali/verifikasi admin), versi kebijakan, serta mekanisme penarikan persetujuan (*withdrawal*). |
| 30 | `face_embeddings` | Memenuhi Dokumen 04 Bagian 3.4: menyimpan template *face embedding* terenkripsi (`embedding_encrypted`), dimensi, versi model enrollment, kualitas gambar, retensi (`expires_at`), dan keterikatan wajib ke `biometric_consents`. |
| 31 | `ecolens_knowledge_base` | Memenuhi Dokumen 04 Bagian 4.10: memisahkan prediksi model dari konten edukatif terverifikasi untuk 6 kelas awal tetap (`cardboard`, `glass`, `metal`, `paper`, `plastic`, `trash`). |
| 32 | `knowledge_documents` | Memenuhi Dokumen 04 Bagian 5.3: katalog sumber pengetahuan RAG lengkap dengan sumber, URL, penerbit, lisensi, versi, dan `validation_status` agar dokumen yang belum divalidasi tidak otomatis dipakai RAG. |
| 33 | `knowledge_chunks` | Memenuhi Dokumen 04 Bagian 5.4: potongan teks hasil chunking beserta vektor `pgvector` (`VECTOR(768)`) dan index HNSW cosine (`idx_kb_chunks_embedding_hnsw`) untuk retrieval cepat. |
| 34 | `ai_feedback` | Memenuhi Dokumen 04 Bagian 7 (*Learning Loop — Human-in-the-Loop*): mencatat koreksi guru/siswa pada Smart Attendance, EcoLens, dan Assistant dengan status review manusia sebelum dapat dijadikan bahan evaluasi model/KB. |

*(Catatan: `schema_migrations` juga dibuat otomatis oleh `database/migrate.php` untuk melacak versi migrasi.)*

---

## 4. Kebijakan Row Level Security (RLS) & Supabase Storage

1. **RLS PostgreSQL (`003_triggers_indexes_and_rls.sql`):**
   - Seluruh hak akses `anon` dan `authenticated` pada schema `public` dicabut (`REVOKE ALL`).
   - Seluruh tabel di schema `public` mengaktifkan `ENABLE ROW LEVEL SECURITY` dengan policy `deny_direct_client_access` (`USING (false) WITH CHECK (false)`) bagi role `anon` dan `authenticated`.
   - Seluruh akses operasional dilakukan oleh **PHP Native REST API** melalui koneksi server-side PDO.
2. **Supabase Storage (`database/setup_storage.php`):**
   - Lima bucket dibuat dengan status **Private (`public: false`)**:
     - `attendance-photos` (maks 5 MB, JPEG/PNG)
     - `ecolens-images` (maks 5 MB, JPEG/PNG)
     - `assignment-files` (maks 10 MB, JPEG/PNG/PDF/DOC/DOCX)
     - `submission-files` (maks 10 MB, JPEG/PNG/PDF/DOC/DOCX)
     - `learning-materials` (maks 10 MB, JPEG/PNG/PDF/DOC/DOCX)
   - Akses file privat hanya dilakukan melalui backend PHP atau *signed URL* berbatas waktu.
