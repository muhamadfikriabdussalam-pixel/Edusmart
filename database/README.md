# EduSmart Database Directory

Direktori ini berisi skrip migrasi, setup Storage privat, seed aman, dan dokumentasi skema untuk **Supabase PostgreSQL**.

## Struktur
- `migrations/`: File migrasi SQL berurutan (`001_initial_core_schema.sql`, `002_ai_biometrics_and_knowledge_schema.sql`, `003_triggers_indexes_and_rls.sql`).
- `migrate.php`: Runner migrasi idempoten berbasis tabel pelacak `schema_migrations`.
- `setup_storage.php`: Script idempoten untuk membuat 5 bucket privat Supabase Storage.
- `seeds/seed_admin.php`: CLI seed aman untuk membuat akun Admin pertama dengan password sementara acak dan wajib ganti saat login pertama.
- `schema/SCHEMA_DOCUMENTATION.md`: Dokumentasi lengkap 34 tabel, relasi, constraint, index, RLS, dan bucket Storage.

## Cara Menjalankan
```powershell
php database/migrate.php
php database/setup_storage.php
php database/seeds/seed_admin.php --email="admin@sekolah.sch.id" --name="Administrator"
```
