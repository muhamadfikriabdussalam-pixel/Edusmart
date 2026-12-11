from __future__ import annotations

import json
import sys
import time
from pathlib import Path
from typing import Dict, List, Tuple

import numpy as np
import torch
import torch.nn as nn
from PIL import Image
from sklearn.metrics import classification_report, confusion_matrix, f1_score
from torch.utils.data import DataLoader, Dataset
from torchvision import models, transforms

sys.path.insert(0, str(Path(__file__).resolve().parent.parent))

from preprocessing.image_pipeline import IMAGENET_MEAN, IMAGENET_STD
from training.prepare_trashnet import ECOLENS_CLASSES, download_and_prepare_trashnet


class ManifestImageDataset(Dataset):
    def __init__(self, dataset_root: Path, items: List[Dict], transform: transforms.Compose) -> None:
        self.dataset_root = dataset_root
        self.items = items
        self.transform = transform

    def __len__(self) -> int:
        return len(self.items)

    def __getitem__(self, idx: int) -> Tuple[torch.Tensor, int]:
        rec = self.items[idx]
        with Image.open(self.dataset_root / rec["path"]) as img:
            rgb = img.convert("RGB")
            tensor = self.transform(rgb)
        return tensor, int(rec["label_index"])


def build_mobilenet_v2(num_classes: int = 6, pretrained: bool = True) -> nn.Module:
    weights = models.MobileNet_V2_Weights.DEFAULT if pretrained else None
    model = models.mobilenet_v2(weights=weights)
    in_features = model.classifier[1].in_features
    model.classifier = nn.Sequential(
        nn.Dropout(p=0.25),
        nn.Linear(in_features, num_classes),
    )
    return model


def evaluate_loader(model: nn.Module, loader: DataLoader, device: torch.device) -> Dict:
    model.eval()
    all_preds: List[int] = []
    all_probs: List[float] = []
    all_labels: List[int] = []
    latencies_ms: List[float] = []

    with torch.no_grad():
        for inputs, labels in loader:
            t0 = time.perf_counter()
            inputs = inputs.to(device)
            logits = model(inputs)
            probs = torch.softmax(logits, dim=1)
            max_probs, preds = torch.max(probs, dim=1)
            dt_ms = (time.perf_counter() - t0) * 1000.0
            latencies_ms.append(dt_ms / max(1, inputs.size(0)))

            all_preds.extend(preds.cpu().tolist())
            all_probs.extend(max_probs.cpu().tolist())
            all_labels.extend(labels.tolist())

    acc = float(np.mean(np.array(all_preds) == np.array(all_labels)))
    macro_f1 = float(f1_score(all_labels, all_preds, average="macro"))
    return {
        "accuracy": round(acc, 4),
        "macro_f1": round(macro_f1, 4),
        "preds": all_preds,
        "probs": all_probs,
        "labels": all_labels,
        "avg_inference_ms": round(float(np.mean(latencies_ms)), 3),
    }


def calibrate_threshold(probs: List[float], preds: List[int], labels: List[int]) -> Dict:
    """Sweeps confidence thresholds on validation split to document coverage vs accuracy."""
    best_thresh = 0.55
    best_score = -1.0
    sweep = []
    probs_arr = np.array(probs)
    correct_arr = np.array(preds) == np.array(labels)

    for th in [0.40, 0.50, 0.55, 0.60, 0.65, 0.70, 0.75]:
        mask = probs_arr >= th
        coverage = float(np.mean(mask))
        accepted_acc = float(np.mean(correct_arr[mask])) if np.any(mask) else 0.0
        sweep.append(
            {
                "threshold": th,
                "coverage": round(coverage, 4),
                "accepted_accuracy": round(accepted_acc, 4),
            }
        )
        # Prefer thresholds keeping >=85% coverage while lifting accepted accuracy
        score = accepted_acc * 0.7 + coverage * 0.3 if coverage >= 0.75 else accepted_acc * 0.4
        if score > best_score:
            best_score = score
            best_thresh = th

    return {"recommended_threshold": best_thresh, "sweep": sweep}


