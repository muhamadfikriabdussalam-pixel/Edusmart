# Technical Decision Log & Open Decisions — EduSmart

Dokumen ini mencatat keputusan arsitektur yang telah dikunci, resolusi konflik spesifikasi yang telah disetujui, serta *Open Decisions* yang masih menunggu pengujian atau konfirmasi lanjutan.

---

## 1. Locked Decisions (Sumber: Dokumen 01–06)

| ID | Keputusan | Status |
| :--- | :--- | :--- |
| LD-01 | Flutter + Dart untuk aplikasi Android Guru dan Siswa | Locked |
| LD-02 | PHP Native untuk REST API (tanpa Laravel) | Locked |
| LD-03 | PHP Native + HTML/CSS/JS untuk Admin Web Dashboard | Locked |
| LD-04 | Supabase PostgreSQL untuk database utama (tanpa MySQL/Firebase) | Locked |
| LD-05 | Supabase Storage untuk penyimpanan file privat | Locked |
| LD-06 | Python dan/atau API AI eksternal untuk layanan AI | Locked |
| LD-07 | Flutter tidak mengakses database atau Storage key secara langsung | Locked |
| LD-08 | Role ditetapkan melalui Admin Preregistration → Auto Role Assignment | Locked |
| LD-09 | Presensi manual dan verifikasi guru wajib tersedia pada Smart Attendance | Locked |
| LD-10 | Pengembangan bertahap mengikuti 10 Fase & Checkpoint (`CP-01` s.d. `CP-10`) | Locked |
| LD-11 | Android untuk Guru & Siswa; Web untuk Admin | Locked |
| LD-12 | Mockup Google AI Studio dijadikan referensi awal untuk redesign & penyatuan | Locked |

---

## 2. Resolusi Konflik Spesifikasi (Disetujui pada Persetujuan CP-01)

| ID | Topik | Keputusan Final | Catatan |
| :--- | :--- | :--- | :--- |
| TD-01 | Status Presensi | 5 status: `present`, `late`, `absent`, `excused`, `sick` | Menyelaraskan PRD (`sick`) dan DB Spec (`late`). |
| TD-02 | Status Tugas & Pengumpulan | Dipisah menjadi 3 entitas status:<br>- **Assignment:** `draft`, `published`, `closed`<br>- **Submission:** `submitted`, `late`, `returned`<br>- **Assessment:** `pending_review`, `reviewed`, `graded`, `returned` | Aturan resubmission & riwayat wajib dirancang eksplisit di CP-02/CP-03. |
| TD-03 | Relasi Materi & Kuis dengan Kelas | Tambah kolom nullable `class_id` pada tabel `materials` dan `quizzes` | `NULL` = konten umum sesuai kewenangan; non-NULL = khusus kelas terkait dengan validasi backend. |
| TD-04 | Tabel Tambahan Database | Menambahkan tabel terstruktur untuk Biometric Consent & Face Enrollment, Face Embeddings, Knowledge Base & Chunks, EcoLens KB, AI Feedback, dan AI Model Registry | Dirancang detail dengan relasi, constraint, index, dan RLS pada CP-02. |
| TD-05 | Endpoint Tambahan | Melengkapi kontrak endpoint Admin Dashboard & Monitoring, Laporan, Audit Logs, Face Enrollment, KB Management, AI Feedback, dan Model Registry | Didokumentasikan dan diimplementasikan pada CP-02/CP-03/CP-04/CP-07. |
| TD-06 | Arsitektur Admin Web | PHP server-side session berkomunikasi server-side ke REST API / service layer | Dilarang simpan token/secret di `localStorage`; wajib CSRF, session security, XSS protection. |
| TD-07 | Akun Admin Pertama & Access Recovery | Seed/CLI script aman tanpa password default permanen; wajib ganti password saat login pertama; reset tercatat di `audit_logs` | Jangan log password atau token pemulihan. |

---

## 3. Open Decisions (Belum Dikunci — Menunggu Pengujian / Konfirmasi)

| ID | Topik | Status | Keterangan / Rencana Penetapan |
| :--- | :--- | :--- | :--- |
| OD-01 | Kredensial Project Supabase & AI | Terkonfigurasi Lokal (Dev) | `backend/.env` dan `ai_service/.env` telah dikonfigurasi secara lokal (di-ignore Git) ke Supabase Session Pooler, `SUPABASE_URL`, token internal AI service, dan `GEMINI_API_KEY`. |
| OD-02 | Masa Berlaku Token & Rotasi | Rekomendasi Awal | Access token 15 menit, Refresh token 7 hari dengan rotasi & pencabutan sesi di `auth_sessions`. |
| OD-03 | Batas Ukuran & Jumlah File Upload | Rekomendasi Awal (Konfigurasi Terpusat) | Rekomendasi awal: Gambar (EcoLens/Attendance) max 5 MB; Dokumen tugas/materi max 10 MB; max 5 file per submission. Wajib dikonfigurasi lewat config/env, bukan hardcoded. |
| OD-04 | Kebijakan Retensi Data & Biometrik | Belum Dikunci | Masa retensi foto presensi, gambar EcoLens, dan data biometrik dibuat configurable; menunggu kebijakan privasi final. |
| OD-05 | Model Face Recognition (Smart Attendance) | Ditetapkan pasca Evaluasi (CP-07) | **FaceNet (`InceptionResnetV1` VGGFace2)** terpilih atas **ArcFace (`w600k_mbf.onnx`)** berdasarkan uji LFW aktual (Acc `1.0000`, TAR `1.0000`, FAR `0.0000` vs Acc `0.7500`, FAR `0.0833`; threshold `match >= 0.60`, `uncertain >= 0.50`). Detail di `documentation/AI_DATASET_AND_EVALUATION.md`. |
| OD-06 | Dataset & Model EcoLens AI | Ditetapkan & Terevaluasi (CP-07) | Dataset **TrashNet (`MIT License`)** (`2.524` gambar terdeduplikasi, 6 kelas terkunci, split 70:15:15). Model **MobileNetV2 Transfer Learning** mencapai test accuracy **91.03%** & Macro-F1 **0.8968** (`threshold = 0.55`). |
| OD-07 | LLM Provider & Vector Retrieval (`Knowledge Assistant`) | `pgvector` + Live Gemini Terverifikasi (CP-07) | `pgvector` HNSW `VECTOR(768)` + `gemini-embedding-001` + `gemini-3.5-flash-lite` aktif & teruji **live 40-question eval** (`in_kb_hit_rate 100.0%` [35/35], `OOD rejection 100.0%` [5/5], avg latency `4416.69 ms`). Multi-provider via env tetap mendukung `ExtractiveFallbackLLMProvider` untuk degradasi aman. |
| OD-08 | Kompatibilitas Library ML di Python 3.14 | Terverifikasi Lulus (CP-07) | `torch 2.15.0`, `torchvision 0.29.2`, `onnxruntime 1.32.0`, `opencv-python-headless 5.1.0.95` (YuNet), `scikit-learn 1.10.0`, `psycopg 3.3.10`, `google-genai 3.9.0` berjalan stabil di Python 3.14.0. |
| OD-09 | Aset Mockup UI/UX Google AI Studio | Menunggu Aset | Link Google AI Studio belum diaudit secara visual karena ekspor/screenshot desain belum tersedia di workspace. Nilai HEX & font final dikunci setelah audit aset (sebelum CP-05/UI final). |
| OD-10 | Kebijakan Layanan Berbayar & Hosting | Menunggu Persetujuan | Tidak mengaktifkan layanan berbayar/cloud berbiaya tanpa persetujuan pemilik proyek. |
