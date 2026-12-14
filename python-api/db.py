"""Tang truy xuat Co so du lieu quan he SQLite 3 cho Subtitle Studio AI (Nhom 11)."""

from __future__ import annotations

import sqlite3
from contextlib import contextmanager
from pathlib import Path
from typing import Any, Iterator

PROJECT_ROOT = Path(__file__).resolve().parent.parent
DB_DIR = PROJECT_ROOT / "database"
DEFAULT_DB_PATH = DB_DIR / "subtitle_app.db"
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


def init_db(db_path: Path | None = None) -> Path:
    target = db_path or DEFAULT_DB_PATH
    schema_sql = (
        SCHEMA_SQL_PATH.read_text(encoding="utf-8")
        if SCHEMA_SQL_PATH.is_file()
        else FALLBACK_SCHEMA_SQL
    )
    with get_connection(target) as conn:
        conn.executescript(schema_sql)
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
                music_event_count, animal_event_count, status, updated_at
            )
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'completed', CURRENT_TIMESTAMP)
            ON CONFLICT(video_code) DO UPDATE SET
                original_filename = excluded.original_filename,
                file_ext = excluded.file_ext,
                file_size_bytes = excluded.file_size_bytes,
                detected_languages = excluded.detected_languages,
                processing_time_sec = excluded.processing_time_sec,
                cue_count = excluded.cue_count,
                music_event_count = excluded.music_event_count,
                animal_event_count = excluded.animal_event_count,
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