def train_and_evaluate(epochs: int = 8, batch_size: int = 32, lr: float = 3e-4) -> Dict:
    ai_root = Path(__file__).resolve().parent.parent
    dataset_root = ai_root / "datasets" / "trashnet"
    models_dir = ai_root / "models"
    models_dir.mkdir(parents=True, exist_ok=True)

    manifest_path = dataset_root / "split_manifest.json"
    if manifest_path.exists():
        manifest = json.loads(manifest_path.read_text(encoding="utf-8"))
    else:
        manifest = download_and_prepare_trashnet(dataset_root)

    train_tf = transforms.Compose(
        [
            transforms.RandomResizedCrop(224, scale=(0.8, 1.0)),
            transforms.RandomHorizontalFlip(),
            transforms.RandomRotation(15),
            transforms.ColorJitter(brightness=0.15, contrast=0.15),
            transforms.ToTensor(),
            transforms.Normalize(mean=IMAGENET_MEAN.tolist(), std=IMAGENET_STD.tolist()),
        ]
    )
    eval_tf = transforms.Compose(
        [
            transforms.Resize((224, 224)),
            transforms.ToTensor(),
            transforms.Normalize(mean=IMAGENET_MEAN.tolist(), std=IMAGENET_STD.tolist()),
        ]
    )

    train_ds = ManifestImageDataset(dataset_root, manifest["splits"]["train"], train_tf)
    val_ds = ManifestImageDataset(dataset_root, manifest["splits"]["val"], eval_tf)
    test_ds = ManifestImageDataset(dataset_root, manifest["splits"]["test"], eval_tf)

    train_loader = DataLoader(train_ds, batch_size=batch_size, shuffle=True, num_workers=0)
    val_loader = DataLoader(val_ds, batch_size=batch_size, shuffle=False, num_workers=0)
    test_loader = DataLoader(test_ds, batch_size=batch_size, shuffle=False, num_workers=0)

    device = torch.device("cuda" if torch.cuda.is_available() else "cpu")
    model = build_mobilenet_v2(num_classes=len(ECOLENS_CLASSES), pretrained=True).to(device)

    # Fine-tune last inverted residual stages + classifier head for faster, strong CPU convergence
    for name, param in model.named_parameters():
        if name.startswith("features."):
            layer_idx = int(name.split(".")[1])
            param.requires_grad = layer_idx >= 10
        else:
            param.requires_grad = True

    criterion = nn.CrossEntropyLoss()
    optimizer = torch.optim.AdamW(
        [p for p in model.parameters() if p.requires_grad],
        lr=lr,
        weight_decay=1e-4,
    )

    ckpt_path = models_dir / "ecolens_mobilenetv2.pt"
    best_val_f1 = -1.0
    history = []

    print(f"Training MobileNetV2 on {device} (train={len(train_ds)}, val={len(val_ds)}, test={len(test_ds)})...")
    for epoch in range(1, epochs + 1):
        model.train()
        total_loss = 0.0
        for inputs, labels in train_loader:
            inputs, labels = inputs.to(device), labels.to(device)
            optimizer.zero_grad()
            logits = model(inputs)
            loss = criterion(logits, labels)
            loss.backward()
            optimizer.step()
            total_loss += float(loss.item()) * inputs.size(0)

        avg_loss = total_loss / max(1, len(train_ds))
        val_metrics = evaluate_loader(model, val_loader, device)
        history.append(
            {
                "epoch": epoch,
                "train_loss": round(avg_loss, 4),
                "val_accuracy": val_metrics["accuracy"],
                "val_macro_f1": val_metrics["macro_f1"],
            }
        )
        print(
            f"Epoch {epoch}/{epochs} - loss={avg_loss:.4f} val_acc={val_metrics['accuracy']:.4f} val_macro_f1={val_metrics['macro_f1']:.4f}"
        )
        if val_metrics["macro_f1"] > best_val_f1:
            best_val_f1 = val_metrics["macro_f1"]
            torch.save(
                {
                    "model_state_dict": model.state_dict(),
                    "classes": ECOLENS_CLASSES,
                    "architecture": "MobileNetV2 (ImageNet pretrained + features[10:] fine-tuned)",
                    "model_version": "1.0.0-mobilenetv2-trashnet",
                },
                ckpt_path,
            )

    best_state = torch.load(ckpt_path, map_location=device, weights_only=True)
    model.load_state_dict(best_state["model_state_dict"])

    val_final = evaluate_loader(model, val_loader, device)
    cal = calibrate_threshold(val_final["probs"], val_final["preds"], val_final["labels"])

    test_metrics = evaluate_loader(model, test_loader, device)
    cls_report = classification_report(
        test_metrics["labels"],
        test_metrics["preds"],
        target_names=ECOLENS_CLASSES,
        output_dict=True,
        zero_division=0,
    )
    cm = confusion_matrix(test_metrics["labels"], test_metrics["preds"]).tolist()
    model_size_mb = round(ckpt_path.stat().st_size / (1024 * 1024), 3)

    report = {
        "module_name": "ecolens",
        "model_name": "EcoLens MobileNetV2",
        "model_version": "1.0.0-mobilenetv2-trashnet",
        "architecture": "MobileNetV2 Transfer Learning (PyTorch 2.15)",
        "device": str(device),
        "dataset_version": manifest["dataset_version"],
        "dataset_source": manifest["source_url"],
        "dataset_license": manifest["license"],
        "classes": ECOLENS_CLASSES,
        "split_counts": {
            "train": len(train_ds),
            "val": len(val_ds),
            "test": len(test_ds),
        },
        "training_config": {
            "epochs": epochs,
            "batch_size": batch_size,
            "learning_rate": lr,
            "optimizer": "AdamW",
            "fine_tuned_from_block": 10,
        },
        "preprocessing_config": {
            "input_size": [224, 224],
            "color_space": "RGB",
            "mean": IMAGENET_MEAN.tolist(),
            "std": IMAGENET_STD.tolist(),
        },
        "validation_calibration": cal,
        "test_metrics": {
            "accuracy": test_metrics["accuracy"],
            "macro_f1": test_metrics["macro_f1"],
            "avg_inference_ms_per_image": test_metrics["avg_inference_ms"],
            "model_size_mb": model_size_mb,
            "per_class": {
                cls: {
                    "precision": round(float(cls_report[cls]["precision"]), 4),
                    "recall": round(float(cls_report[cls]["recall"]), 4),
                    "f1_score": round(float(cls_report[cls]["f1-score"]), 4),
                    "support": int(cls_report[cls]["support"]),
                }
                for cls in ECOLENS_CLASSES
            },
            "confusion_matrix": cm,
        },
        "training_history": history,
    }

    eval_path = models_dir / "ecolens_evaluation.json"
    eval_path.write_text(json.dumps(report, indent=2), encoding="utf-8")
    print(
        f"Test Evaluation Complete -> Accuracy={test_metrics['accuracy']:.4f}, Macro-F1={test_metrics['macro_f1']:.4f}, Threshold={cal['recommended_threshold']}"
    )
    return report


if __name__ == "__main__":
    train_and_evaluate()
