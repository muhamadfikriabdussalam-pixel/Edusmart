# EduSmart REST API Contract — CP-07 (AI Modules & Governance)

Melanjutkan [API_CONTRACT_CP06.md](file:///c:/Users/User/Downloads/Edusmart/documentation/API_CONTRACT_CP06.md).

---

## 1. Smart Attendance Face Recognition (`/api/v1/attendance/*`)

| Method | Path | Auth & Hak Akses | Deskripsi |
| :--- | :--- | :--- | :--- |
| `GET` | `/api/v1/attendance/face/embeddings/me` | Bearer Token | Melihat metadata template wajah milik pengguna (tanpa vektor terenkripsi). |
| `POST` | `/api/v1/attendance/face/enroll` | Student (milik sendiri) / Teacher / Admin | Mendaftarkan template wajah terenkripsi AES-256-GCM **hanya jika** siswa memiliki `biometric_consents` berstatus `granted`. |
| `POST` | `/api/v1/attendance/sessions/{id}/recognize` | Teacher (kelas sesi terkait) | Mengirim frame wajah ke layanan AI Python untuk dicocokkan terhadap siswa kelas berpersetujuan aktif. Mengembalikan kandidat + skor + `requires_teacher_verification = true` tanpa menyimpan otomatis. |
| `POST` | `/api/v1/attendance/sessions/{id}/records/face-confirm` | Teacher (kelas sesi terkait) | Menyimpan catatan presensi (`attendance_method = face`, `verification_status = verified`) setelah dikonfirmasi/dikoreksi Guru. |

---

## 2. EcoLens AI (`/api/v1/ecolens/*`)

| Method | Path | Auth & Hak Akses | Deskripsi |
| :--- | :--- | :--- | :--- |
| `POST` | `/api/v1/ecolens/analyze` | Bearer Token | Validasi MIME nyata & batas ukuran, unggah ke bucket privat `ecolens-images`, klasifikasi 6 kelas via Python AI Service, pengayaan `ecolens_knowledge_base` (jika confidence memadai), simpan `ecolens_history`. |
| `GET` | `/api/v1/ecolens/history` | Bearer Token | Daftar riwayat pemindaian EcoLens milik pengguna terpaginasi. |
| `GET` | `/api/v1/ecolens/history/{id}` | Bearer Token (pemilik / Admin) | Detail hasil pemindaian EcoLens. |
| `GET` | `/api/v1/ecolens/history/{id}/image-url` | Bearer Token (pemilik / Admin) | Signed URL berjangka 300 detik untuk gambar EcoLens milik sendiri. |
| `GET` | `/api/v1/ecolens/knowledge-base` | Bearer Token | Daftar 6 kategori `ecolens_knowledge_base` terpublikasi. |

---

## 3. AI Knowledge Assistant (`/api/v1/assistant/*`)

| Method | Path | Auth & Hak Akses | Deskripsi |
| :--- | :--- | :--- | :--- |
| `GET` | `/api/v1/assistant/conversations` | Bearer Token | Daftar percakapan milik pengguna saat ini (terisolasi per akun). |
| `POST` | `/api/v1/assistant/conversations` | Bearer Token | Membuat percakapan baru (`title`, opsional `related_ecolens_id` milik sendiri). |
| `GET` | `/api/v1/assistant/conversations/{id}` | Bearer Token (pemilik saja) | Mengambil riwayat pesan percakapan; pengguna lain (termasuk Admin) ditolak (`403`). |
| `POST` | `/api/v1/assistant/conversations/{id}/messages` | Bearer Token (pemilik saja) | Mengirim pertanyaan ke pipeline RAG (`pgvector` + multi-provider LLM), menyimpan pesan pengguna dan jawaban beralasan/berreferensi. |

---

## 4. Learning Loop, Knowledge Base Governance, & Model Registry

| Method | Path | Auth & Hak Akses | Deskripsi |
| :--- | :--- | :--- | :--- |
| `POST` | `/api/v1/ai-feedback` | Bearer Token | Mencatat koreksi/laporan output AI (`smart_attendance`, `ecolens`, `knowledge_assistant`). |
| `GET` | `/api/v1/ai-feedback` | Bearer Token (Admin: semua; non-Admin: milik sendiri) | Melihat daftar feedback AI terpaginasi. |
| `PATCH` | `/api/v1/ai-feedback/{id}/review` | Admin | Meninjau dan menyetujui/menolak feedback (`approved`, `rejected`, `applied`) dengan jejak audit. |
| `GET` | `/api/v1/knowledge-documents` | Bearer Token (Admin: semua; non-Admin: `approved`) | Daftar dokumen sumber Knowledge Base beserta jumlah chunk terindeks. |
| `POST` | `/api/v1/knowledge-documents` | Admin | Menambahkan dokumen sumber Knowledge Base beserta sumber & lisensi (awal berstatus `pending`). |
| `PATCH` | `/api/v1/knowledge-documents/{id}/status` | Admin | Menyetujui/menolak/mengarsipkan dokumen KB (`approved`/`rejected`/`archived`). |
| `POST` | `/api/v1/knowledge-documents/{id}/index` | Admin | Memicu pemecahan chunk & indexing embedding `pgvector` pada dokumen berstatus `approved`. |
| `GET` | `/api/v1/ai-models` | Admin | Daftar versi model AI (`ai_models`). |
| `POST` | `/api/v1/ai-models` | Admin | Mendaftarkan versi model baru beserta metrik evaluasi aktual (`candidate`/`staging`). |
| `PATCH` | `/api/v1/ai-models/{id}/status` | Admin | Mempromosikan/menonaktifkan status deployment model (`candidate`, `staging`, `active`, `deprecated`, `archived`). |
