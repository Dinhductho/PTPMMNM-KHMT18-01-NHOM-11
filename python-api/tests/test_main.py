import tempfile
import unittest
from pathlib import Path
from types import SimpleNamespace
from unittest.mock import MagicMock, patch

import db as subtitle_db
import main
from fastapi import BackgroundTasks
from multilingual_noise import detect_segment_language, needs_vietnamese_translation
from speech_accuracy_events import normalize_fast_or_slurred_text, refine_and_split_segments
from speed_optimizer import (
    benchmark_batch_speedup,
    clear_translation_cache,
    get_optimal_cpu_workers,
    translate_batch_fast,
)


class SubtitleApiTests(unittest.TestCase):
    def setUp(self):
        clear_translation_cache()

    def test_video_request_defaults_speech_only_without_events(self):
        request = main.VideoRequest(video_path="video.mp4")
        self.assertTrue(request.denoise)
        self.assertFalse(request.detect_events)
        self.assertTrue(request.translate)
        self.assertFalse(request.normalize)

    def test_format_time_handles_ieee754_float_rounding(self):
        self.assertEqual(main.format_time(0.0), "00:00:00,000")
        self.assertEqual(main.format_time(2.505), "00:00:02,505")
        self.assertEqual(main.format_time(1.9999), "00:00:02,000")
        self.assertEqual(main.format_time(3661.125), "01:01:01,125")

    def test_generate_rejects_path_outside_uploads_directory(self):
        with tempfile.TemporaryDirectory() as outside_dir:
            outside_video = Path(outside_dir) / "secret.mp4"
            outside_video.write_bytes(b"fake-video-content")
            result = main.generate_subtitle(main.VideoRequest(video_path=str(outside_video)))
            self.assertEqual(result["status"], "error")
            self.assertIn("không hợp lệ", result["message"].lower())

    def test_sensitive_speech_whisper_kwargs_prioritize_human_voice(self):
        vad_kwargs = main.get_sensitive_speech_whisper_kwargs(beam_size=3, use_vad=True)
        self.assertTrue(vad_kwargs["vad_filter"])
        self.assertLessEqual(vad_kwargs["vad_parameters"]["threshold"], 0.2)
        self.assertLessEqual(vad_kwargs["vad_parameters"]["min_speech_duration_ms"], 100)
        self.assertGreaterEqual(vad_kwargs["no_speech_threshold"], 0.9)
        self.assertLessEqual(vad_kwargs["log_prob_threshold"], -1.4)
        self.assertFalse(vad_kwargs["condition_on_previous_text"])

        no_vad_kwargs = main.get_sensitive_speech_whisper_kwargs(beam_size=3, use_vad=False)
        self.assertFalse(no_vad_kwargs["vad_filter"])
        self.assertNotIn("vad_parameters", no_vad_kwargs)

    def test_clean_human_speech_text_removes_music_and_animal_tags_but_keeps_speech(self):
        self.assertEqual(main.clean_human_speech_text("[Music]"), "")
        self.assertEqual(main.clean_human_speech_text("(music playing)"), "")
        self.assertEqual(main.clean_human_speech_text("♪ ♫"), "")
        self.assertEqual(main.clean_human_speech_text("[dog barking]"), "")
        self.assertEqual(main.clean_human_speech_text("(cat meowing)"), "")
        self.assertEqual(
            main.clean_human_speech_text("[Music] Xin chào các bạn hôm nay"),
            "Xin chào các bạn hôm nay",
        )
        self.assertEqual(
            main.clean_human_speech_text("♪ Welcome to our open source project ♪"),
            "Welcome to our open source project",
        )

    def test_transcribe_human_speech_strips_non_speech_and_retries_without_vad_when_masked(self):
        mock_model = MagicMock()
        mock_model.hf_tokenizer = SimpleNamespace(encode=lambda s: SimpleNamespace(ids=[42]))
        # Pass 1 (with VAD) returns only [Music] tag -> must retry Pass 2 without VAD and recover speech!
        mock_model.transcribe.side_effect = [
            (
                [SimpleNamespace(start=0.0, end=2.0, text="[Music]", no_speech_prob=0.85)],
                SimpleNamespace(language="vi", duration=5.0),
            ),
            (
                [
                    SimpleNamespace(start=0.2, end=2.5, text="[Music] Xin chào mọi người", no_speech_prob=0.6),
                    SimpleNamespace(start=2.6, end=4.8, text="[dog barking]", no_speech_prob=0.7),
                ],
                SimpleNamespace(language="vi", duration=5.0),
            ),
        ]
        progress = []
        segs, lang, dur = main.transcribe_human_speech(
            mock_model,
            "fake_audio.wav",
            on_transcribe_progress=progress.append,
        )
        self.assertEqual(mock_model.transcribe.call_count, 2)
        self.assertTrue(mock_model.transcribe.call_args_list[0].kwargs["vad_filter"])
        self.assertFalse(mock_model.transcribe.call_args_list[1].kwargs["vad_filter"])
        self.assertIn(-1, mock_model.transcribe.call_args_list[0].kwargs["suppress_tokens"])
        self.assertEqual(lang, "vi")
        self.assertEqual(dur, 5.0)
        self.assertEqual(len(segs), 1)
        self.assertEqual(segs[0].text, "Xin chào mọi người")
        self.assertEqual(progress[-1], 1.0)

    @patch("main.subtitle_db.save_generated_project")
    @patch("main.translate_batch_fast")
    @patch("main.transcribe_human_speech")
    @patch("main.get_model")
    @patch("main.extract_fast_audio_wav")
    def test_generate_skips_disabled_processing_layers(
        self, mock_extract, mock_get_model, mock_transcribe, mock_translate, _mock_save_db
    ):
        uploads_dir = main.WEB_ROOT / "uploads"
        uploads_dir.mkdir(parents=True, exist_ok=True)
        test_video = uploads_dir / "vid_tdd_processing_options.mp4"
        test_srt = test_video.with_suffix(".srt")
        test_txt = test_video.with_suffix(".txt")
        test_video.write_bytes(b"fake-mp4-data")
        original_text = "uh hello hello"
        mock_transcribe.return_value = (
            [main.SpeechSegment(start=0.0, end=2.0, text=original_text)],
            "en",
            2.0,
        )

        try:
            result = main.generate_subtitle(
                main.VideoRequest(
                    video_path=str(test_video),
                    denoise=False,
                    translate=False,
                    normalize=False,
                )
            )
            self.assertEqual(result["status"], "success")
            mock_extract.assert_not_called()
            mock_transcribe.assert_called_once()
            mock_translate.assert_not_called()
            self.assertIn(original_text, test_srt.read_text(encoding="utf-8"))
        finally:
            test_video.unlink(missing_ok=True)
            test_srt.unlink(missing_ok=True)
            test_txt.unlink(missing_ok=True)

    @patch("main.subtitle_db.save_generated_project")
    @patch("main.GoogleTranslator")
    @patch("main.translate_batch_fast", return_value={0: "Xin chào"})
    @patch("main.transcribe_human_speech")
    @patch("main.get_model")
    @patch("main.extract_fast_audio_wav")
    def test_translation_does_not_run_optional_speech_normalization(
        self, _mock_extract, _mock_get_model, mock_transcribe, mock_translate, _mock_google, _mock_save
    ):
        uploads_dir = main.WEB_ROOT / "uploads"
        uploads_dir.mkdir(parents=True, exist_ok=True)
        test_video = uploads_dir / "vid_tdd_translation_without_normalization.mp4"
        test_video.write_bytes(b"fake-mp4-data")
        mock_transcribe.return_value = (
            [main.SpeechSegment(start=0.0, end=2.0, text=" uh hello hello ")],
            "en",
            2.0,
        )

        try:
            result = main._generate_subtitle(
                main.VideoRequest(
                    video_path=str(test_video),
                    denoise=False,
                    translate=True,
                    normalize=False,
                )
            )
            self.assertEqual(result["status"], "success")
            translation_jobs = mock_translate.call_args.args[0]
            self.assertEqual(translation_jobs[0][1], "uh hello hello")
            self.assertIn("Xin chào", test_video.with_suffix(".srt").read_text(encoding="utf-8"))
        finally:
            test_video.unlink(missing_ok=True)
            test_video.with_suffix(".srt").unlink(missing_ok=True)
            test_video.with_suffix(".txt").unlink(missing_ok=True)

    def test_generation_job_reports_progress_and_result(self):
        uploads_dir = main.WEB_ROOT / "uploads"
        uploads_dir.mkdir(parents=True, exist_ok=True)
        test_video = uploads_dir / "vid_tdd_generation_job.mp4"
        test_video.write_bytes(b"fake-mp4-data")
        background_tasks = BackgroundTasks()

        def finish_generation(_request, progress_callback):
            progress_callback(47, "Đang nhận diện giọng nói")
            return {"status": "success", "elapsed_sec": 1.0}

        try:
            with patch("main._generate_subtitle", side_effect=finish_generation):
                queued = main.create_generation_job(
                    main.VideoRequest(video_path=str(test_video)), background_tasks
                )
                self.assertEqual(queued["status"], "queued")
                queued_state = main.get_generation_job(queued["job_id"])
                self.assertEqual(queued_state["progress"], 0)

                task = background_tasks.tasks[0]
                task.func(*task.args, **task.kwargs)

            completed = main.get_generation_job(queued["job_id"])
            self.assertEqual(completed["status"], "success")
            self.assertEqual(completed["progress"], 100)
            self.assertEqual(completed["stage"], "Hoàn tất")
            self.assertEqual(completed["result"]["status"], "success")
        finally:
            test_video.unlink(missing_ok=True)

    def test_fast_and_slurred_speech_normalization(self):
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

    def test_multilingual_code_switching_detection(self):
        self.assertEqual(detect_segment_language("Xin chào các bạn trong dự án phụ đề tiếng Việt"), "vi")
        self.assertEqual(detect_segment_language("Bonjour à tous, bienvenue dans notre projet"), "fr")
        self.assertEqual(detect_segment_language("Welcome to our fast subtitle studio"), "en")
        self.assertFalse(needs_vietnamese_translation("Xin chào", "vi"))
        self.assertTrue(needs_vietnamese_translation("Bonjour à tous", "fr"))

    def test_batch_translation_and_speedup(self):
        self.assertEqual(get_optimal_cpu_workers(logical_cores=2), (2, 1))
        self.assertEqual(get_optimal_cpu_workers(logical_cores=6), (6, 2))
        self.assertEqual(get_optimal_cpu_workers(logical_cores=16), (8, 2))
        items = [(0, "Hello world", "en"), (2, "Bonjour merci", "fr"), (5, "Hello world", "en")]
        batch_progress = []
        out = translate_batch_fast(
            items,
            lambda txt, lang: " ||| ".join(f"[VI:{lang}] {p.strip()}" for p in txt.split("|||")),
            progress_callback=batch_progress.append,
        )
        self.assertEqual(batch_progress[-1], 1.0)
        self.assertEqual(out[0], "[VI:en] Hello world")
        self.assertEqual(out[5], "[VI:en] Hello world")
        self.assertEqual(out[2], "[VI:fr] Bonjour merci")
        report = benchmark_batch_speedup(sample_count=16, simulated_rtt_sec=0.015, batch_size=8, max_workers=4)
        self.assertGreaterEqual(report["latency_reduction_percent"], 80.0)

    @patch("main.MyMemoryTranslator")
    @patch("main.GoogleTranslator")
    @patch("main.extract_fast_audio_wav", return_value=None)
    @patch("main.get_model")
    def test_generate_end_to_end_speech_only_never_emits_music_or_animal_tags(
        self, mock_get_model, _mock_extract, mock_google_cls, mock_mymemory_cls
    ):
        mock_model = MagicMock()
        mock_model.hf_tokenizer = None
        mock_model.transcribe.return_value = (
            [
                SimpleNamespace(start=0.0, end=2.505, text="[Music] Welcome to Group 11", no_speech_prob=0.55),
                SimpleNamespace(start=2.6, end=5.0, text="[Music]", no_speech_prob=0.8),
                SimpleNamespace(start=5.1, end=7.0, text="Xin chào các bạn nhóm 11", no_speech_prob=0.05),
                SimpleNamespace(start=7.1, end=9.0, text="[dog barking]", no_speech_prob=0.6),
            ],
            SimpleNamespace(language="en", duration=9.0),
        )
        mock_get_model.return_value = mock_model

        mock_google = MagicMock()
        mock_google.translate.side_effect = RuntimeError("TooManyRequests 429")
        mock_google_cls.return_value = mock_google

        mock_mymemory = MagicMock()
        mock_mymemory.translate.return_value = "Chào mừng đến với Nhóm 11"
        mock_mymemory_cls.return_value = mock_mymemory

        uploads_dir = main.WEB_ROOT / "uploads"
        uploads_dir.mkdir(parents=True, exist_ok=True)
        test_video = uploads_dir / "vid_tdd_speech_only.mp4"
        test_srt = test_video.with_suffix(".srt")
        test_txt = test_video.with_suffix(".txt")
        test_video.write_bytes(b"fake-mp4-data")

        try:
            progress = []
            with patch("main.translate_via_google_json_endpoints", return_value=None), patch(
                "main.subtitle_db.save_generated_project"
            ) as mock_save_db:
                res = main._generate_subtitle(
                    main.VideoRequest(video_path=str(test_video)),
                    progress_callback=lambda percent, stage: progress.append((percent, stage)),
                )
            self.assertEqual(res["status"], "success")
            _mock_extract.assert_called_once_with(test_video, denoise=True, fast_mode=True)
            self.assertEqual(progress[-1][0], 100)
            self.assertEqual(progress, sorted(progress, key=lambda update: update[0]))
            self.assertEqual(res["duration_sec"], 9.0)
            self.assertEqual(res["cue_count"], 2)
            srt_text = test_srt.read_text(encoding="utf-8")
            self.assertIn("00:00:00,000 --> 00:00:02,505", srt_text)
            self.assertIn("Chào mừng đến với Nhóm 11", srt_text)
            self.assertIn("Xin chào các bạn nhóm 11", srt_text)
            self.assertNotIn("Âm nhạc", srt_text)
            self.assertNotIn("♪", srt_text)
            self.assertNotIn("Tiếng động vật", srt_text)
            mock_save_db.assert_called_once()
        finally:
            test_video.unlink(missing_ok=True)
            test_srt.unlink(missing_ok=True)
            test_txt.unlink(missing_ok=True)

    @patch("main.subtitle_db.save_generated_project")
    @patch("main.extract_fast_audio_wav", return_value=None)
    @patch("main.get_model")
    def test_generate_silent_video_never_defaults_to_music_label(
        self, mock_get_model, _mock_extract, _mock_save_db
    ):
        mock_model = MagicMock()
        mock_model.hf_tokenizer = None
        mock_model.transcribe.return_value = ([], SimpleNamespace(language="en", duration=3.0))
        mock_get_model.return_value = mock_model

        uploads_dir = main.WEB_ROOT / "uploads"
        uploads_dir.mkdir(parents=True, exist_ok=True)
        test_video = uploads_dir / "vid_tdd_silent.mp4"
        test_srt = test_video.with_suffix(".srt")
        test_txt = test_video.with_suffix(".txt")
        test_video.write_bytes(b"fake-mp4-data")

        try:
            res = main._generate_subtitle(main.VideoRequest(video_path=str(test_video)))
            self.assertEqual(res["status"], "success")
            self.assertEqual(res["cue_count"], 0)
            self.assertEqual(test_srt.read_text(encoding="utf-8"), "")
        finally:
            test_video.unlink(missing_ok=True)
            test_srt.unlink(missing_ok=True)
            test_txt.unlink(missing_ok=True)

    def test_admin_analytics_visits_duration_and_return_rate(self):
        with tempfile.TemporaryDirectory() as tmp_dir:
            test_db = Path(tmp_dir) / "test_admin.db"
            subtitle_db.db_register_user(
                user_id="usr_a",
                name="Người Dùng A",
                email="a@example.com",
                password_hash="h1",
                db_path=test_db,
            )
            subtitle_db.db_register_user(
                user_id="usr_b",
                name="Người Dùng B",
                email="b@example.com",
                password_hash="h2",
                db_path=test_db,
            )
            for _ in range(5):
                subtitle_db.db_record_login("usr_a", db_path=test_db)
            subtitle_db.db_record_login("usr_b", db_path=test_db)

            subtitle_db.db_record_visit(visitor_id="vis_1", page="index.php", db_path=test_db)
            subtitle_db.db_record_visit(visitor_id="vis_1", page="editor.php", db_path=test_db)
            subtitle_db.db_record_visit(visitor_id="vis_2", page="index.php", db_path=test_db)

            subtitle_db.save_generated_project(
                video_code="vid_1",
                original_filename="clip1.mp4",
                file_ext="mp4",
                file_size_bytes=1024,
                detected_languages="en",
                processing_time_sec=2.5,
                cues_data=[{"cue_index": 1, "start_time": "00:00:00,000", "end_time": "00:00:45,000", "event_type": "speech", "content_vi": "Chào mừng"}],
                duration_sec=45.0,
                user_id="usr_a",
                db_path=test_db,
            )
            subtitle_db.save_generated_project(
                video_code="vid_2",
                original_filename="clip2.mp4",
                file_ext="mp4",
                file_size_bytes=2048,
                detected_languages="vi",
                processing_time_sec=3.0,
                cues_data=[{"cue_index": 1, "start_time": "00:00:00,000", "end_time": "00:00:55,000", "event_type": "speech", "content_vi": "Xin chào"}],
                duration_sec=55.0,
                user_id="usr_a",
                db_path=test_db,
            )

            stats = subtitle_db.db_get_admin_analytics(db_path=test_db)
            self.assertEqual(stats["visits"]["total_visits"], 3)
            self.assertEqual(stats["visits"]["unique_visitors"], 2)
            self.assertEqual(stats["videos"]["total_videos"], 2)
            self.assertEqual(stats["videos"]["avg_duration_sec"], 50.0)
            self.assertEqual(stats["videos"]["most_common_bucket"], "30 giây – 1 phút")
            self.assertEqual(stats["users"]["returning_users"], 1)
            self.assertEqual(stats["users"]["frequent_users"], 1)
            self.assertEqual(stats["users"]["total_logins"], 6)
            self.assertEqual(stats["users"]["return_rate_percent"], 50.0)


if __name__ == "__main__":
    unittest.main()
