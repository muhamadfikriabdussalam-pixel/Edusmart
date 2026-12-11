from __future__ import annotations

import io
from dataclasses import dataclass
from typing import Tuple

import cv2
import numpy as np
from PIL import Image, ImageOps, UnidentifiedImageError

IMAGENET_MEAN = np.array([0.485, 0.456, 0.406], dtype=np.float32)
IMAGENET_STD = np.array([0.229, 0.224, 0.225], dtype=np.float32)


class InvalidImageError(ValueError):
    """Raised when an uploaded image cannot be decoded or fails quality requirements."""


@dataclass
class ImageQualityReport:
    width: int
    height: int
    brightness: float
    sharpness: float
    is_acceptable: bool
    reason: str | None = None


def decode_image_bytes(image_bytes: bytes) -> Image.Image:
    """Safely decodes raw image bytes and applies EXIF orientation in RGB format."""
    if not image_bytes:
        raise InvalidImageError("Berkas gambar kosong.")
    try:
        with Image.open(io.BytesIO(image_bytes)) as img:
            img.verify()
        with Image.open(io.BytesIO(image_bytes)) as img2:
            oriented = ImageOps.exif_transpose(img2)
            return oriented.convert("RGB")
    except (UnidentifiedImageError, OSError, ValueError) as exc:
        raise InvalidImageError(f"Format gambar tidak valid atau rusak: {exc}") from exc


def inspect_image_quality(img: Image.Image, min_side: int = 48) -> ImageQualityReport:
    """Computes dimensions, mean brightness, and Laplacian sharpness score."""
    w, h = img.size
    if w < min_side or h < min_side:
        return ImageQualityReport(
            width=w,
            height=h,
            brightness=0.0,
            sharpness=0.0,
            is_acceptable=False,
            reason=f"Resolusi gambar terlalu kecil ({w}x{h}). Minimal {min_side}x{min_side} piksel.",
        )

    gray = cv2.cvtColor(np.array(img), cv2.COLOR_RGB2GRAY)
    brightness = float(np.mean(gray))
    sharpness = float(cv2.Laplacian(gray, cv2.CV_64F).var())

    if brightness < 15.0:
        return ImageQualityReport(
            width=w,
            height=h,
            brightness=brightness,
            sharpness=sharpness,
            is_acceptable=False,
            reason="Gambar terlalu gelap. Ambil ulang di pencahayaan yang lebih baik.",
        )
    if brightness > 248.0:
        return ImageQualityReport(
            width=w,
            height=h,
            brightness=brightness,
            sharpness=sharpness,
            is_acceptable=False,
            reason="Gambar terlalu silau/overexposed.",
        )

    return ImageQualityReport(
        width=w,
        height=h,
        brightness=round(brightness, 2),
        sharpness=round(sharpness, 2),
        is_acceptable=True,
        reason=None,
    )


def preprocess_for_mobilenet(img: Image.Image, target_size: Tuple[int, int] = (224, 224)) -> np.ndarray:
    """
    Produces a CHW float32 tensor array normalized with ImageNet statistics,
    consistent across training evaluation and inference.
    """
    resized = img.resize(target_size, Image.Resampling.BILINEAR)
    arr = np.asarray(resized, dtype=np.float32) / 255.0
    normalized = (arr - IMAGENET_MEAN) / IMAGENET_STD
    chw = np.transpose(normalized, (2, 0, 1))
    return np.expand_dims(chw, axis=0).astype(np.float32)
