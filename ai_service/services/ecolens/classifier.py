from __future__ import annotations

import time
from pathlib import Path
from typing import Dict, List, Optional

import numpy as np
import torch
import torch.nn as nn
from torchvision import models

from app.config import settings
from preprocessing.image_pipeline import (
    InvalidImageError,
    decode_image_bytes,
    inspect_image_quality,
    preprocess_for_mobilenet,
)

LOCKED_ECOLENS_CLASSES = ["cardboard", "glass", "metal", "paper", "plastic", "trash"]


class EcoLensClassifier:
    """Inference wrapper for trained 6-class EcoLens MobileNetV2 model."""

    def __init__(self, model_path: Optional[Path] = None, confidence_threshold: Optional[float] = None) -> None:
        self.model_path = model_path or (settings.models_dir / "ecolens_mobilenetv2.pt")
        self.confidence_threshold = (
            confidence_threshold if confidence_threshold is not None else settings.ecolens_confidence_threshold
        )
        self._model: Optional[nn.Module] = None
        self._classes: List[str] = list(LOCKED_ECOLENS_CLASSES)
        self.model_version: str = "1.0.0-mobilenetv2-trashnet"

    @property
    def is_loaded(self) -> bool:
        return self._model is not None

    def ensure_loaded(self) -> bool:
        if self._model is not None:
            return True
        if not self.model_path.exists():
            return False

        ckpt = torch.load(self.model_path, map_location="cpu", weights_only=True)
        model = models.mobilenet_v2(weights=None)
        in_features = model.classifier[1].in_features
        classes = list(ckpt.get("classes", LOCKED_ECOLENS_CLASSES))
        model.classifier = nn.Sequential(
            nn.Dropout(p=0.25),
            nn.Linear(in_features, len(classes)),
        )
        model.load_state_dict(ckpt["model_state_dict"])
        model.eval()
        self._model = model
        self._classes = classes
        self.model_version = str(ckpt.get("model_version", self.model_version))
        return True

    def predict_bytes(self, image_bytes: bytes) -> Dict:
        try:
            img = decode_image_bytes(image_bytes)
        except InvalidImageError as exc:
            return {
                "processing_status": "failed",
                "predicted_label": None,
                "confidence_score": 0.0,
                "is_uncertain": True,
                "model_version": self.model_version,
                "error_message": str(exc),
                "top_candidates": [],
            }

        quality = inspect_image_quality(img, min_side=48)
        if not quality.is_acceptable:
            return {
                "processing_status": "failed",
                "predicted_label": None,
                "confidence_score": 0.0,
                "is_uncertain": True,
                "model_version": self.model_version,
                "error_message": quality.reason,
                "image_quality": {
                    "width": quality.width,
                    "height": quality.height,
                    "brightness": quality.brightness,
                    "sharpness": quality.sharpness,
                },
                "top_candidates": [],
            }

        if not self.ensure_loaded():
            return {
                "processing_status": "failed",
                "predicted_label": None,
                "confidence_score": 0.0,
                "is_uncertain": True,
                "model_version": "unavailable",
                "error_message": "Model EcoLens AI belum tersedia/terlatih di server.",
                "top_candidates": [],
            }

        assert self._model is not None
        t0 = time.perf_counter()
        tensor_np = preprocess_for_mobilenet(img, target_size=(224, 224))
        with torch.no_grad():
            logits = self._model(torch.from_numpy(tensor_np))
            probs = torch.softmax(logits, dim=1).squeeze(0).cpu().numpy()
        latency_ms = round((time.perf_counter() - t0) * 1000.0, 2)

        ranked_idx = np.argsort(-probs)
        top_idx = int(ranked_idx[0])
        top_conf = round(float(probs[top_idx]), 5)
        raw_label = self._classes[top_idx]
        is_uncertain = top_conf < self.confidence_threshold

        return {
            "processing_status": "completed",
            "predicted_label": "unknown" if is_uncertain else raw_label,
            "raw_top_label": raw_label,
            "confidence_score": top_conf,
            "threshold": self.confidence_threshold,
            "is_uncertain": is_uncertain,
            "warning": (
                "Tingkat keyakinan model rendah. Silakan foto ulang dengan pencahayaan jelas atau laporkan koreksi."
                if is_uncertain
                else None
            ),
            "model_version": self.model_version,
            "inference_ms": latency_ms,
            "image_quality": {
                "width": quality.width,
                "height": quality.height,
                "brightness": quality.brightness,
                "sharpness": quality.sharpness,
            },
            "top_candidates": [
                {"label": self._classes[int(i)], "confidence": round(float(probs[int(i)]), 5)}
                for i in ranked_idx[:3]
            ],
        }


classifier_instance = EcoLensClassifier()
