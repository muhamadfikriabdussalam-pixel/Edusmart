from __future__ import annotations

import json
import time
from pathlib import Path
from typing import Dict, List, Optional

import cv2
import numpy as np
import onnxruntime as ort
import torch

from app.config import settings
from preprocessing.image_pipeline import InvalidImageError, decode_image_bytes
from services.face_recognition.detector import face_detector
from services.face_recognition.inception_resnet_v1 import InceptionResnetV1


class FaceNetEmbedder:
    """InceptionResnetV1 (VGGFace2) 512-dim L2-normalized face embedder."""

    def __init__(self, weights_path: Path) -> None:
        self.weights_path = weights_path
        self.model_version = "facenet-vggface2-inceptionresnetv1-v1"
        self.embedding_dim = 512
        self._model: Optional[InceptionResnetV1] = None

    def is_available(self) -> bool:
        return self.weights_path.exists()

    def _ensure_loaded(self) -> InceptionResnetV1:
        if self._model is None:
            model = InceptionResnetV1()
            state = torch.load(self.weights_path, map_location="cpu", weights_only=True)
            filtered = {k: v for k, v in state.items() if not k.startswith("logits.")}
            model.load_state_dict(filtered, strict=True)
            model.eval()
            self._model = model
        return self._model

    def extract(self, crop_rgb: np.ndarray) -> np.ndarray:
        model = self._ensure_loaded()
        face = cv2.resize(crop_rgb, (160, 160), interpolation=cv2.INTER_LINEAR)
        arr = (face.astype(np.float32) - 127.5) / 128.0
        chw = np.transpose(arr, (2, 0, 1))
        tensor = torch.from_numpy(np.expand_dims(chw, axis=0))
        with torch.no_grad():
            emb = model(tensor).squeeze(0).cpu().numpy().astype(np.float32)
        norm = float(np.linalg.norm(emb))
        return emb / norm if norm > 0 else emb


class ArcFaceOnnxEmbedder:
    """ArcFace ONNX 512-dim L2-normalized face embedder via onnxruntime."""

    def __init__(self, onnx_path: Path) -> None:
        self.onnx_path = onnx_path
        self.model_version = "arcface-w600k-onnx-v1"
        self.embedding_dim = 512
        self._session: Optional[ort.InferenceSession] = None
        self._input_name: str = ""

    def is_available(self) -> bool:
        return self.onnx_path.exists()

    def _ensure_loaded(self) -> ort.InferenceSession:
        if self._session is None:
            self._session = ort.InferenceSession(str(self.onnx_path), providers=["CPUExecutionProvider"])
            self._input_name = self._session.get_inputs()[0].name
        return self._session

    def extract(self, crop_rgb: np.ndarray) -> np.ndarray:
        sess = self._ensure_loaded()
        face = cv2.resize(crop_rgb, (112, 112), interpolation=cv2.INTER_LINEAR)
        # Standard InsightFace/ArcFace BGR/RGB normalization (x - 127.5) / 127.5
        bgr = cv2.cvtColor(face, cv2.COLOR_RGB2BGR)
        arr = (bgr.astype(np.float32) - 127.5) / 127.5
        chw = np.transpose(arr, (2, 0, 1))
        batch = np.expand_dims(chw, axis=0).astype(np.float32)
        outputs = sess.run(None, {self._input_name: batch})
        emb = np.asarray(outputs[0]).reshape(-1).astype(np.float32)
        norm = float(np.linalg.norm(emb))
        return emb / norm if norm > 0 else emb


