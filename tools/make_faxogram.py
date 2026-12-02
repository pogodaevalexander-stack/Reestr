#!/usr/bin/env python3
"""Создаёт факсограмму DOCX по образцу faxogramm/faxogramm_obrazets.docx.

Требуется только стандартная библиотека Python. Изображение image1.png
всегда добавляется первым элементом документа, до любого текста.
"""
from __future__ import annotations

import argparse
import html
import io
import json
import os
import re
import sys
import zipfile
from datetime import datetime
from pathlib import Path

ROOT = Path(__file__).resolve().parents[1]
DEFAULT_IMAGE = ROOT / "faxogramm" / "image1.png"
IMAGE_REL = "rId6"
IMAGE_WIDTH = 5940425
IMAGE_HEIGHT = 1383665
TEXT_WIDTH_TWIPS = 9355
DEFAULT_POSITION = 'Оператор диспечерской службы "АО Тепловая компания"'

SAMPLE = {
    "id": 1,
    "address": "ул. 3 Молодежная,52",
    "reason": "Отключение горячего водоснабжения от ТК-II-ОШЗ-1 (т/источник ООО «Омсктехуглерод»)",
    "type": "shutdown",
    "operator_name": "Козыренко  И.Ю",
    "position": DEFAULT_POSITION,
    "signer_full_name": "Козыренко  И.Ю",
    "actual_start": "2026-09-05 17:00:00",
    "planned_end": "2026-09-07 17:00:00",
    "mkd_count": 18,
    "social_count": 3,
    "other_count": 2,
}


def x(value: object) -> str:
    return html.escape(str(value), quote=False)


def line(value: object) -> str:
    return " ".join(str(value or "").split())


def period_part(value: object) -> str:
    raw = str(value or "").strip()
    if not raw:
        return "не указано"
    try:
        date = datetime.fromisoformat(raw)
    except ValueError:
        return raw
    return f"{date:%H:%M} ч. {date:%d.%m.%Y} г."


def supply_phrase(reason: str) -> str:
    reason = reason.lower()
    if "гвс" in reason or "горяч" in reason:
        return "горячего водоснабжения"
    if "тепл" in reason:
        return "теплоснабжения"
    if "хвс" in reason or "холодн" in reason:
        return "холодного водоснабжения"
    return ""


def r(text: str, bold: bool = False, underline: bool = False, size: int = 0) -> str:
    props = ""
    if bold:
        props += "<w:b/>"
    if underline:
        props += '<w:u w:val="single"/>'
    if size:
        props += f'<w:sz w:val="{size}"/><w:szCs w:val="{size}"/>'
    rpr = f"<w:rPr>{props}</w:rPr>" if props else ""
    return '<w:r>' + rpr + '<w:t xml:space="preserve">' + x(text) + '</w:t></w:r>'


def tab() -> str:
    return "<w:r><w:tab/></w:r>"


def p(runs: str, *, align: str | None = None, spacing: bool = False,
      ind: dict[str, int] | None = None, tabs: bool = False, bold: bool = False) -> str:
    ppr = ""
    if tabs:
        ppr += f'<w:tabs><w:tab w:val="right" w:pos="{TEXT_WIDTH_TWIPS}"/></w:tabs>'
    if spacing:
        ppr += '<w:spacing w:line="360" w:lineRule="auto"/>'
    if ind:
        attrs = "".join(f' w:{key}="{int(value)}"' for key, value in ind.items())
        ppr += f"<w:ind{attrs}/>"
    if align:
        ppr += f'<w:jc w:val="{x(align)}"/>'
    if bold:
        ppr += "<w:rPr><w:b/></w:rPr>"
    ppr_xml = f"<w:pPr>{ppr}</w:pPr>" if ppr else ""
    return f"<w:p>{ppr_xml}{runs}</w:p>"


def image_paragraph() -> str:
    drawing = (
        "<w:r><w:drawing>"
        '<wp:inline distT="0" distB="0" distL="0" distR="0">'
        f'<wp:extent cx="{IMAGE_WIDTH}" cy="{IMAGE_HEIGHT}"/>'
        '<wp:effectExtent l="0" t="0" r="0" b="0"/>'
        '<wp:docPr id="1" name="image1.png"/>'
        '<wp:cNvGraphicFramePr><a:graphicFrameLocks noChangeAspect="1"/></wp:cNvGraphicFramePr>'
        '<a:graphic><a:graphicData uri="http://schemas.openxmlformats.org/drawingml/2006/picture">'
        '<pic:pic><pic:nvPicPr><pic:cNvPr id="1" name="image1.png"/><pic:cNvPicPr/></pic:nvPicPr>'
        f'<pic:blipFill><a:blip r:embed="{IMAGE_REL}"/><a:stretch><a:fillRect/></a:stretch></pic:blipFill>'
        f'<pic:spPr><a:xfrm><a:off x="0" y="0"/><a:ext cx="{IMAGE_WIDTH}" cy="{IMAGE_HEIGHT}"/></a:xfrm>'
        '<a:prstGeom prst="rect"><a:avLst/></a:prstGeom></pic:spPr>'
        "</pic:pic></a:graphicData></a:graphic>"
        "</wp:inline></w:drawing></w:r>"
    )
    return p(drawing, align="center")


