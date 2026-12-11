# EduSmart — Hybrid Academic + AI Platform

EduSmart adalah platform pembelajaran digital terintegrasi untuk **Admin Sekolah**, **Guru**, dan **Siswa**, yang menggabungkan manajemen akademik, presensi cerdas (*Smart Attendance*), klasifikasi sampah (*EcoLens AI*), dan asisten pembelajaran berbasis RAG (*AI Knowledge Assistant*).

---

## Arsitektur Singkat

- **Aplikasi Android (`mobile_app/`):** Flutter + Dart untuk Guru dan Siswa (berkomunikasi hanya melalui PHP REST API).
- **Admin Web Dashboard (`admin_dashboard/`):** PHP + HTML + CSS + JavaScript dengan sesi PHP server-side (tanpa token/secret di `localStorage`).
- **Backend API (`backend/`):** PHP Native REST API (`/api/v1`) sebagai pusat tunggal autentikasi, RBAC, validasi bisnis, akses PostgreSQL (PDO), Supabase Storage, dan orkestrasi layanan AI.
- **Layanan AI (`ai_service/`):** Python service untuk *Smart Attendance* (Face Recognition), *EcoLens AI* (Waste Classification), dan *AI Knowledge Assistant* (RAG).
- **Database & Storage (`database/`):** Supabase PostgreSQL + Supabase Storage (bucket privat).

---

## Prasyarat Lingkungan

- Windows 11 64-bit / Linux / macOS
- PHP >= 8.2 (teruji pada 8.5.3 dengan ekstensi `pdo_pgsql`, `pgsql`, `openssl`, `curl`, `mbstring`, `fileinfo`)
- Composer >= 2.x
- Flutter SDK >= 3.x & Dart >= 3.x (Android SDK untuk build Android)
- Python >= 3.11 (catatan: cek kompatibilitas library ML pada Python 3.14)
- Git

---

## Struktur Direktori

```text
Edusmart/
├── mobile_app/          # Aplikasi Flutter (Guru & Siswa)
├── backend/             # PHP Native REST API
├── admin_dashboard/     # Web Dashboard Admin (PHP + HTML/CSS/JS)
├── ai_service/          # Python AI Service (FastAPI + ML/RAG modules)
├── database/            # Migrations, seeds, schema docs
├── documentation/       # Technical Decision Log & dokumentasi modul
├── testing/             # Unit, integration, dan API test suites
├── Kumpulan Wordnya/    # 6 dokumen spesifikasi sumber utama
├── .env.example         # Template konfigurasi environment
└── .gitignore
```

---

## Persiapan Awal & Menjalankan Komponen (Development)

### 1. Konfigurasi Environment
Salin `.env.example` ke masing-masing modul yang membutuhkan (`.env` tidak di-commit ke Git):
- `backend/.env.example` → `backend/.env`
- `admin_dashboard/.env.example` → `admin_dashboard/.env`
- `ai_service/.env.example` → `ai_service/.env`

### 2. PHP Native REST API (`backend/`)
```powershell
cd backend
composer install
copy .env.example .env
php -S 127.0.0.1:8000 -t public
```
Uji health endpoint: `GET http://127.0.0.1:8000/api/v1/health`

### 3. Admin Web Dashboard (`admin_dashboard/`)
```powershell
cd admin_dashboard
copy .env.example .env
php -S 127.0.0.1:8080 -t public
```
Buka di browser: `http://127.0.0.1:8080`

### 4. Python AI Service (`ai_service/`)
```powershell
cd ai_service
python -m venv .venv
.\.venv\Scripts\Activate.ps1
pip install -r requirements.txt
copy .env.example .env
uvicorn app.main:app --host 127.0.0.1 --port 8001 --reload
```
Uji health endpoint: `GET http://127.0.0.1:8001/health`

### 5. Flutter Android App (`mobile_app/`)
```powershell
cd mobile_app
flutter pub get
flutter analyze
flutter test
flutter run --dart-define=API_BASE_URL=http://10.0.2.2:8000/api/v1
```
*(Gunakan `10.0.2.2` pada Android Emulator untuk mengakses `127.0.0.1` host.)*
