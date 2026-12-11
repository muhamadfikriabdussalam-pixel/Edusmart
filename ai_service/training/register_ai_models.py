from __future__ import annotations

import json
import sys
from pathlib import Path

import psycopg

sys.path.insert(0, str(Path(__file__).resolve().parent.parent))

from app.config import settings


def register_models() -> None:
    models_dir = Path(__file__).resolve().parent.parent / "models"
    records = []

    eco_eval_path = models_dir / "ecolens_evaluation.json"
    if eco_eval_path.exists():
        eco = json.loads(eco_eval_path.read_text(encoding="utf-8"))
        records.append(
            {
                "module_name": "ecolens",
                "model_name": eco["model_name"],
                "model_version": eco["model_version"],
                "architecture": eco["architecture"],
                "dataset_version": eco["dataset_version"],
                "training_config": eco["training_config"],
                "preprocessing_config": eco["preprocessing_config"],
                "evaluation_metrics": eco["test_metrics"],
                "deployment_status": "active",
            }
        )

    face_eval_path = models_dir / "face_evaluation.json"
    if face_eval_path.exists():
        face = json.loads(face_eval_path.read_text(encoding="utf-8"))
        winner_key = face["selected_model"]
        winner = face["candidates"][winner_key]
        other_key = "arcface" if winner_key == "facenet" else "facenet"
        other = face["candidates"][other_key]
        records.append(
            {
                "module_name": "smart_attendance",
                "model_name": "FaceNet VGGFace2 (Selected)" if winner_key == "facenet" else "ArcFace W600K ONNX (Selected)",
                "model_version": winner["model_version"],
                "architecture": "InceptionResnetV1 (512-d)" if winner_key == "facenet" else "ArcFace MobileFaceNet ONNX (512-d)",
                "dataset_version": "LFW-benchmark-dummy",
                "training_config": {
                    "match_threshold": winner["recommended_match_threshold"],
                    "uncertain_threshold": winner["recommended_uncertain_threshold"],
                },
                "preprocessing_config": {"detector": "OpenCV FaceDetectorYN (YuNet 2023mar)", "input_size": [160, 160]},
                "evaluation_metrics": winner["best_operating_point"] | {"avg_latency_ms": winner["avg_latency_ms"]},
                "deployment_status": "active",
            }
        )
        records.append(
            {
                "module_name": "smart_attendance",
                "model_name": "ArcFace W600K ONNX (Candidate)" if other_key == "arcface" else "FaceNet VGGFace2 (Candidate)",
                "model_version": other["model_version"],
                "architecture": "ArcFace MobileFaceNet ONNX (512-d)" if other_key == "arcface" else "InceptionResnetV1 (512-d)",
                "dataset_version": "LFW-benchmark-dummy",
                "training_config": {
                    "match_threshold": other["recommended_match_threshold"],
                    "uncertain_threshold": other["recommended_uncertain_threshold"],
                },
                "preprocessing_config": {"detector": "OpenCV FaceDetectorYN (YuNet 2023mar)", "input_size": [112, 112]},
                "evaluation_metrics": other["best_operating_point"] | {"avg_latency_ms": other["avg_latency_ms"]},
                "deployment_status": "candidate",
            }
        )

    rag_eval_path = models_dir / "rag_evaluation.json"
    if rag_eval_path.exists():
        rag = json.loads(rag_eval_path.read_text(encoding="utf-8"))
        records.append(
            {
                "module_name": "knowledge_assistant",
                "model_name": "EduSmart Multi-Provider RAG (pgvector + Gemini/Extractive)",
                "model_version": f"rag-pgvector-{rag.get('model_mode', 'v1')}",
                "architecture": "pgvector HNSW cosine retrieval + multi-provider LLM",
                "dataset_version": "edusmart-curated-kb-v1",
                "training_config": {"top_k": 4, "chunk_max_chars": 600, "chunk_overlap_chars": 120},
                "preprocessing_config": {"embedding_dim": 768},
                "evaluation_metrics": {
                    "total_questions": rag["total_questions"],
                    "in_kb_hit_rate": rag["in_kb_hit_rate"],
                    "out_of_domain_rejection_rate": rag["out_of_domain_rejection_rate"],
                    "avg_latency_ms": rag["avg_latency_ms"],
                },
                "deployment_status": "active",
            }
        )

    with psycopg.connect(settings.db_dsn) as conn:
        with conn.cursor() as cur:
            for rec in records:
                cur.execute(
                    """
                    INSERT INTO ai_models (
                        module_name, model_name, model_version, architecture, dataset_version,
                        training_config, preprocessing_config, evaluation_metrics,
                        deployment_status, released_at
                    ) VALUES (
                        %s, %s, %s, %s, %s,
                        %s::jsonb, %s::jsonb, %s::jsonb,
                        %s, CASE WHEN %s = 'active' THEN NOW() ELSE NULL END
                    )
                    ON CONFLICT (module_name, model_name, model_version) DO UPDATE SET
                        evaluation_metrics = EXCLUDED.evaluation_metrics,
                        training_config = EXCLUDED.training_config,
                        deployment_status = EXCLUDED.deployment_status,
                        updated_at = NOW()
                    """,
                    (
                        rec["module_name"],
                        rec["model_name"],
                        rec["model_version"],
                        rec["architecture"],
                        rec["dataset_version"],
                        json.dumps(rec["training_config"]),
                        json.dumps(rec["preprocessing_config"]),
                        json.dumps(rec["evaluation_metrics"]),
                        rec["deployment_status"],
                        rec["deployment_status"],
                    ),
                )
        conn.commit()
    print(f"Registered/updated {len(records)} evaluated AI model entries in Supabase ai_models.")


if __name__ == "__main__":
    register_models()
