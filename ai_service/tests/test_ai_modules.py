from __future__ import annotations

import io
from pathlib import Path

import numpy as np
from fastapi.testclient import TestClient
from PIL import Image

from app.config import settings
from app.main import app
from knowledge_base.chunker import chunk_document, clean_text
from preprocessing.image_pipeline import (
    InvalidImageError,
    decode_image_bytes,
    inspect_image_quality,
    preprocess_for_mobilenet,
)
from services.ecolens.classifier import EcoLensClassifier
from services.face_recognition.service import face_service
from services.knowledge_assistant.providers import (
    ExtractiveFallbackLLMProvider,
    LocalDeterministicEmbeddingProvider,
)
from services.knowledge_assistant.rag_service import RagKnowledgeAssistantService


def _make_png_bytes(width: int = 128, height: int = 128, color: tuple[int, int, int] = (90, 140, 110)) -> bytes:
    arr = np.zeros((height, width, 3), dtype=np.uint8)
    arr[:, :] = color
    # Add light checker pattern so Laplacian sharpness is non-zero
    arr[::4, ::4] = (200, 210, 190)
    buf = io.BytesIO()
    Image.fromarray(arr, mode="RGB").save(buf, format="PNG")
    return buf.getvalue()


def test_image_pipeline_validates_and_preprocesses() -> None:
    try:
        decode_image_bytes(b"not-an-image")
        assert False, "Expected InvalidImageError"
    except InvalidImageError:
        pass

    img = decode_image_bytes(_make_png_bytes())
    quality = inspect_image_quality(img)
    assert quality.is_acceptable is True
    tensor = preprocess_for_mobilenet(img)
    assert tensor.shape == (1, 3, 224, 224)
    assert tensor.dtype == np.float32


def test_chunker_preserves_text_and_splits_with_overlap() -> None:
    long_text = "\n\n".join(
        [f"Paragraf {i}: Pengelolaan sampah 3R membantu mengurangi timbulan limbah di sekolah secara signifikan." for i in range(12)]
    )
    cleaned = clean_text(long_text)
    chunks = chunk_document(cleaned, max_chars=250, overlap_chars=40)
    assert len(chunks) >= 3
    assert chunks[0].chunk_index == 0
    assert all(c.token_count > 0 for c in chunks)


def test_rag_assistant_handles_missing_context_without_hallucination() -> None:
    class EmptyRag(RagKnowledgeAssistantService):
        def retrieve_relevant_chunks(self, query: str, top_k: int = 4):
            return []

    svc = EmptyRag(
        embedding_provider=LocalDeterministicEmbeddingProvider(),
        llm_provider=ExtractiveFallbackLLMProvider(),
    )
    res = svc.answer_question("Siapa pemenang Piala Dunia tahun 2099?")
    assert res["insufficient_context"] is True
    assert res["references_data"] == []
    assert "belum ditemukan" in res["answer_text"].lower()


def test_rag_assistant_returns_real_citations() -> None:
    class MockRag(RagKnowledgeAssistantService):
        def retrieve_relevant_chunks(self, query: str, top_k: int = 4):
            return [
                {
                    "chunk_id": "ch-1",
                    "document_id": "doc-1",
                    "document_title": "Prinsip 3R Sekolah",
                    "source_name": "KLHK Adiwiyata",
                    "source_url": "https://www.menlhk.go.id/",
                    "license": "Public Domain",
                    "chunk_text": "Reduce berarti mengurangi timbulan sampah sebelum tercipta, seperti membawa tumbler.",
                    "relevance_score": 0.88,
                }
            ]

    svc = MockRag(
        embedding_provider=LocalDeterministicEmbeddingProvider(),
        llm_provider=ExtractiveFallbackLLMProvider(),
    )
    res = svc.answer_question("Apa itu Reduce dalam 3R?")
    assert res["insufficient_context"] is False
    assert len(res["references_data"]) == 1
    assert res["references_data"][0]["document_id"] == "doc-1"
    assert "tumbler" in res["answer_text"].lower()


def test_ecolens_classifier_rejects_black_or_corrupt_image() -> None:
    clf = EcoLensClassifier()
    corrupt = clf.predict_bytes(b"corrupt")
    assert corrupt["processing_status"] == "failed"

    dark_buf = io.BytesIO()
    Image.new("RGB", (100, 100), (2, 2, 2)).save(dark_buf, format="PNG")
    dark = clf.predict_bytes(dark_buf.getvalue())
    assert dark["processing_status"] == "failed"


def test_internal_endpoints_enforce_internal_token() -> None:
    client = TestClient(app)
    health = client.get("/health")
    assert health.status_code == 200
    assert health.json()["success"] is True

    if settings.internal_token and settings.internal_token != "REPLACE_WITH_INTERNAL_SHARED_TOKEN":
        unauth = client.post(
            "/internal/assistant/chat",
            json={"question": "Apa itu plastik?"},
            headers={"X-Internal-Token": "wrong-token"},
        )
        assert unauth.status_code == 401


def test_face_service_rejects_image_without_face() -> None:
    res = face_service.enroll_face(_make_png_bytes(width=160, height=160))
    assert res["success"] is False
    assert res["face_detected"] is False

