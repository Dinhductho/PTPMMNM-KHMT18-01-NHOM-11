import tempfile
import unittest
from pathlib import Path
from types import SimpleNamespace
from unittest.mock import MagicMock, patch

import main
import db as subtitle_db
from multilingual_noise import detect_segment_language, needs_vietnamese_translation
from speech_accuracy_events import (
    classify_audio_event,
    normalize_fast_or_slurred_text,
    refine_and_split_segments,
)
from speed_optimizer import get_optimal_cpu_workers, translate_batch_fast


class SubtitleApiTddTests(unittest.TestCase):
    def test_format_time_handles_ieee754_float_rounding(self):
        self.assertEqual(main.format_time(0.0), "00:00:00,000")
        self.assertEqual(main.format_time(2.505), "00:00:02,505")
        self.assertEqual(main.format_time(1.9999), "00:00:02,000")
        self.assertEqual(main.format_time(3661.125), "01:01:01,125")

    def test_generate_rejects_path_outside_uploads_directory(self):
        with tempfile.TemporaryDirectory() as outside_dir:
            outside_video = Path(outside_dir) / "secret.mp4"
            outside_video.write_bytes(b"fake-video-content")
            result = main.generate_subtitle(
                main.VideoRequest(video_path=str(outside_video))
            )
            self.assertEqual(result["status"], "error")
            self.assertIn("không hợp lệ", result["message"].lower())

    def test_task1_fast_and_slurred_speech_normalization_and_splitting(self):
        """[Nhiem vu 1 - Van Dinh Ninh] Xu ly doc niu/lap tu va tach cau doc nhanh theo word_timestamps."""
        self.assertEqual(
            normalize_fast_or_slurred_text("uh um hello hello everyone , welcome"),
            "hello everyone, welcome",
        )
        fast_words = [
            SimpleNamespace(start=i * 0.35, end=(i + 1) * 0.35, word=f"word{i}")
            for i in range(22)
        ]
        long_seg = SimpleNamespace(
            start=0.0,
            end=7.7,
            text=" ".join(w.word for w in fast_words),
            words=fast_words,
            no_speech_prob=0.05,
        )
        cues = refine_and_split_segments([long_seg], max_words_per_cue=10)
        self.assertGreaterEqual(len(cues), 2)

    def test_task2_music_and_animal_sound_event_tagging(self):
        """[Nhiem vu 2 - Van Dinh Ninh] Nhan dien Am nhac va Tieng dong vat xuat ra van ban nhan."""
        self.assertEqual(classify_audio_event("[Music]"), "♪ [Âm nhạc] ♪")
        self.assertEqual(classify_audio_event("♪ ♫"), "♪ [Âm nhạc] ♪")
        self.assertEqual(
            classify_audio_event("[dog barking]"),
            "[Tiếng động vật: Tiếng chó sủa]",
        )
        self.assertEqual(
            classify_audio_event("(cat meowing)"),
            "[Tiếng động vật: Tiếng mèo kêu]",
        )

    def test_task5_multilingual_code_switching_detection(self):
        """[Nhiem vu 5 - Dinh Duc Tho] Phan loai ngon ngu tung cau Anh - Viet - Phap pha tron."""
        self.assertEqual(
            detect_segment_language("Xin chào các bạn trong dự án phụ đề tiếng Việt"),
            "vi",
        )
        self.assertEqual(
            detect_segment_language("Bonjour à tous, bienvenue dans notre projet"),
            "fr",
        )
        self.assertEqual(
            detect_segment_language("Welcome to our fast subtitle studio"),
            "en",
        )
        self.assertFalse(needs_vietnamese_translation("Xin chào", "vi"))
        self.assertFalse(needs_vietnamese_translation("♪ [Âm nhạc] ♪", "en"))
        self.assertTrue(needs_vietnamese_translation("Bonjour à tous", "fr"))

    def test_task6_fast_batch_translation_and_cpu_workers(self):
        """[Nhiem vu 6 - Duong Anh Tai] Gop lo dich da luong toc do cao."""
        cpu_threads, num_workers = get_optimal_cpu_workers()
        self.assertGreaterEqual(cpu_threads, 2)
        self.assertGreaterEqual(num_workers, 1)

        items = [
            (0, "Hello world", "en"),
            (2, "Bonjour merci", "fr"),
        ]
        out = translate_batch_fast(
            items, lambda txt, lang: f"[VI:{lang}] {txt}"
        )
        self.assertIn("Hello world", out[0])
        self.assertIn("Bonjour merci", out[2])

    @patch("main.GoogleTranslator")
    @patch("main.get_model")
    def test_generate_mixed_languages_and_audio_events_end_to_end(
        self, mock_get_model, mock_translator_cls
    ):
        fake_segments = [
            SimpleNamespace(start=0.0, end=2.505, text=" Hello open source world ", words=None, no_speech_prob=0.1),
            SimpleNamespace(start=2.6, end=5.0, text="[Music]", words=None, no_speech_prob=0.8),
            SimpleNamespace(start=5.1, end=8.0, text="Xin chào các bạn nhóm 11 tiếng Việt", words=None, no_speech_prob=0.05),
            SimpleNamespace(start=8.2, end=10.0, text="[dog barking]", words=None, no_speech_prob=0.7),
        ]
        fake_info = SimpleNamespace(language="en")
        mock_model = MagicMock()
        mock_model.transcribe.return_value = (fake_segments, fake_info)
        mock_get_model.return_value = mock_model

        mock_translator = MagicMock()
        mock_translator.translate.return_value = "Xin chào thế giới mã nguồn mở"
        mock_translator_cls.return_value = mock_translator

        uploads_dir = main.WEB_ROOT / "uploads"
        uploads_dir.mkdir(parents=True, exist_ok=True)
        test_video = uploads_dir / "vid_tdd_upgraded.mp4"
        test_video.write_bytes(b"fake-mp4-data")
        test_srt = test_video.with_suffix(".srt")

        try:
            result = main.generate_subtitle(
                main.VideoRequest(video_path=str(test_video), denoise=False, detect_events=False)
            )
            self.assertEqual(result["status"], "success")
            srt_text = test_srt.read_text(encoding="utf-8")
            self.assertIn("00:00:00,000 --> 00:00:02,505", srt_text)
            self.assertIn("Xin chào thế giới mã nguồn mở", srt_text)
            self.assertIn("♪ [Âm nhạc] ♪", srt_text)
            self.assertIn("Xin chào các bạn nhóm 11 tiếng Việt", srt_text)
            self.assertIn("[Tiếng động vật: Tiếng chó sủa]", srt_text)
        finally:
            test_video.unlink(missing_ok=True)
            test_srt.unlink(missing_ok=True)
            subtitle_db.delete_project("vid_tdd_upgraded")

    def test_database_schema_crud_sync_and_cascade_delete(self):
        """Kiem thu luoc do 3 bang SQLite (videos, subtitle_cues, export_history), sync edit & ON DELETE CASCADE."""
        with tempfile.TemporaryDirectory() as tmp_dir:
            tmp_db = Path(tmp_dir) / "test_subtitle.db"
            subtitle_db.init_db(tmp_db)

            cues = [
                {
                    "cue_index": 1,
                    "start_time": "00:00:00,000",
                    "end_time": "00:00:03,500",
                    "source_lang": "en",
                    "event_type": "speech",
                    "content_vi": "Chào mừng đến với Nhóm 11",
                },
                {
                    "cue_index": 2,
                    "start_time": "00:00:04,000",
                    "end_time": "00:00:08,000",
                    "source_lang": "event",
                    "event_type": "music",
                    "content_vi": "♪ [Âm nhạc] ♪",
                },
            ]
            subtitle_db.save_generated_project(
                video_code="vid_db_test01",
                original_filename="demo_1min.mp4",
                file_ext="mp4",
                file_size_bytes=512000,
                detected_languages="en,fr",
                processing_time_sec=12.5,
                cues_data=cues,
                srt_path="vid_db_test01.srt",
                db_path=tmp_db,
            )

            stats = subtitle_db.get_db_stats(tmp_db)
            self.assertEqual(stats["total_videos"], 1)
            self.assertEqual(stats["total_cues"], 2)
            self.assertEqual(stats["total_music_tags"], 1)

            # Dong bo chinh sua phu de va log xuat Hardsub
            subtitle_db.sync_edited_cues(
                "vid_db_test01",
                [
                    {
                        "cue_index": 1,
                        "start_time": "00:00:00,000",
                        "end_time": "00:00:04,000",
                        "content_vi": "Đã chỉnh sửa nội dung tiếng Việt",
                    }
                ],
                db_path=tmp_db,
            )
            subtitle_db.log_export_action(
                "vid_db_test01", "vid_db_test01_subbed.mp4", db_path=tmp_db
            )

            detail = subtitle_db.get_project_detail("vid_db_test01", db_path=tmp_db)
            self.assertIsNotNone(detail)
            self.assertEqual(detail["cue_count"], 1)
            self.assertEqual(detail["cues"][0]["content_vi"], "Đã chỉnh sửa nội dung tiếng Việt")
            self.assertEqual(len(detail["history"]), 3)

            # Kiem tra ON DELETE CASCADE xoa sach ca 3 bang
            self.assertTrue(subtitle_db.delete_project("vid_db_test01", db_path=tmp_db))
            self.assertIsNone(subtitle_db.get_project_detail("vid_db_test01", db_path=tmp_db))


if __name__ == "__main__":
    unittest.main()
