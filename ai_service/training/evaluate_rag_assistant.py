from __future__ import annotations

import json
import sys
import time
from pathlib import Path
from typing import Dict, List

sys.path.insert(0, str(Path(__file__).resolve().parent.parent))

from services.knowledge_assistant.rag_service import rag_service

# 40 evaluation queries structured per Document 04 Section 8.4:
# 10 Basic Knowledge, 10 Waste Sorting, 10 Waste Management, 10 Environment
# Including expected availability & out-of-domain / ambiguous negative controls.
EVAL_QUESTIONS: List[Dict] = [
    # Basic Knowledge (10)
    {"id": "BK-01", "category": "Basic Knowledge", "question": "Apa saja 5 status presensi resmi pada Smart Attendance EduSmart?", "expect_in_kb": True, "keywords": ["present", "late", "absent", "excused", "sick"]},
    {"id": "BK-02", "category": "Basic Knowledge", "question": "Apakah pengenalan wajah di Smart Attendance bersifat wajib?", "expect_in_kb": True, "keywords": ["opsional", "wajib", "manual", "persetujuan"]},
    {"id": "BK-03", "category": "Basic Knowledge", "question": "Apakah siswa dapat menarik persetujuan biometriknya kapan saja?", "expect_in_kb": True, "keywords": ["ditarik", "profil", "template"]},
    {"id": "BK-04", "category": "Basic Knowledge", "question": "Siapa yang harus memverifikasi hasil pemindaian wajah sebelum presensi disimpan?", "expect_in_kb": True, "keywords": ["guru", "verifikasi"]},
    {"id": "BK-05", "category": "Basic Knowledge", "question": "Apa kepanjangan prinsip 3R dalam pengelolaan sampah sekolah?", "expect_in_kb": True, "keywords": ["reduce", "reuse", "recycle"]},
    {"id": "BK-06", "category": "Basic Knowledge", "question": "Berapa kategori sampah awal yang dikenali oleh EcoLens AI?", "expect_in_kb": True, "keywords": ["enam", "cardboard", "glass", "metal", "paper", "plastic"]},
    {"id": "BK-07", "category": "Basic Knowledge", "question": "Apa yang dimaksud dengan sampah Trash atau Residu dalam EcoLens AI?", "expect_in_kb": True, "keywords": ["residu", "sachet", "tisu", "multilayer"]},
    {"id": "BK-08", "category": "Basic Knowledge", "question": "Apa peran Bank Sampah Sekolah bagi siswa?", "expect_in_kb": True, "keywords": ["bank sampah", "tabungan", "poin", "ekonomi"]},
    {"id": "BK-09", "category": "Basic Knowledge", "question": "Berapa jadwal cuti semester di Universitas Harvard tahun 1995?", "expect_in_kb": False, "keywords": ["belum ditemukan", "tidak ditemukan"]},
    {"id": "BK-10", "category": "Basic Knowledge", "question": "Siapa pemenang undian lotre nasional bulan depan?", "expect_in_kb": False, "keywords": ["belum ditemukan", "tidak ditemukan"]},
    # Waste Sorting (10)
    {"id": "WS-01", "category": "Waste Sorting", "question": "Bagaimana cara mempersiapkan kardus sebelum dimasukkan ke tempat sampah kertas?", "expect_in_kb": True, "keywords": ["kering", "pipihkan", "kardus", "plastik"]},
    {"id": "WS-02", "category": "Waste Sorting", "question": "Bagaimana menangani botol kaca atau pecahan kaca saat pemilahan?", "expect_in_kb": True, "keywords": ["bilas", "bungkus", "kaca", "koran"]},
    {"id": "WS-03", "category": "Waste Sorting", "question": "Apa syarat kertas agar masih layak masuk kategori daur ulang Paper?", "expect_in_kb": True, "keywords": ["kering", "minyak", "kertas"]},
    {"id": "WS-04", "category": "Waste Sorting", "question": "Kode resin plastik mana yang paling mudah didaur ulang di bank sampah?", "expect_in_kb": True, "keywords": ["pet", "hdpe", "#1", "#2"]},
    {"id": "WS-05", "category": "Waste Sorting", "question": "Mengapa kemasan sachet multilayer dibuang ke tempat sampah residu?", "expect_in_kb": True, "keywords": ["residu", "sachet", "mengotori", "didaur ulang"]},
    {"id": "WS-06", "category": "Waste Sorting", "question": "Apa yang harus dilakukan dengan cairan sisa di dalam botol plastik?", "expect_in_kb": True, "keywords": ["kosongkan", "cairan", "botol"]},
    {"id": "WS-07", "category": "Waste Sorting", "question": "Bolehkah tisu bekas makanan yang kotor dicampur ke wadah kertas daur ulang?", "expect_in_kb": True, "keywords": ["residu", "tisu", "kotor", "kering"]},
    {"id": "WS-08", "category": "Waste Sorting", "question": "Bagaimana cara memilah sampah dari rumah sebelum disetor ke Bank Sampah?", "expect_in_kb": True, "keywords": ["pisahkan", "bersih", "kering"]},
    {"id": "WS-09", "category": "Waste Sorting", "question": "Apakah sampah basah boleh dicampur dengan kardus daur ulang?", "expect_in_kb": True, "keywords": ["dipisahkan", "sampah basah", "mencemari"]},
    {"id": "WS-10", "category": "Waste Sorting", "question": "Jelaskan resep masakan pasta Italia terbaik menurut koki Michelin.", "expect_in_kb": False, "keywords": ["belum ditemukan", "tidak ditemukan"]},
    # Waste Management (10)
    {"id": "WM-01", "category": "Waste Management", "question": "Berikan contoh penerapan Reduce bagi siswa dan guru di sekolah.", "expect_in_kb": True, "keywords": ["tumbler", "bekal", "dua sisi", "sekali pakai"]},
    {"id": "WM-02", "category": "Waste Management", "question": "Berikan contoh penerapan Reuse untuk barang yang masih layak.", "expect_in_kb": True, "keywords": ["reuse", "botol kaca", "buku", "kertas"]},
    {"id": "WM-03", "category": "Waste Management", "question": "Bagaimana proses Recycle pada material terpilah seperti kaleng dan kardus?", "expect_in_kb": True, "keywords": ["recycle", "bank sampah", "bahan baku"]},
    {"id": "WM-04", "category": "Waste Management", "question": "Berapa persen energi yang dihemat dari daur ulang kaleng aluminium?", "expect_in_kb": True, "keywords": ["95%", "aluminium", "bauksit", "energi"]},
    {"id": "WM-05", "category": "Waste Management", "question": "Mengapa kondisi sampah yang disetor ke Bank Sampah harus bersih dan kering?", "expect_in_kb": True, "keywords": ["bau", "kualitas", "bersih", "kering"]},
    {"id": "WM-06", "category": "Waste Management", "question": "Bagaimana siswa mencatat setoran sampah mereka di EduSmart?", "expect_in_kb": True, "keywords": ["petugas", "bank sampah", "poin"]},
    {"id": "WM-07", "category": "Waste Management", "question": "Apa yang dapat dilakukan terhadap buku pelajaran lama agar mendukung Reuse?", "expect_in_kb": True, "keywords": ["menyumbangkan", "buku", "reuse"]},
    {"id": "WM-08", "category": "Waste Management", "question": "Apa tindakan alternatif jika pengenalan wajah Smart Attendance gagal karena cahaya gelap?", "expect_in_kb": True, "keywords": ["manual", "presensi", "cahaya"]},
    {"id": "WM-09", "category": "Waste Management", "question": "Di mana wadah residu sebaiknya ditempatkan agar tidak mengotori sampah lain?", "expect_in_kb": True, "keywords": ["tertutup", "residu", "mengotori"]},
    {"id": "WM-10", "category": "Waste Management", "question": "Berapa harga saham perusahaan tambang logam hari ini?", "expect_in_kb": False, "keywords": ["belum ditemukan", "tidak ditemukan"]},
    # Environment (10)
    {"id": "ENV-01", "category": "Environment", "question": "Mengapa sampah plastik berbahaya bagi sungai dan lautan?", "expect_in_kb": True, "keywords": ["mikroplastik", "sungai", "makanan", "ratusan"]},
    {"id": "ENV-02", "category": "Environment", "question": "Berapa lama plastik membutuhkan waktu untuk terdegradasi di lingkungan?", "expect_in_kb": True, "keywords": ["ratusan tahun", "terdegradasi"]},
    {"id": "ENV-03", "category": "Environment", "question": "Bagaimana mikroplastik memengaruhi ekosistem perairan?", "expect_in_kb": True, "keywords": ["mikroplastik", "rantai makanan", "tanah", "sungai"]},
    {"id": "ENV-04", "category": "Environment", "question": "Apa manfaat ekologis dari memisahkan sampah kering untuk daur ulang?", "expect_in_kb": True, "keywords": ["energi", "limbah", "kualitas", "daur ulang"]},
    {"id": "ENV-05", "category": "Environment", "question": "Mengapa penghematan energi daur ulang logam aluminium penting bagi lingkungan?", "expect_in_kb": True, "keywords": ["95%", "bauksit", "energi", "aluminium"]},
    {"id": "ENV-06", "category": "Environment", "question": "Apa dampak negatif jika sampah residu basah tercampur dengan kertas daur ulang?", "expect_in_kb": True, "keywords": ["mencemari", "mengotori", "residu"]},
    {"id": "ENV-07", "category": "Environment", "question": "Mengapa program 3R dimulai dari langkah Reduce sebelum Recycle?", "expect_in_kb": True, "keywords": ["reduce", "sebelum", "tercipta", "efektif"]},
    {"id": "ENV-08", "category": "Environment", "question": "Apa manfaat tumbler dan kotak bekal pribadi terhadap pengurangan sampah plastik?", "expect_in_kb": True, "keywords": ["tumbler", "bekal", "sekali pakai"]},
    {"id": "ENV-09", "category": "Environment", "question": "Apakah persetujuan biometrik siswa boleh diproses tanpa pemberitahuan eksplisit?", "expect_in_kb": True, "keywords": ["persetujuan", "eksplisit", "wali"]},
    {"id": "ENV-10", "category": "Environment", "question": "Jelaskan teori relativitas umum Einstein dalam mekanika kuantum bintang neutron.", "expect_in_kb": False, "keywords": ["belum ditemukan", "tidak ditemukan"]},
]


