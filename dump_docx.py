#!/usr/bin/env python3
"""Печатает текст параграфов DOCX. По умолчанию — образец факсограммы."""
import html
import re
import sys
import zipfile
from pathlib import Path

ROOT = Path(__file__).resolve().parent
DEFAULT = ROOT / "faxogramm" / "faxogramm_obrazets.docx"


def main() -> None:
    path = Path(sys.argv[1]) if len(sys.argv) > 1 else DEFAULT
    with zipfile.ZipFile(path) as archive:
        xml = archive.read("word/document.xml").decode("utf-8")

    paragraphs = re.findall(r"<w:p(?:\s[^>]*)?(?:/>|>.*?</w:p>)", xml, flags=re.S)
    print(f"Файл: {path}")
    print(f"Параграфов: {len(paragraphs)}")
    for index, paragraph in enumerate(paragraphs):
        parts = re.findall(r"<w:t(?:\s[^>]*)?>(.*?)</w:t>", paragraph.replace("<w:tab/>", " "), flags=re.S)
        text = html.unescape("".join(parts)).strip()
        if text:
            print(f"{index}: {text}")


if __name__ == "__main__":
    main()
