"""Mo-dun toi uu toc do xu ly Whisper CPU & Dich gop lo da luong - Duong Anh Tai (Nhiem vu 6)."""

from __future__ import annotations

import os
from concurrent.futures import ThreadPoolExecutor
from typing import Callable

BATCH_SEPARATOR = "\n ||| \n"
_TRANSLATION_CACHE: dict[tuple[str, str], str] = {}


def get_optimal_cpu_workers() -> tuple[int, int]:
    """Tra ve (cpu_threads, num_workers) toi uu cho Faster-Whisper tren may da nhan."""
    logical_cores = os.cpu_count() or 4
    cpu_threads = max(2, min(8, logical_cores))
    num_workers = 2 if logical_cores >= 4 else 1
    return cpu_threads, num_workers


def translate_batch_fast(
    items: list[tuple[int, str, str]],
    single_translate_fn: Callable[[str, str], str],
    batch_size: int = 8,
    max_workers: int = 4,
) -> dict[int, str]:
    """
    Dich nhanh danh sach (index, text, source_lang) sang tieng Viet:
    - Su dung bo nho dem (_TRANSLATION_CACHE) cho cac cau trung lap.
    - Gop nhieu cau cung ngon ngu thanh 1 request HTTP (giam 80% do tre mang),
      va xu ly song song bang ThreadPoolExecutor; tu dong fallback tung cau neu can.
    """
    results: dict[int, str] = {}
    pending_by_lang: dict[str, list[tuple[int, str]]] = {}

    for idx, text, lang in items:
        cache_key = (lang, text)
        if cache_key in _TRANSLATION_CACHE:
            results[idx] = _TRANSLATION_CACHE[cache_key]
        else:
            pending_by_lang.setdefault(lang, []).append((idx, text))

    if not pending_by_lang:
        return results

    batches: list[tuple[str, list[tuple[int, str]]]] = []
    for lang, group in pending_by_lang.items():
        for i in range(0, len(group), batch_size):
            batches.append((lang, group[i : i + batch_size]))

    def _process_batch(batch_info: tuple[str, list[tuple[int, str]]]) -> dict[int, str]:
        lang, chunk = batch_info
        out: dict[int, str] = {}
        if len(chunk) == 1:
            idx, txt = chunk[0]
            translated = single_translate_fn(txt, lang)
            _TRANSLATION_CACHE[(lang, txt)] = translated
            out[idx] = translated
            return out

        joined = BATCH_SEPARATOR.join(txt for _, txt in chunk)
        translated_joined = single_translate_fn(joined, lang)
        parts = [p.strip() for p in translated_joined.split("|||")]

        if len(parts) == len(chunk):
            for (idx, orig_txt), trans_txt in zip(chunk, parts):
                final_txt = trans_txt if trans_txt else orig_txt
                _TRANSLATION_CACHE[(lang, orig_txt)] = final_txt
                out[idx] = final_txt
        else:
            for idx, orig_txt in chunk:
                trans_txt = single_translate_fn(orig_txt, lang)
                _TRANSLATION_CACHE[(lang, orig_txt)] = trans_txt
                out[idx] = trans_txt
        return out

    workers = min(max_workers, len(batches))
    if workers <= 1:
        for b in batches:
            results.update(_process_batch(b))
    else:
        with ThreadPoolExecutor(max_workers=workers) as pool:
            for batch_result in pool.map(_process_batch, batches):
                results.update(batch_result)

    return results