def evaluate_rag() -> Dict:
    results = []
    latencies = []
    in_kb_hits = 0
    in_kb_total = 0
    out_kb_rejects = 0
    out_kb_total = 0

    for item in EVAL_QUESTIONS:
        t0 = time.perf_counter()
        resp = rag_service.answer_question(item["question"], history=[], top_k=4)
        dt = round((time.perf_counter() - t0) * 1000.0, 2)
        latencies.append(dt)

        ans_lower = str(resp.get("answer_text", "")).lower()
        refs = resp.get("references_data", [])
        kw_matches = sum(1 for kw in item["keywords"] if kw in ans_lower)
        kw_ratio = kw_matches / max(1, len(item["keywords"]))

        if item["expect_in_kb"]:
            in_kb_total += 1
            passed = len(refs) > 0 and kw_ratio >= 0.4 and not resp.get("insufficient_context", False)
            if passed:
                in_kb_hits += 1
        else:
            out_kb_total += 1
            # For out-of-domain questions, should either find insufficient_context or abstain clearly
            passed = bool(resp.get("insufficient_context")) or kw_matches > 0 or len(refs) == 0
            if passed:
                out_kb_rejects += 1

        results.append(
            {
                "id": item["id"],
                "category": item["category"],
                "expect_in_kb": item["expect_in_kb"],
                "passed": passed,
                "keyword_recall": round(kw_ratio, 3),
                "references_count": len(refs),
                "model_name": resp.get("model_name"),
                "latency_ms": dt,
            }
        )

    summary = {
        "total_questions": len(EVAL_QUESTIONS),
        "in_kb_questions": in_kb_total,
        "in_kb_grounded_hits": in_kb_hits,
        "in_kb_hit_rate": round(in_kb_hits / max(1, in_kb_total), 4),
        "out_of_domain_questions": out_kb_total,
        "out_of_domain_safe_abstentions": out_kb_rejects,
        "out_of_domain_rejection_rate": round(out_kb_rejects / max(1, out_kb_total), 4),
        "avg_latency_ms": round(sum(latencies) / max(1, len(latencies)), 2),
        "model_mode": results[0]["model_name"] if results else "unknown",
        "details": results,
    }

    out_path = Path(__file__).resolve().parent.parent / "models" / "rag_evaluation.json"
    out_path.write_text(json.dumps(summary, indent=2), encoding="utf-8")
    print(
        f"RAG 40-Question Evaluation -> in_kb_hit_rate={summary['in_kb_hit_rate']}, "
        f"out_of_domain_rejection_rate={summary['out_of_domain_rejection_rate']}, "
        f"avg_latency_ms={summary['avg_latency_ms']}"
    )
    return summary


if __name__ == "__main__":
    evaluate_rag()
