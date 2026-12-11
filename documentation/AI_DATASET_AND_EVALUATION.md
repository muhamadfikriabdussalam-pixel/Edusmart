# AI Dataset, Model Evaluation & Technical Benchmark Report — CP-07

Seluruh angka dalam dokumen ini berasal **langsung dari hasil eksperimen aktual** di [ecolens_evaluation.json](file:///c:/Users/User/Downloads/Edusmart/ai_service/models/ecolens_evaluation.json), [face_evaluation.json](file:///c:/Users/User/Downloads/Edusmart/ai_service/models/face_evaluation.json), dan [rag_evaluation.json](file:///c:/Users/User/Downloads/Edusmart/ai_service/models/rag_evaluation.json).

---

## 1. Kompatibilitas Environment Python 3.14 (OD-08)

Lingkungan host menggunakan **Python 3.14.0 (64-bit)**. Paket berikut diverifikasi terpasang dan berjalan langsung di `ai_service/.venv`:
- `torch 2.15.0+cpu`, `torchvision 0.29.2+cpu`
- `onnxruntime 1.32.0`, `opencv-python-headless 5.1.0.95`
- `scikit-learn 1.10.0`, `numpy 2.5.5`, `pillow 13.0.0`
- `psycopg 3.3.10` (`psycopg[binary]`), `google-genai 3.9.0`, `fastapi 0.167.0`

Catatan teknis:
- `opencv-python-headless 5.1.0` tidak menyertakan `cv2.CascadeClassifier`; modul Face Detection menggunakan **`cv2.FaceDetectorYN` (YuNet ONNX CNN)** dari `opencv/opencv_zoo`.
- `facenet-pytorch` versi PyPI memiliki constraint lama (`pillow<10.3`), sehingga arsitektur **`InceptionResnetV1`** diimplementasikan langsung di [inception_resnet_v1.py](file:///c:/Users/User/Downloads/Edusmart/ai_service/services/face_recognition/inception_resnet_v1.py) dan memuat bobot resmi pretrained VGGFace2 (`20180402-114759-vggface2.pt`).

---

## 2. EcoLens AI — Dataset & Evaluasi Model

### 2.1 Dokumentasi Dataset
| Atribut | Nilai Aktual |
| :--- | :--- |
| **Dataset Name** | TrashNet (`dataset-resized`) |
| **Source** | Gary Thung & Mindy Yang (Stanford CS229) |
| **Source URL** | `https://github.com/garythung/trashnet` |
| **License** | MIT License |
| **Dataset Version** | `1.0-trashnet-resized-dedup` |
| **Format & Dimensi** | JPEG, `512x384` piksel |
| **Deduplikasi** | 3 gambar duplikat identik (SHA-256) dihapus untuk mencegah split leakage; 0 gambar rusak |
| **Preprocessing** | Resize `224x224` RGB, normalisasi ImageNet (`mean=[0.485,0.456,0.406]`, `std=[0.229,0.224,0.225]`); augmentasi (RandomResizedCrop, HorizontalFlip, Rotation 15°, ColorJitter) hanya pada split `train` |

### 2.2 Distribusi Kelas & Pemisahan Data (70% Train / 15% Val / 15% Test)
| Kelas | Total | Train | Validation | Test |
| :--- | :---: | :---: | :---: | :---: |
| `cardboard` | 403 | 282 | 60 | 61 |
| `glass` | 501 | 351 | 75 | 75 |
| `metal` | 409 | 286 | 61 | 62 |
| `paper` | 594 | 416 | 89 | 89 |
| `plastic` | 480 | 336 | 72 | 72 |
| `trash` | 137 | 96 | 21 | 20 |
| **Total** | **2.524** | **1.767** | **378** | **379** |

### 2.3 Hasil Pelatihan & Pengujian (`MobileNetV2` Transfer Learning, 8 Epoch CPU)
- **Model File & Ukuran:** `ai_service/models/ecolens_mobilenetv2.pt` (**8.746 MB**)
- **Validation Accuracy Terbaik (Epoch 8):** **93.12%** (Macro-F1: **0.9205**)
- **Held-Out Test Accuracy (379 gambar uji):** **91.03%** (`0.9103`)
- **Held-Out Test Macro-F1:** **89.68%** (`0.8968`)
- **Rata-rata Latency Inference CPU:** **34.622 ms/gambar**
- **Confidence Threshold Operasional:** `0.55` (berdasarkan kalibrasi validation: cakupan `96.83%`, akurasi terterima `93.99%`; prediksi di bawah `0.55` ditandai `unknown`/`uncertain`).

| Kelas | Precision | Recall | F1-Score | Support |
| :--- | :---: | :---: | :---: | :---: |
| `cardboard` | 0.9655 | 0.9180 | 0.9412 | 61 |
| `glass` | 0.9275 | 0.8533 | 0.8889 | 75 |
| `metal` | 0.8551 | 0.9516 | 0.9008 | 62 |
| `paper` | 0.9231 | 0.9438 | 0.9333 | 89 |
| `plastic` | 0.9167 | 0.9167 | 0.9167 | 72 |
| `trash` | 0.8000 | 0.8000 | 0.8000 | 20 |

---

## 3. Smart Attendance — Benchmark FaceNet vs ArcFace (OD-05)

Pengujian dilakukan menggunakan dataset benchmark akademik publik **Labeled Faces in the Wild (LFW via scikit-learn)** dengan subjek non-siswa (dummy benchmark):
- **Subjek terdaftar:** 12 identitas (`24` foto enrollment / gallery)
- **Subjek impostor tidak terdaftar:** 8 identitas
- **Total probe uji:** 72 gambar (termasuk variasi pencahayaan 0.82x)

| Metrik | FaceNet (`InceptionResnetV1` VGGFace2) | ArcFace (`w600k_mbf.onnx` InsightFace) |
| :--- | :---: | :---: |
| **Accuracy Terbaik** | **1.0000** (100%) | 0.7500 (75.0%) |
| **Precision / Recall** | **1.0000 / 1.0000** | 0.8889 / 0.6667 |
| **TAR (True Accept Rate)** | **1.0000** | 0.6667 |
| **FAR (False Accept Rate)** | **0.0000** | 0.0833 |
| **FRR (False Reject Rate)** | **0.0000** | 0.3333 |
| **Threshold Optimal (Match)** | **0.60** (`uncertain = 0.50`) | 0.40 (`uncertain = 0.30`) |
| **Latency Rata-rata CPU** | 398.78 ms (`p95 = 809.48 ms`) | **39.90 ms** (`p95 = 91.54 ms`) |
| **Ukuran Model** | 106.715 MB | **12.985 MB** |

**Keputusan Evaluasi:** **`FaceNet (InceptionResnetV1 VGGFace2)`** dipilih sebagai model aktif Smart Attendance (`deployment_status = active`) karena menghasilkan **FAR 0.0000** dan **TAR 1.0000** pada crop deteksi wajah tanpa membutuhkan *5-point affine warp* ketat yang diperlukan ArcFace `w600k_mbf.onnx`. ArcFace tetap tercatat di `ai_models` berstatus `candidate` jika ke depan ditambahkan *5-point similarity alignment*.

---

## 4. AI Knowledge Assistant — Evaluasi 40 Pertanyaan RAG

Pengujian dijalankan langsung secara **live** terhadap **4 dokumen Knowledge Base terkurasi** (`10` chunk `VECTOR(768)` tersimpan di PostgreSQL `pgvector` Supabase) menggunakan skrip [evaluate_rag_assistant.py](file:///c:/Users/User/Downloads/Edusmart/ai_service/training/evaluate_rag_assistant.py) (4 kategori x 10 pertanyaan, termasuk 5 pertanyaan *out-of-domain*):
- **Mode uji live yang dijalankan:** `GeminiLLMProvider` (`gemini-3.5-flash-lite`) + `GeminiEmbeddingProvider` (`gemini-embedding-001`, `768` dim).
- **In-KB Grounded Hit Rate:** **100.0%** (`35/35` pertanyaan dalam domain menghasilkan jawaban berreferensi valid).
- **Out-of-Domain Rejection Rate:** **100.0%** (`5/5` pertanyaan di luar domain ditolak aman tanpa mengarang sumber/referensi fiktif).
- **Rata-rata Latency Retrieval + Answer (via Supabase `pgvector` + Gemini API):** **4416.69 ms**.
- **Ambang Retrieval & Degradasi Aman:** Untuk dense embedding `gemini-embedding-001`, skor relevansi disaring dengan `combined >= 0.45 and (vec_sim >= 0.58 or kw_score >= 0.28)` atau `kw_score >= 0.40`; apabila terjadi gangguan jaringan/kuota eksternal, layanan fallback otomatis ke `ExtractiveFallbackLLMProvider` (`edusmart-extractive-fallback-v1`) dan `local-hash-768-v1`.
