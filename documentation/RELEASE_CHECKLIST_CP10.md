# EduSmart — Release Readiness Checklist (Phase 10 / CP-10)

Dokumen ini merupakan checklist kelulusan akhir **Phase 10 — Release Preparation (CP-10)** berdasarkan Dokumen 06 Bagian 8.

---

## 1. Status Kesiapan Komponen Utama

| Area Rilis | Status | Bukti / Catatan Teknis |
| :--- | :---: | :--- |
| **Konfigurasi Environment & Template** | **Siap** | `.gitignore` melindungi semua `.env`, `database/backups/`, bobot `.pt`/`.onnx`, dataset, dan build artifacts. `.env.example` root, `backend/`, `admin_dashboard/`, dan `ai_service/` selaras (`gemini-3.5-flash-lite`, `gemini-embedding-001`, FaceNet `0.60`/`0.50`). |
| **Database Supabase PostgreSQL** | **Siap** | 3 migrasi idempoten (`34` tabel, `pgcrypto`, `pgvector` HNSW `768`, trigger, RLS) aktif; `database/backups/` bebas data uji sementara (`users: 0` saat snapshot bersih). |
| **Supabase Storage Privat** | **Siap** | 5 bucket privat (`attendance-photos`, `ecolens-images`, `assignment-files`, `submission-files`, `learning-materials`) dengan `public=false` dan akses Signed URL via PHP API. |
| **PHP Native REST API (`backend/`)** | **Siap** | Lint bersih; seluruh endpoint auth, RBAC, akademik, storage, dan AI orkestrasi teruji (`PHPUnit` + live HTTP E2E). |
| **Admin Web Dashboard (`admin_dashboard/`)** | **Siap** | Session HTTP server-side, CSRF (`csrfField()`), proteksi XSS, non-admin block, monitoring AI, dan CSV export terverifikasi live (`HTTP 200`). Rekomendasi produksi: Nginx + PHP-FPM dengan pembatasan akses folder internal (`DEPLOYMENT_GUIDE.md`). |
| **Python AI Service (`ai_service/`)** | **Siap** | EcoLens `MobileNetV2` (`91.03%` acc, `0.8968` F1), Smart Attendance `YuNet + FaceNet` (`1.0000` acc LFW, uji cahaya/blur tersedia), RAG `gemini-3.5-flash-lite` + `pgvector` (`100%` hit rate & `100%` OOD rejection). |
| **Android Release Build (`mobile_app/`)** | **Terbangun** | `flutter build apk --release --dart-define=API_BASE_URL=...` berhasil (`mobile_app/build/app/outputs/flutter-apk/app-release.apk`, `50.1 MB`). `AndroidManifest.xml` sudah menyertakan izin `INTERNET`. *Catatan:* `build.gradle.kts` masih menggunakan `signingConfig = debug` sampai keystore rilis pemilik proyek dikonfigurasi. |
| **Prosedur Backup & Pemulihan** | **Siap** | [backup_export.php](file:///c:/Users/User/Downloads/Edusmart/database/backup_export.php) terverifikasi live mengekspor `33` tabel dalam mode `REPEATABLE READ READ ONLY`; panduan `pg_dump`/`pg_restore` & PITR Supabase terdokumentasi di [DEPLOYMENT_GUIDE.md](file:///c:/Users/User/Downloads/Edusmart/documentation/DEPLOYMENT_GUIDE.md). |
| **Dokumentasi Penggunaan & API** | **Tersedia** | [README.md](file:///c:/Users/User/Downloads/Edusmart/README.md), [DEPLOYMENT_GUIDE.md](file:///c:/Users/User/Downloads/Edusmart/documentation/DEPLOYMENT_GUIDE.md), [USER_GUIDE.md](file:///c:/Users/User/Downloads/Edusmart/documentation/USER_GUIDE.md), kontrak API CP-03/04/06/07, [AI_DATASET_AND_EVALUATION.md](file:///c:/Users/User/Downloads/Edusmart/documentation/AI_DATASET_AND_EVALUATION.md), [QA_REPORT_CP09.md](file:///c:/Users/User/Downloads/Edusmart/documentation/QA_REPORT_CP09.md). |

---

## 2. Langkah Wajib Pemilik Proyek Sebelum Go-Live ke Pengguna Nyata

Sesuai Dokumen 06 poin 8 ("*Rilis ke pengguna nyata hanya dilakukan setelah persetujuan dan kesiapan operasional dipastikan*") dan [TECHNICAL_DECISION_LOG.md](file:///c:/Users/User/Downloads/Edusmart/documentation/TECHNICAL_DECISION_LOG.md):

1. **Provisioning Admin Pertama di Lingkungan Target:** Jalankan `php database/seeds/seed_admin.php --email="..." --name="..."` lalu segera login dan ganti password awal.
2. **Release Signing Keystore Android:** Buat `key.properties` dan keystore produksi untuk menggantikan `signingConfigs.getByName("debug")` pada [build.gradle.kts](file:///c:/Users/User/Downloads/Edusmart/mobile_app/android/app/build.gradle.kts), lalu rebuild APK/AAB dengan URL API HTTPS produksi.
3. **Hosting, TLS, & Secret Rotasi Produksi:** Setel `APP_ENV=production`, `APP_DEBUG=false`, secret baru (`SESSION_SECRET`, `AI_SERVICE_INTERNAL_TOKEN`), HTTPS, dan PHP-FPM/Nginx sesuai [DEPLOYMENT_GUIDE.md](file:///c:/Users/User/Downloads/Edusmart/documentation/DEPLOYMENT_GUIDE.md) (`OD-10`).
4. **Kebijakan Final Privasi & UAT (`OD-04`, `OD-09`):** Kunci kebijakan retensi foto/biometrik final dan lakukan sesi UAT langsung dengan Guru & Siswa serta audit visual terhadap aset Google AI Studio sebelum roll-out penuh ke siswa sungguhan.
