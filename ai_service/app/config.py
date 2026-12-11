import os
from pathlib import Path
from dotenv import load_dotenv

BASE_DIR = Path(__file__).resolve().parent.parent
load_dotenv(BASE_DIR / ".env")


class Settings:
    app_env: str = os.getenv("APP_ENV", "development")
    app_host: str = os.getenv("APP_HOST", "127.0.0.1")
    app_port: int = int(os.getenv("APP_PORT", "8001"))
    internal_token: str = os.getenv("AI_SERVICE_INTERNAL_TOKEN", "")

    llm_provider: str = os.getenv("LLM_PROVIDER", "gemini")
    embedding_provider: str = os.getenv("EMBEDDING_PROVIDER", "auto")
    gemini_api_key: str = os.getenv("GEMINI_API_KEY", "")
    gemini_model: str = os.getenv("GEMINI_MODEL", "gemini-3.5-flash-lite")
    embedding_model: str = os.getenv("EMBEDDING_MODEL", "gemini-embedding-001")

    ecolens_confidence_threshold: float = float(os.getenv("ECOLENS_CONFIDENCE_THRESHOLD", "0.55"))
    face_match_threshold: float = float(os.getenv("FACE_MATCH_THRESHOLD", "0.45"))
    face_uncertain_threshold: float = float(os.getenv("FACE_UNCERTAIN_THRESHOLD", "0.35"))

    db_host: str = os.getenv("DB_HOST", "")
    db_port: int = int(os.getenv("DB_PORT", "5432"))
    db_name: str = os.getenv("DB_NAME", "postgres")
    db_user: str = os.getenv("DB_USER", "postgres")
    db_password: str = os.getenv("DB_PASSWORD", "")
    db_sslmode: str = os.getenv("DB_SSLMODE", "require")

    models_dir: Path = BASE_DIR / "models"
    datasets_dir: Path = BASE_DIR / "datasets"

    @property
    def gemini_configured(self) -> bool:
        return bool(self.gemini_api_key) and "REPLACE_WITH" not in self.gemini_api_key

    @property
    def db_dsn(self) -> str:
        return (
            f"host={self.db_host} port={self.db_port} dbname={self.db_name} "
            f"user={self.db_user} password={self.db_password} sslmode={self.db_sslmode}"
        )


settings = Settings()
