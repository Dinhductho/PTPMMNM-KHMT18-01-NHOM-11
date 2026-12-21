"""Tang truy xuat Co so du lieu quan he SQLite 3 cho Subtitle Studio AI (Nhom 11)."""

from __future__ import annotations

import os
import sqlite3
import tempfile
from contextlib import contextmanager
from datetime import datetime, timezone
from pathlib import Path
from typing import Any, Iterator

PROJECT_ROOT = Path(__file__).resolve().parent.parent
DB_DIR = PROJECT_ROOT / "database"
DEFAULT_DB_PATH = Path(os.environ.get("SUBTITLE_DB_PATH", "") or str(DB_DIR / "subtitle_app.db"))
SCHEMA_SQL_PATH = DB_DIR / "schema.sql"

FALLBACK_SCHEMA_SQL = """
PRAGMA foreign_keys = ON;
CREATE TABLE IF NOT EXISTS videos (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    video_code VARCHAR(64) NOT NULL UNIQUE,
    original_filename VARCHAR(255) NOT NULL,
    file_ext VARCHAR(16) NOT NULL,
    file_size_bytes INTEGER NOT NULL DEFAULT 0,
    detected_languages VARCHAR(64) NOT NULL DEFAULT 'auto',
    processing_time_sec REAL NOT NULL DEFAULT 0.0,
    cue_count INTEGER NOT NULL DEFAULT 0,
    music_event_count INTEGER NOT NULL DEFAULT 0,
    animal_event_count INTEGER NOT NULL DEFAULT 0,
    duration_sec REAL NOT NULL DEFAULT 0.0,
    user_id VARCHAR(64) NULL,
    status VARCHAR(32) NOT NULL DEFAULT 'completed',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE TABLE IF NOT EXISTS subtitle_cues (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    video_code VARCHAR(64) NOT NULL,
    cue_index INTEGER NOT NULL,
    start_time VARCHAR(16) NOT NULL,
    end_time VARCHAR(16) NOT NULL,
    source_lang VARCHAR(16) NOT NULL DEFAULT 'auto',
    event_type VARCHAR(32) NOT NULL DEFAULT 'speech',
    content_vi TEXT NOT NULL,
    FOREIGN KEY (video_code) REFERENCES videos(video_code) ON DELETE CASCADE
);
CREATE TABLE IF NOT EXISTS export_history (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    video_code VARCHAR(64) NOT NULL,
    action_type VARCHAR(32) NOT NULL,
    output_file VARCHAR(255) NOT NULL DEFAULT '',
    notes VARCHAR(255) NOT NULL DEFAULT '',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (video_code) REFERENCES videos(video_code) ON DELETE CASCADE
);
CREATE INDEX IF NOT EXISTS idx_videos_created_at ON videos(created_at DESC);
CREATE INDEX IF NOT EXISTS idx_cues_video_code ON subtitle_cues(video_code, cue_index);
CREATE INDEX IF NOT EXISTS idx_history_video_code ON export_history(video_code, created_at DESC);
CREATE TABLE IF NOT EXISTS users (
    user_id VARCHAR(64) PRIMARY KEY,
    name VARCHAR(120) NOT NULL,
    email VARCHAR(190) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    tier VARCHAR(16) NOT NULL DEFAULT 'free',
    role VARCHAR(16) NOT NULL DEFAULT 'user',
    login_count INTEGER NOT NULL DEFAULT 0,
    last_login_at VARCHAR(64) NULL,
    billing_cycle VARCHAR(16) NULL,
    plan_expires_at VARCHAR(64) NULL,
    usage_month VARCHAR(16) NOT NULL DEFAULT '',
    videos_processed INTEGER NOT NULL DEFAULT 0,
    created_at VARCHAR(64) NOT NULL,
    updated_at VARCHAR(64) NOT NULL
);
CREATE TABLE IF NOT EXISTS billing_orders (
    order_id VARCHAR(64) PRIMARY KEY,
    user_id VARCHAR(64) NOT NULL,
    tier VARCHAR(16) NOT NULL,
    cycle VARCHAR(16) NOT NULL,
    amount_vnd INTEGER NOT NULL DEFAULT 0,
    payment_method VARCHAR(32) NOT NULL DEFAULT 'vietqr',
    created_at VARCHAR(64) NOT NULL,
    expires_at VARCHAR(64) NOT NULL,
    FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE
);
CREATE INDEX IF NOT EXISTS idx_users_email ON users(email);
CREATE INDEX IF NOT EXISTS idx_orders_user_id ON billing_orders(user_id, created_at DESC);
CREATE TABLE IF NOT EXISTS site_visits (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    visitor_id VARCHAR(64) NOT NULL,
    ip_hash VARCHAR(64) NOT NULL DEFAULT '',
    user_agent VARCHAR(255) NOT NULL DEFAULT '',
    page VARCHAR(64) NOT NULL DEFAULT 'index.php',
    user_id VARCHAR(64) NULL,
    visited_at VARCHAR(64) NOT NULL
);
CREATE INDEX IF NOT EXISTS idx_visits_visited_at ON site_visits(visited_at DESC);
CREATE INDEX IF NOT EXISTS idx_visits_visitor_id ON site_visits(visitor_id);
"""


