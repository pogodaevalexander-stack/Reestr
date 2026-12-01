#!/usr/bin/env python3
"""Извлекает изображения из DOCX в указанную папку."""
import argparse
import zipfile
from pathlib import Path

ROOT = Path(__file__).resolve().parent
DEFAULT_DOCX = ROOT / "faxogramm" / "faxogramm_obrazets.docx"
DEFAULT_OUT = ROOT / "faxogramm"


def main() -> None:
    parser = argparse.ArgumentParser(description="Извлечение медиа из DOCX")
    parser.add_argument("docx", nargs="?", default=str(DEFAULT_DOCX))
    parser.add_argument("--out", default=str(DEFAULT_OUT))
    args = parser.parse_args()

    out = Path(args.out)
    out.mkdir(parents=True, exist_ok=True)
    with zipfile.ZipFile(args.docx) as archive:
        media = [name for name in archive.namelist() if name.startswith("word/media/")]
        if not media:
            print("В DOCX нет изображений.")
            return
        for name in media:
            target = out / Path(name).name
            target.write_bytes(archive.read(name))
            print(f"Извлечено: {target}")


if __name__ == "__main__":
    main()
