from __future__ import annotations

import json
import sys
from pathlib import Path

import psycopg

sys.path.insert(0, str(Path(__file__).resolve().parent.parent))

from app.config import settings
from services.knowledge_assistant.rag_service import rag_service


def index_all_approved() -> None:
    with psycopg.connect(settings.db_dsn) as conn:
        ids = [
            str(r[0])
            for r in conn.execute("SELECT id FROM knowledge_documents WHERE validation_status = 'approved'").fetchall()
        ]
    results = [rag_service.index_document(doc_id) for doc_id in ids]
    print(json.dumps(results, indent=2))


if __name__ == "__main__":
    index_all_approved()