def classify_cue_event_type(text: str) -> str:
    lowered = text.lower()
    if "♪" in text or "[âm nhạc" in lowered:
        return "music"
    if "[tiếng động vật" in lowered:
        return "animal"
    return "speech"


@contextmanager
def get_connection(db_path: Path | None = None) -> Iterator[sqlite3.Connection]:
    target = db_path or DEFAULT_DB_PATH
    target.parent.mkdir(parents=True, exist_ok=True)
    conn = sqlite3.connect(str(target), timeout=15.0)
    conn.row_factory = sqlite3.Row
    conn.execute("PRAGMA foreign_keys = ON;")
    conn.execute("PRAGMA journal_mode = WAL;")
    try:
        yield conn
        conn.commit()
    except Exception:
        conn.rollback()
        raise
    finally:
        conn.close()


def _ensure_column(conn: sqlite3.Connection, table: str, column: str, definition: str) -> None:
    cols = {row["name"] for row in conn.execute(f"PRAGMA table_info({table})").fetchall()}
    if column not in cols:
        conn.execute(f"ALTER TABLE {table} ADD COLUMN {column} {definition}")


def init_db(db_path: Path | None = None) -> Path:
    target = db_path or DEFAULT_DB_PATH
    schema_sql = (
        SCHEMA_SQL_PATH.read_text(encoding="utf-8")
        if SCHEMA_SQL_PATH.is_file()
        else FALLBACK_SCHEMA_SQL
    )
    with get_connection(target) as conn:
        conn.executescript(schema_sql)
        # Di tru an toan cho database cu (subtitle_app.db da co san)
        _ensure_column(conn, "videos", "duration_sec", "REAL NOT NULL DEFAULT 0.0")
        _ensure_column(conn, "videos", "user_id", "VARCHAR(64) NULL")
        _ensure_column(conn, "users", "role", "VARCHAR(16) NOT NULL DEFAULT 'user'")
        _ensure_column(conn, "users", "login_count", "INTEGER NOT NULL DEFAULT 0")
        _ensure_column(conn, "users", "last_login_at", "VARCHAR(64) NULL")
        conn.execute(
            """
            CREATE TABLE IF NOT EXISTS site_visits (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                visitor_id VARCHAR(64) NOT NULL,
                ip_hash VARCHAR(64) NOT NULL DEFAULT '',
                user_agent VARCHAR(255) NOT NULL DEFAULT '',
                page VARCHAR(64) NOT NULL DEFAULT 'index.php',
                user_id VARCHAR(64) NULL,
                visited_at VARCHAR(64) NOT NULL
            )
            """
        )
        conn.execute("CREATE INDEX IF NOT EXISTS idx_visits_visited_at ON site_visits(visited_at DESC)")
        conn.execute("CREATE INDEX IF NOT EXISTS idx_visits_visitor_id ON site_visits(visitor_id)")
    return target