def signature_cell(text: str, width: int, align: str) -> str:
    return (
        f'<w:tc><w:tcPr><w:tcW w:w="{width}" w:type="dxa"/><w:vAlign w:val="center"/></w:tcPr>'
        + p(r(text), align=align)
        + "</w:tc>"
    )


def signature_table(position: str, signer: str) -> str:
    borders = "".join(
        f'<w:{side} w:val="none" w:sz="0" w:space="0" w:color="auto"/>'
        for side in ("top", "left", "bottom", "right", "insideH", "insideV")
    )
    return (
        '<w:tbl><w:tblPr><w:tblW w:w="0" w:type="auto"/><w:tblInd w:w="-289" w:type="dxa"/>'
        f"<w:tblBorders>{borders}</w:tblBorders>"
        '<w:tblLook w:val="04A0" w:firstRow="1" w:lastRow="0" w:firstColumn="1" w:lastColumn="0" w:noHBand="0" w:noVBand="1"/>'
        "</w:tblPr>"
        '<w:tblGrid><w:gridCol w:w="4961"/><w:gridCol w:w="4673"/></w:tblGrid>'
        "<w:tr>"
        + signature_cell(position, 4961, "left")
        + signature_cell(signer, 4673, "right")
        + "</w:tr></w:tbl>"
    )


def document_xml(outage: dict) -> str:
    oid = int(outage.get("id") or 0)
    address = line(outage.get("address"))
    reason = line(outage.get("reason"))
    outage_type = str(outage.get("type") or "")
    operator = line(outage.get("operator_name")) or "Козыренко  И.Ю"
    position = line(outage.get("position")) or DEFAULT_POSITION
    signer = line(outage.get("signer_full_name")) or operator

    is_improvement = outage_type == "improvement"
    work = "благоустройства" if is_improvement else "ремонтных работ"
    action = "благоустройство" if is_improvement else "отключение"
    if not is_improvement:
        action = " ".join(filter(None, ["отключение", supply_phrase(reason)]))

    start = period_part(outage.get("actual_start"))
    end = period_part(outage.get("planned_end"))

    mkd = max(0, int(outage.get("mkd_count") or 0))
    social = max(0, int(outage.get("social_count") or 0))
    other = max(0, int(outage.get("other_count") or 0))
    total = mkd + social + other

    addresses = [part.strip() for part in re.split(r"\s*[;|\r\n]+\s*", address) if part.strip()]
    if not addresses:
        addresses = ["не указано"]

    body = [image_paragraph(), p("")]
    body.append(p(
        r("№ ") + r(str(oid), underline=True) + r("   от ")
        + r(datetime.now().strftime("%d.%m.%Y"), underline=True) + r(" г."),
        spacing=True,
    ))
    body.append(p(""))

    for text in ("Начальнику УЕДДС", "Администрации г. Омска", "Середой О.П."):
        body.append(p(r(text), ind={"left": 5400}, spacing=True))
    body.extend([p(""), p("")])

    body.append(p(r("Ф А К С О Г Р А М М А", bold=True), align="center", spacing=True))
    body_indent = {"ind": {"left": -360, "hanging": 540}, "align": "both", "spacing": True}
    body.append(p(r(f"Для проведения {work} на сетях"), **body_indent))
    body.append(p(r(f"по адресу {address} будет произведено {action}"), **body_indent))
    body.append(p(r("Причина: " + (reason or "не указана")), **body_indent))
    body.append(p(r(" ", size=26), spacing=True))

    body.append(p(r(f"с {start} до {end}", bold=True, underline=True),
                  align="center", spacing=True, ind={"left": -180}))
    body.append(p(r(" ", size=26), spacing=True))

    body.append(p(r("Отключаемые объекты:", bold=True), ind={"left": 540}, spacing=True))
    for item in addresses:
        body.append(p(r("-" + item), align="both", ind={"hanging": 181}))
    body.extend([p(""), p("")])

    totals = f"Всего : {total} объектов  ({mkd} - ж.д, {social} - соц, {other} - прочие )"
    body.append(p(r(totals, bold=True), align="both", ind={"hanging": 181}))
    body.append(p(r("Абоненты предупреждены", bold=True), align="both", ind={"hanging": 181}))
    body.extend([p(""), p(""), p("")])

    body.append(signature_table(position, signer))
    body.extend([p(""), p("")])
    body.append(p(r(" " + operator), ind={"hanging": 720}))
    body.append(p(r("      68-39-68     "), ind={"hanging": 720}))

    header = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
    return (
        header
        + '<w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"'
        ' xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"'
        ' xmlns:wp="http://schemas.openxmlformats.org/drawingml/2006/wordprocessingDrawing"'
        ' xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main"'
        ' xmlns:pic="http://schemas.openxmlformats.org/drawingml/2006/picture"'
        ' xmlns:w14="http://schemas.microsoft.com/office/word/2010/wordml"'
        ' xmlns:wp14="http://schemas.microsoft.com/office/word/2010/wordprocessingDrawing"'
        ' xmlns:mc="http://schemas.openxmlformats.org/markup-compatibility/2006"'
        ' mc:Ignorable="w14 wp14">'
        + "<w:body>" + "".join(body)
        + '<w:sectPr><w:pgSz w:w="11906" w:h="16838"/>'
        '<w:pgMar w:top="1134" w:right="850" w:bottom="1134" w:left="1701" w:header="708" w:footer="708" w:gutter="0"/>'
        '<w:cols w:space="708"/><w:docGrid w:linePitch="360"/></w:sectPr>'
        + "</w:body></w:document>"
    )


