from __future__ import annotations

import threading
import urllib.request
from dataclasses import dataclass
from pathlib import Path
from typing import Optional, Tuple

import cv2
import numpy as np
from PIL import Image

YUNET_URL = "https://github.com/opencv/opencv_zoo/raw/main/models/face_detection_yunet/face_detection_yunet_2023mar.onnx"


@dataclass
class FaceDetectionResult:
    face_detected: bool
    face_count: int
    bounding_box: Optional[Tuple[int, int, int, int]]
    quality_score: float
    brightness: float
    sharpness: float
    crop_rgb: Optional[np.ndarray]
    reason: Optional[str] = None


class FaceDetector:
    """
    OpenCV 5 FaceDetectorYN (YuNet CNN) face detector & quality verifier for Smart Attendance.
    """

    def __init__(self, model_path: Optional[Path] = None) -> None:
        base_models = Path(__file__).resolve().parent.parent.parent / "models"
        self.model_path = model_path or (base_models / "face_detection_yunet_2023mar.onnx")
        self._lock = threading.Lock()

    def ensure_model(self) -> Path:
        if not self.model_path.exists():
            self.model_path.parent.mkdir(parents=True, exist_ok=True)
            urllib.request.urlretrieve(YUNET_URL, self.model_path)
        return self.model_path

    def detect_primary_face(
        self,
        img: Image.Image,
        min_face_size: int = 32,
        target_size: Tuple[int, int] = (160, 160),
    ) -> FaceDetectionResult:
        rgb = np.asarray(img.convert("RGB"))
        h_img, w_img = rgb.shape[:2]
        bgr = cv2.cvtColor(rgb, cv2.COLOR_RGB2BGR)
        gray = cv2.cvtColor(rgb, cv2.COLOR_RGB2GRAY)

        model_file = self.ensure_model()
        with self._lock:
            detector = cv2.FaceDetectorYN.create(
                str(model_file),
                "",
                (w_img, h_img),
                score_threshold=0.55,
                nms_threshold=0.3,
                top_k=50,
            )
            _, faces = detector.detect(bgr)

        valid_faces = []
        if faces is not None:
            for row in faces:
                x, y, w, h = int(row[0]), int(row[1]), int(row[2]), int(row[3])
                det_conf = float(row[14])
                if w >= min_face_size and h >= min_face_size:
                    valid_faces.append((x, y, w, h, det_conf))

        if not valid_faces:
            return FaceDetectionResult(
                face_detected=False,
                face_count=0,
                bounding_box=None,
                quality_score=0.0,
                brightness=round(float(np.mean(gray)), 2),
                sharpness=round(float(cv2.Laplacian(gray, cv2.CV_64F).var()), 2),
                crop_rgb=None,
                reason="Wajah tidak terdeteksi pada gambar. Pastikan wajah menghadap kamera dengan pencahayaan cukup.",
            )

        valid_faces.sort(key=lambda f: f[2] * f[3], reverse=True)
        x, y, w, h, det_conf = valid_faces[0]

        pad_x = int(w * 0.12)
        pad_y = int(h * 0.12)
        x1 = max(0, x - pad_x)
        y1 = max(0, y - pad_y)
        x2 = min(w_img, x + w + pad_x)
        y2 = min(h_img, y + h + pad_y)

        crop = rgb[y1:y2, x1:x2]
        if crop.size == 0:
            return FaceDetectionResult(
                face_detected=False,
                face_count=0,
                bounding_box=None,
                quality_score=0.0,
                brightness=round(float(np.mean(gray)), 2),
                sharpness=0.0,
                crop_rgb=None,
                reason="Area wajah di luar batas bingkai gambar.",
            )

        crop_gray = cv2.cvtColor(crop, cv2.COLOR_RGB2GRAY)
        brightness = float(np.mean(crop_gray))
        sharpness = float(cv2.Laplacian(crop_gray, cv2.CV_64F).var())

        brightness_score = 1.0 - min(1.0, abs(brightness - 128.0) / 128.0)
        sharpness_score = min(1.0, sharpness / 120.0)
        size_score = min(1.0, min(w, h) / 100.0)
        quality_score = round(
            float(0.30 * brightness_score + 0.35 * sharpness_score + 0.20 * size_score + 0.15 * min(1.0, det_conf)),
            5,
        )

        if quality_score < 0.15:
            return FaceDetectionResult(
                face_detected=True,
                face_count=len(valid_faces),
                bounding_box=(max(0, x), max(0, y), w, h),
                quality_score=quality_score,
                brightness=round(brightness, 2),
                sharpness=round(sharpness, 2),
                crop_rgb=None,
                reason="Kualitas wajah terlalu buram atau gelap untuk ekstraksi biometrik.",
            )

        resized = cv2.resize(crop, target_size, interpolation=cv2.INTER_LINEAR)
        return FaceDetectionResult(
            face_detected=True,
            face_count=len(valid_faces),
            bounding_box=(max(0, x), max(0, y), w, h),
            quality_score=quality_score,
            brightness=round(brightness, 2),
            sharpness=round(sharpness, 2),
            crop_rgb=resized,
            reason=None,
        )


face_detector = FaceDetector()