def save_generated_project(
    *,
    video_code: str,
    original_filename: str,
    file_ext: str,
    file_size_bytes: int,
    detected_languages: str,
    processing_time_sec: float,
    cues_data: list[dict[str, Any]],
    srt_path: str = "",
    duration_sec: float = 0.0,
    user_id: str | None = None,
    db_path: Path | None = None,
) -> None:
    """Luu hoac cap nhat du an video, danh sach cau phu de va nhat ky generate vao Database."""
    init_db(db_path)
    music_count = sum(1 for c in cues_data if c.get("event_type") == "music")
    animal_count = sum(1 for c in cues_data if c.get("event_type") == "animal")

    with get_connection(db_path) as conn:
        conn.execute(
            """
            INSERT INTO videos (
                video_code, original_filename, file_ext, file_size_bytes,
                detected_languages, processing_time_sec, cue_count,
                music_event_count, animal_event_count, duration_sec, user_id,
                status, updated_at
            )
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'completed', CURRENT_TIMESTAMP)
            ON CONFLICT(video_code) DO UPDATE SET
                original_filename = excluded.original_filename,
                file_ext = excluded.file_ext,
                file_size_bytes = excluded.file_size_bytes,
                detected_languages = excluded.detected_languages,
                processing_time_sec = excluded.processing_time_sec,
                cue_count = excluded.cue_count,
                music_event_count = excluded.music_event_count,
                animal_event_count = excluded.animal_event_count,
                duration_sec = excluded.duration_sec,
                user_id = COALESCE(excluded.user_id, videos.user_id),
                status = 'completed',
                updated_at = CURRENT_TIMESTAMP
            """,
            (
                video_code,
                original_filename or f"{video_code}.{file_ext}",
                file_ext,
                int(file_size_bytes),
                detected_languages or "auto",
                float(processing_time_sec),
                len(cues_data),
                music_count,
                animal_count,
                max(0.0, float(duration_sec)),
                user_id or None,
            ),
        )

        conn.execute("DELETE FROM subtitle_cues WHERE video_code = ?", (video_code,))
        conn.executemany(
            """
            INSERT INTO subtitle_cues (
                video_code, cue_index, start_time, end_time,
                source_lang, event_type, content_vi
            )
            VALUES (?, ?, ?, ?, ?, ?, ?)
            """,
            [
                (
                    video_code,
                    int(c["cue_index"]),
                    str(c["start_time"]),
                    str(c["end_time"]),
                    str(c.get("source_lang", "auto")),
                    str(c.get("event_type", "speech")),
                    str(c["content_vi"]),
                )
                for c in cues_data
            ],
        )

        conn.execute(
            """
            INSERT INTO export_history (video_code, action_type, output_file, notes)
            VALUES (?, 'generate', ?, ?)
            """,
            (
                video_code,
                srt_path,
                f"AI generated {len(cues_data)} cues ({detected_languages}) in {processing_time_sec}s",
            ),
        )


def sync_edited_cues(
    video_code: str,
    cues_data: list[dict[str, Any]],
    file_ext: str = "mp4",
    db_path: Path | None = None,
) -> bool:
    """Dong bo phu de sau khi nguoi dung chinh sua va bam Luu tren editor.php."""
    init_db(db_path)
    music_count = sum(1 for c in cues_data if c.get("event_type") == "music")
    animal_count = sum(1 for c in cues_data if c.get("event_type") == "animal")

    with get_connection(db_path) as conn:
        row = conn.execute(
            "SELECT video_code FROM videos WHERE video_code = ?", (video_code,)
        ).fetchone()
        if row is None:
            conn.execute(
                """
                INSERT INTO videos (
                    video_code, original_filename, file_ext, cue_count,
                    music_event_count, animal_event_count
                ) VALUES (?, ?, ?, ?, ?, ?)
                """,
                (
                    video_code,
                    f"{video_code}.{file_ext}",
                    file_ext,
                    len(cues_data),
                    music_count,
                    animal_count,
                ),
            )
        else:
            conn.execute(
                """
                UPDATE videos
                SET cue_count = ?, music_event_count = ?, animal_event_count = ?,
                    updated_at = CURRENT_TIMESTAMP
                WHERE video_code = ?
                """,
                (len(cues_data), music_count, animal_count, video_code),
            )

        conn.execute("DELETE FROM subtitle_cues WHERE video_code = ?", (video_code,))
        conn.executemany(
            """
            INSERT INTO subtitle_cues (
                video_code, cue_index, start_time, end_time,
                source_lang, event_type, content_vi
            )
            VALUES (?, ?, ?, ?, 'vi', ?, ?)
            """,
            [
                (
                    video_code,
                    int(c["cue_index"]),
                    str(c["start_time"]),
                    str(c["end_time"]),
                    str(c.get("event_type", classify_cue_event_type(str(c["content_vi"])))),
                    str(c["content_vi"]),
                )
                for c in cues_data
            ],
        )

        conn.execute(
            """
            INSERT INTO export_history (video_code, action_type, output_file, notes)
            VALUES (?, 'edit_save', ?, ?)
            """,
            (video_code, f"{video_code}.srt", f"Saved {len(cues_data)} edited cues"),
        )
    return True


