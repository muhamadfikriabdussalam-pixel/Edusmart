# EduSmart — Panduan Deployment, Konfigurasi Produksi, & Backup/Restore

Dokumen ini menjelaskan standar kesiapan deployment **CP-10 (Release Preparation)** untuk seluruh komponen EduSmart: **Supabase PostgreSQL & Storage**, **PHP Native REST API**, **Admin Web Dashboard**, **Python AI Service**, dan **Flutter Android App**.

---

## 1. Keamanan Environment Variable & Konfigurasi Produksi

1. Pastikan file `.env` **tidak pernah** masuk ke repository Git (dilindungi [.gitignore](file:///c:/Users/User/Downloads/Edusmart/.gitignore)).
2. Pada **produksi**:
   - Set `APP_ENV=production` dan `APP_DEBUG=false` di `backend/.env` dan `admin_dashboard/.env`.
   - Ganti `SESSION_SECRET` dengan secret random minimal 64 karakter hex (`php -r "echo bin2hex(random_bytes(32));"`).
   - Ganti `AI_SERVICE_INTERNAL_TOKEN` dengan token acak kuat yang identik di `backend/.env` dan `ai_service/.env`.
   - Batasi `CORS_ALLOWED_ORIGINS` hanya ke domain Web Admin produksi (`https://admin.sekolah.sch.id`).
   - Pastikan **HTTPS/TLS** aktif pada reverse proxy (Nginx/Caddy) untuk PHP API dan Web Admin, serta `cookie_secure` otomatis aktif (`HTTPS=on`).
   - **Dilarang** menempatkan `SUPABASE_SERVICE_ROLE_KEY`, `DB_PASSWORD`, `GEMINI_API_KEY`, atau `AI_SERVICE_INTERNAL_TOKEN` di `admin_dashboard/` (browser) maupun `mobile_app/` (APK Flutter).

---

## 2. Database & Supabase Storage

1. **Migrasi Idempoten:**
   ```powershell
   php database/migrate.php
   ```
   Memastikan 34 tabel, ekstensi `pgcrypto` & `vector`, trigger, HNSW index, dan Row-Level Security (RLS) aktif.
2. **Bucket Privat Storage:**
   ```powershell
   php database/setup_storage.php
   ```
   Memverifikasi 5 bucket privat (`attendance-photos`, `ecolens-images`, `assignment-files`, `submission-files`, `learning-materials`) dengan `public=false`. Seluruh akses file dilakukan via Signed URL berbatas waktu melalui PHP REST API.
3. **Bootstrap Admin Pertama (Sekali Pakai):**
   ```powershell
   php database/seeds/seed_admin.php --email="admin@sekolah.sch.id" --name="Administrator Sekolah"
   ```
   Akun dibuat dengan password acak sekali pakai dan `must_change_password = TRUE`.
4. **Seed Knowledge Base & Model Registry:**
   ```powershell
   php database/seeds/seed_ai_knowledge.php
   .\ai_service\.venv\Scripts\python.exe ai_service/training/index_kb_seed.py
   .\ai_service\.venv\Scripts\python.exe ai_service/training/register_ai_models.py
   ```

---

## 3. Deployment Backend REST API & Admin Web Dashboard

### Rekomendasi Produksi (Nginx + PHP-FPM)
- **PHP Backend REST API (`backend/public/`):** Arahkan `root` Nginx ke `/var/www/edusmart/backend/public` dan teruskan seluruh URI ke `index.php` via `try_files $uri /index.php?$query_string;`. Pastikan `.env` berada di luar web root (`backend/.env`, bukan `backend/public/`).
- **Admin Web Dashboard (`admin_dashboard/`):** Arahkan `root` ke `/var/www/edusmart/admin_dashboard` dan **blokir akses HTTP langsung** ke `.env*`, `config/`, `services/`, `pages/`, `components/`, serta `.git/` pada konfigurasi virtual host Nginx/Apache:
  ```nginx
  location ~* ^/(\.env|config/|services/|pages/|components/) {
      deny all;
      return 403;
  }
  ```
- **Rekomendasi Performa:** Gunakan **PHP-FPM** dengan jumlah worker memadai (menggantikan dev server `php -S`) dan pertimbangkan PgBouncer / persistent connection pada host yang sama agar overhead handshake TLS ke Supabase berkurang.

---

## 4. Deployment Python AI Service (`ai_service/`)

1. Siapkan virtual environment (`ai_service/.venv`), instal `ai_service/requirements.txt`, dan pastikan bobot model berada di `ai_service/models/`:
   - `ecolens_mobilenetv2.pt`
   - `facenet_vggface2.pt`
   - `face_detection_yunet_2023mar.onnx`
2. Jalankan service internal hanya pada interface privat (`127.0.0.1:8001` atau private VPC subnet) agar tidak terekspos langsung ke publik tanpa `X-Internal-Token`:
   ```bash
   uvicorn app.main:app --host 127.0.0.1 --port 8001 --workers 2
   ```
3. Verifikasi `GET http://127.0.0.1:8001/health` mengembalikan `ecolens_model_ready: true` dan `gemini_configured: true`.

---

## 5. Build Release Aplikasi Android (`mobile_app/`)

1. Pastikan [AndroidManifest.xml](file:///c:/Users/User/Downloads/Edusmart/mobile_app/android/app/src/main/AndroidManifest.xml) memuat `<uses-permission android:name="android.permission.INTERNET" />`.
2. Untuk distribusi produksi Play Store / sekolah, konfigurasikan release keystore (`key.properties`) di `mobile_app/android/` sesuai standar Android Signing sebelum mendistribusikan APK/AAB ke pengguna nyata.
3. Bangun APK rilis menunjuk ke base URL API produksi HTTPS:
   ```powershell
   cd mobile_app
   flutter build apk --release --dart-define=API_BASE_URL=https://api.sekolah.sch.id/api/v1
   ```
   Output APK berada di `mobile_app/build/app/outputs/flutter-apk/app-release.apk`.

---

## 6. Prosedur Backup & Pemulihan Data

1. **Backup Otomatis Supabase (Utama untuk Produksi):** Aktifkan daily scheduled backup / Point-in-Time Recovery (PITR) pada project Supabase.
2. **Backup SQL Lengkap via `pg_dump` (jika PostgreSQL client terpasang di server):**
   ```bash
   pg_dump "$DB_DSN" --format=custom --no-owner --no-privileges -f edusmart_$(date +%Y%m%d).dump
   ```
   Restore ke database baru:
   ```bash
   pg_restore --no-owner --no-privileges -d "$TARGET_DB_DSN" edusmart_YYYYMMDD.dump
   ```
3. **Backup Logis Portabel Lintas Platform ([backup_export.php](file:///c:/Users/User/Downloads/Edusmart/database/backup_export.php)):**
   ```powershell
   php database/backup_export.php
   ```
   Skrip mengekspor snapshot konsisten (`REPEATABLE READ READ ONLY`) dalam format JSON ke `database/backups/edusmart_backup_<timestamp>.json` (folder `database/backups/` di-ignore Git) sambil menyingkirkan hash password/token sesi sensitif.
4. **Backup Storage:** Gunakan replikasi/ekspor berkala bucket privat Supabase Storage secara server-side menggunakan Service Role Key.
