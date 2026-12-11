# EduSmart — Quality Assurance & Testing Report (Phase 09 / CP-09)

Dokumen ini merangkum seluruh hasil pengujian **Phase 09 (CP-09 — Testing & Quality Assurance)** berdasarkan metrik aktual yang dieksekusi pada sistem EduSmart.

---

## 1. Ringkasan Eksekusi Pengujian (A–E)

| Kategori (Dokumen 06) | Suite / Artefak Pengujian | Cakupan Utama | Hasil Aktual |
| :--- | :--- | :--- | :--- |
| **A. Unit Testing** | [EnvironmentConfigTest.php](file:///c:/Users/User/Downloads/Edusmart/testing/api/EnvironmentConfigTest.php), [UploadValidatorTest.php](file:///c:/Users/User/Downloads/Edusmart/testing/api/UploadValidatorTest.php), [test_ai_modules.py](file:///c:/Users/User/Downloads/Edusmart/ai_service/tests/test_ai_modules.py), [test_health.py](file:///c:/Users/User/Downloads/Edusmart/ai_service/tests/test_health.py) | Config defaults, PostgreSQL PDO DSN, file MIME/size validation, preprocessing & chunker, offline abstention & citations, YuNet rejection on blank image | Lulus (`pytest`: **8 passed**; PHPUnit & Flutter pass) |
| **B. Integration Testing** | [run_cp08_e2e.py](file:///c:/Users/User/Downloads/Edusmart/testing/integration/run_cp08_e2e.py), [DatabaseSchemaAndCrudTest.php](file:///c:/Users/User/Downloads/Edusmart/testing/database/DatabaseSchemaAndCrudTest.php), [AdminWebSecurityTest.php](file:///c:/Users/User/Downloads/Edusmart/testing/integration/AdminWebSecurityTest.php) | Live 3-server HTTP (`uvicorn` + PHP REST API + Admin Web) ↔ Supabase PostgreSQL (`pgvector`) & Supabase Storage (`signed_url`) ↔ MobileNetV2, FaceNet, Gemini 3.5 Flash Lite | **8 / 8 skenario live E2E lulus** |
| **C. Functional Testing** | [AuthAndRbacTest.php](file:///c:/Users/User/Downloads/Edusmart/testing/api/AuthAndRbacTest.php), [ClassAndAdminTest.php](file:///c:/Users/User/Downloads/Edusmart/testing/api/ClassAndAdminTest.php), [AcademicModulesTest.php](file:///c:/Users/User/Downloads/Edusmart/testing/api/AcademicModulesTest.php), [AiModulesTest.php](file:///c:/Users/User/Downloads/Edusmart/testing/api/AiModulesTest.php), Flutter widget tests | Admin preregistration & user/class CRUD, Teacher attendance/material/assignment/quiz, Student submission/resubmit/points/EcoLens/Assistant | Seluruh test fungsional API, DB, dan Flutter lulus |
| **D. Role & Authorization Testing** | [SecurityAndNegativeCasesTest.php](file:///c:/Users/User/Downloads/Edusmart/testing/api/SecurityAndNegativeCasesTest.php) + [AiModulesTest.php](file:///c:/Users/User/Downloads/Edusmart/testing/api/AiModulesTest.php) | Cross-role blocking (`403`), cross-teacher/cross-class private resource isolation (`403`), Admin denied on private AI chat (`403`), client role-tampering prevention | Seluruh akses lintas-role & lintas-kelas ditolak `403`/`422` |
| **E. Security Testing** | [SecurityAndNegativeCasesTest.php](file:///c:/Users/User/Downloads/Edusmart/testing/api/SecurityAndNegativeCasesTest.php), [AdminWebSecurityTest.php](file:///c:/Users/User/Downloads/Edusmart/testing/integration/AdminWebSecurityTest.php) | Parameterized literal SQL search safety, malformed UUID handling, token rotation + replay revocation, single-use recovery token non-leakage in `audit_logs`, max 5 submission files limit, CSRF & XSS checks, zero server secrets in Admin Web & Flutter client | Lulus (**299 assertions** pada `SecurityAndNegativeCasesTest`) |

---

## 2. F. Performance & Concurrency Testing

Pengukuran dilakukan langsung secara live melalui [benchmark_cp09.py](file:///c:/Users/User/Downloads/Edusmart/testing/performance/benchmark_cp09.py) (hasil tersimpan di [cp09_benchmark.json](file:///c:/Users/User/Downloads/Edusmart/testing/performance/cp09_benchmark.json)) menggunakan Python FastAPI (`uvicorn`), PHP REST API (`php -S`), Admin Web (`php -S`), Supabase PostgreSQL Session Pooler (`ap-northeast-1`), Supabase Storage, dan Gemini API:

### 2.1 Waktu Respons API & Halaman Admin Web
| Target | Sampel | Min (ms) | Avg (ms) | P95 (ms) | Max (ms) |
| :--- | :---: | :---: | :---: | :---: | :---: |
| `GET /api/v1/health` | 5 | 602.24 | 634.26 | 656.02 | 660.29 |
| `POST /api/v1/auth/login` | 3 | 1831.87 | 1854.76 | 1880.90 | 1884.57 |
| `GET /api/v1/classes` | 5 | 1780.09 | 2086.74 | 2846.15 | 3083.22 |
| `GET /api/v1/materials` | 5 | 1718.54 | 1970.33 | 2563.93 | 2737.95 |
| `GET /api/v1/assignments` | 5 | 1768.34 | 1984.80 | 2281.84 | 2288.77 |
| `GET /api/v1/admin/overview` | 5 | 2043.40 | 2476.59 | 3382.33 | 3578.71 |
| Admin `/?page=dashboard` | 3 | 2047.06 | 2062.65 | 2082.70 | 2085.76 |
| Admin `/?page=ai-monitoring` | 3 | 7789.70 | 9643.66 | 12230.96 | 12646.04 |
| Admin `/?page=reports` | 3 | 3226.61 | 3761.29 | 4568.37 | 4703.31 |

> **Observasi Performa:** Pada lingkungan dev `php -S` single-threaded, setiap request PHP membuka koneksi PDO TLS baru ke Supabase Tokyo Session Pooler (~`1.7–2.1s`), dan halaman `ai-monitoring` melakukan 4 panggilan API sekuensial (`~9.6s`). Untuk rilis produksi, direkomendasikan PHP-FPM / connection pooling (PgBouncer lokal atau persistent PDO) dan penggabungan payload monitoring bila diperlukan.

### 2.2 Waktu Pemrosesan Layanan AI End-to-End (HTTP PHP → Python AI / Gemini / Storage)
| Layanan AI | Sampel | Min (ms) | Avg (ms) | P95 (ms) | Max (ms) |
| :--- | :---: | :---: | :---: | :---: | :---: |
| `POST /api/v1/ecolens/analyze` (`MobileNetV2` + Supabase Storage) | 3 | 2464.39 | 2713.73 | 3072.80 | 3131.40 |
| `POST /api/v1/attendance/.../recognize` (`YuNet + FaceNet`) | 2 | 2513.37 | 2867.41 | 3186.05 | 3221.45 |
| `POST /api/v1/assistant/.../messages` (Live `Gemini 3.5 Flash Lite` + `pgvector`) | 2 | 7895.95 | 8365.12 | 8787.37 | 8834.28 |

### 2.3 Stabilitas Konkurensi & Jejak Sumber Daya
- **Uji Konkurensi (6 concurrent workers, 18 request lintas role):** **18 / 18 HTTP `200 OK` (`error_count = 0`)**, `avg = 11279.11 ms`, `p95 = 13329.10 ms` di atas dev server single-threaded `php -S`.
- **Bobot Model AI Lokal:** Total **115.683 MB** (`ecolens_mobilenetv2.pt`: `8.746 MB`, `facenet_vggface2.pt`: `106.715 MB`, `face_detection_yunet_2023mar.onnx`: `0.222 MB`).
- **Working Set PHP & AI Process (saat idle pasca-benchmark):** PHP Backend `28.43 MB`, PHP Admin Web `18.89 MB`, Windows `.venv` launcher PID `3.44 MB`.

---

## 3. H. Evaluasi Lengkap Model AI & Ketahanan Kondisi

### 3.1 EcoLens AI (6 Kelas Terkunci, Dataset TrashNet `MIT License`)
- Split terdeduplikasi (`2.524` gambar): `1.767 train / 378 val / 379 test` ([ecolens_evaluation.json](file:///c:/Users/User/Downloads/Edusmart/ai_service/models/ecolens_evaluation.json)).
- **Test Accuracy:** **`0.9103`** (`91.03%`), **Macro F1-Score:** **`0.8968`**, **Avg CPU Inference:** **`34.622 ms/image`**.
- **Per-Class Test Metrics & Confusion Matrix (baris = aktual, kolom = prediksi):**
  - `cardboard` (support 61): Precision `0.9655`, Recall `0.9180`, F1 `0.9412` → `[56, 0, 1, 4, 0, 0]`
  - `glass` (support 75): Precision `0.9275`, Recall `0.8533`, F1 `0.8889` → `[1, 64, 6, 0, 4, 0]`
  - `metal` (support 62): Precision `0.8551`, Recall `0.9516`, F1 `0.9008` → `[0, 2, 59, 0, 0, 1]`
  - `paper` (support 89): Precision `0.9231`, Recall `0.9438`, F1 `0.9333` → `[1, 1, 1, 84, 0, 2]`
  - `plastic` (support 72): Precision `0.9167`, Recall `0.9167`, F1 `0.9167` → `[0, 2, 2, 1, 66, 1]`
  - `trash` (support 20): Precision `0.8000`, Recall `0.8000`, F1 `0.8000` → `[0, 0, 0, 2, 2, 16]`

### 3.2 Smart Attendance (`YuNet + FaceNet`, Threshold `match >= 0.60`, `uncertain >= 0.50`)
- **Benchmark LFW (`12` registered, `8` impostor, `72` probes)** ([face_evaluation.json](file:///c:/Users/User/Downloads/Edusmart/ai_service/models/face_evaluation.json)):
  - **Accuracy:** `1.0000`, **Precision:** `1.0000`, **TAR / Recall:** `1.0000`, **FAR:** `0.0000`, **FRR:** `0.0000`.
- **Uji Ketahanan Variasi Pencahayaan & Blur** ([evaluate_face_robustness.py](file:///c:/Users/User/Downloads/Edusmart/ai_service/training/evaluate_face_robustness.py), hasil di [face_robustness.json](file:///c:/Users/User/Downloads/Edusmart/ai_service/models/face_robustness.json)):

| Kondisi Uji | Face Detection Rate | Accuracy | TAR | FAR | FRR | Avg Pipeline (ms) |
| :--- | :---: | :---: | :---: | :---: | :---: | :---: |
| `baseline` | 1.0000 | 1.0000 | 1.0000 | 0.0000 | 0.0000 | 124.02 |
| `low_light_50pct` | 1.0000 | 0.9722 | 0.9792 | 0.0417 | 0.0208 | 86.51 |
| `high_exposure_plus45` | 1.0000 | 0.9722 | 0.9583 | 0.0000 | 0.0417 | 80.88 |
| `mild_gaussian_blur` | 1.0000 | 1.0000 | 1.0000 | 0.0000 | 0.0000 | 82.25 |

### 3.3 AI Knowledge Assistant (`Gemini 3.5 Flash Lite` + `gemini-embedding-001` + `pgvector`)
- **Evaluasi Live 40 Pertanyaan** ([rag_evaluation.json](file:///c:/Users/User/Downloads/Edusmart/ai_service/models/rag_evaluation.json)):
  - **In-KB Grounded Hit Rate:** **`1.0000`** (`35/35` pertanyaan dalam domain terjawab dengan sitasi dokumen KB terkurasi).
  - **Out-of-Domain Rejection Rate:** **`1.0000`** (`5/5` pertanyaan di luar domain ditolak aman dengan `references_data = []`).
  - **Rata-rata Latency Live Retrieval + Answer:** **`4416.69 ms`**.

---

## 4. G. Catatan Usability & Ruang Lingkup UAT

- **Sudah terverifikasi secara otomatis:** Navigasi shell Guru & Siswa Flutter (`auth_flow_test.dart`, `academic_modules_test.dart`, `ai_modules_test.dart`), status loading/empty/error terpusat, penamaan 5 status presensi, sitasi Knowledge Assistant, peringatan threshold rendah pada EcoLens, konfirmasi guru wajib pada Smart Attendance, serta seluruh 11 halaman Admin Web Dashboard (`dashboard`, `users`, `teachers`, `students`, `classes`, `academic`, `attendance`, `assignments`, `ai-monitoring`, `reports`, `settings`, `profile`).
- **Belum dieksekusi di sesi headless CLI ini:** Pengujian interaktif langsung dengan calon pengguna nyata (Guru & Siswa) pada perangkat Android fisik/emulator serta audit visual piksel terhadap aset ekspor Google AI Studio ([OD-09](file:///c:/Users/User/Downloads/Edusmart/documentation/TECHNICAL_DECISION_LOG.md)).