def log_export_action(
    video_code: str,
    output_file: str,
    notes: str = "FFmpeg Hardsub MP4 exported",
    db_path: Path | None = None,
) -> bool:
    init_db(db_path)
    with get_connection(db_path) as conn:
        row = conn.execute(
            "SELECT video_code FROM videos WHERE video_code = ?", (video_code,)
        ).fetchone()
        if row is None:
            return False
        conn.execute(
            """
            INSERT INTO export_history (video_code, action_type, output_file, notes)
            VALUES (?, 'export_hardsub', ?, ?)
            """,
            (video_code, output_file, notes),
        )
    return True


def list_projects(limit: int = 50, db_path: Path | None = None) -> list[dict[str, Any]]:
    init_db(db_path)
    with get_connection(db_path) as conn:
        rows = conn.execute(
            """
            SELECT
                v.*,
                (
                    SELECT COUNT(*) FROM export_history h
                    WHERE h.video_code = v.video_code AND h.action_type = 'export_hardsub'
                ) AS hardsub_exports
            FROM videos v
            ORDER BY v.updated_at DESC, v.id DESC
            LIMIT ?
            """,
            (int(limit),),
        ).fetchall()
    return [dict(r) for r in rows]


def get_project_detail(
    video_code: str, db_path: Path | None = None
) -> dict[str, Any] | None:
    init_db(db_path)
    with get_connection(db_path) as conn:
        video_row = conn.execute(
            "SELECT * FROM videos WHERE video_code = ?", (video_code,)
        ).fetchone()
        if video_row is None:
            return None
        cues = conn.execute(
            "SELECT * FROM subtitle_cues WHERE video_code = ? ORDER BY cue_index ASC",
            (video_code,),
        ).fetchall()
        history = conn.execute(
            "SELECT * FROM export_history WHERE video_code = ? ORDER BY id DESC LIMIT 20",
            (video_code,),
        ).fetchall()
    result = dict(video_row)
    result["cues"] = [dict(c) for c in cues]
    result["history"] = [dict(h) for h in history]
    return result


def get_db_stats(db_path: Path | None = None) -> dict[str, Any]:
    init_db(db_path)
    with get_connection(db_path) as conn:
        row = conn.execute(
            """
            SELECT
                COUNT(*) AS total_videos,
                COALESCE(SUM(cue_count), 0) AS total_cues,
                COALESCE(SUM(music_event_count), 0) AS total_music_tags,
                COALESCE(SUM(animal_event_count), 0) AS total_animal_tags,
                ROUND(COALESCE(AVG(NULLIF(processing_time_sec, 0)), 0.0), 2) AS avg_processing_sec
            FROM videos
            """
        ).fetchone()
        exports_row = conn.execute(
            "SELECT COUNT(*) AS total_exports FROM export_history WHERE action_type = 'export_hardsub'"
        ).fetchone()
    stats = dict(row) if row else {}
    stats["total_exports"] = int(exports_row["total_exports"]) if exports_row else 0
    return stats


def delete_project(video_code: str, db_path: Path | None = None) -> bool:
    init_db(db_path)
    with get_connection(db_path) as conn:
        cur = conn.execute("DELETE FROM videos WHERE video_code = ?", (video_code,))
        return cur.rowcount > 0


