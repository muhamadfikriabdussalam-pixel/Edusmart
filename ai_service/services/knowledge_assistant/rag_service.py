from __future__ import annotations

import json
import re
import time
from typing import Dict, List, Optional

import psycopg
from psycopg.rows import dict_row

from app.config import settings
from knowledge_base.chunker import chunk_document
from services.knowledge_assistant.providers import (
    BaseEmbeddingProvider,
    BaseLLMProvider,
    get_embedding_provider,
    get_llm_provider,
)


def _format_pgvector(vec: List[float]) -> str:
    return "[" + ",".join(f"{v:.6f}" for v in vec) + "]"


_ID_STOPWORDS = {
    "apa", "yang", "dan", "atau", "untuk", "dalam", "dengan", "dari", "oleh",
    "pada", "ke", "di", "berapa", "apakah", "bagaimana", "mengapa", "siapa",
    "jelaskan", "sebutkan", "berikan", "menurut", "saat", "ini", "itu",
    "tersebut", "dapat", "harus", "tidak", "bukan", "akan", "sudah", "belum",
}


def _keyword_overlap_score(query: str, text: str) -> float:
    q_words = {w for w in re.findall(r"[a-z0-9]{3,}", query.lower()) if w not in _ID_STOPWORDS}
    if not q_words:
        return 0.0
    t_words = set(re.findall(r"[a-z0-9]{3,}", text.lower()))
    return len(q_words & t_words) / len(q_words)


