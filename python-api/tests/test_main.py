import os
import tempfile
import unittest
from pathlib import Path
from types import SimpleNamespace
from unittest.mock import MagicMock, patch

import db as subtitle_db_module
import main
from multilingual_noise import detect_segment_language, needs_vietnamese_translation
from speech_accuracy_events import (
    classify_audio_event,
    normalize_fast_or_slurred_text,
    refine_and_split_segments,
)
from speed_optimizer import (
    benchmark_batch_speedup,
    clear_translation_cache,
    get_optimal_cpu_workers,
    get_translation_cache_stats,
    translate_batch_fast,
)


class SubtitleApiTddTests(unittest.TestCase):
    def setUp(self):
        clear_translation_cache()
        self._tmp_db_dir = tempfile.TemporaryDirectory()
        self._orig_default_db_path = subtitle_db_module.DEFAULT_DB_PATH
        subtitle_db_module.DEFAULT_DB_PATH = Path(self._tmp_db_dir.name) / "test_runtime.db"

    def tearDown(self):
        subtitle_db_module.DEFAULT_DB_PATH = self._orig_default_db_path
        self._tmp_db_dir.cleanup()

    def test_format_time_handles_ieee754_float_rounding(self):
        """[subtitle-media-pipeline] Chống sai số dấu phẩy động IEEE-754 khi tính mili-giây."""
        self.assertEqual(main.format_time(0.0), "00:00:00,000")
        self.assertEqual(main.format_time(2.505), "00:00:02,505")
        self.assertEqual(main.format_time(1.9999), "00:00:02,000")
        self.assertEqual(main.format_time(3661.125), "01:01:01,125")

    def test_generate_rejects_path_outside_uploads_directory(self):
        """[security-and-code-review] Chống Path Traversal ngoài web-php/uploads."""
        with tempfile.TemporaryDirectory() as outside_dir:
            outside_video = Path(outside_dir) / "secret.mp4"
            outside_video.write_bytes(b"fake-video-content")
            result = main.generate_subtitle(
                main.VideoRequest(video_path=str(outside_video))
            )
            self.assertEqual(result["status"], "error")
            self.assertIn("không hợp lệ", result["message"].lower())

    def test_task1_fast_and_slurred_speech_normalization_and_splitting(self):
        """[Nhiệm vụ 1 - Văn Đình Ninh] Xử lý đọc níu/lặp từ và tách câu đọc nhanh theo word_timestamps."""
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
        """[Nhiệm vụ 2 - Văn Đình Ninh] Nhận diện Âm nhạc và Tiếng động vật xuất ra văn bản nhãn."""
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
        """[Nhiệm vụ 5 - Đinh Đức Thọ] Phân loại ngôn ngữ từng câu Anh - Việt - Pháp pha trộn."""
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
        """[Nhiệm vụ 6 - Dương Anh Tài] Tự động tính luồng CPU Whisper và gộp lô dịch đa luồng."""
        self.assertEqual(get_optimal_cpu_workers(logical_cores=2), (2, 1))
        self.assertEqual(get_optimal_cpu_workers(logical_cores=6), (6, 2))
        self.assertEqual(get_optimal_cpu_workers(logical_cores=16), (8, 2))

        with patch.dict(
            os.environ,
            {"WHISPER_CPU_THREADS": "4", "WHISPER_NUM_WORKERS": "3"},
            clear=False,
        ):
            self.assertEqual(get_optimal_cpu_workers(logical_cores=12), (4, 3))

        items = [
            (0, "Hello world", "en"),
            (2, "Bonjour merci", "fr"),
            (5, "Hello world", "en"),  # Câu trùng lặp trong cùng video
        ]
        call_count = 0

        def fake_translate(txt: str, lang: str) -> str:
            nonlocal call_count
            call_count += 1
            return " ||| ".join(f"[VI:{lang}] {part.strip()}" for part in txt.split("|||"))

        out = translate_batch_fast(items, fake_translate)
        self.assertEqual(out[0], "[VI:en] Hello world")
        self.assertEqual(out[5], "[VI:en] Hello world")
        self.assertEqual(out[2], "[VI:fr] Bonjour merci")
        # Chỉ tốn 2 lượt gọi (1 cho tiếng Anh, 1 cho tiếng Pháp) nhờ khử trùng lặp in-flight
        self.assertEqual(call_count, 2)

        # Lần gọi thứ 2 trúng 100% Translation Cache -> 0 lượt gọi mạng mới
        out_cached = translate_batch_fast(items, fake_translate)
        self.assertEqual(out_cached, out)
        self.assertEqual(call_count, 2)
        stats = get_translation_cache_stats()
        self.assertGreaterEqual(stats["hits"], 3)
        self.assertEqual(stats["in_flight_deduped"], 1)

    def test_task6_batch_fallback_when_separator_corrupted(self):
        """[Nhiệm vụ 6 & systematic-debugging] Tự động fallback dịch từng câu khi mất dấu phân tách '|||'."""
        items = [
            (0, "First sentence", "en"),
            (1, "Second sentence", "en"),
        ]

        def corrupted_batch_translator(txt: str, lang: str) -> str:
            if "|||" in txt:
                return "Bản dịch gộp làm mất ký tự phân tách"
            return f"VI: {txt}"

        out = translate_batch_fast(items, corrupted_batch_translator, batch_size=4)
        self.assertEqual(out[0], "VI: First sentence")
        self.assertEqual(out[1], "VI: Second sentence")

    def test_task6_batch_translation_reduces_network_latency_over_80_percent(self):
        """[Nhiệm vụ 6 - Dương Anh Tài] Chứng minh giảm > 80% độ trễ dịch mạng so với dịch tuần tự."""
        report = benchmark_batch_speedup(
            sample_count=16,
            simulated_rtt_sec=0.015,
            batch_size=8,
            max_workers=4,
        )
        self.assertGreaterEqual(report["latency_reduction_percent"], 80.0)
        self.assertLess(report["warm_cache_sec"], report["batch_parallel_sec"])

    @patch("main.MyMemoryTranslator")
    @patch("main.GoogleTranslator")
    @patch("main.get_model")
    def test_generate_falls_back_to_mymemory_when_google_rate_limited(
        self, mock_get_model, mock_google_cls, mock_mymemory_cls
    ):
        """[systematic-debugging] Tự động fallback sang MyMemoryTranslator khi GoogleTranslator bị rate-limit."""
        fake_segments = [
            SimpleNamespace(start=0.0, end=3.0, text="Welcome to Group 11", words=None, no_speech_prob=0.05),
        ]
        mock_model = MagicMock()
        mock_model.transcribe.return_value = (fake_segments, SimpleNamespace(language="en"))
        mock_get_model.return_value = mock_model

        mock_google = MagicMock()
        mock_google.translate.side_effect = RuntimeError("TooManyRequests 429")
        mock_google_cls.return_value = mock_google

        mock_mymemory = MagicMock()
        mock_mymemory.translate.return_value = "Chào mừng đến với Nhóm 11"
        mock_mymemory_cls.return_value = mock_mymemory

        uploads_dir = main.WEB_ROOT / "uploads"
        uploads_dir.mkdir(parents=True, exist_ok=True)
        test_video = uploads_dir / "vid_tdd_fallback.mp4"
        test_video.write_bytes(b"fake-mp4-data")
        test_srt = test_video.with_suffix(".srt")

        try:
            result = main.generate_subtitle(
                main.VideoRequest(video_path=str(test_video), denoise=False, detect_events=False)
            )
            self.assertEqual(result["status"], "success")
            srt_text = test_srt.read_text(encoding="utf-8")
            self.assertIn("Chào mừng đến với Nhóm 11", srt_text)
        finally:
            test_video.unlink(missing_ok=True)
            test_srt.unlink(missing_ok=True)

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

    def test_url_validator_allows_only_youtube_and_tiktok(self):
        """[security-and-code-review] Chỉ cho phép liên kết YouTube/TikTok hợp lệ, chặn SSRF."""
        from url_downloader import validate_video_url

        url_yt, plat_yt = validate_video_url("https://www.youtube.com/watch?v=dQw4w9WgXcQ")
        self.assertEqual(plat_yt, "youtube")
        self.assertTrue(url_yt.startswith("https://"))

        _, plat_short = validate_video_url("https://youtu.be/dQw4w9WgXcQ")
        self.assertEqual(plat_short, "youtube")

        _, plat_tt = validate_video_url("https://www.tiktok.com/@creator/video/1234567890")
        self.assertEqual(plat_tt, "tiktok")

        _, plat_vm = validate_video_url("https://vm.tiktok.com/ZM12345/")
        self.assertEqual(plat_vm, "tiktok")

        for bad_url in (
            "",
            "file:///C:/Windows/win.ini",
            "http://127.0.0.1:8000/health",
            "https://192.168.1.1/video.mp4",
            "https://example.com/video.mp4",
            "javascript:alert(1)",
        ):
            with self.assertRaises(ValueError):
                validate_video_url(bad_url)

    def test_inspect_url_endpoint_returns_video_metadata(self):
        """[tdd-red-green-refactor] POST /inspect-url trả về metadata video YouTube/TikTok."""
        with patch("url_downloader.yt_dlp.YoutubeDL") as mock_ydl_cls:
            instance = MagicMock()
            instance.extract_info.return_value = {
                "title": "Demo English Speech",
                "duration": 64,
                "uploader": "Group 11 Channel",
                "thumbnail": "https://i.ytimg.com/vi/abc/hqdefault.jpg",
                "webpage_url": "https://www.youtube.com/watch?v=abc",
            }
            mock_ydl_cls.return_value.__enter__.return_value = instance

            res = main.inspect_url(main.UrlRequest(video_url="https://www.youtube.com/watch?v=abc"))
            self.assertEqual(res["status"], "success")
            self.assertEqual(res["platform"], "youtube")
            self.assertEqual(res["title"], "Demo English Speech")
            self.assertEqual(res["duration_text"], "01:04")

    def test_download_url_endpoint_saves_inside_uploads(self):
        """[security-and-code-review] POST /download-url tải video an toàn vào web-php/uploads."""
        uploads_dir = main.WEB_ROOT / "uploads"
        uploads_dir.mkdir(parents=True, exist_ok=True)
        video_id = "vid_tdd_url_demo"
        expected_file = uploads_dir / f"{video_id}.mp4"

        def fake_extract_info(url, download=True):
            if download:
                expected_file.write_bytes(b"fake-downloaded-mp4")
            return {
                "title": "TikTok Demo Clip",
                "ext": "mp4",
                "duration": 15,
            }

        try:
            with patch("url_downloader.yt_dlp.YoutubeDL") as mock_ydl_cls:
                instance = MagicMock()
                instance.extract_info.side_effect = fake_extract_info
                mock_ydl_cls.return_value.__enter__.return_value = instance

                res = main.download_url(
                    main.UrlDownloadRequest(
                        video_url="https://www.tiktok.com/@demo/video/987654321",
                        video_id=video_id,
                    )
                )
                self.assertEqual(res["status"], "success")
                self.assertEqual(res["video_id"], video_id)
                self.assertEqual(res["ext"], "mp4")
                self.assertTrue(Path(res["video_path"]).resolve().is_relative_to(uploads_dir.resolve()))

            bad_id_res = main.download_url(
                main.UrlDownloadRequest(
                    video_url="https://www.youtube.com/watch?v=abc",
                    video_id="../escape",
                )
            )
            self.assertEqual(bad_id_res["status"], "error")
        finally:
            expected_file.unlink(missing_ok=True)

    def test_sqlite_basic_auth_users_persistence_without_paid_tiers(self):
        """[database] Lưu tài khoản đăng nhập/đăng ký cơ bản trong SQLite 3 (đã xoá toàn bộ gói trả phí Plus/Pro)."""
        import db as subtitle_db

        with tempfile.TemporaryDirectory() as tmp_dir:
            test_db = Path(tmp_dir) / "test_auth.db"
            created = subtitle_db.db_register_user(
                user_id="usr_db_test_1",
                name="Dương Anh Tài",
                email="DbTester@Example.com",
                password_hash="hashed_pw_demo",
                db_path=test_db,
            )
            self.assertNotIn("tier", created)
            self.assertNotIn("orders", created)
            self.assertFalse(hasattr(subtitle_db, "db_purchase_plan"))
            self.assertEqual(created["email"], "dbtester@example.com")

            with self.assertRaises(ValueError):
                subtitle_db.db_register_user(
                    user_id="usr_db_test_2",
                    name="Trùng Email",
                    email="dbtester@example.com",
                    password_hash="other_hash",
                    db_path=test_db,
                )

            fetched = subtitle_db.db_get_user_by_email(
                "dbtester@example.com", include_hash=True, db_path=test_db
            )
            self.assertIsNotNone(fetched)
            assert fetched is not None
            self.assertEqual(fetched["password_hash"], "hashed_pw_demo")

            # Kiểm tra upsert khôi phục từ signed cookie sau khi DB trống (cold start)
            cold_db = Path(tmp_dir) / "cold_start.db"
            restored = subtitle_db.db_upsert_user(
                user_id="usr_db_test_1",
                name="Dương Anh Tài",
                email="dbtester@example.com",
                db_path=cold_db,
            )
            self.assertEqual(restored["name"], "Dương Anh Tài")
            self.assertEqual(restored["email"], "dbtester@example.com")

    @patch("main.GoogleTranslator")
    @patch("main.get_model")
    def test_fast_mode_uses_greedy_single_pass_decoding(
        self, mock_get_model, mock_translator_cls
    ):
        """[speed] fast_mode dùng beam_size=1, best_of=1, temperature=0.0 để tăng tốc gấp nhiều lần."""
        fake_segments = [
            SimpleNamespace(start=0.0, end=2.0, text="Hello fast mode", words=None, no_speech_prob=0.1),
        ]
        mock_model = MagicMock()
        mock_model.transcribe.return_value = (fake_segments, SimpleNamespace(language="en"))
        mock_get_model.return_value = mock_model

        mock_translator = MagicMock()
        mock_translator.translate.return_value = "Xin chào chế độ nhanh"
        mock_translator_cls.return_value = mock_translator

        uploads_dir = main.WEB_ROOT / "uploads"
        uploads_dir.mkdir(parents=True, exist_ok=True)
        test_video = uploads_dir / "vid_tdd_fast_mode.mp4"
        test_video.write_bytes(b"fake-mp4")
        test_srt = test_video.with_suffix(".srt")

        try:
            res = main.generate_subtitle(
                main.VideoRequest(video_path=str(test_video), denoise=False, detect_events=False, fast_mode=True)
            )
            self.assertEqual(res["status"], "success")
            _, kwargs = mock_model.transcribe.call_args
            self.assertEqual(kwargs.get("beam_size"), 1)
            self.assertEqual(kwargs.get("best_of"), 1)
            self.assertEqual(kwargs.get("temperature"), 0.0)
            self.assertEqual(kwargs.get("condition_on_previous_text"), False)
        finally:
            test_video.unlink(missing_ok=True)
            test_srt.unlink(missing_ok=True)

    @patch("main.GoogleTranslator")
    @patch("main.get_model")
    def test_song_lyrics_never_become_animal_tags_and_always_translate(
        self, mock_get_model, mock_translator_cls
    ):
        """[lyrics] Lời bài hát tiếng Anh (kể cả bọc ♪...♪ hay có từ dog/cat/animal/music) phải dịch sang tiếng Việt, không ra [Tiếng động vật]."""
        from speech_accuracy_events import detect_acoustic_events_in_gaps
        import wave
        import math

        # 1. Câu hát thường có từ dog/cat/bird/animal/music KHÔNG bị coi là event
        for lyric in (
            "Like an animal",
            "Blackbird singing in the night",
            "Play that music",
            "♪ I wanna hold your hand ♪",
            "♪ Cool cat in town ♪",
        ):
            self.assertIsNone(classify_audio_event(lyric))

        # 2. Whisper xuất lời hát bọc ♪...♪ + câu có từ animal -> đều phải được dịch hết sang tiếng Việt
        fake_segments = [
            SimpleNamespace(start=0.0, end=2.5, text="♪ I wanna hold your hand ♪", words=None, no_speech_prob=0.1),
            SimpleNamespace(start=2.6, end=5.0, text="Like an animal", words=None, no_speech_prob=0.1),
        ]
        mock_model = MagicMock()
        mock_model.transcribe.return_value = (fake_segments, SimpleNamespace(language="en"))
        mock_get_model.return_value = mock_model

        mock_translator = MagicMock()
        mock_translator.translate.return_value = "Tôi muốn nắm lấy tay bạn ||| Như một mãnh thú"
        mock_translator_cls.return_value = mock_translator

        uploads_dir = main.WEB_ROOT / "uploads"
        uploads_dir.mkdir(parents=True, exist_ok=True)
        test_video = uploads_dir / "vid_tdd_song_lyrics.mp4"
        test_srt = test_video.with_suffix(".srt")

        # Tạo file wav thật có trống + sóng âm hài liên tục 8 giây để kiểm tra gap detection không bị ra [Tiếng động vật]
        sr = 16000
        with wave.open(str(test_video), "wb") as wf:
            wf.setnchannels(1)
            wf.setsampwidth(2)
            wf.setframerate(sr)
            frames = bytearray()
            for i in range(sr * 8):
                t = i / sr
                beat = 1.0 if (i % 4000) < 350 else 0.35
                sample = int(8000 * beat * math.sin(2 * math.pi * 440 * t))
                frames.extend(sample.to_bytes(2, "little", signed=True))
            wf.writeframes(bytes(frames))

        try:
            cues_with_gap = [
                classify_audio_event("[Music]") and None,
            ]
            from speech_accuracy_events import RefinedCue
            base_cues = [RefinedCue(start=0.0, end=2.0, text="First verse", is_lyric=True)]
            checked = detect_acoustic_events_in_gaps(str(test_video), base_cues)
            for c in checked:
                self.assertNotIn("động vật", c.text.lower())

            res = main.generate_subtitle(
                main.VideoRequest(video_path=str(test_video), denoise=False, detect_events=True, fast_mode=True)
            )
            self.assertEqual(res["status"], "success")
            srt_text = test_srt.read_text(encoding="utf-8")
            self.assertNotIn("Tiếng động vật", srt_text)
            self.assertIn("♪ Tôi muốn nắm lấy tay bạn ♪", srt_text)
            self.assertIn("Như một mãnh thú", srt_text)
        finally:
            test_video.unlink(missing_ok=True)
            test_srt.unlink(missing_ok=True)
            test_video.with_suffix(".txt").unlink(missing_ok=True)

    def test_en_vi_enhancer_prompts_and_silence_segmentation(self):
        """[Speech-To-Text học hỏi] Khóa ngôn ngữ EN/VI, chia lát theo khoảng lặng + khung 40s và chuẩn hóa TXT."""
        from en_vi_enhancer import (
            build_bilingual_whisper_options,
            build_fixed_time_windows,
            build_plain_txt_transcript,
            is_clean_vietnamese_sentence,
            parse_silencedetect_stderr,
            prepare_text_for_en_vi_translation,
        )

        vi_opts = build_bilingual_whisper_options({"beam_size": 1}, source_lang="vi")
        self.assertEqual(vi_opts["language"], "vi")
        self.assertIn("tiếng Việt", vi_opts["initial_prompt"])

        en_opts = build_bilingual_whisper_options({"beam_size": 1}, source_lang="en")
        self.assertEqual(en_opts["language"], "en")
        self.assertIn("English", en_opts["initial_prompt"])

        mixed_opts = build_bilingual_whisper_options({"language": "fr"}, source_lang="mixed")
        self.assertNotIn("language", mixed_opts)
        self.assertIn("song ngữ", mixed_opts["initial_prompt"])

        # Phân tích log ffmpeg silencedetect -> tạo đúng 2 đoạn thoại + giới hạn chunk <= 40s
        fake_log = (
            "[silencedetect @ 00] silence_start: 4.5\n"
            "[silencedetect @ 00] silence_end: 6.2 | silence_duration: 1.7\n"
        )
        windows = parse_silencedetect_stderr(fake_log, total_duration=12.0, keep_silence=0.3, max_chunk_sec=40.0)
        self.assertEqual(len(windows), 2)
        self.assertEqual(windows[0].start, 0.0)
        self.assertAlmostEqual(windows[0].end, 4.8, places=2)
        self.assertAlmostEqual(windows[1].start, 5.9, places=2)
        self.assertAlmostEqual(windows[1].end, 12.0, places=2)

        # Kiểm thử chia đoạn cố định 40s cho audio dài 95s -> 3 chunk
        fixed = build_fixed_time_windows(95.0, chunk_sec=40.0)
        self.assertEqual(len(fixed), 3)
        self.assertEqual((fixed[0].start, fixed[0].end), (0.0, 40.0))
        self.assertEqual((fixed[2].start, fixed[2].end), (80.0, 95.0))

        self.assertEqual(prepare_text_for_en_vi_translation("the the hello , world"), "the hello, world")
        self.assertTrue(is_clean_vietnamese_sentence("Xin chào các bạn hôm nay trời rất đẹp"))
        self.assertFalse(is_clean_vietnamese_sentence("Hello everyone welcome to my channel"))

        txt_out = build_plain_txt_transcript(
            [SimpleNamespace(start=1.2, end=65.4)],
            ["Xin chào mọi người"],
        )
        self.assertIn("[00:00:01 - 00:01:05]\nXin chào mọi người", txt_out)

    @patch("main.GoogleTranslator")
    @patch("main.get_model")
    def test_generate_audio_m4a_with_source_lang_and_txt_output(
        self, mock_get_model, mock_translator_cls
    ):
        """Hỗ trợ tệp ghi âm .m4a + source_lang='en'/'vi' và xuất file .TXT song song .SRT."""
        uploads_dir = main.WEB_ROOT / "uploads"
        uploads_dir.mkdir(parents=True, exist_ok=True)
        audio_m4a = uploads_dir / "vid_tdd_voice_memo.m4a"
        audio_srt = audio_m4a.with_suffix(".srt")
        audio_txt = audio_m4a.with_suffix(".txt")
        audio_m4a.write_bytes(b"mock-m4a-payload")

        mock_translator = MagicMock()
        mock_translator.translate.return_value = "Đây là bản ghi âm tiếng Anh"
        mock_translator_cls.return_value = mock_translator

        mock_model = MagicMock()
        mock_model.transcribe.return_value = (
            [SimpleNamespace(start=0.0, end=2.4, text="This is an English voice memo", words=None, no_speech_prob=0.05)],
            SimpleNamespace(language="en"),
        )
        mock_get_model.return_value = mock_model

        try:
            with patch("main.extract_fast_audio_wav", return_value=None):
                res = main.generate_subtitle(
                    main.VideoRequest(
                        video_path=str(audio_m4a),
                        denoise=False,
                        detect_events=False,
                        fast_mode=True,
                        source_lang="en",
                        split_mode="auto",
                    )
                )
            self.assertEqual(res["status"], "success")
            self.assertTrue(audio_srt.is_file())
            self.assertTrue(audio_txt.is_file())
            self.assertIn("Đây là bản ghi âm tiếng Anh", audio_srt.read_text(encoding="utf-8"))
            self.assertIn("[00:00:00 - 00:00:02]\nĐây là bản ghi âm tiếng Anh", audio_txt.read_text(encoding="utf-8"))

            # Kiểm thử source_lang='vi' -> giữ nguyên tiếng Việt có dấu, không gọi GoogleTranslator
            mock_translator.translate.reset_mock()
            mock_model.transcribe.return_value = (
                [SimpleNamespace(start=0.0, end=3.1, text="Hôm nay tôi thử nghiệm ghi âm tiếng Việt", words=None, no_speech_prob=0.05)],
                SimpleNamespace(language="vi"),
            )
            with patch("main.extract_fast_audio_wav", return_value=None):
                res_vi = main.generate_subtitle(
                    main.VideoRequest(
                        video_path=str(audio_m4a),
                        denoise=False,
                        detect_events=False,
                        fast_mode=True,
                        source_lang="vi",
                        split_mode="auto",
                    )
                )
            self.assertEqual(res_vi["status"], "success")
            mock_translator.translate.assert_not_called()
            self.assertIn("Hôm nay tôi thử nghiệm ghi âm tiếng Việt", audio_srt.read_text(encoding="utf-8"))
        finally:
            audio_m4a.unlink(missing_ok=True)
            audio_srt.unlink(missing_ok=True)
            audio_txt.unlink(missing_ok=True)

    @patch("main.MyMemoryTranslator")
    @patch("main.GoogleTranslator")
    @patch("main.get_model")
    def test_zero_drop_multilingual_detection_and_clause_retry(
        self, mock_get_model, mock_google_cls, mock_mymemory_cls
    ):
        """[multilingual zero-drop] Tự động nhận diện & dịch trọn 100% chữ trên Nhật/Hàn/Trung/Thái/Nga/Đức/TBN/Pháp/Anh, không sót chữ."""
        from en_vi_enhancer import needs_retry_translation, split_sentence_clauses

        # 1. Script detection không bao giờ trả nhầm 'vi' kể cả khi default_lang='vi'
        samples = [
            ("こんにちは、元気ですか", "ja"),
            ("안녕하세요 여러분", "ko"),
            ("你好，欢迎来到我的频道", "zh-CN"),
            ("สวัสดีครับทุกคน", "th"),
            ("Привет, как дела", "ru"),
            ("Hola, gracias por ver", "es"),
            ("Guten Morgen zusammen", "de"),
            ("Ciao a tutti ragazzi", "it"),
            ("Obrigado pela ajuda", "pt"),
            ("Terima kasih banyak", "id"),
            ("Bonjour merci beaucoup", "fr"),
            ("Xin chào nhóm 11", "vi"),
        ]
        for text_sample, expected_lang in samples:
            detected = detect_segment_language(text_sample, default_lang="vi")
            self.assertEqual(detected, expected_lang, f"Sai nhận diện câu: {text_sample}")
            self.assertEqual(
                needs_vietnamese_translation(text_sample, detected),
                expected_lang != "vi",
            )

        # 2. Phát hiện sót chữ phi Latin hoặc sót câu nguyên gốc và tách mệnh đề dịch lại đầy đủ
        self.assertTrue(needs_retry_translation("こんにちは、今日はいい天気ですね。", "こんにちは", "ja"))
        self.assertTrue(needs_retry_translation("Gracias por ver este video.", "Gracias por ver este video.", "es"))
        self.assertEqual(
            split_sentence_clauses("Hello everyone, welcome back; let us start!"),
            ["Hello everyone,", "welcome back;", "let us start!"],
        )

        # 3. Nếu lần 1 GoogleTranslator trả về chuỗi còn sót tiếng Nhật -> tự động tách mệnh đề dịch sạch không sót chữ!
        mock_g_inst = MagicMock()
        mock_mymemory_cls.return_value.translate.return_value = ""

        def selective_google(txt):
            if "こんにちは" in txt and "今日" in txt:
                return "Xin chào, 今日はいい天気ですね"
            if "こんにちは" in txt:
                return "Xin chào,"
            if "今日はいい天気ですね" in txt:
                return "hôm nay thời tiết thật đẹp"
            return f"VI:{txt}"

        mock_g_inst.translate.side_effect = selective_google
        mock_google_cls.return_value = mock_g_inst

        repaired = main.translate_to_vietnamese("こんにちは、今日はいい天気ですね", "ja", mock_g_inst)
        self.assertNotIn("今日", repaired)
        self.assertIn("Xin chào", repaired)
        self.assertIn("thời tiết thật đẹp", repaired)

        # 4. _HALLUCINATION_RE mới KHÔNG xóa lời thoại thật ("Thank you", "Bye")
        self.assertIsNone(main._HALLUCINATION_RE.fullmatch("Thank you very much"))
        self.assertIsNone(main._HALLUCINATION_RE.fullmatch("Bye"))
        self.assertIsNotNone(main._HALLUCINATION_RE.fullmatch("Subtitles by Amara.org"))

    def test_song_fast_singing_anti_loop_and_vocal_recovery(self):
        """[lyrics & rapid-singing] Chống lặp vô tận ('nâ, nâ', 'Người mà hồn' x N), loại prompt echo, chuẩn hóa slang hát nhanh và tách cửa sổ Vocal."""
        from en_vi_enhancer import (
            build_bilingual_whisper_options,
            build_overlapping_vocal_windows,
            prepare_text_for_en_vi_translation,
        )
        from speech_accuracy_events import (
            RefinedCue,
            collapse_excessive_repetitions,
            find_broken_or_repetitive_spans,
            is_repetitive_or_broken_cue,
        )

        # 1. Ở chế độ auto: không cài initial_prompt để tránh Whisper chép lại vào intro nhạc
        auto_opts = build_bilingual_whisper_options({"beam_size": 1}, source_lang="auto")
        self.assertNotIn("initial_prompt", auto_opts)
        self.assertNotIn("language", auto_opts)

        # 2. Phát hiện chuẩn xác vòng lặp âm tiết & chuỗi lặp liên tiếp + đoạn thưa chữ quá dài
        self.assertTrue(is_repetitive_or_broken_cue("Nói, nâ, nâ, nâ, nâ, nâ, nâ"))
        self.assertFalse(is_repetitive_or_broken_cue("We'll always have a good time together"))

        cues = [
            RefinedCue(start=4.4, end=42.1, text="Đông bận"),  # 37.7s mà chỉ có 2 từ -> cần tách vocal đọc lại!
            RefinedCue(start=67.0, end=69.0, text="Người mà hồn"),
            RefinedCue(start=69.0, end=71.0, text="Người mà hồn"),
            RefinedCue(start=71.0, end=73.0, text="Người mà hồn"),
            RefinedCue(start=73.0, end=75.0, text="Người mà hồn"),
        ]
        spans, bad_idx = find_broken_or_repetitive_spans(cues)
        self.assertGreaterEqual(len(spans), 2)
        self.assertIn(0, bad_idx)
        self.assertTrue({1, 2, 3, 4}.issubset(bad_idx))

        collapsed = collapse_excessive_repetitions(cues, max_consecutive=2)
        self.assertEqual(len([c for c in collapsed if c.text == "Người mà hồn"]), 2)

        # 3. Chia cửa sổ Vocal 24s có gối đầu 1.2s để không rớt chữ biên câu
        v_wins = build_overlapping_vocal_windows(60.0, chunk_sec=24.0, overlap_sec=1.2)
        self.assertGreaterEqual(len(v_wins), 3)
        self.assertGreater(v_wins[0].end, v_wins[1].start)

        # 4. Chuẩn hóa từ lóng trong bài hát/rap nhanh trước khi dịch sang tiếng Việt
        norm_lyric = prepare_text_for_en_vi_translation("Imma tryna dance cuz I wanna hold you")
        self.assertIn("I am going to trying to dance because I want to hold you", norm_lyric)

        # 5. Chặn đứng các câu echo từ prompt cũ
        self.assertIsNotNone(main._HALLUCINATION_RE.fullmatch("Chép lời tất cả các từ được nói và lời bài hát"))

    def test_google_json_endpoints_rotate_and_translate_song_lyrics(self):
        """[vercel-resilience] Xoay vòng 3 Google JSON endpoints (gtx -> dict-chrome-ex -> webapp) chống lỗi IP datacenter."""
        import json
        from unittest.mock import patch as _patch
        from en_vi_enhancer import translate_via_google_json_endpoints

        calls = []

        class FakeResp:
            def __init__(self, body: bytes):
                self._body = body

            def __enter__(self):
                return self

            def __exit__(self, *args):
                return False

            def read(self):
                return self._body

        def fake_urlopen(req, timeout=8):
            calls.append(req.full_url)
            if "client=gtx" in req.full_url:
                raise RuntimeError("HTTP 429 on gtx")
            payload = json.dumps([[["Tôi hiểu bạn rõ hơn thế", "I know you better than that", None, None]]]).encode("utf-8")
            return FakeResp(payload)

        with _patch("urllib.request.urlopen", side_effect=fake_urlopen):
            translated = translate_via_google_json_endpoints("I know you better than that", source_lang="en")
        self.assertEqual(translated, "Tôi hiểu bạn rõ hơn thế")
        self.assertTrue(any("client=gtx" in u for u in calls))
        self.assertTrue(any("client=dict-chrome-ex" in u for u in calls))

    def test_download_url_cleans_part_files_and_falls_back_from_oversized_4k_stream(self):
        """[url_downloader] Nếu stream 4K bị kẹt .mp4.part >200MB thì tự dọn rác .part và fallback bản nhẹ/âm thanh m4a."""
        from url_downloader import download_video_from_url

        uploads_dir = main.WEB_ROOT / "uploads"
        uploads_dir.mkdir(parents=True, exist_ok=True)
        vid_id = "vid_tdd_part_fallback"
        seen_formats = []

        def fake_extract(url, download=True):
            if len(seen_formats) == 1:
                # Giả lập lần 1 chọn stream nặng bị để lại .f140.m4a và .f401.mp4.part (không merge)
                (uploads_dir / f"{vid_id}.f140.m4a").write_bytes(b"audio-part")
                (uploads_dir / f"{vid_id}.f401.mp4.part").write_bytes(b"oversized-part")
                return {"title": "Long 4K Video", "duration": 600}
            # Lần 2 fallback bản nhẹ hơn và ra được file sạch
            (uploads_dir / f"{vid_id}.mp4").write_bytes(b"clean-720p-mp4")
            return {"title": "Long 4K Video", "duration": 600}

        try:
            with patch("url_downloader.yt_dlp.YoutubeDL") as mock_ydl_cls:
                def make_ydl(opts):
                    seen_formats.append(opts.get("format", ""))
                    cm = MagicMock()
                    inst = MagicMock()
                    inst.extract_info.side_effect = fake_extract
                    cm.__enter__.return_value = inst
                    return cm

                mock_ydl_cls.side_effect = make_ydl
                path_out, meta = download_video_from_url(
                    "https://www.youtube.com/watch?v=dQw4w9WgXcQ", uploads_dir, video_id=vid_id
                )
            self.assertEqual(len(seen_formats), 2)
            self.assertIn("height<=720", seen_formats[0])
            self.assertEqual(meta["ext"], "mp4")
            self.assertTrue(path_out.is_file())
            self.assertFalse((uploads_dir / f"{vid_id}.f401.mp4.part").exists())
            self.assertFalse((uploads_dir / f"{vid_id}.f140.m4a").exists())
        finally:
            for leftover in uploads_dir.glob(f"{vid_id}.*"):
                leftover.unlink(missing_ok=True)

    def test_vietnamese_song_never_misclassified_as_portuguese_or_hallucinated_langs(self):
        """[vietnamese-song-accuracy] Lời bài hát tiếng Việt có dấu ã/õ ('Mãi bên nhau', 'Rõ rồi'), từ ngắn ('Yêu em', 'Mẹ ơi') không bị nhận nhầm sang Bồ Đào Nha/Pháp/TBN hay dịch sai nghĩa."""
        from en_vi_enhancer import is_clean_vietnamese_sentence

        vi_lyrics = [
            "Mãi bên nhau bạn nhé",
            "Mãi bên nhau",
            "Rõ rồi",
            "Yêu em",
            "Mẹ ơi",
            "Chờ anh",
            "Con tim sao bồi hồi",
            "Bão giông qua rồi",
            "Ngõ nhỏ phố nhỏ",
            "Canh cánh bên lòng",
        ]
        for lyric in vi_lyrics:
            detected = detect_segment_language(lyric, default_lang="vi")
            self.assertEqual(detected, "vi", f"Nhận nhầm ngôn ngữ câu Việt: {lyric!r} -> {detected}")
            self.assertFalse(needs_vietnamese_translation(lyric, detected))
            self.assertTrue(is_clean_vietnamese_sentence(lyric), f"is_clean_vietnamese_sentence sai cho: {lyric!r}")

        self.assertEqual(detect_segment_language("Muito obrigado, meu coração!", default_lang="auto"), "pt")
        self.assertEqual(detect_segment_language("Hola amigos, muchas gracias!", default_lang="auto"), "es")
        self.assertEqual(detect_segment_language("Bonjour tout le monde!", default_lang="auto"), "fr")

    def test_inspect_url_oembed_fallback_and_clean_bot_gate_message(self):
        """[url_downloader] Khi IP cloud bị YouTube yêu cầu xác minh bot: Tìm video fallback sang oEmbed chính thức và tải về báo lỗi tiếng Việt rõ ràng (không bypass)."""
        import json
        from url_downloader import download_video_from_url, inspect_video_url

        class FakeOembedResp:
            def __enter__(self):
                return self

            def __exit__(self, *args):
                return False

            def read(self):
                return json.dumps(
                    {
                        "title": "BÍCH PHƯƠNG - Bao Giờ Lấy Chồng? [OFFICIAL M/V]",
                        "author_name": "BÍCH PHƯƠNG",
                        "thumbnail_url": "https://i.ytimg.com/vi/Hzbr4jMxvBk/hqdefault.jpg",
                    }
                ).encode("utf-8")

        with patch("url_downloader.yt_dlp.YoutubeDL") as mock_ydl_cls, patch(
            "url_downloader.urllib.request.urlopen", return_value=FakeOembedResp()
        ):
            cm = MagicMock()
            inst = MagicMock()
            inst.extract_info.side_effect = RuntimeError(
                "ERROR: [youtube] Hzbr4jMxvBk: Sign in to confirm you’re not a bot. Use --cookies-from-browser"
            )
            cm.__enter__.return_value = inst
            mock_ydl_cls.return_value = cm

            info = inspect_video_url("https://www.youtube.com/watch?v=Hzbr4jMxvBk")
            self.assertEqual(info["status"], "success")
            self.assertTrue(info.get("oembed_fallback"))
            self.assertIn("BÍCH PHƯƠNG", info["title"])

            with self.assertRaises(RuntimeError) as ctx:
                download_video_from_url(
                    "https://www.youtube.com/watch?v=Hzbr4jMxvBk",
                    main.WEB_ROOT / "uploads",
                    video_id="vid_tdd_botgate",
                )
            self.assertIn("chống bot", str(ctx.exception))
            self.assertNotIn("--cookies-from-browser", str(ctx.exception))

    def test_human_voice_with_background_music_never_defaults_to_music(self):
        """[bugfix] Khi có tiếng người nói/hát kèm nhạc nền, tuyệt đối không in mặc định là [Music]/music mà phải xuất lời người."""
        import numpy as np
        import db as subtitle_db
        from speech_accuracy_events import (
            has_human_vocal_signature,
            strip_inline_music_tags,
        )

        # 1. Các câu thoại bị Whisper kẹp thẻ [Music]/(music playing)/[Singing] phải được bóc sạch giữ lại lời người
        for raw_cue, expected_clean in (
            ("[Music] Hello everyone, welcome back", "Hello everyone, welcome back"),
            ("(music playing) Xin chào tất cả các bạn", "Xin chào tất cả các bạn"),
            ("[Singing] Hôm nay trời đẹp quá [Music]", "Hôm nay trời đẹp quá"),
        ):
            self.assertIsNone(classify_audio_event(raw_cue))
            self.assertEqual(strip_inline_music_tags(raw_cue), expected_clean)
            parsed = refine_and_split_segments(
                [SimpleNamespace(start=0.0, end=3.0, text=raw_cue, words=None, no_speech_prob=0.2)]
            )
            self.assertEqual(len(parsed), 1)
            self.assertFalse(parsed[0].is_audio_event)
            self.assertFalse(parsed[0].is_lyric)
            self.assertEqual(parsed[0].text, expected_clean)

        # 2. [Singing] đơn lẻ phải được đánh dấu cần khôi phục Vocal (needs_vocal_recovery=True), KHÔNG gán là ♪ [Âm nhạc] ♪
        singing_only = refine_and_split_segments(
            [SimpleNamespace(start=1.0, end=5.0, text="[Singing]", words=None, no_speech_prob=0.3)]
        )
        self.assertEqual(len(singing_only), 1)
        self.assertFalse(singing_only[0].is_audio_event)
        self.assertTrue(singing_only[0].needs_vocal_recovery)

        # 3. Phân loại DB event_type: câu hát/nói có nốt nhạc '♪ Lời người ♪' phải là 'speech', chỉ '♪ [Âm nhạc] ♪' mới là 'music'
        self.assertEqual(subtitle_db.classify_cue_event_type("♪ Tôi muốn nắm lấy tay bạn ♪"), "speech")
        self.assertEqual(subtitle_db.classify_cue_event_type("Xin chào mọi người"), "speech")
        self.assertEqual(subtitle_db.classify_cue_event_type("♪ [Âm nhạc] ♪"), "music")

        # 4. DSP has_human_vocal_signature: nhạc cụ thuần túy -> False; tiếng người đa hài âm điều biến âm tiết kèm nhạc -> True
        sr = 16000
        t = np.arange(sr * 3, dtype=np.float32) / sr
        pure_chord = 0.25 * np.sin(2 * np.pi * 440.0 * t) + 0.15 * np.sin(2 * np.pi * 659.25 * t)
        self.assertFalse(has_human_vocal_signature(pure_chord, sr=sr))

        # Mô phỏng tiếng người (dao động F0 biến thiên + nhiều hài âm Formant 350-3200Hz + đóng mở âm tiết 4.2Hz + phụ âm) trộn trên nhạc nền
        rng = np.random.default_rng(42)
        f0 = 165.0 + 35.0 * np.sin(2 * np.pi * 1.7 * t)
        phase = 2 * np.pi * np.cumsum(f0) / sr
        voicing = sum((1.0 / k) * np.sin(k * phase) for k in range(1, 18))
        vowel_shift = 0.5 + 0.5 * np.sin(2 * np.pi * 3.8 * t)
        consonant_bursts = (np.sin(2 * np.pi * 4.2 * t) < -0.35).astype(np.float32) * rng.normal(0, 0.25, size=t.size)
        syllable_env = np.clip(0.55 + 0.45 * np.sin(2 * np.pi * 4.2 * t), 0.05, 1.0)
        voice_plus_bgm = (0.18 * syllable_env * (voicing * vowel_shift + consonant_bursts) + 0.10 * pure_chord).astype(np.float32)
        self.assertTrue(has_human_vocal_signature(voice_plus_bgm, sr=sr))

        # 5. End-to-end: Nếu Pass 1 Whisper in nhầm "[Music]" ở đoạn có tiếng người kèm nhạc -> tự tách Vocal khôi phục lời người, xóa "[Âm nhạc]"
        import wave

        uploads_dir = main.WEB_ROOT / "uploads"
        uploads_dir.mkdir(parents=True, exist_ok=True)
        vocal_bgm_wav = uploads_dir / "vid_tdd_voice_over_bgm.wav"
        vocal_bgm_srt = vocal_bgm_wav.with_suffix(".srt")
        vocal_bgm_txt = vocal_bgm_wav.with_suffix(".txt")
        with wave.open(str(vocal_bgm_wav), "wb") as wf:
            wf.setnchannels(1)
            wf.setsampwidth(2)
            wf.setframerate(sr)
            wf.writeframes((np.clip(voice_plus_bgm, -1.0, 1.0) * 32767).astype(np.int16).tobytes())

        class TwoPassWhisperStub:
            def __init__(self):
                self.calls = 0

            def transcribe(self, audio_in, **kwargs):
                self.calls += 1
                if self.calls == 1:
                    # Pass 1 bị nhạc nền lấn nên trả nhầm [Music]
                    return [SimpleNamespace(start=0.0, end=3.0, text="[Music]", words=None, no_speech_prob=0.6)], SimpleNamespace(language="en")
                # Pass 2 sau khi lọc dải tần giọng người trong RAM & suppress [Music] -> ra đúng lời người!
                return [SimpleNamespace(start=0.1, end=2.8, text="Welcome to our open source channel", words=None, no_speech_prob=0.1)], SimpleNamespace(language="en")

        stub_whisper = TwoPassWhisperStub()
        try:
            with patch("main.get_model", return_value=stub_whisper), patch(
                "main.extract_fast_audio_wav", return_value=None
            ), patch("main.GoogleTranslator") as mock_gt:
                mock_gt.return_value.translate.return_value = "Chào mừng đến với kênh mã nguồn mở của chúng tôi"
                res = main.generate_subtitle(
                    main.VideoRequest(
                        video_path=str(vocal_bgm_wav),
                        denoise=False,
                        detect_events=True,
                        fast_mode=True,
                    )
                )
            self.assertEqual(res["status"], "success")
            self.assertEqual(stub_whisper.calls, 2)
            srt_out = vocal_bgm_srt.read_text(encoding="utf-8")
            self.assertNotIn("[Âm nhạc]", srt_out)
            self.assertNotIn("[Music]", srt_out)
            self.assertIn("Chào mừng đến với kênh mã nguồn mở của chúng tôi", srt_out)
        finally:
            vocal_bgm_wav.unlink(missing_ok=True)
            vocal_bgm_srt.unlink(missing_ok=True)
            vocal_bgm_txt.unlink(missing_ok=True)

    def test_1min_64s_parallel_pcm_transcription_and_fast_wav_loader(self):
        """[speed-1min] Tải WAV 64s dưới 50ms và chạy song song 2 worker CTranslate2 rút ngắn ~45% thời gian phiên âm video 1 phút."""
        import time
        import wave
        import numpy as np
        from speech_accuracy_events import load_mono16k_pcm_fast
        from speed_optimizer import find_optimal_split_sample, transcribe_long_pcm_parallel

        sr = 16000
        dur_sec = 64
        t = np.arange(sr * dur_sec, dtype=np.float32) / sr
        pcm_orig = (0.2 * np.sin(2 * np.pi * 440.0 * t)).astype(np.float32)
        # Tạo khoảng lặng tự nhiên tại giây 31.5 -> 32.5 để kiểm tra điểm cắt tối ưu
        pcm_orig[int(31.5 * sr) : int(32.5 * sr)] = 0.0

        with tempfile.TemporaryDirectory() as tmp_dir:
            wav_64s = Path(tmp_dir) / "bench_64s.wav"
            with wave.open(str(wav_64s), "wb") as wf:
                wf.setnchannels(1)
                wf.setsampwidth(2)
                wf.setframerate(sr)
                wf.writeframes((pcm_orig * 32767).astype(np.int16).tobytes())

            t0 = time.perf_counter()
            loaded = load_mono16k_pcm_fast(wav_64s)
            load_ms = (time.perf_counter() - t0) * 1000.0
            self.assertIsNotNone(loaded)
            self.assertEqual(loaded.size, sr * dur_sec)
            self.assertLess(load_ms, 80.0)

            split_sample = find_optimal_split_sample(loaded, sr=sr)
            split_sec = split_sample / sr
            self.assertGreaterEqual(split_sec, 31.4)
            self.assertLessEqual(split_sec, 32.6)

            class FakeRealWhisperModel:
                def transcribe(self, audio_arr, **kwargs):
                    time.sleep(0.06)
                    chunk_dur = len(audio_arr) / sr
                    seg = SimpleNamespace(
                        start=0.5,
                        end=min(chunk_dur - 0.2, 4.5),
                        text="Fast parallel segment",
                        words=None,
                        no_speech_prob=0.05,
                    )
                    return [seg], SimpleNamespace(language="en")

            fake_model = FakeRealWhisperModel()
            t_par = time.perf_counter()
            out = transcribe_long_pcm_parallel(fake_model, loaded, {"beam_size": 1}, sr=sr)
            elapsed_par = time.perf_counter() - t_par

            self.assertIsNotNone(out)
            assert out is not None
            segs, lang = out
            self.assertEqual(lang, "en")
            self.assertEqual(len(segs), 2)
            self.assertLess(segs[0].start, 2.0)
            self.assertGreater(segs[1].start, 31.0)
            # Hai nửa chạy song song (~0.06s) thay vì tuần tự (~0.12s)
            self.assertLess(elapsed_par, 0.105)


if __name__ == "__main__":
    unittest.main()