def _now_iso() -> str:
    return datetime.now(timezone.utc).replace(microsecond=0).isoformat()


def _current_month_str() -> str:
    return datetime.now(timezone.utc).strftime("%Y-%m")


def _normalize_user_row(
    conn: sqlite3.Connection, row: sqlite3.Row, include_hash: bool = False
) -> dict[str, Any]:
    data = dict(row)
    month_now = _current_month_str()
    tier = str(data.get("tier") or "free")
    billing_cycle = data.get("billing_cycle")
    plan_expires_at = data.get("plan_expires_at")
    usage_month = str(data.get("usage_month") or "")
    videos_processed = int(data.get("videos_processed") or 0)
    needs_update = False

    if usage_month != month_now:
        usage_month = month_now
        videos_processed = 0
        needs_update = True

    if tier not in ("free", "plus", "pro"):
        tier = "free"
        billing_cycle = None
        plan_expires_at = None
        needs_update = True
    elif tier != "free":
        expired = True
        if plan_expires_at:
            try:
                exp_dt = datetime.fromisoformat(str(plan_expires_at).replace("Z", "+00:00"))
                if exp_dt.tzinfo is None:
                    exp_dt = exp_dt.replace(tzinfo=timezone.utc)
                if exp_dt > datetime.now(timezone.utc):
                    expired = False
            except ValueError:
                expired = True
        if expired:
            tier = "free"
            billing_cycle = None
            plan_expires_at = None
            needs_update = True

    if needs_update:
        now_iso = _now_iso()
        conn.execute(
            """
            UPDATE users
            SET tier = ?, billing_cycle = ?, plan_expires_at = ?,
                usage_month = ?, videos_processed = ?, updated_at = ?
            WHERE user_id = ?
            """,
            (
                tier,
                billing_cycle,
                plan_expires_at,
                usage_month,
                videos_processed,
                now_iso,
                data["user_id"],
            ),
        )

    orders = conn.execute(
        """
        SELECT order_id, tier, cycle, amount_vnd, payment_method, created_at, expires_at
        FROM billing_orders
        WHERE user_id = ?
        ORDER BY created_at DESC
        LIMIT 5
        """,
        (data["user_id"],),
    ).fetchall()

    out: dict[str, Any] = {
        "id": data["user_id"],
        "name": data["name"],
        "email": data["email"],
        "tier": tier,
        "role": str(data.get("role") or "user"),
        "login_count": int(data.get("login_count") or 0),
        "last_login_at": data.get("last_login_at"),
        "billing_cycle": billing_cycle,
        "plan_expires_at": plan_expires_at,
        "monthly_usage": {
            "month": usage_month,
            "videos_processed": videos_processed,
        },
        "orders": [dict(o) for o in orders],
        "created_at": data.get("created_at", ""),
    }
    if include_hash:
        out["password_hash"] = data.get("password_hash", "")
    return out


def db_register_user(
    *,
    user_id: str,
    name: str,
    email: str,
    password_hash: str,
    role: str = "user",
    db_path: Path | None = None,
) -> dict[str, Any]:
    """Tao tai khoan moi trong SQLite Database."""
    init_db(db_path)
    clean_email = email.strip().lower()
    clean_role = "admin" if role == "admin" else "user"
    now_iso = _now_iso()
    month_now = _current_month_str()
    with get_connection(db_path) as conn:
        existing = conn.execute(
            "SELECT user_id FROM users WHERE LOWER(email) = ?", (clean_email,)
        ).fetchone()
        if existing is not None:
            raise ValueError("DUPLICATE_EMAIL")
        conn.execute(
            """
            INSERT INTO users (
                user_id, name, email, password_hash, tier, role, login_count, last_login_at,
                billing_cycle, plan_expires_at, usage_month, videos_processed, created_at, updated_at
            )
            VALUES (?, ?, ?, ?, 'free', ?, 0, NULL, NULL, NULL, ?, 0, ?, ?)
            """,
            (user_id, name.strip(), clean_email, password_hash, clean_role, month_now, now_iso, now_iso),
        )
        row = conn.execute(
            "SELECT * FROM users WHERE user_id = ?", (user_id,)
        ).fetchone()
        assert row is not None
        return _normalize_user_row(conn, row, include_hash=False)