class RagKnowledgeAssistantService:
    """
    Document ingestion, chunk indexing with pgvector, retrieval, and grounded RAG QA.
    """

    def __init__(
        self,
        embedding_provider: Optional[BaseEmbeddingProvider] = None,
        llm_provider: Optional[BaseLLMProvider] = None,
    ) -> None:
        self._embedder = embedding_provider
        self._llm = llm_provider

    def _get_embedder(self) -> BaseEmbeddingProvider:
        return self._embedder or get_embedding_provider()

    def _get_llm(self) -> BaseLLMProvider:
        return self._llm or get_llm_provider()

    def index_document(self, document_id: str) -> Dict:
        embedder = self._get_embedder()
        with psycopg.connect(settings.db_dsn, row_factory=dict_row) as conn:
            with conn.cursor() as cur:
                cur.execute(
                    """
                    SELECT id, title, source_name, license, category, version, validation_status, raw_content
                    FROM knowledge_documents
                    WHERE id = %s
                    LIMIT 1
                    """,
                    (document_id,),
                )
                doc = cur.fetchone()
                if not doc:
                    raise ValueError("Dokumen Knowledge Base tidak ditemukan.")
                if doc["validation_status"] != "approved":
                    raise ValueError("Hanya dokumen berstatus 'approved' yang boleh diindeks ke Knowledge Base.")

                raw_text = str(doc["raw_content"] or "").strip()
                chunks = chunk_document(raw_text)
                if not chunks:
                    raise ValueError("Isi dokumen kosong setelah pembersihan teks.")

                vectors = embedder.embed_texts([c.chunk_text for c in chunks])
                cur.execute("DELETE FROM knowledge_chunks WHERE document_id = %s", (document_id,))
                for chunk, vec in zip(chunks, vectors):
                    meta = {
                        "title": doc["title"],
                        "source_name": doc["source_name"],
                        "license": doc["license"],
                        "category": doc["category"],
                        "version": doc["version"],
                    }
                    cur.execute(
                        """
                        INSERT INTO knowledge_chunks
                            (document_id, chunk_index, chunk_text, token_count, embedding_model, embedding, metadata)
                        VALUES
                            (%s, %s, %s, %s, %s, %s::vector, %s::jsonb)
                        """,
                        (
                            document_id,
                            chunk.chunk_index,
                            chunk.chunk_text,
                            chunk.token_count,
                            embedder.model_name,
                            _format_pgvector(vec),
                            json.dumps(meta),
                        ),
                    )
            conn.commit()

        return {
            "document_id": document_id,
            "chunks_indexed": len(chunks),
            "embedding_model": embedder.model_name,
        }

    def retrieve_relevant_chunks(self, query: str, top_k: int = 4) -> List[Dict]:
        embedder = self._get_embedder()
        query_vec = embedder.embed_texts([query])[0]
        vec_literal = _format_pgvector(query_vec)

        with psycopg.connect(settings.db_dsn, row_factory=dict_row) as conn:
            with conn.cursor() as cur:
                cur.execute(
                    """
                    SELECT
                        kc.id AS chunk_id,
                        kc.document_id,
                        kc.chunk_index,
                        kc.chunk_text,
                        kc.embedding_model,
                        kd.title AS document_title,
                        kd.source_name,
                        kd.source_url,
                        kd.license,
                        kd.category,
                        kd.version,
                        (1 - (kc.embedding <=> %s::vector))::float AS vector_similarity
                    FROM knowledge_chunks kc
                    JOIN knowledge_documents kd ON kd.id = kc.document_id
                    WHERE kd.validation_status = 'approved'
                      AND kc.embedding IS NOT NULL
                    ORDER BY kc.embedding <=> %s::vector ASC
                    LIMIT %s
                    """,
                    (vec_literal, vec_literal, max(1, min(top_k * 3, 15))),
                )
                rows = cur.fetchall()

        is_dense_gemini = embedder.model_name.startswith("gemini")
        scored: List[Dict] = []
        for row in rows:
            kw_score = _keyword_overlap_score(query, str(row["chunk_text"]) + " " + str(row["document_title"]))
            vec_sim = float(row.get("vector_similarity") or 0.0)
            same_model = row.get("embedding_model") == embedder.model_name
            combined = (0.6 * vec_sim + 0.4 * kw_score) if same_model else kw_score
            if is_dense_gemini and same_model:
                is_match = (combined >= 0.45 and (vec_sim >= 0.58 or kw_score >= 0.28)) or kw_score >= 0.40
            else:
                is_match = (combined >= 0.22 and (kw_score >= 0.15 or vec_sim >= 0.32)) or kw_score >= 0.35
            if is_match:
                item = dict(row)
                item["chunk_id"] = str(item["chunk_id"])
                item["document_id"] = str(item["document_id"])
                item["relevance_score"] = round(combined, 4)
                scored.append(item)

        scored.sort(key=lambda r: r["relevance_score"], reverse=True)
        return scored[:top_k]

    def answer_question(
        self,
        question: str,
        history: Optional[List[Dict]] = None,
        ecolens_context: Optional[Dict] = None,
        top_k: int = 4,
    ) -> Dict:
        t0 = time.perf_counter()
        cleaned_q = question.strip()
        if not cleaned_q:
            raise ValueError("Pertanyaan tidak boleh kosong.")

        # Include previous user question or EcoLens label for follow-up retrieval enrichment
        retrieval_query = cleaned_q
        if history:
            last_user = next(
                (m.get("message_text", "") for m in reversed(history) if m.get("sender_type") == "user"),
                "",
            )
            if len(cleaned_q.split()) <= 6 and last_user:
                retrieval_query = f"{last_user} {cleaned_q}"
        if ecolens_context and ecolens_context.get("predicted_label"):
            retrieval_query = f"{retrieval_query} {ecolens_context['predicted_label']}"

        contexts = self.retrieve_relevant_chunks(retrieval_query, top_k=top_k)

        if not contexts and not ecolens_context:
            return {
                "answer_text": (
                    "Informasi yang menjawab pertanyaan tersebut belum ditemukan pada Knowledge Base "
                    "EduSmart yang tersedia. Silakan tanyakan materi pembelajaran atau topik pengelolaan sampah."
                ),
                "references_data": [],
                "model_name": self._get_llm().model_name,
                "insufficient_context": True,
                "latency_ms": round((time.perf_counter() - t0) * 1000.0, 2),
            }

        llm = self._get_llm()
        try:
            answer = llm.generate_grounded_answer(
                question=cleaned_q,
                contexts=contexts,
                history=history or [],
                ecolens_context=ecolens_context,
            )
            used_model = llm.model_name
        except Exception:
            # Safe degradation without exposing credentials or crashing conversation
            from services.knowledge_assistant.providers import ExtractiveFallbackLLMProvider

            fallback = ExtractiveFallbackLLMProvider()
            answer = fallback.generate_grounded_answer(
                question=cleaned_q,
                contexts=contexts,
                history=history or [],
                ecolens_context=ecolens_context,
            )
            used_model = fallback.model_name

        references = [
            {
                "document_id": c["document_id"],
                "chunk_id": c["chunk_id"],
                "title": c["document_title"],
                "source_name": c["source_name"],
                "source_url": c["source_url"],
                "license": c["license"],
                "relevance_score": c["relevance_score"],
            }
            for c in contexts
        ]

        abstained = (
            len(contexts) == 0
            or "belum ditemukan dalam knowledge base" in answer.lower()
            or "tidak ditemukan dalam knowledge base" in answer.lower()
        )

        return {
            "answer_text": answer,
            "references_data": [] if abstained else references,
            "model_name": used_model,
            "insufficient_context": abstained,
            "latency_ms": round((time.perf_counter() - t0) * 1000.0, 2),
        }


rag_service = RagKnowledgeAssistantService()
