import tempfile
import unittest
from pathlib import Path
from types import SimpleNamespace
from unittest.mock import MagicMock, patch

import main


class SubtitleApiTddTests(unittest.TestCase):
    def test_format_time_handles_ieee754_float_rounding(self):
        """[subtitle-media-pipeline] Chong sai so dau phay dong IEEE-754 khi tinh mili-giay."""
        self.assertEqual(main.format_time(0.0), "00:00:00,000")
        self.assertEqual(main.format_time(2.505), "00:00:02,505")
        self.assertEqual(main.format_time(1.9999), "00:00:02,000")
        self.assertEqual(main.format_time(3661.125), "01:01:01,125")

    def test_generate_rejects_path_outside_uploads_directory(self):
        """[security-and-code-review] Chong Path Traversal ngoai web-php/uploads."""
        with tempfile.TemporaryDirectory() as outside_dir:
            outside_video = Path(outside_dir) / "secret.mp4"
            outside_video.write_bytes(b"fake-video-content")

            result = main.generate_subtitle(
                main.VideoRequest(video_path=str(outside_video))
            )

            self.assertEqual(result["status"], "error")
            self.assertIn("không hợp lệ", result["message"].lower())
            self.assertFalse(outside_video.with_suffix(".srt").exists())

    @patch("main.GoogleTranslator")
    @patch("main.get_model")
    def test_generate_subtitle_inside_uploads_translates_to_vietnamese(
        self, mock_get_model, mock_translator_cls
    ):
        """[tdd-red-green-refactor] Luong chinh: phien am Whisper + dich sang tieng Viet."""
        fake_segments = [
            SimpleNamespace(start=0.0, end=2.505, text=" Hello open source world "),
            SimpleNamespace(start=2.6, end=4.9999, text=" Welcome to Group 11 "),
        ]
        fake_info = SimpleNamespace(language="en")
        mock_model = MagicMock()
        mock_model.transcribe.return_value = (fake_segments, fake_info)
        mock_get_model.return_value = mock_model

        mock_translator = MagicMock()
        mock_translator.translate.side_effect = [
            "Xin chào thế giới mã nguồn mở",
            "Chào mừng đến với Nhóm 11",
        ]
        mock_translator_cls.return_value = mock_translator

        uploads_dir = main.WEB_ROOT / "uploads"
        uploads_dir.mkdir(parents=True, exist_ok=True)
        test_video = uploads_dir / "vid_tdd_unit_test.mp4"
        test_video.write_bytes(b"fake-mp4-data")
        test_srt = test_video.with_suffix(".srt")

        try:
            result = main.generate_subtitle(
                main.VideoRequest(video_path=str(test_video))
            )
            self.assertEqual(result["status"], "success")
            self.assertEqual(result["language"], "en")
            self.assertTrue(test_srt.is_file())

            srt_text = test_srt.read_text(encoding="utf-8")
            self.assertIn("00:00:00,000 --> 00:00:02,505", srt_text)
            self.assertIn("00:00:02,600 --> 00:00:05,000", srt_text)
            self.assertIn("Xin chào thế giới mã nguồn mở", srt_text)
            self.assertIn("Chào mừng đến với Nhóm 11", srt_text)
        finally:
            test_video.unlink(missing_ok=True)
            test_srt.unlink(missing_ok=True)

    @patch("main.MyMemoryTranslator")
    @patch("main.GoogleTranslator")
    @patch("main.get_model")
    def test_generate_falls_back_to_mymemory_when_google_rate_limited(
        self, mock_get_model, mock_google_cls, mock_mymemory_cls
    ):
        """[systematic-debugging] Tu dong fallback sang MyMemoryTranslator khi GoogleTranslator bi rate-limit."""
        fake_segments = [
            SimpleNamespace(start=0.0, end=3.0, text="Hello everyone."),
        ]
        fake_info = SimpleNamespace(language="en")
        mock_model = MagicMock()
        mock_model.transcribe.return_value = (fake_segments, fake_info)
        mock_get_model.return_value = mock_model

        mock_google = MagicMock()
        mock_google.translate.side_effect = RuntimeError("Too many requests")
        mock_google_cls.return_value = mock_google

        mock_mymemory = MagicMock()
        mock_mymemory.translate.return_value = "Xin chào tất cả mọi người."
        mock_mymemory_cls.return_value = mock_mymemory

        uploads_dir = main.WEB_ROOT / "uploads"
        uploads_dir.mkdir(parents=True, exist_ok=True)
        test_video = uploads_dir / "vid_tdd_fallback.mp4"
        test_video.write_bytes(b"fake-mp4-data")
        test_srt = test_video.with_suffix(".srt")

        try:
            result = main.generate_subtitle(
                main.VideoRequest(video_path=str(test_video))
            )
            self.assertEqual(result["status"], "success")
            srt_text = test_srt.read_text(encoding="utf-8")
            self.assertIn("Xin chào tất cả mọi người.", srt_text)
        finally:
            test_video.unlink(missing_ok=True)
            test_srt.unlink(missing_ok=True)


if __name__ == "__main__":
    unittest.main()
