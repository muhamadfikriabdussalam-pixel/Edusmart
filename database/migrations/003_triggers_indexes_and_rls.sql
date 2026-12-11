-- ============================================================================
-- EduSmart Migration 003: Indexes, updated_at Triggers, and Row Level Security
-- ============================================================================

-- ============================================================================
-- A. INDEXES
-- ============================================================================
CREATE INDEX idx_users_role ON users(role);
CREATE INDEX idx_users_status ON users(status);
CREATE INDEX idx_prereg_identity ON preregistrations(identity_number);
CREATE INDEX idx_prereg_status ON preregistrations(status);
CREATE INDEX idx_auth_sessions_user ON auth_sessions(user_id);
CREATE INDEX idx_classes_academic_year ON classes(academic_year);
CREATE INDEX idx_class_members_user ON class_members(user_id);
CREATE INDEX idx_class_members_class ON class_members(class_id);
CREATE INDEX idx_attendance_sessions_class ON attendance_sessions(class_id);
CREATE INDEX idx_attendance_sessions_date ON attendance_sessions(attendance_date);
CREATE INDEX idx_attendance_session ON attendance_records(session_id);
CREATE INDEX idx_attendance_student ON attendance_records(student_id);
CREATE INDEX idx_assignments_class ON assignments(class_id);
CREATE INDEX idx_assignments_status ON assignments(status);
CREATE INDEX idx_submissions_assignment ON submissions(assignment_id);
CREATE INDEX idx_submissions_student ON submissions(student_id);
CREATE INDEX idx_submissions_assessment_status ON submissions(assessment_status);
CREATE INDEX idx_submission_revisions_sub ON submission_revisions(submission_id);
CREATE INDEX idx_ecolens_user ON ecolens_history(user_id);
CREATE INDEX idx_conversations_user ON conversations(user_id);
CREATE INDEX idx_chat_conversation ON chat_messages(conversation_id);
CREATE INDEX idx_materials_class ON materials(class_id);
CREATE INDEX idx_materials_status ON materials(status);
CREATE INDEX idx_learning_progress_user ON learning_progress(user_id);
CREATE INDEX idx_points_user ON points_transactions(user_id);
CREATE INDEX idx_quizzes_class ON quizzes(class_id);
CREATE INDEX idx_quiz_attempts_user ON quiz_attempts(user_id);
CREATE INDEX idx_audit_created ON audit_logs(created_at);
CREATE INDEX idx_audit_entity ON audit_logs(entity_type, entity_id);
CREATE INDEX idx_recovery_user ON access_recovery_requests(user_id);
CREATE INDEX idx_ai_models_module_status ON ai_models(module_name, deployment_status);
CREATE INDEX idx_biometric_consents_student ON biometric_consents(student_id, consent_status);
CREATE INDEX idx_face_embeddings_student_status ON face_embeddings(student_id, status);
CREATE INDEX idx_kb_docs_status_category ON knowledge_documents(validation_status, category);
CREATE INDEX idx_kb_chunks_document ON knowledge_chunks(document_id);
CREATE INDEX idx_ai_feedback_module_status ON ai_feedback(module_name, review_status);

-- pgvector HNSW cosine similarity index for RAG retrieval
CREATE INDEX idx_kb_chunks_embedding_hnsw
    ON knowledge_chunks
    USING hnsw (embedding vector_cosine_ops);

-- ============================================================================
-- B. UPDATED_AT TRIGGERS
-- ============================================================================
DO $$
DECLARE
    tbl TEXT;
    tables_with_updated_at TEXT[] := ARRAY[
        'users',
        'classes',
        'attendance_records',
        'assignments',
        'submissions',
        'grades',
        'feedback',
        'conversations',
        'materials',
        'learning_progress',
        'quizzes',
        'ai_models',
        'biometric_consents',
        'face_embeddings',
        'ecolens_knowledge_base',
        'knowledge_documents',
        'ai_feedback'
    ];
BEGIN
    FOREACH tbl IN ARRAY tables_with_updated_at LOOP
        EXECUTE format('DROP TRIGGER IF EXISTS trg_set_updated_at ON %I;', tbl);
        EXECUTE format(
            'CREATE TRIGGER trg_set_updated_at BEFORE UPDATE ON %I FOR EACH ROW EXECUTE FUNCTION set_updated_at();',
            tbl
        );
    END LOOP;
END $$;

-- ============================================================================
-- C. ROW LEVEL SECURITY & PRIVILEGE HARDENING
-- Enforce backend-only access (PHP Native REST API via PDO).
-- Block direct PostgREST Data API access via Supabase anon/authenticated roles.
-- ============================================================================
REVOKE ALL ON ALL TABLES IN SCHEMA public FROM anon, authenticated;
REVOKE ALL ON ALL SEQUENCES IN SCHEMA public FROM anon, authenticated;
REVOKE ALL ON ALL ROUTINES IN SCHEMA public FROM anon, authenticated;

DO $$
DECLARE
    tbl RECORD;
BEGIN
    FOR tbl IN
        SELECT tablename
        FROM pg_tables
        WHERE schemaname = 'public'
    LOOP
        EXECUTE format('ALTER TABLE public.%I ENABLE ROW LEVEL SECURITY;', tbl.tablename);
        EXECUTE format('DROP POLICY IF EXISTS deny_direct_client_access ON public.%I;', tbl.tablename);
        EXECUTE format(
            'CREATE POLICY deny_direct_client_access ON public.%I FOR ALL TO anon, authenticated USING (false) WITH CHECK (false);',
            tbl.tablename
        );
    END LOOP;
END $$;
