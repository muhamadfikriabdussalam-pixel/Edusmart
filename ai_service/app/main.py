from __future__ import annotations

import json
import sys
from typing import Any, Dict, List, Optional

from fastapi import Depends, FastAPI, File, Form, Header, HTTPException, UploadFile
from pydantic import BaseModel, Field

from app.config import settings
from services.ecolens.classifier import classifier_instance
from services.face_recognition.service import face_service
from services.knowledge_assistant.rag_service import rag_service

app = FastAPI(
    title="EduSmart AI Service",
    version="0.2.0-cp07",
    description="Python AI Service for Smart Attendance, EcoLens AI, and AI Knowledge Assistant.",
)


def verify_internal_token(x_internal_token: Optional[str] = Header(default=None)) -> None:
    expected = settings.internal_token
    if expected and expected != "REPLACE_WITH_INTERNAL_SHARED_TOKEN":
        if not x_internal_token or x_internal_token != expected:
            raise HTTPException(status_code=401, detail="Unauthorized internal AI service request.")


class KbIndexRequest(BaseModel):
    document_id: str = Field(..., min_length=1)


class AssistantChatRequest(BaseModel):
    question: str = Field(..., min_length=1, max_length=2000)
    history: List[Dict[str, Any]] = Field(default_factory=list)
    ecolens_context: Optional[Dict[str, Any]] = None
    top_k: int = Field(default=4, ge=1, le=10)


@app.get("/health")
def health_check() -> dict:
    """Health & module readiness check."""
    return {
        "success": True,
        "message": "EduSmart AI Service is running.",
        "data": {
            "service": "EduSmart AI Service",
            "version": "0.2.0-cp07",
            "environment": settings.app_env,
            "python_version": sys.version.split()[0],
            "llm_provider": settings.llm_provider,
            "gemini_configured": settings.gemini_configured,
            "ecolens_model_ready": classifier_instance.ensure_loaded(),
        },
    }


@app.post("/internal/ecolens/classify", dependencies=[Depends(verify_internal_token)])
async def classify_ecolens(file: UploadFile = File(...)) -> dict:
    raw_bytes = await file.read()
    result = classifier_instance.predict_bytes(raw_bytes)
    return {"success": result.get("processing_status") == "completed", "data": result}


@app.post("/internal/face/enroll", dependencies=[Depends(verify_internal_token)])
async def enroll_face(file: UploadFile = File(...)) -> dict:
    raw_bytes = await file.read()
    result = face_service.enroll_face(raw_bytes)
    return {"success": bool(result.get("success")), "data": result}


@app.post("/internal/face/recognize", dependencies=[Depends(verify_internal_token)])
async def recognize_face(
    file: UploadFile = File(...),
    candidates_json: str = Form(default="[]"),
) -> dict:
    raw_bytes = await file.read()
    try:
        candidates = json.loads(candidates_json)
        if not isinstance(candidates, list):
            candidates = []
    except json.JSONDecodeError as exc:
        raise HTTPException(status_code=422, detail="Invalid candidates_json payload.") from exc

    result = face_service.recognize_face(raw_bytes, candidates)
    return {"success": result.get("status") == "completed", "data": result}


@app.post("/internal/kb/index", dependencies=[Depends(verify_internal_token)])
def index_knowledge_document(payload: KbIndexRequest) -> dict:
    try:
        res = rag_service.index_document(payload.document_id)
        return {"success": True, "data": res}
    except ValueError as exc:
        raise HTTPException(status_code=422, detail=str(exc)) from exc


@app.post("/internal/assistant/chat", dependencies=[Depends(verify_internal_token)])
def assistant_chat(payload: AssistantChatRequest) -> dict:
    try:
        res = rag_service.answer_question(
            question=payload.question,
            history=payload.history,
            ecolens_context=payload.ecolens_context,
            top_k=payload.top_k,
        )
        return {"success": True, "data": res}
    except ValueError as exc:
        raise HTTPException(status_code=422, detail=str(exc)) from exc
