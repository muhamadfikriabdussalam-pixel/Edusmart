# EduSmart REST API Contract — CP-06 (Core Academic Modules)

Melanjutkan [API_CONTRACT_CP04.md](file:///c:/Users/User/Downloads/Edusmart/documentation/API_CONTRACT_CP04.md).

---

## 1. Smart Attendance (`/api/v1/attendance/*`)

- **5 Status Presensi Final:** `present`, `late`, `absent`, `excused`, `sick`.
- **Integrasi Face Recognition AI:** Ditambahkan pada **CP-07**.

| Method | Path | Auth & Hak Akses | Deskripsi |
| :--- | :--- | :--- | :--- |
| `GET` | `/api/v1/attendance/sessions` | Bearer Token (scoped per kelas/role) | Daftar sesi presensi terpaginasi (filter `class_id`, `status`, `date`). |
| `POST` | `/api/v1/attendance/sessions` | Teacher (kelas sendiri) | Membuka sesi presensi (`class_id`, `title`, `attendance_date`). |
| `GET` | `/api/v1/attendance/sessions/{id}` | Bearer Token (kelas terkait) | Detail sesi, daftar siswa aktif kelas + status consent biometrik (untuk Guru), dan catatan presensi sesi. |
| `PATCH` | `/api/v1/attendance/sessions/{id}/close` | Teacher (kelas sendiri) | Menutup sesi presensi. |
| `GET` | `/api/v1/attendance/sessions/{id}/records` | Bearer Token (Guru kelas / Siswa milik sendiri) | Daftar catatan presensi pada sesi. |
| `POST` | `/api/v1/attendance/sessions/{id}/records/manual` | Teacher (kelas sendiri) | Mencatat presensi manual (`student_id`, `attendance_status`, `notes`). Menolak duplikasi (`409`). |
| `PATCH` | `/api/v1/attendance/records/{id}/verify` | Teacher (kelas sendiri) | Memverifikasi/menolak catatan presensi (`verified`/`rejected`, opsional koreksi status). |
| `PATCH` | `/api/v1/attendance/records/{id}` | Teacher (kelas sendiri) | Mengoreksi status/catatan presensi dengan jejak audit. |
| `GET` | `/api/v1/attendance/history` | Bearer Token (`student`: milik sendiri; `teacher`: kelas sendiri) | Riwayat presensi terpaginasi (filter `class_id`, `date`). |
| `GET` | `/api/v1/attendance/consents/me` | Bearer Token | Status persetujuan biometrik terakhir milik pengguna. |
| `POST` | `/api/v1/attendance/consents` | Student / Teacher / Admin | Mencatat persetujuan biometrik (`student`, `parent_guardian`, `admin_verified_paper`). |
| `POST` | `/api/v1/attendance/consents/withdraw` | Student / Teacher / Admin | Menarik persetujuan biometrik dan menonaktifkan template `face_embeddings` aktif. |

---

## 2. Homework & Assessment (`/api/v1/assignments/*` & `/api/v1/submissions/*`)

| Method | Path | Auth & Hak Akses | Deskripsi |
| :--- | :--- | :--- | :--- |
| `GET` | `/api/v1/assignments` | Bearer Token (scoped) | Daftar tugas terpaginasi (`student` hanya melihat `published`/`closed` di kelasnya). |
| `POST` | `/api/v1/assignments` | Teacher (kelas sendiri) | Membuat tugas baru (`draft`/`published`). |
| `GET` | `/api/v1/assignments/{id}` | Bearer Token (scoped) | Detail tugas, lampiran, dan status pengumpulan siswa. |
| `PATCH` | `/api/v1/assignments/{id}` | Teacher (kelas sendiri) | Memperbarui tugas. |
| `PATCH` | `/api/v1/assignments/{id}/publish` | Teacher (kelas sendiri) | Memublikasikan tugas. |
| `PATCH` | `/api/v1/assignments/{id}/close` | Teacher (kelas sendiri) | Menutup tugas. |
| `POST` | `/api/v1/assignments/{id}/files` | Teacher (kelas sendiri) | Mengunggah lampiran ke bucket privat `assignment-files` (validasi MIME nyata & batas ukuran). |
| `GET` | `/api/v1/assignments/{id}/files/{file_id}/url` | Bearer Token (scoped) | Menghasilkan *signed URL* berjangka 300 detik untuk lampiran tugas. |
| `POST` | `/api/v1/assignments/{id}/submissions` | Student (anggota aktif kelas) | Mengumpulkan tugas (atau mengulang pengumpulan jika berstatus `returned` + `allow_resubmission = true` dengan arsip ke `submission_revisions`). |
| `GET` | `/api/v1/assignments/{id}/submissions` | Teacher (kelas sendiri) / Admin | Daftar pengumpulan siswa untuk tugas tersebut. |
| `GET` | `/api/v1/submissions/{id}` | Student pemilik / Teacher kelas / Admin | Detail pengumpulan, berkas, riwayat revisi, nilai, dan feedback. |
| `POST` | `/api/v1/submissions/{id}/files` | Student pemilik | Mengunggah berkas jawaban ke bucket privat `submission-files` (maks 5 berkas, validasi MIME & ukuran). |
| `GET` | `/api/v1/submissions/{id}/files/{file_id}/url` | Student pemilik / Teacher kelas / Admin | Menghasilkan *signed URL* berjangka 300 detik untuk berkas jawaban. |
| `POST` | `/api/v1/submissions/{id}/grade` | Teacher (kelas sendiri) | Memberikan nilai (`0 <= score <= max_score`) dan mengubah `assessment_status = graded`. |
| `POST` | `/api/v1/submissions/{id}/feedback` | Teacher (kelas sendiri) | Memberikan umpan balik (`feedback_text`). |
| `POST` | `/api/v1/submissions/{id}/return` | Teacher (kelas sendiri) | Mengembalikan tugas (`status = returned`, `assessment_status = returned`, `allow_resubmission`). |
| `GET` | `/api/v1/submissions/{id}/result` | Student pemilik / Teacher kelas / Admin | Melihat hasil penilaian, feedback, dan riwayat revisi. |

---

## 3. Learning Center & Progress (`/api/v1/materials/*`, `/api/v1/learning/progress/*`)

| Method | Path | Auth & Hak Akses | Deskripsi |
| :--- | :--- | :--- | :--- |
| `GET` | `/api/v1/materials` | Bearer Token | Daftar materi (`student` hanya melihat `published` dengan `class_id IS NULL` atau kelas terdaftar). |
| `POST` | `/api/v1/materials` | Teacher / Admin | Membuat materi (`class_id` opsional; non-NULL divalidasi keanggotaan kelas Guru). |
| `GET` | `/api/v1/materials/{id}` | Bearer Token (scoped) | Detail materi. |
| `PATCH` | `/api/v1/materials/{id}` | Teacher pemilik/kelas / Admin | Memperbarui materi. |
| `POST` | `/api/v1/materials/{id}/publish` | Teacher pemilik/kelas / Admin | Memublikasikan materi. |
| `POST` | `/api/v1/materials/{id}/file` | Teacher pemilik/kelas / Admin | Mengunggah berkas materi ke bucket privat `learning-materials`. |
| `GET` | `/api/v1/materials/{id}/file/url` | Bearer Token (scoped) | Signed URL 300 detik untuk berkas materi. |
| `GET` | `/api/v1/learning/progress` | Bearer Token | Riwayat progres belajar milik pengguna. |
| `POST` | `/api/v1/learning/progress` | Bearer Token | Mencatat/memperbarui progres (`not_started`, `in_progress`, `completed`). Siswa mendapat +10 Eco Points sekali saat pertama `completed`. |
| `PATCH` | `/api/v1/learning/progress/{id}` | Bearer Token (pemilik) | Memperbarui progres belajar berdasarkan ID progres. |

---

## 4. Quiz & Eco Points (`/api/v1/quizzes/*`, `/api/v1/quiz-attempts/*`, `/api/v1/points/*`)

| Method | Path | Auth & Hak Akses | Deskripsi |
| :--- | :--- | :--- | :--- |
| `GET` | `/api/v1/quizzes` | Bearer Token | Daftar kuis (`student` hanya melihat `published` umum atau kelasnya). |
| `POST` | `/api/v1/quizzes` | Teacher / Admin | Membuat kuis beserta soal dan opsi jawaban (`class_id` nullable). |
| `GET` | `/api/v1/quizzes/{id}` | Bearer Token (scoped) | Detail kuis & soal (`is_correct` disembunyikan otomatis untuk role `student`). |
| `POST` | `/api/v1/quizzes/{id}/publish` | Teacher pemilik/kelas / Admin | Memublikasikan kuis. |
| `POST` | `/api/v1/quizzes/{id}/attempts` | Student (memiliki akses kuis) | Memulai percobaan kuis baru. |
| `POST` | `/api/v1/quiz-attempts/{id}/answers` | Student (pemilik percobaan) | Menyimpan jawaban per pertanyaan sebelum submit. |
| `POST` | `/api/v1/quiz-attempts/{id}/submit` | Student (pemilik percobaan) | Menyelesaikan kuis, menghitung skor di backend, dan mencatat poin tervalidasi ke `points_transactions` sekali saja. |
| `GET` | `/api/v1/points/balance` | Bearer Token | Mengambil total saldo Eco Points pengguna saat ini. |
| `GET` | `/api/v1/points/history` | Bearer Token | Riwayat transaksi poin terpaginasi. |
