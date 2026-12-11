"""
CP-09 Live Performance, Concurrency, and Resource Benchmark.

Starts live Python AI Service (18001), PHP Backend API (18000), and Admin Web (18080),
runs latency measurements across API, Admin pages, Image AI, Live Gemini RAG Assistant,
multi-user concurrency (ThreadPoolExecutor), and RSS/artifact footprint checks.
"""

from __future__ import annotations

import glob
import json
import os
import re
import subprocess
import sys
import time
import urllib.parse
import uuid
from concurrent.futures import ThreadPoolExecutor, as_completed
from pathlib import Path
from typing import Any, Dict, List

import httpx
import numpy as np
import psycopg

ROOT_DIR = Path(__file__).resolve().parents[2]
AI_PORT = 18001
BACKEND_PORT = 18000
ADMIN_PORT = 18080


def load_env(path: Path) -> Dict[str, str]:
    out: Dict[str, str] = {}
    if not path.is_file():
        return out
    for raw in path.read_text(encoding="utf-8").splitlines():
        line = raw.strip()
        if not line or line.startswith("#") or "=" not in line:
            continue
        k, v = line.split("=", 1)
        out[k.strip()] = v.strip().strip('"').strip("'")
    return out


def wait_ready(url: str, timeout: float = 40.0) -> None:
    deadline = time.time() + timeout
    while time.time() < deadline:
        try:
            r = httpx.get(url, timeout=3.0)
            if r.status_code < 500:
                return
        except Exception:
            pass
        time.sleep(0.4)
    raise RuntimeError(f"Timed out waiting for {url}")


def summarize_ms(samples: List[float]) -> Dict[str, float]:
    arr = np.asarray(samples, dtype=np.float64)
    return {
        "n": len(samples),
        "min_ms": round(float(np.min(arr)), 2),
        "avg_ms": round(float(np.mean(arr)), 2),
        "p95_ms": round(float(np.percentile(arr, 95)), 2),
        "max_ms": round(float(np.max(arr)), 2),
    }


def get_process_rss_mb(pid: int) -> float:
    out = subprocess.check_output(
        ["powershell", "-NoProfile", "-Command", f"(Get-Process -Id {pid}).WorkingSet64 / 1MB"],
        text=True,
    ).strip()
    return round(float(out.replace(",", ".")), 2)