def db_record_login(user_id: str, db_path: Path | None = None) -> dict[str, Any] | None:
    """Tang so luot dang nhap (login_count) va cap nhat last_login_at de theo doi muc do quay lai."""
    init_db(db_path)
    now_iso = _now_iso()
    with get_connection(db_path) as conn:
        row = conn.execute(
            "SELECT * FROM users WHERE user_id = ?", (user_id,)
        ).fetchone()
        if row is None:
            return None
        conn.execute(
            """
            UPDATE users
            SET login_count = COALESCE(login_count, 0) + 1,
                last_login_at = ?,
                updated_at = ?
            WHERE user_id = ?
            """,
            (now_iso, now_iso, user_id),
        )
        updated = conn.execute(
            "SELECT * FROM users WHERE user_id = ?", (user_id,)
        ).fetchone()
        assert updated is not None
        return _normalize_user_row(conn, updated, include_hash=False)


def db_record_visit(
    *,
    visitor_id: str,
    ip_hash: str = "",
    user_agent: str = "",
    page: str = "index.php",
    user_id: str | None = None,
    db_path: Path | None = None,
) -> None:
    """Ghi nhan mot luot truy cap website vao bang site_visits."""
    init_db(db_path)
    now_iso = _now_iso()
    with get_connection(db_path) as conn:
        conn.execute(
            """
            INSERT INTO site_visits (visitor_id, ip_hash, user_agent, page, user_id, visited_at)
            VALUES (?, ?, ?, ?, ?, ?)
            """,
            (
                str(visitor_id)[:64],
                str(ip_hash)[:64],
                str(user_agent)[:255],
                str(page)[:64],
                user_id or None,
                now_iso,
            ),
        )


