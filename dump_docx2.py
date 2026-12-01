#!/usr/bin/env python3
"""Подробная диагностика: параметры параграфов и связи DOCX."""
import sys
import xml.etree.ElementTree as ET
import zipfile
from pathlib import Path

ROOT = Path(__file__).resolve().parent
DEFAULT = ROOT / "faxogramm" / "faxogramm_obrazets.docx"
W = "{http://schemas.openxmlformats.org/wordprocessingml/2006/main}"
A = "{http://schemas.openxmlformats.org/drawingml/2006/main}"
R = "{http://schemas.openxmlformats.org/officeDocument/2006/relationships}"


def main() -> None:
    path = Path(sys.argv[1]) if len(sys.argv) > 1 else DEFAULT
    with zipfile.ZipFile(path) as archive:
        root = ET.fromstring(archive.read("word/document.xml"))
        rels = ET.fromstring(archive.read("word/_rels/document.xml.rels"))

    print(f"Файл: {path}")
    for index, paragraph in enumerate(root.iter(W + "p")):
        text = "".join(node.text or "" for node in paragraph.iter(W + "t"))
        ppr = paragraph.find(W + "pPr")
        props = {}
        if ppr is not None:
            for child in ppr:
                props[child.tag.split("}")[-1]] = {
                    key.split("}")[-1]: value for key, value in child.attrib.items()
                }
        images = [blip.get(R + "embed") for blip in paragraph.iter(A + "blip")]
        if text.strip() or images or props:
            print(f"P{index}: text={text.strip()!r} props={props} images={images}")

    print("Связи:")
    for rel in rels:
        print(" ", rel.attrib.get("Id"), "->", rel.attrib.get("Target"))


if __name__ == "__main__":
    main()
