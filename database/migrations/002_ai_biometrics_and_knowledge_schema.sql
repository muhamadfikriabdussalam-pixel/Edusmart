-- ============================================================================
-- EduSmart Migration 002: AI, Biometrics, Knowledge Base & Access Recovery
-- Aligned with Document 04 and approved extensions (CP-02):
--   1. access_recovery_requests (FR-ADM-010 safe reset flow)
--   2. ai_models (Model Registry & Versioning — Doc 04 Section 7.5)
--   3. biometric_consents (Privacy & withdrawal — Doc 04 Section 3.9)
--   4. face_embeddings (Face enrollment & encrypted embeddings — Doc 04 Section 3.4)
--   5. ecolens_knowledge_base (6 locked waste categories — Doc 04 Section 4.10)
--   6. knowledge_documents (Curated KB metadata — Doc 04 Section 5.3)
--   7. knowledge_chunks (Chunk text & pgvector embeddings — Doc 04 Section 5.4)
--   8. ai_feedback (Learning Loop human-in-the-loop — Doc 04 Section 7)
-- ============================================================================

-- ============================================================================
-- 27. ACCESS RECOVERY REQUESTS
-- ============================================================================
CREATE TABLE access_recovery_requests (
    id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
    user_id UUID NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    requested_by UUID REFERENCES users(id) ON DELETE SET NULL,
    approved_by UUID REFERENCES users(id) ON DELETE SET NULL,
    token_hash VARCHAR(255) NOT NULL UNIQUE,
    status VARCHAR(20) NOT NULL DEFAULT 'pending'
        CHECK (status IN ('pending', 'used', 'expired', 'revoked')),
    expires_at TIMESTAMPTZ NOT NULL,
    used_at TIMESTAMPTZ,
    created_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

-- ============================================================================
-- 28. AI MODELS (Model Registry & Versioning)
-- ============================================================================
CREATE TABLE ai_models (
    id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
    module_name VARCHAR(50) NOT NULL
        CHECK (module_name IN ('smart_attendance', 'ecolens', 'knowledge_assistant')),
    model_name VARCHAR(100) NOT NULL,
    model_version VARCHAR(50) NOT NULL,
    architecture VARCHAR(100),
    dataset_version VARCHAR(100),
    training_config JSONB,
    preprocessing_config JSONB,
    evaluation_metrics JSONB,
    deployment_status VARCHAR(30) NOT NULL DEFAULT 'candidate'
        CHECK (deployment_status IN ('candidate', 'staging', 'active', 'deprecated', 'archived')),
    released_at TIMESTAMPTZ,
    approved_by UUID REFERENCES users(id) ON DELETE SET NULL,
    created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    updated_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    UNIQUE (module_name, model_name, model_version)
);

-- ============================================================================
-- 29. BIOMETRIC CONSENTS
-- ============================================================================
CREATE TABLE biometric_consents (
    id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
    student_id UUID NOT NULL REFERENCES users(id) ON DELETE RESTRICT,
    consent_status VARCHAR(20) NOT NULL
        CHECK (consent_status IN ('granted', 'withdrawn', 'expired')),
    consent_source VARCHAR(30) NOT NULL
        CHECK (consent_source IN ('student', 'parent_guardian', 'admin_verified_paper')),
    guardian_name VARCHAR(150),
    policy_version VARCHAR(50) NOT NULL,
    granted_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    withdrawn_at TIMESTAMPTZ,
    withdrawal_reason TEXT,
    recorded_by UUID REFERENCES users(id) ON DELETE SET NULL,
    created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    updated_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

-- ============================================================================
-- 30. FACE EMBEDDINGS (Protected biometric templates)
-- ============================================================================
CREATE TABLE face_embeddings (
    id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
    student_id UUID NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    consent_id UUID NOT NULL REFERENCES biometric_consents(id) ON DELETE RESTRICT,
    ai_model_id UUID REFERENCES ai_models(id) ON DELETE SET NULL,
    model_version VARCHAR(100) NOT NULL,
    embedding_encrypted TEXT NOT NULL,
    embedding_dim INTEGER NOT NULL CHECK (embedding_dim > 0),
    enrollment_photo_path TEXT,
    quality_score NUMERIC(6,5)
        CHECK (quality_score IS NULL OR (quality_score >= 0 AND quality_score <= 1)),
    status VARCHAR(20) NOT NULL DEFAULT 'active'
        CHECK (status IN ('active', 'revoked', 'expired')),
    enrolled_by UUID REFERENCES users(id) ON DELETE SET NULL,
    expires_at TIMESTAMPTZ,
    revoked_at TIMESTAMPTZ,
    created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    updated_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

-- ============================================================================
-- 31. ECOLENS KNOWLEDGE BASE (6 locked waste categories)
-- ============================================================================
CREATE TABLE ecolens_knowledge_base (
    id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
    category_key VARCHAR(50) NOT NULL UNIQUE
        CHECK (category_key IN ('cardboard', 'glass', 'metal', 'paper', 'plastic', 'trash')),
    display_name VARCHAR(100) NOT NULL,
    definition TEXT NOT NULL,
    characteristics TEXT NOT NULL,
    examples JSONB,
    environmental_impact TEXT,
    sorting_guide TEXT NOT NULL,
    management_recommendation TEXT NOT NULL,
    educational_tips TEXT,
    source_reference TEXT,
    version VARCHAR(50) NOT NULL DEFAULT '1.0',
    status VARCHAR(20) NOT NULL DEFAULT 'published'
        CHECK (status IN ('draft', 'published', 'archived')),
    updated_by UUID REFERENCES users(id) ON DELETE SET NULL,
    created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    updated_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

-- ============================================================================
-- 32. KNOWLEDGE DOCUMENTS (Curated RAG source documents)
-- ============================================================================
CREATE TABLE knowledge_documents (
    id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
    title VARCHAR(255) NOT NULL,
    source_name VARCHAR(255) NOT NULL,
    source_url TEXT,
    author_publisher VARCHAR(255),
    publication_date DATE,
    license VARCHAR(150) NOT NULL,
    category VARCHAR(100) NOT NULL,
    version VARCHAR(50) NOT NULL DEFAULT '1.0',
    validation_status VARCHAR(20) NOT NULL DEFAULT 'pending'
        CHECK (validation_status IN ('pending', 'approved', 'rejected', 'archived')),
    raw_content TEXT,
    file_path TEXT,
    uploaded_by UUID REFERENCES users(id) ON DELETE SET NULL,
    approved_by UUID REFERENCES users(id) ON DELETE SET NULL,
    approved_at TIMESTAMPTZ,
    created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    updated_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

-- ============================================================================
-- 33. KNOWLEDGE CHUNKS (RAG chunks + pgvector embeddings, default 768-dim)
-- ============================================================================
CREATE TABLE knowledge_chunks (
    id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
    document_id UUID NOT NULL REFERENCES knowledge_documents(id) ON DELETE CASCADE,
    chunk_index INTEGER NOT NULL CHECK (chunk_index >= 0),
    chunk_text TEXT NOT NULL,
    token_count INTEGER CHECK (token_count IS NULL OR token_count >= 0),
    embedding_model VARCHAR(100),
    embedding VECTOR(768),
    metadata JSONB,
    created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    UNIQUE (document_id, chunk_index)
);

-- ============================================================================
-- 34. AI FEEDBACK (Learning Loop — Human-in-the-Loop)
-- ============================================================================
CREATE TABLE ai_feedback (
    id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
    module_name VARCHAR(50) NOT NULL
        CHECK (module_name IN ('smart_attendance', 'ecolens', 'knowledge_assistant')),
    reference_id UUID NOT NULL,
    submitted_by UUID NOT NULL REFERENCES users(id) ON DELETE RESTRICT,
    feedback_type VARCHAR(50) NOT NULL
        CHECK (feedback_type IN (
            'identity_correction',
            'recognition_rejected',
            'label_correction',
            'low_confidence_report',
            'irrelevant_answer',
            'inaccurate_source',
            'processing_failure'
        )),
    original_output JSONB,
    corrected_output JSONB,
    notes TEXT,
    review_status VARCHAR(20) NOT NULL DEFAULT 'pending'
        CHECK (review_status IN ('pending', 'approved', 'rejected', 'applied')),
    reviewed_by UUID REFERENCES users(id) ON DELETE SET NULL,
    reviewed_at TIMESTAMPTZ,
    review_notes TEXT,
    created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    updated_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
);