def db_get_admin_analytics(db_path: Path | None = None) -> dict[str, Any]:
    """Tong hop thong ke cho trang quan tri Admin: truy cap, do dai video & tan suat quay lai."""
    init_db(db_path)
    today_prefix = datetime.now(timezone.utc).strftime("%Y-%m-%d")

    with get_connection(db_path) as conn:
        visit_summary = conn.execute(
            """
            SELECT
                COUNT(*) AS total_visits,
                COUNT(DISTINCT visitor_id) AS unique_visitors,
                SUM(CASE WHEN substr(visited_at, 1, 10) = ? THEN 1 ELSE 0 END) AS today_visits
            FROM site_visits
            """,
            (today_prefix,),
        ).fetchone()

        daily_rows = conn.execute(
            """
            SELECT
                substr(visited_at, 1, 10) AS day,
                COUNT(*) AS visits,
                COUNT(DISTINCT visitor_id) AS unique_visitors
            FROM site_visits
            GROUP BY substr(visited_at, 1, 10)
            ORDER BY day DESC
            LIMIT 14
            """
        ).fetchall()

        video_rows = conn.execute(
            """
            SELECT
                video_code, original_filename, file_ext, file_size_bytes,
                detected_languages, processing_time_sec, cue_count,
                music_event_count, animal_event_count, duration_sec, user_id,
                created_at
            FROM videos
            ORDER BY created_at DESC, id DESC
            """
        ).fetchall()

        user_rows = conn.execute(
            """
            SELECT
                user_id, name, email, role,
                COALESCE(login_count, 0) AS login_count,
                COALESCE(videos_processed, 0) AS videos_processed,
                last_login_at, created_at
            FROM users
            ORDER BY COALESCE(login_count, 0) DESC, last_login_at DESC, created_at DESC
            """
        ).fetchall()

        exports_row = conn.execute(
            "SELECT COUNT(*) AS total_exports FROM export_history WHERE action_type = 'export_hardsub'"
        ).fetchone()

    buckets = [
        {"key": "lt_30", "label": "Dưới 30 giây", "count": 0},
        {"key": "30_60", "label": "30 giây – 1 phút", "count": 0},
        {"key": "60_180", "label": "1 – 3 phút", "count": 0},
        {"key": "180_300", "label": "3 – 5 phút", "count": 0},
        {"key": "gt_300", "label": "Trên 5 phút", "count": 0},
    ]
    durations: list[float] = []
    for vr in video_rows:
        dur = float(vr["duration_sec"] or 0.0)
        if dur <= 0:
            continue
        durations.append(dur)
        if dur < 30:
            buckets[0]["count"] += 1
        elif dur < 60:
            buckets[1]["count"] += 1
        elif dur < 180:
            buckets[2]["count"] += 1
        elif dur < 300:
            buckets[3]["count"] += 1
        else:
            buckets[4]["count"] += 1

    avg_dur = round(sum(durations) / len(durations), 1) if durations else 0.0
    min_dur = round(min(durations), 1) if durations else 0.0
    max_dur = round(max(durations), 1) if durations else 0.0
    top_bucket = max(buckets, key=lambda b: b["count"]) if durations else None

    users_list: list[dict[str, Any]] = []
    returning_users = 0
    frequent_users = 0
    total_logins = 0
    for ur in user_rows:
        lc = int(ur["login_count"] or 0)
        total_logins += lc
        if lc >= 2:
            returning_users += 1
        if lc >= 5:
            frequent_users += 1
            retention = "Thường xuyên"
        elif lc >= 2:
            retention = "Quay lại"
        elif lc == 1:
            retention = "Mới"
        else:
            retention = "Chưa đăng nhập"
        users_list.append(
            {
                "id": ur["user_id"],
                "name": ur["name"],
                "email": ur["email"],
                "role": ur["role"] or "user",
                "login_count": lc,
                "videos_processed": int(ur["videos_processed"] or 0),
                "last_login_at": ur["last_login_at"],
                "created_at": ur["created_at"],
                "retention_label": retention,
            }
        )

    total_users = len(users_list)
    return_rate = round((returning_users / total_users) * 100.0, 1) if total_users else 0.0

    return {
        "visits": {
            "total_visits": int(visit_summary["total_visits"] or 0) if visit_summary else 0,
            "unique_visitors": int(visit_summary["unique_visitors"] or 0) if visit_summary else 0,
            "today_visits": int(visit_summary["today_visits"] or 0) if visit_summary else 0,
            "daily": [dict(r) for r in daily_rows],
        },
        "videos": {
            "total_videos": len(video_rows),
            "total_exports": int(exports_row["total_exports"] or 0) if exports_row else 0,
            "with_duration": len(durations),
            "avg_duration_sec": avg_dur,
            "min_duration_sec": min_dur,
            "max_duration_sec": max_dur,
            "most_common_bucket": top_bucket["label"] if (top_bucket and top_bucket["count"] > 0) else "Chưa có dữ liệu",
            "duration_buckets": buckets,
            "recent": [dict(r) for r in video_rows[:20]],
        },
        "users": {
            "total_users": total_users,
            "total_logins": total_logins,
            "returning_users": returning_users,
            "frequent_users": frequent_users,
            "return_rate_percent": return_rate,
            "list": users_list,
        },
    }


def db_get_user_by_email(
    email: str, include_hash: bool = False, db_path: Path | None = None
) -> dict[str, Any] | None:
    init_db(db_path)
    clean_email = email.strip().lower()
    with get_connection(db_path) as conn:
        row = conn.execute(
            "SELECT * FROM users WHERE LOWER(email) = ?", (clean_email,)
        ).fetchone()
        if row is None:
            return None
        return _normalize_user_row(conn, row, include_hash=include_hash)


def db_get_user_by_id(
    user_id: str, db_path: Path | None = None
) -> dict[str, Any] | None:
    init_db(db_path)
    with get_connection(db_path) as conn:
        row = conn.execute(
            "SELECT * FROM users WHERE user_id = ?", (user_id,)
        ).fetchone()
        if row is None:
            return None
        return _normalize_user_row(conn, row, include_hash=False)