def package_parts(outage: dict, image: bytes) -> dict[str, bytes]:
    header = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
    content_types = (
        header
        + '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
        '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
        '<Default Extension="xml" ContentType="application/xml"/>'
        '<Default Extension="png" ContentType="image/png"/>'
        '<Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/>'
        '<Override PartName="/word/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.styles+xml"/>'
        "</Types>"
    )
    root_rels = (
        header
        + '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
        '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="word/document.xml"/>'
        "</Relationships>"
    )
    document_rels = (
        header
        + '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
        '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
        + f'<Relationship Id="{IMAGE_REL}" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/image" Target="media/image1.png"/>'
        + "</Relationships>"
    )
    styles = (
        header
        + '<w:styles xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main">'
        "<w:docDefaults><w:rPrDefault><w:rPr>"
        '<w:rFonts w:ascii="Times New Roman" w:eastAsia="Times New Roman" w:hAnsi="Times New Roman" w:cs="Times New Roman"/>'
        '<w:sz w:val="24"/><w:szCs w:val="24"/><w:lang w:val="ru-RU"/>'
        "</w:rPr></w:rPrDefault>"
        '<w:pPrDefault><w:pPr><w:spacing w:line="360" w:lineRule="auto"/></w:pPr></w:pPrDefault>'
        "</w:docDefaults>"
        '<w:style w:type="paragraph" w:default="1" w:styleId="Normal"><w:name w:val="Normal"/><w:qFormat/></w:style>'
        "</w:styles>"
    )
    return {
        "[Content_Types].xml": content_types.encode("utf-8"),
        "_rels/.rels": root_rels.encode("utf-8"),
        "word/document.xml": document_xml(outage).encode("utf-8"),
        "word/_rels/document.xml.rels": document_rels.encode("utf-8"),
        "word/styles.xml": styles.encode("utf-8"),
        "word/media/image1.png": image,
    }


def make_docx(outage: dict, image_path: Path) -> bytes:
    if not image_path.is_file():
        raise FileNotFoundError(f"Не найден файл изображения: {image_path}")
    buffer = io.BytesIO()
    with zipfile.ZipFile(buffer, "w", zipfile.ZIP_DEFLATED) as archive:
        for name, data in package_parts(outage, image_path.read_bytes()).items():
            archive.writestr(name, data)
    return buffer.getvalue()


def parse_args() -> argparse.Namespace:
    parser = argparse.ArgumentParser(description="Генератор факсограммы DOCX")
    parser.add_argument("--json", help="Путь к JSON-файлу или JSON-строка с полями записи")
    parser.add_argument("--out", default="faxogram.docx", help="Куда сохранить DOCX")
    parser.add_argument("--image", default=str(DEFAULT_IMAGE), help="Путь к image1.png")
    parser.add_argument("--set", action="append", default=[], metavar="KEY=VALUE",
                        help="Переопределить поле, например --set id=42")
    return parser.parse_args()


def main() -> int:
    args = parse_args()
    data = dict(SAMPLE)
    if args.json:
        if os.path.isfile(args.json):
            with open(args.json, encoding="utf-8") as handle:
                data.update(json.load(handle))
        else:
            data.update(json.loads(args.json))
    for item in args.set:
        if "=" not in item:
            raise ValueError(f"Ожидается KEY=VALUE, получено: {item}")
        key, value = item.split("=", 1)
        data[key] = value

    output = Path(args.out)
    output.write_bytes(make_docx(data, Path(args.image)))
    print(f"Готово: {output.resolve()}")
    return 0


if __name__ == "__main__":
    try:
        sys.exit(main())
    except Exception as error:
        print(f"Ошибка: {error}", file=sys.stderr)
        sys.exit(1)
