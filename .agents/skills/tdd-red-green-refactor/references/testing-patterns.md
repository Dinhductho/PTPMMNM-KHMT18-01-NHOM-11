# Mẫu Kiểm thử TDD cho Subtitle App (`testing-patterns.md`)

## 1. Mock `WhisperModel` và `GoogleTranslator` trong Python (`unittest`)

Sử dụng `unittest.mock.patch` kết hợp `fastapi.testclient.TestClient` (hoặc gọi trực tiếp hàm handler) để kiểm thử `format_time()` và `POST /generate` mà không cần tải trọng số Whisper ~500MB hay gọi Google Translate thật:

```python
import tempfile
import unittest
from pathlib import Path
from types import SimpleNamespace
from unittest.mock import MagicMock, patch

import main


class SubtitleApiTests(unittest.TestCase):
    def test_format_time_standard_and_boundaries(self):
        self.assertEqual(main.format_time(0.0), "00:00:00,000")
        self.assertEqual(main.format_time(65.5), "00:01:05,500")
        self.assertEqual(main.format_time(3661.125), "01:01:01,125")

    @patch("main.GoogleTranslator")
    @patch("main.get_model")
    def test_generate_subtitle_translates_non_vietnamese(
        self, mock_get_model, mock_translator_cls
    ):
        fake_segments = [
            SimpleNamespace(start=0.0, end=2.5, text=" Hello world "),
        ]
        fake_info = SimpleNamespace(language="en")
        mock_model = MagicMock()
        mock_model.transcribe.return_value = (fake_segments, fake_info)
        mock_get_model.return_value = mock_model

        mock_translator = MagicMock()
        mock_translator.translate.return_value = "Xin chào thế giới"
        mock_translator_cls.return_value = mock_translator

        with tempfile.TemporaryDirectory() as tmp_dir:
            fake_video = Path(tmp_dir) / "vid_test.mp4"
            fake_video.write_bytes(b"fake-mp4-bytes")

            result = main.generate_subtitle(
                main.VideoRequest(video_path=str(fake_video))
            )

            self.assertEqual(result["status"], "success")
            self.assertEqual(result["language"], "en")
            srt_content = Path(result["srt_path"]).read_text(encoding="utf-8")
            self.assertIn("00:00:00,000 --> 00:00:02,500", srt_content)
            self.assertIn("Xin chào thế giới", srt_content)
```

## 2. Kiểm thử logic PHP từ CLI

Khi tách hàm xử lý SRT/WebVTT dùng chung (ví dụ `web-php/subtitle_utils.php`), hãy chạy kiểm thử trực tiếp bằng `php -r` hoặc file test nhỏ:

```powershell
php -r 'require "web-php/subtitle_utils.php"; assert(strpos(srtToVtt("1\n00:00:01,500 --> 00:00:03,000\nXin chào\n"), "00:00:01.500 --> 00:00:03.000") !== false); echo "PASS\n";'
```
