"""
CP-09 Smart Attendance Robustness Benchmark (YuNet + FaceNet under lighting and blur variations).
"""

from __future__ import annotations

import json
import sys
import time
from pathlib import Path
from typing import Callable, Dict, List, Tuple

import cv2
import numpy as np
from PIL import Image
from sklearn.datasets import fetch_lfw_people

sys.path.insert(0, str(Path(__file__).resolve().parent.parent))

from services.face_recognition.detector import face_detector
from services.face_recognition.service import FaceNetEmbedder


def to_uint8_rgb(img: np.ndarray) -> np.ndarray:
    arr = img * (255.0 if img.max() <= 1.0 else 1.0)
    return np.clip(arr, 0, 255).astype(np.uint8)


def evaluate_condition(
    label: str,
    transform: Callable[[np.ndarray], np.ndarray],
    templates: Dict[int, np.ndarray],
    probes: List[Tuple[int, np.ndarray]],
    embedder: FaceNetEmbedder,
    threshold: float = 0.60,
) -> Dict:
    registered_ids = set(templates.keys())
    detected_count = 0
    tp = fp = tn = fn = 0
    genuine_accepts = genuine_total = impostor_accepts = impostor_total = 0
    latencies: List[float] = []

    for true_id, raw_rgb in probes:
        cond_rgb = transform(raw_rgb)
        t0 = time.perf_counter()
        det = face_detector.detect_primary_face(Image.fromarray(cond_rgb), target_size=(160, 160))
        if not det.face_detected or det.crop_rgb is None:
            latencies.append((time.perf_counter() - t0) * 1000.0)
            if true_id in registered_ids:
                genuine_total += 1
                fn += 1
            else:
                impostor_total += 1
                tn += 1
            continue

        detected_count += 1
        pvec = embedder.extract(det.crop_rgb)
        best_id = None
        best_sim = -1.0
        for gid, gvec in templates.items():
            sim = float(np.dot(pvec, gvec))
            if sim > best_sim:
                best_sim = sim
                best_id = gid
        latencies.append((time.perf_counter() - t0) * 1000.0)

        accepted = best_sim >= threshold
        if true_id in registered_ids:
            genuine_total += 1
            if accepted and best_id == true_id:
                tp += 1
                genuine_accepts += 1
            elif accepted and best_id != true_id:
                fp += 1
            else:
                fn += 1
        else:
            impostor_total += 1
            if accepted:
                fp += 1
                impostor_accepts += 1
            else:
                tn += 1

    tar = genuine_accepts / max(1, genuine_total)
    far = impostor_accepts / max(1, impostor_total)
    frr = 1.0 - tar
    acc = (tp + tn) / max(1, genuine_total + impostor_total)
    return {
        "condition": label,
        "probes_total": len(probes),
        "face_detection_rate": round(detected_count / max(1, len(probes)), 4),
        "threshold": threshold,
        "accuracy": round(acc, 4),
        "tar": round(tar, 4),
        "far": round(far, 4),
        "frr": round(frr, 4),
        "avg_e2e_ms": round(float(np.mean(latencies)), 2),
    }


def main() -> int:
    ai_root = Path(__file__).resolve().parent.parent
    weights_path = ai_root / "models" / "facenet_vggface2.pt"
    embedder = FaceNetEmbedder(weights_path)

    lfw = fetch_lfw_people(
        data_home=str(ai_root / "datasets" / "sklearn_cache"),
        min_faces_per_person=6,
        resize=1.0,
        color=True,
    )
    unique_ids = sorted(set(int(y) for y in lfw.target))
    registered_ids = unique_ids[:12]
    impostor_ids = unique_ids[12:20]

    by_id: Dict[int, List[np.ndarray]] = {}
    probes: List[Tuple[int, np.ndarray]] = []

    for pid in registered_ids:
        idxs = np.where(lfw.target == pid)[0]
        for gi in idxs[:2]:
            rgb = to_uint8_rgb(lfw.images[gi])
            det = face_detector.detect_primary_face(Image.fromarray(rgb), target_size=(160, 160))
            crop = det.crop_rgb if (det.face_detected and det.crop_rgb is not None) else rgb
            by_id.setdefault(pid, []).append(embedder.extract(crop))
        for pi in idxs[2:6]:
            probes.append((pid, to_uint8_rgb(lfw.images[pi])))

    for iid in impostor_ids:
        idxs = np.where(lfw.target == iid)[0]
        for pi in idxs[:3]:
            probes.append((iid, to_uint8_rgb(lfw.images[pi])))

    templates: Dict[int, np.ndarray] = {}
    for pid, vecs in by_id.items():
        avg = np.mean(np.stack(vecs, axis=0), axis=0)
        norm = float(np.linalg.norm(avg))
        templates[pid] = avg / norm if norm > 0 else avg

    conditions: List[Tuple[str, Callable[[np.ndarray], np.ndarray]]] = [
        ("baseline", lambda x: x),
        ("low_light_50pct", lambda x: np.clip(x.astype(np.float32) * 0.50, 0, 255).astype(np.uint8)),
        ("high_exposure_plus45", lambda x: np.clip(x.astype(np.float32) * 1.35 + 30.0, 0, 255).astype(np.uint8)),
        ("mild_gaussian_blur", lambda x: cv2.GaussianBlur(x, (5, 5), 1.5)),
    ]

    report_rows = [evaluate_condition(lbl, fn, templates, probes, embedder) for lbl, fn in conditions]
    out = {
        "pipeline": "YuNet (face_detection_yunet_2023mar.onnx) + FaceNet (facenet-vggface2-inceptionresnetv1-v1)",
        "dataset": "LFW (12 registered, 8 impostor)",
        "operating_threshold": 0.60,
        "conditions": report_rows,
    }
    out_path = ai_root / "models" / "face_robustness.json"
    out_path.write_text(json.dumps(out, indent=2), encoding="utf-8")
    for r in report_rows:
        print(f"{r['condition']}: det_rate={r['face_detection_rate']}, acc={r['accuracy']}, tar={r['tar']}, far={r['far']}, frr={r['frr']}, avg_ms={r['avg_e2e_ms']}")
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