def main() -> int:
    run_id = uuid.uuid4().hex[:8]
    backend_env = load_env(ROOT_DIR / "backend" / ".env")
    sys.path.insert(0, str(ROOT_DIR / "ai_service"))
    from app.config import settings as ai_settings

    db_dsn = ai_settings.db_dsn
    supabase_url = backend_env["SUPABASE_URL"].rstrip("/")
    supabase_key = backend_env["SUPABASE_SERVICE_ROLE_KEY"]

    face_img = Path(sorted(glob.glob(str(ROOT_DIR / "ai_service/datasets/sklearn_cache/lfw_home/lfw_funneled/Aaron_Peirsol/Aaron_Peirsol_000*.jpg")))[0])
    eco_img = Path(sorted(glob.glob(str(ROOT_DIR / "ai_service/datasets/trashnet/raw/dataset-resized/plastic/*.jpg")))[0])

    ai_proc = be_proc = ad_proc = None
    created_users: List[str] = []
    created_classes: List[str] = []
    uploaded_objects: List[tuple[str, str]] = []

    try:
        py_exe = str(ROOT_DIR / "ai_service" / ".venv" / "Scripts" / "python.exe")
        ai_env = os.environ.copy()
        ai_env["PYTHONPATH"] = str(ROOT_DIR / "ai_service")
        ai_proc = subprocess.Popen(
            [py_exe, "-m", "uvicorn", "app.main:app", "--host", "127.0.0.1", "--port", str(AI_PORT)],
            cwd=str(ROOT_DIR / "ai_service"),
            env=ai_env,
            stdout=subprocess.DEVNULL,
            stderr=subprocess.DEVNULL,
        )
        be_env = os.environ.copy()
        be_env["AI_SERVICE_BASE_URL"] = f"http://127.0.0.1:{AI_PORT}"
        be_env["APP_BASE_URL"] = f"http://127.0.0.1:{BACKEND_PORT}"
        be_env["RATE_LIMIT_AUTH_MAX"] = "300"
        be_proc = subprocess.Popen(
            ["php", "-S", f"127.0.0.1:{BACKEND_PORT}", "-t", str(ROOT_DIR / "backend" / "public")],
            cwd=str(ROOT_DIR),
            env=be_env,
            stdout=subprocess.DEVNULL,
            stderr=subprocess.DEVNULL,
        )
        ad_env = os.environ.copy()
        ad_env["BACKEND_API_BASE_URL"] = f"http://127.0.0.1:{BACKEND_PORT}/api/v1"
        ad_env["ADMIN_WEB_BASE_URL"] = f"http://127.0.0.1:{ADMIN_PORT}"
        ad_proc = subprocess.Popen(
            ["php", "-S", f"127.0.0.1:{ADMIN_PORT}", "-t", str(ROOT_DIR / "admin_dashboard")],
            cwd=str(ROOT_DIR),
            env=ad_env,
            stdout=subprocess.DEVNULL,
            stderr=subprocess.DEVNULL,
        )

        wait_ready(f"http://127.0.0.1:{AI_PORT}/health")
        wait_ready(f"http://127.0.0.1:{BACKEND_PORT}/api/v1/health")
        wait_ready(f"http://127.0.0.1:{ADMIN_PORT}/?page=login")

        email_adm = f"bench.adm.{run_id}@edusmart.test"
        email_tea = f"bench.tea.{run_id}@edusmart.test"
        email_stu = f"bench.stu.{run_id}@edusmart.test"
        pwd = f"Bench!{run_id}"
        pw_hash = subprocess.check_output(["php", "-r", "echo password_hash($argv[1], PASSWORD_BCRYPT);", pwd], text=True).strip()

        with psycopg.connect(db_dsn) as conn:
            with conn.cursor() as cur:
                for role, em, nm in [("admin", email_adm, "Bench Admin"), ("teacher", email_tea, "Bench Guru"), ("student", email_stu, "Bench Siswa")]:
                    cur.execute(
                        "INSERT INTO users (full_name, email, password_hash, role, status, must_change_password) VALUES (%s, %s, %s, %s, 'active', FALSE) RETURNING id",
                        (nm, em, pw_hash, role),
                    )
                    created_users.append(str(cur.fetchone()[0]))
                conn.commit()
        adm_id, tea_id, stu_id = created_users

        api_base = f"http://127.0.0.1:{BACKEND_PORT}/api/v1"
        web_base = f"http://127.0.0.1:{ADMIN_PORT}"
        client = httpx.Client(timeout=45.0)

        adm_tok = client.post(f"{api_base}/auth/login", json={"email": email_adm, "password": pwd}).json()["data"]["access_token"]
        tea_tok = client.post(f"{api_base}/auth/login", json={"email": email_tea, "password": pwd}).json()["data"]["access_token"]
        stu_tok = client.post(f"{api_base}/auth/login", json={"email": email_stu, "password": pwd}).json()["data"]["access_token"]

        cls = client.post(
            f"{api_base}/classes",
            headers={"Authorization": f"Bearer {adm_tok}"},
            json={"class_name": f"Perf {run_id}", "academic_year": "2026/2027", "homeroom_teacher_id": tea_id},
        ).json()["data"]["id"]
        created_classes.append(cls)
        client.post(f"{api_base}/classes/{cls}/members", headers={"Authorization": f"Bearer {adm_tok}"}, json={"user_id": tea_id, "membership_role": "teacher"})
        client.post(f"{api_base}/classes/{cls}/members", headers={"Authorization": f"Bearer {adm_tok}"}, json={"user_id": stu_id, "membership_role": "student"})

        # 1. Core API Endpoint Latency (5 iterations each after warmup)
        api_metrics: Dict[str, Any] = {}
        for label, method, path, tok in [
            ("GET /health", "GET", "/health", None),
            ("GET /classes", "GET", "/classes", stu_tok),
            ("GET /materials", "GET", "/materials", stu_tok),
            ("GET /assignments", "GET", "/assignments", stu_tok),
            ("GET /admin/overview", "GET", "/admin/overview", adm_tok),
        ]:
            hdr = {"Authorization": f"Bearer {tok}"} if tok else {}
            client.request(method, f"{api_base}{path}", headers=hdr)
            samples = []
            for _ in range(5):
                t0 = time.perf_counter()
                r = client.request(method, f"{api_base}{path}", headers=hdr)
                assert r.status_code == 200
                samples.append((time.perf_counter() - t0) * 1000.0)
            api_metrics[label] = summarize_ms(samples)

        # Login benchmark (3 iterations)
        login_samples = []
        for _ in range(3):
            t0 = time.perf_counter()
            r = client.post(f"{api_base}/auth/login", json={"email": email_stu, "password": pwd})
            assert r.status_code == 200
            login_samples.append((time.perf_counter() - t0) * 1000.0)
        api_metrics["POST /auth/login"] = summarize_ms(login_samples)

        # 2. Admin Web Page Load Latency
        admin_metrics: Dict[str, Any] = {}
        with httpx.Client(follow_redirects=True, timeout=20.0) as web:
            lp = web.get(f"{web_base}/?page=login").text
            csrf = re.search(r'name="_csrf"\s+value="([^"]+)"', lp).group(1)
            web.post(f"{web_base}/?page=login", data={"_csrf": csrf, "email": email_adm, "password": pwd})
            for p in ("dashboard", "ai-monitoring", "reports"):
                samples = []
                for _ in range(3):
                    t0 = time.perf_counter()
                    r = web.get(f"{web_base}/?page={p}")
                    assert r.status_code == 200
                    samples.append((time.perf_counter() - t0) * 1000.0)
                admin_metrics[f"Admin /?page={p}"] = summarize_ms(samples)

        # 3. Image AI & Live Gemini RAG Assistant End-to-End Latency
        ai_metrics: Dict[str, Any] = {}
        # EcoLens (3 runs)
        eco_samples = []
        for _ in range(3):
            t0 = time.perf_counter()
            with open(eco_img, "rb") as f:
                r = client.post(f"{api_base}/ecolens/analyze", headers={"Authorization": f"Bearer {stu_tok}"}, files={"file": (eco_img.name, f, "image/jpeg")})
            assert r.status_code == 201
            eco_samples.append((time.perf_counter() - t0) * 1000.0)
            img_p = r.json()["data"].get("image_path")
            if img_p:
                uploaded_objects.append(("ecolens-images", img_p))
        ai_metrics["POST /ecolens/analyze (MobileNetV2 + Storage)"] = summarize_ms(eco_samples)

        # Smart Attendance Face Recognition (consent + enroll + 2 recognize runs)
        client.post(f"{api_base}/attendance/consents", headers={"Authorization": f"Bearer {stu_tok}"}, json={"consent_source": "student", "policy_version": "v1.0"})
        with open(face_img, "rb") as f:
            client.post(f"{api_base}/attendance/face/enroll", headers={"Authorization": f"Bearer {stu_tok}"}, files={"file": (face_img.name, f, "image/jpeg")})
        sess_id = client.post(
            f"{api_base}/attendance/sessions",
            headers={"Authorization": f"Bearer {tea_tok}"},
            json={"class_id": cls, "title": "Perf Face", "attendance_date": "2026-12-11"},
        ).json()["data"]["id"]
        face_samples = []
        for _ in range(2):
            t0 = time.perf_counter()
            with open(face_img, "rb") as f:
                r = client.post(f"{api_base}/attendance/sessions/{sess_id}/recognize", headers={"Authorization": f"Bearer {tea_tok}"}, files={"file": (face_img.name, f, "image/jpeg")})
            assert r.status_code == 200
            face_samples.append((time.perf_counter() - t0) * 1000.0)
        ai_metrics["POST /attendance/.../recognize (YuNet+FaceNet)"] = summarize_ms(face_samples)

        # Live Gemini RAG Assistant (2 queries)
        conv_id = client.post(f"{api_base}/assistant/conversations", headers={"Authorization": f"Bearer {stu_tok}"}, json={"title": "Perf RAG"}).json()["data"]["id"]
        rag_samples = []
        for q in ("Apa 5 status presensi resmi di EduSmart?", "Apa kepanjangan 3R dalam pengelolaan sampah?"):
            t0 = time.perf_counter()
            r = client.post(f"{api_base}/assistant/conversations/{conv_id}/messages", headers={"Authorization": f"Bearer {stu_tok}"}, json={"message_text": q})
            assert r.status_code == 201
            rag_samples.append((time.perf_counter() - t0) * 1000.0)
        ai_metrics["POST /assistant/.../messages (Live Gemini + pgvector)"] = summarize_ms(rag_samples)

        # 4. Concurrent Multi-User Stability (6 workers, 18 concurrent requests across roles)
        conc_tasks = [
            ("/classes", stu_tok),
            ("/materials", tea_tok),
            ("/admin/overview", adm_tok),
        ] * 6

        def run_one(path: str, tok: str) -> tuple[int, float]:
            t0 = time.perf_counter()
            r = httpx.get(f"{api_base}{path}", headers={"Authorization": f"Bearer {tok}"}, timeout=20.0)
            return r.status_code, (time.perf_counter() - t0) * 1000.0

        conc_statuses: List[int] = []
        conc_lat: List[float] = []
        with ThreadPoolExecutor(max_workers=6) as pool:
            futs = [pool.submit(run_one, p, t) for p, t in conc_tasks]
            for fut in as_completed(futs):
                st, dt = fut.result()
                conc_statuses.append(st)
                conc_lat.append(dt)

        concurrency_summary = {
            "total_requests": len(conc_tasks),
            "workers": 6,
            "http_200_count": sum(1 for s in conc_statuses if s == 200),
            "error_count": sum(1 for s in conc_statuses if s != 200),
            "latency": summarize_ms(conc_lat),
        }

        # 5. Memory & Model Footprint
        footprint = {
            "python_ai_service_rss_mb": get_process_rss_mb(ai_proc.pid),
            "php_backend_rss_mb": get_process_rss_mb(be_proc.pid),
            "php_admin_web_rss_mb": get_process_rss_mb(ad_proc.pid),
            "model_weights_mb": {
                "ecolens_mobilenetv2.pt": round((ROOT_DIR / "ai_service/models/ecolens_mobilenetv2.pt").stat().st_size / (1024 * 1024), 3),
                "facenet_vggface2.pt": round((ROOT_DIR / "ai_service/models/facenet_vggface2.pt").stat().st_size / (1024 * 1024), 3),
                "face_detection_yunet_2023mar.onnx": round((ROOT_DIR / "ai_service/models/face_detection_yunet_2023mar.onnx").stat().st_size / (1024 * 1024), 3),
            },
        }

        report = {
            "run_id": run_id,
            "api_endpoints": api_metrics,
            "admin_web_pages": admin_metrics,
            "ai_endpoints": ai_metrics,
            "concurrency_test": concurrency_summary,
            "resource_footprint": footprint,
        }
        out_path = ROOT_DIR / "testing/performance/cp09_benchmark.json"
        out_path.parent.mkdir(parents=True, exist_ok=True)
        out_path.write_text(json.dumps(report, indent=2), encoding="utf-8")
        print(json.dumps(report, indent=2))
        assert concurrency_summary["error_count"] == 0
        return 0

    finally:
        for proc in (ad_proc, be_proc, ai_proc):
            if proc is not None and proc.poll() is None:
                proc.terminate()
                try:
                    proc.wait(timeout=5)
                except subprocess.TimeoutExpired:
                    proc.kill()

        for bucket, obj_path in uploaded_objects:
            try:
                enc = "/".join(urllib.parse.quote(s, safe="") for s in obj_path.lstrip("/").split("/"))
                httpx.delete(
                    f"{supabase_url}/storage/v1/object/{urllib.parse.quote(bucket, safe='')}/{enc}",
                    headers={"Authorization": f"Bearer {supabase_key}", "apikey": supabase_key},
                    timeout=10.0,
                )
            except Exception:
                pass

        try:
            with psycopg.connect(db_dsn) as conn:
                with conn.cursor() as cur:
                    cur.execute("SELECT id FROM users WHERE email LIKE 'bench.%@edusmart.test'")
                    uids = list(dict.fromkeys(created_users + [str(r[0]) for r in cur.fetchall()]))
                    if uids:
                        cur.execute("DELETE FROM audit_logs WHERE user_id = ANY(%s::uuid[])", (uids,))
                        cur.execute("DELETE FROM chat_messages WHERE conversation_id IN (SELECT id FROM conversations WHERE user_id = ANY(%s::uuid[]))", (uids,))
                        cur.execute("DELETE FROM conversations WHERE user_id = ANY(%s::uuid[])", (uids,))
                        cur.execute("DELETE FROM ecolens_history WHERE user_id = ANY(%s::uuid[])", (uids,))
                        cur.execute("DELETE FROM face_embeddings WHERE student_id = ANY(%s::uuid[])", (uids,))
                        cur.execute("DELETE FROM biometric_consents WHERE student_id = ANY(%s::uuid[])", (uids,))
                    if created_classes:
                        cur.execute("DELETE FROM attendance_sessions WHERE class_id = ANY(%s::uuid[])", (created_classes,))
                        cur.execute("DELETE FROM class_members WHERE class_id = ANY(%s::uuid[])", (created_classes,))
                        cur.execute("DELETE FROM classes WHERE id = ANY(%s::uuid[])", (created_classes,))
                    if uids:
                        cur.execute("DELETE FROM auth_sessions WHERE user_id = ANY(%s::uuid[])", (uids,))
                        cur.execute("DELETE FROM users WHERE id = ANY(%s::uuid[])", (uids,))
                    conn.commit()
        except Exception as exc:
            print(f"[WARN] Bench cleanup: {exc}")


if __name__ == "__main__":
    raise SystemExit(main())