def db_upsert_user(
    *,
    user_id: str,
    name: str,
    email: str,
    tier: str = "free",
    billing_cycle: str | None = None,
    plan_expires_at: str | None = None,
    usage_month: str = "",
    videos_processed: int = 0,
    password_hash: str = "",
    created_at: str = "",
    db_path: Path | None = None,
) -> dict[str, Any]:
    """Dong bo hoac khoi phuc ban ghi tai khoan vao SQLite (huu ich khi cold-start/back app)."""
    init_db(db_path)
    now_iso = _now_iso()
    clean_email = email.strip().lower()
    u_month = usage_month or _current_month_str()
    c_at = created_at or now_iso
    with get_connection(db_path) as conn:
        existing = conn.execute(
            "SELECT * FROM users WHERE user_id = ? OR LOWER(email) = ?",
            (user_id, clean_email),
        ).fetchone()
        if existing is None:
            conn.execute(
                """
                INSERT INTO users (
                    user_id, name, email, password_hash, tier, billing_cycle,
                    plan_expires_at, usage_month, videos_processed, created_at, updated_at
                )
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                """,
                (
                    user_id,
                    name.strip(),
                    clean_email,
                    password_hash,
                    tier,
                    billing_cycle,
                    plan_expires_at,
                    u_month,
                    int(videos_processed),
                    c_at,
                    now_iso,
                ),
            )
            target_id = user_id
        else:
            target_id = str(existing["user_id"])
            conn.execute(
                """
                UPDATE users
                SET name = ?, tier = ?, billing_cycle = ?, plan_expires_at = ?,
                    usage_month = ?, videos_processed = ?, updated_at = ?
                WHERE user_id = ?
                """,
                (
                    name.strip() or existing["name"],
                    tier,
                    billing_cycle,
                    plan_expires_at,
                    u_month,
                    max(int(existing["videos_processed"] or 0), int(videos_processed)),
                    now_iso,
                    target_id,
                ),
            )
        row = conn.execute(
            "SELECT * FROM users WHERE user_id = ?", (target_id,)
        ).fetchone()
        assert row is not None
        return _normalize_user_row(conn, row, include_hash=False)


def db_purchase_plan(
    *,
    user_id: str,
    order_id: str,
    tier: str,
    cycle: str,
    amount_vnd: int,
    payment_method: str,
    created_at: str,
    expires_at: str,
    db_path: Path | None = None,
) -> dict[str, Any] | None:
    """Cap nhat hang Plus/Pro va ghi nhan giao dich VND vao bang billing_orders."""
    init_db(db_path)
    with get_connection(db_path) as conn:
        row = conn.execute(
            "SELECT * FROM users WHERE user_id = ?", (user_id,)
        ).fetchone()
        if row is None:
            return None
        _normalize_user_row(conn, row, include_hash=False)
        conn.execute(
            """
            UPDATE users
            SET tier = ?, billing_cycle = ?, plan_expires_at = ?, updated_at = ?
            WHERE user_id = ?
            """,
            (tier, cycle, expires_at, created_at, user_id),
        )
        conn.execute(
            """
            INSERT INTO billing_orders (
                order_id, user_id, tier, cycle, amount_vnd, payment_method, created_at, expires_at
            )
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)
            """,
            (order_id, user_id, tier, cycle, int(amount_vnd), payment_method, created_at, expires_at),
        )
        updated = conn.execute(
            "SELECT * FROM users WHERE user_id = ?", (user_id,)
        ).fetchone()
        assert updated is not None
        return _normalize_user_row(conn, updated, include_hash=False)


def db_increment_usage(user_id: str, db_path: Path | None = None) -> dict[str, Any] | None:
    init_db(db_path)
    now_iso = _now_iso()
    with get_connection(db_path) as conn:
        row = conn.execute(
            "SELECT * FROM users WHERE user_id = ?", (user_id,)
        ).fetchone()
        if row is None:
            return None
        normalized = _normalize_user_row(conn, row, include_hash=False)
        next_count = int(normalized["monthly_usage"]["videos_processed"]) + 1
        conn.execute(
            """
            UPDATE users
            SET videos_processed = ?, updated_at = ?
            WHERE user_id = ?
            """,
            (next_count, now_iso, user_id),
        )
        updated = conn.execute(
            "SELECT * FROM users WHERE user_id = ?", (user_id,)
        ).fetchone()
        assert updated is not None
        return _normalize_user_row(conn, updated, include_hash=False)
