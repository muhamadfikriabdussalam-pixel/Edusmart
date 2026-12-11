from __future__ import annotations

import re
from dataclasses import dataclass
from typing import List


@dataclass
class TextChunk:
    chunk_index: int
    chunk_text: str
    token_count: int


def clean_text(raw: str) -> str:
    """Normalizes whitespace and strips control characters while preserving paragraph boundaries."""
    text = raw.replace("\r\n", "\n").replace("\r", "\n")
    text = re.sub(r"[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]", "", text)
    text = re.sub(r"[ \t]+", " ", text)
    text = re.sub(r"\n{3,}", "\n\n", text)
    return text.strip()


def estimate_token_count(text: str) -> int:
    """Approximate word/subword token count without requiring external tokenizers."""
    words = re.findall(r"\S+", text)
    return max(1, int(len(words) * 1.3)) if words else 0


def chunk_document(text: str, max_chars: int = 600, overlap_chars: int = 120) -> List[TextChunk]:
    """
    Splits cleaned document text into coherent overlapping chunks on sentence/paragraph
    boundaries so context stays intact during RAG retrieval.
    """
    cleaned = clean_text(text)
    if not cleaned:
        return []

    if len(cleaned) <= max_chars:
        return [TextChunk(chunk_index=0, chunk_text=cleaned, token_count=estimate_token_count(cleaned))]

    paragraphs = [p.strip() for p in cleaned.split("\n\n") if p.strip()]
    units: List[str] = []
    for para in paragraphs:
        if len(para) <= max_chars:
            units.append(para)
        else:
            sentences = re.split(r"(?<=[.!?])\s+", para)
            for s in sentences:
                s = s.strip()
                if not s:
                    continue
                if len(s) <= max_chars:
                    units.append(s)
                else:
                    for start in range(0, len(s), max(1, max_chars - overlap_chars)):
                        units.append(s[start : start + max_chars].strip())

    chunks: List[TextChunk] = []
    current = ""
    for unit in units:
        candidate = f"{current}\n\n{unit}".strip() if current else unit
        if len(candidate) <= max_chars:
            current = candidate
        else:
            if current:
                chunks.append(
                    TextChunk(
                        chunk_index=len(chunks),
                        chunk_text=current,
                        token_count=estimate_token_count(current),
                    )
                )
            overlap = current[-overlap_chars:].strip() if current and overlap_chars > 0 else ""
            if overlap and len(f"{overlap} {unit}") <= max_chars:
                current = f"{overlap}\n{unit}".strip()
            else:
                current = unit

    if current:
        chunks.append(
            TextChunk(
                chunk_index=len(chunks),
                chunk_text=current,
                token_count=estimate_token_count(current),
            )
        )

    return chunks
