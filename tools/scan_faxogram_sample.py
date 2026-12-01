#!/usr/bin/env python3
"""Проверяет структуру образца/сгенерированной факсограммы."""
import sys
import xml.etree.ElementTree as ET
import zipfile
from pathlib import Path

ROOT = Path(__file__).resolve().parents[1]
DEFAULT = ROOT / "faxogramm" / "faxogramm_obrazets.docx"

W = "{http://schemas.openxmlformats.org/wordprocessingml/2006/main}"
A = "{http://schemas.openxmlformats.org/drawingml/2006/main}"
WP = "{http://schemas.openxmlformats.org/drawingml/2006/wordprocessingDrawing}"
R = "{http://schemas.openxmlformats.org/officeDocument/2006/relationships}"


def main() -> None:
    path = Path(sys.argv[1]) if len(sys.argv) > 1 else DEFAULT
    with zipfile.ZipFile(path) as archive:
        root = ET.fromstring(archive.read("word/document.xml"))
        section = root.find(".//" + W + "sectPr")
        paragraphs = list(root.iter(W + "p"))

        page = section.find(W + "pgSz") if section is not None else None
        margins = section.find(W + "pgMar") if section is not None else None
        print(f"Файл: {path}")
        def twips_to_cm(value: str | None) -> float:
            return round(int(value or 0) / 1440 * 2.54, 2)

        if page is not None:
            print("Страница, см:", twips_to_cm(page.get(W + "w")),
                  "x", twips_to_cm(page.get(W + "h")))
        if margins is not None:
            print("Поля, см (верх/право/низ/лево):", *(
                twips_to_cm(margins.get(W + key))
                for key in ("top", "right", "bottom", "left")
            ))
        print("Параграфов:", len(paragraphs))

        first_text = None
        first_image = None
        for index, paragraph in enumerate(paragraphs):
            text = "".join(node.text or "" for node in paragraph.iter(W + "t")).strip()
            if text and first_text is None:
                first_text = index
            for blip in paragraph.iter(A + "blip"):
                if first_image is None:
                    first_image = index
                    print("Первое изображение:", blip.get(R + "embed"))
            for extent in paragraph.iter(WP + "extent"):
                print("  Размер изображения, см:",
                      round(int(extent.get("cx")) / 360000, 2),
                      "x", round(int(extent.get("cy")) / 360000, 2))

        print("Первый текст:", first_text)
        print("Изображение выше всего текста:",
              "да" if first_image is not None and (first_text is None or first_image < first_text) else "нет")
        print("Медиа:", [n for n in archive.namelist() if n.startswith("word/media/")])


if __name__ == "__main__":
    main()
