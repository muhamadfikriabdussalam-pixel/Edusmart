from __future__ import annotations

import hashlib
import io
import json
import random
import urllib.request
import zipfile
from collections import defaultdict
from pathlib import Path
from typing import Dict, List

from PIL import Image, UnidentifiedImageError

ECOLENS_CLASSES = ["cardboard", "glass", "metal", "paper", "plastic", "trash"]
TRASHNET_ZIP_URL = "https://github.com/garythung/trashnet/raw/master/data/dataset-resized.zip"


def download_and_prepare_trashnet(dataset_root: Path, seed: int = 42) -> Dict:
    """
    Downloads and verifies the MIT-licensed TrashNet 6-class waste dataset,
    deduplicates exact image hashes to prevent split leakage, and writes
    a deterministic 70/15/15 train/val/test manifest.
    """
    dataset_root.mkdir(parents=True, exist_ok=True)
    zip_path = dataset_root / "dataset-resized.zip"
    extract_dir = dataset_root / "raw"

    if not zip_path.exists():
        print(f"Downloading TrashNet dataset from {TRASHNET_ZIP_URL} ...")
        urllib.request.urlretrieve(TRASHNET_ZIP_URL, zip_path)

    if not (extract_dir / "dataset-resized").exists():
        print("Extracting dataset-resized.zip ...")
        with zipfile.ZipFile(zip_path, "r") as zf:
            zf.extractall(extract_dir)

    source_dir = extract_dir / "dataset-resized"
    seen_hashes: set[str] = set()
    duplicates_removed = 0
    corrupted_removed = 0
    per_class_items: Dict[str, List[Dict]] = defaultdict(list)
    dimensions_sample: set[str] = set()
    formats_found: set[str] = set()

    for cls in ECOLENS_CLASSES:
        cls_dir = source_dir / cls
        if not cls_dir.is_dir():
            raise FileNotFoundError(f"Expected class directory missing: {cls_dir}")
        for img_path in sorted(cls_dir.iterdir()):
            if not img_path.is_file():
                continue
            raw_bytes = img_path.read_bytes()
            sha256 = hashlib.sha256(raw_bytes).hexdigest()
            if sha256 in seen_hashes:
                duplicates_removed += 1
                continue
            try:
                with Image.open(io.BytesIO(raw_bytes)) as im:
                    im.verify()
                with Image.open(io.BytesIO(raw_bytes)) as im2:
                    w, h = im2.size
                    fmt = im2.format or img_path.suffix.lstrip(".").upper()
                    dimensions_sample.add(f"{w}x{h}")
                    formats_found.add(fmt)
            except (UnidentifiedImageError, OSError, ValueError):
                corrupted_removed += 1
                continue

            seen_hashes.add(sha256)
            per_class_items[cls].append(
                {
                    "path": str(img_path.relative_to(dataset_root)).replace("\\", "/"),
                    "label": cls,
                    "label_index": ECOLENS_CLASSES.index(cls),
                    "sha256": sha256,
                }
            )

    rng = random.Random(seed)
    splits: Dict[str, List[Dict]] = {"train": [], "val": [], "test": []}
    class_counts: Dict[str, Dict[str, int]] = {}

    for cls in ECOLENS_CLASSES:
        items = list(per_class_items[cls])
        rng.shuffle(items)
        n = len(items)
        n_train = int(round(n * 0.70))
        n_val = int(round(n * 0.15))
        n_test = n - n_train - n_val

        splits["train"].extend(items[:n_train])
        splits["val"].extend(items[n_train : n_train + n_val])
        splits["test"].extend(items[n_train + n_val :])
        class_counts[cls] = {
            "total": n,
            "train": n_train,
            "val": n_val,
            "test": n_test,
        }

    manifest = {
        "dataset_name": "TrashNet (dataset-resized)",
        "source": "Gary Thung & Mindy Yang (Stanford CS229)",
        "source_url": "https://github.com/garythung/trashnet",
        "license": "MIT License",
        "dataset_version": "1.0-trashnet-resized-dedup",
        "classes": ECOLENS_CLASSES,
        "formats": sorted(formats_found),
        "dimensions": sorted(dimensions_sample)[:10],
        "split_ratio": {"train": 0.70, "val": 0.15, "test": 0.15},
        "seed": seed,
        "duplicates_removed": duplicates_removed,
        "corrupted_removed": corrupted_removed,
        "total_images": sum(c["total"] for c in class_counts.values()),
        "class_distribution": class_counts,
        "splits": splits,
    }

    manifest_path = dataset_root / "split_manifest.json"
    manifest_path.write_text(json.dumps(manifest, indent=2), encoding="utf-8")
    print(f"Prepared manifest at {manifest_path}: {manifest['total_images']} images across 6 classes.")
    return manifest


if __name__ == "__main__":
    root = Path(__file__).resolve().parent.parent / "datasets" / "trashnet"
    download_and_prepare_trashnet(root)