class FaceRecognitionService:
    """
    Production biometric service supporting calibrated match/uncertain/unknown outputs
    using the winning evaluated architecture (ArcFace or FaceNet).
    """

    def __init__(self) -> None:
        self._facenet = FaceNetEmbedder(settings.models_dir / "facenet_vggface2.pt")
        self._arcface = ArcFaceOnnxEmbedder(settings.models_dir / "arcface_w600k_mbf.onnx")
        self._active_arch: Optional[str] = None
        self._calibrated_match_threshold: Optional[float] = None
        self._calibrated_uncertain_threshold: Optional[float] = None

    def _select_backend(self) -> FaceNetEmbedder | ArcFaceOnnxEmbedder:
        if self._active_arch is None:
            eval_path = settings.models_dir / "face_evaluation.json"
            if eval_path.exists():
                try:
                    data = json.loads(eval_path.read_text(encoding="utf-8"))
                    winner = str(data.get("selected_model", "")).lower()
                    cand = (data.get("candidates") or {}).get(winner) or {}
                    if "recommended_match_threshold" in cand:
                        self._calibrated_match_threshold = float(cand["recommended_match_threshold"])
                    if "recommended_uncertain_threshold" in cand:
                        self._calibrated_uncertain_threshold = float(cand["recommended_uncertain_threshold"])
                    if winner == "arcface" and self._arcface.is_available():
                        self._active_arch = "arcface"
                    elif winner == "facenet" and self._facenet.is_available():
                        self._active_arch = "facenet"
                except Exception:
                    pass
            if self._active_arch is None:
                if self._arcface.is_available():
                    self._active_arch = "arcface"
                elif self._facenet.is_available():
                    self._active_arch = "facenet"
                else:
                    raise RuntimeError("Model Face Recognition belum tersedia di ai_service/models/.")

        return self._arcface if self._active_arch == "arcface" else self._facenet

    def enroll_face(self, image_bytes: bytes) -> Dict:
        try:
            img = decode_image_bytes(image_bytes)
        except InvalidImageError as exc:
            return {"success": False, "error": str(exc)}

        det = face_detector.detect_primary_face(img, target_size=(160, 160))
        if not det.face_detected or det.crop_rgb is None:
            return {
                "success": False,
                "face_detected": det.face_detected,
                "face_count": det.face_count,
                "quality_score": det.quality_score,
                "error": det.reason or "Wajah tidak memenuhi syarat enrollment.",
            }

        backend = self._select_backend()
        t0 = time.perf_counter()
        emb = backend.extract(det.crop_rgb)
        latency_ms = round((time.perf_counter() - t0) * 1000.0, 2)

        return {
            "success": True,
            "face_detected": True,
            "face_count": det.face_count,
            "bounding_box": list(det.bounding_box) if det.bounding_box else None,
            "quality_score": det.quality_score,
            "model_version": backend.model_version,
            "embedding_dim": backend.embedding_dim,
            "embedding": [round(float(x), 6) for x in emb.tolist()],
            "latency_ms": latency_ms,
        }

    def recognize_face(self, image_bytes: bytes, candidates: List[Dict]) -> Dict:
        try:
            img = decode_image_bytes(image_bytes)
        except InvalidImageError as exc:
            return {"status": "failed", "match_status": "invalid_image", "error": str(exc), "candidates": []}

        det = face_detector.detect_primary_face(img, target_size=(160, 160))
        if not det.face_detected or det.crop_rgb is None:
            return {
                "status": "no_face",
                "match_status": "unknown",
                "face_detected": det.face_detected,
                "face_count": det.face_count,
                "quality_score": det.quality_score,
                "error": det.reason or "Wajah tidak terdeteksi.",
                "candidates": [],
            }

        backend = self._select_backend()
        t0 = time.perf_counter()
        probe = backend.extract(det.crop_rgb)

        scored: List[Dict] = []
        for c in candidates:
            vec_raw = c.get("embedding")
            if not isinstance(vec_raw, list) or len(vec_raw) != backend.embedding_dim:
                continue
            ref = np.asarray(vec_raw, dtype=np.float32)
            ref_norm = float(np.linalg.norm(ref))
            if ref_norm <= 0:
                continue
            ref = ref / ref_norm
            sim = float(np.dot(probe, ref))
            scored.append(
                {
                    "student_id": str(c.get("student_id", "")),
                    "student_name": str(c.get("student_name", "")),
                    "similarity": round(sim, 5),
                }
            )

        scored.sort(key=lambda r: r["similarity"], reverse=True)
        latency_ms = round((time.perf_counter() - t0) * 1000.0, 2)

        if not scored:
            return {
                "status": "completed",
                "match_status": "unknown",
                "matched_student_id": None,
                "confidence_score": 0.0,
                "requires_teacher_verification": True,
                "model_version": backend.model_version,
                "quality_score": det.quality_score,
                "latency_ms": latency_ms,
                "candidates": [],
                "message": "Tidak ada data biometrik berpersetujuan pada kelas ini untuk dicocokkan.",
            }

        best = scored[0]
        score = float(best["similarity"])
        match_th = (
            self._calibrated_match_threshold
            if self._calibrated_match_threshold is not None
            else settings.face_match_threshold
        )
        uncertain_th = (
            self._calibrated_uncertain_threshold
            if self._calibrated_uncertain_threshold is not None
            else settings.face_uncertain_threshold
        )

        if score >= match_th:
            match_status = "match"
            matched_id = best["student_id"]
        elif score >= uncertain_th:
            match_status = "uncertain"
            matched_id = best["student_id"]
        else:
            match_status = "unknown"
            matched_id = None

        return {
            "status": "completed",
            "match_status": match_status,
            "matched_student_id": matched_id,
            "matched_student_name": best["student_name"] if matched_id else None,
            "confidence_score": max(0.0, round(score, 5)),
            "thresholds": {"match": match_th, "uncertain": uncertain_th},
            "requires_teacher_verification": True,
            "model_version": backend.model_version,
            "face_count": det.face_count,
            "bounding_box": list(det.bounding_box) if det.bounding_box else None,
            "quality_score": det.quality_score,
            "latency_ms": latency_ms,
            "candidates": scored[:3],
        }


face_service = FaceRecognitionService()
