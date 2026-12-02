<?php
/** Генератор факсограммы в формате DOCX по образцу faxogramm/faxogramm_obrazets.docx. */
final class FaxogramGenerator
{
    private const IMAGE_REL = 'rId6';
    private const IMAGE_WIDTH = 5940425;
    private const IMAGE_HEIGHT = 1383665;
    private const TEXT_WIDTH_TWIPS = 9355;

    /**
     * @param array $outage данные отключения
     * @param array $signer  подписывающий: full_name и position из учётной записи оператора
     */
    public static function build(array $outage, array $signer = []): string
    {
        $imagePath = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'faxogramm' . DIRECTORY_SEPARATOR . 'image1.png';
        $image = @file_get_contents($imagePath);
        if ($image === false) throw new RuntimeException('Не найден файл faxogramm/image1.png');

        return self::zip([
            '[Content_Types].xml'          => self::contentTypes(),
            '_rels/.rels'                  => self::rootRels(),
            'word/document.xml'            => self::document($outage, $signer),
            'word/_rels/document.xml.rels' => self::documentRels(),
            'word/styles.xml'              => self::styles(),
            'word/media/image1.png'        => $image,
        ]);
    }

    /* ---------- XML ---------- */

    private static function document(array $outage, array $signer = []): string
    {
        $id       = (int)($outage['id'] ?? 0);
        $address  = self::line($outage['address'] ?? '');
        $reason   = self::line($outage['reason'] ?? '');
        $type     = (string)($outage['type'] ?? '');
        $operator = self::line($outage['operator_name'] ?? 'Козыренко  И.Ю');
        if ($operator === '') $operator = 'Козыренко  И.Ю';

        // Подпись факсограммы берётся из активной учётной записи оператора.
        $position    = self::line($signer['position'] ?? '');
        $signerName  = self::line($signer['full_name'] ?? '');
        if ($position === '') $position = OPERATOR_POSITION;
        if ($signerName === '') $signerName = $operator;

        $isImprovement = $type === 'improvement';
        $work   = $isImprovement ? 'благоустройства' : 'ремонтных работ';
        $action = $isImprovement ? 'благоустройство' : trim('отключение ' . self::supplyPhrase($reason));
        if ($action === '') $action = 'отключение';

        $start = self::periodPart($outage['actual_start'] ?? null);
        $end   = self::periodPart($outage['planned_end'] ?? null);

        $mkd    = max(0, (int)($outage['mkd_count'] ?? 0));
        $social = max(0, (int)($outage['social_count'] ?? 0));
        $other  = max(0, (int)($outage['other_count'] ?? 0));
        $total  = $mkd + $social + $other;

        $addresses = preg_split('/\s*[;|\r\n]+\s*/u', $address) ?: [];
        $addresses = array_values(array_filter(array_map(static fn($v): string => trim((string)$v), $addresses), 'strlen'));
        if ($addresses === []) $addresses = ['не указано'];

        $p = [];
        // Изображение бланка — самый первый элемент документа, до любого текста.
        $p[] = self::imageParagraph();
        $p[] = self::p('');

        $p[] = self::p(
            self::r('№ ') . self::r((string)$id, false, true) . self::r('   от ')
            . self::r(date('d.m.Y'), false, true) . self::r(' г.'),
            ['spacing' => true]
        );
        $p[] = self::p('');

        $p[] = self::p(self::r('Начальнику УЕДДС'), ['ind' => ['left' => 5400], 'spacing' => true]);
        $p[] = self::p(self::r('Администрации г. Омска'), ['ind' => ['left' => 5400], 'spacing' => true]);
        $p[] = self::p(self::r('Середой О.П.'), ['ind' => ['left' => 5400], 'spacing' => true]);
        $p[] = self::p('');
        $p[] = self::p('');

        $p[] = self::p(self::r('Ф А К С О Г Р А М М А', true), ['align' => 'center', 'spacing' => true]);
        $bodyIndent = ['ind' => ['left' => -360, 'hanging' => 540], 'align' => 'both', 'spacing' => true];
        $p[] = self::p(self::r('Для проведения ' . $work . ' на сетях'), $bodyIndent);
        $p[] = self::p(self::r('по адресу ' . $address . ' будет произведено ' . $action), $bodyIndent);
        $p[] = self::p(self::r('Причина: ' . ($reason !== '' ? $reason : 'не указана')), $bodyIndent);
        $p[] = self::p(self::r(' ', false, false, 26), ['spacing' => true]);

        $p[] = self::p(
            self::r('с ' . $start . ' до ' . $end, true, true),
            ['align' => 'center', 'spacing' => true, 'ind' => ['left' => -180]]
        );
        $p[] = self::p(self::r(' ', false, false, 26), ['spacing' => true]);

        $p[] = self::p(self::r('Отключаемые объекты:', true), ['ind' => ['left' => 540], 'spacing' => true]);
        foreach ($addresses as $item) {
            $p[] = self::p(self::r('-' . $item), ['align' => 'both', 'ind' => ['hanging' => 181]]);
        }
        $p[] = self::p('');
        $p[] = self::p('');

        $totals = 'Всего : ' . $total . ' объектов'
            . '  (' . $mkd . ' - ж.д, ' . $social . ' - соц, ' . $other . ' - прочие )';
        $p[] = self::p(self::r($totals, true), ['align' => 'both', 'ind' => ['hanging' => 181]]);
        $p[] = self::p(self::r('Абоненты предупреждены', true), ['align' => 'both', 'ind' => ['hanging' => 181]]);
        $p[] = self::p('');
        $p[] = self::p('');
        $p[] = self::p('');

        // Подпись — таблица из двух ячеек: должность слева, ФИО справа.
        $p[] = self::signatureTable($position, $signerName);
        $p[] = self::p('');
        $p[] = self::p('');
        $p[] = self::p(self::r(' ' . $operator), ['ind' => ['hanging' => 720]]);
        $p[] = self::p(self::r('      68-39-68     '), ['ind' => ['hanging' => 720]]);

        return self::xmlHeader()
            . '<w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"'
            . ' xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"'
            . ' xmlns:wp="http://schemas.openxmlformats.org/drawingml/2006/wordprocessingDrawing"'
            . ' xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main"'
            . ' xmlns:pic="http://schemas.openxmlformats.org/drawingml/2006/picture"'
            . ' xmlns:w14="http://schemas.microsoft.com/office/word/2010/wordml"'
            . ' xmlns:wp14="http://schemas.microsoft.com/office/word/2010/wordprocessingDrawing"'
            . ' xmlns:mc="http://schemas.openxmlformats.org/markup-compatibility/2006"'
            . ' mc:Ignorable="w14 wp14">'
            . '<w:body>' . implode('', $p)
            . '<w:sectPr>'
            . '<w:pgSz w:w="11906" w:h="16838"/>'
            . '<w:pgMar w:top="1134" w:right="850" w:bottom="1134" w:left="1701" w:header="708" w:footer="708" w:gutter="0"/>'
            . '<w:cols w:space="708"/><w:docGrid w:linePitch="360"/>'
            . '</w:sectPr></w:body></w:document>';
    }

    /** Табличная подпись: слева должность, справа ФИО. */
    private static function signatureTable(string $position, string $signerName): string
    {
        $borders = '';
        foreach (['top', 'left', 'bottom', 'right', 'insideH', 'insideV'] as $side) {
            $borders .= '<w:' . $side . ' w:val="none" w:sz="0" w:space="0" w:color="auto"/>';
        }

        return '<w:tbl>'
            . '<w:tblPr><w:tblW w:w="0" w:type="auto"/><w:tblInd w:w="-289" w:type="dxa"/>'
            . '<w:tblBorders>' . $borders . '</w:tblBorders>'
            . '<w:tblLook w:val="04A0" w:firstRow="1" w:lastRow="0" w:firstColumn="1" w:lastColumn="0" w:noHBand="0" w:noVBand="1"/>'
            . '</w:tblPr>'
            . '<w:tblGrid><w:gridCol w:w="4961"/><w:gridCol w:w="4673"/></w:tblGrid>'
            . '<w:tr>'
            . self::signatureCell($position, 4961, 'left')
            . self::signatureCell($signerName, 4673, 'right')
            . '</w:tr></w:tbl>';
    }

    private static function signatureCell(string $text, int $width, string $align): string
    {
        return '<w:tc><w:tcPr><w:tcW w:w="' . $width . '" w:type="dxa"/><w:vAlign w:val="center"/></w:tcPr>'
            . self::p(self::r($text), ['align' => $align])
            . '</w:tc>';
    }

    private static function imageParagraph(): string
    {
        $rel = self::IMAGE_REL;
        $w   = self::IMAGE_WIDTH;
        $h   = self::IMAGE_HEIGHT;
        $drawing = '<w:r><w:drawing><wp:inline distT="0" distB="0" distL="0" distR="0">'
            . '<wp:extent cx="' . $w . '" cy="' . $h . '"/>'
            . '<wp:effectExtent l="0" t="0" r="0" b="0"/>'
            . '<wp:docPr id="1" name="image1.png"/>'
            . '<wp:cNvGraphicFramePr><a:graphicFrameLocks noChangeAspect="1"/></wp:cNvGraphicFramePr>'
            . '<a:graphic><a:graphicData uri="http://schemas.openxmlformats.org/drawingml/2006/picture">'
            . '<pic:pic><pic:nvPicPr><pic:cNvPr id="1" name="image1.png"/><pic:cNvPicPr/></pic:nvPicPr>'
            . '<pic:blipFill><a:blip r:embed="' . $rel . '"/><a:stretch><a:fillRect/></a:stretch></pic:blipFill>'
            . '<pic:spPr><a:xfrm><a:off x="0" y="0"/><a:ext cx="' . $w . '" cy="' . $h . '"/></a:xfrm>'
            . '<a:prstGeom prst="rect"><a:avLst/></a:prstGeom></pic:spPr>'
            . '</pic:pic></a:graphicData></a:graphic>'
            . '</wp:inline></w:drawing></w:r>';

        return self::p($drawing, ['align' => 'center']);
    }

    private static function p(string $runs, array $opt = []): string
    {
        $pPr = '';
        if (!empty($opt['tabs'])) {
            $pPr .= '<w:tabs><w:tab w:val="right" w:pos="' . self::TEXT_WIDTH_TWIPS . '"/></w:tabs>';
        }
        if (!empty($opt['spacing'])) {
            $pPr .= '<w:spacing w:line="360" w:lineRule="auto"/>';
        }
        if (!empty($opt['ind'])) {
            $attrs = '';
            foreach ($opt['ind'] as $key => $value) {
                $attrs .= ' w:' . $key . '="' . (int)$value . '"';
            }
            $pPr .= '<w:ind' . $attrs . '/>';
        }
        if (isset($opt['align'])) {
            $pPr .= '<w:jc w:val="' . self::x($opt['align']) . '"/>';
        }
        if (!empty($opt['bold'])) {
            $pPr .= '<w:rPr><w:b/></w:rPr>';
        }

        return '<w:p>' . ($pPr !== '' ? '<w:pPr>' . $pPr . '</w:pPr>' : '') . $runs . '</w:p>';
    }

    private static function r(string $text, bool $bold = false, bool $underline = false, int $size = 0): string
    {
        $rPr = '';
        if ($bold) $rPr .= '<w:b/>';
        if ($underline) $rPr .= '<w:u w:val="single"/>';
        if ($size > 0) $rPr .= '<w:sz w:val="' . $size . '"/><w:szCs w:val="' . $size . '"/>';

        return '<w:r>' . ($rPr !== '' ? '<w:rPr>' . $rPr . '</w:rPr>' : '')
            . '<w:t xml:space="preserve">' . self::x($text) . '</w:t></w:r>';
    }

    private static function tab(): string
    {
        return '<w:r><w:tab/></w:r>';
    }

    /* ---------- вспомогательное ---------- */

    private static function xmlHeader(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';
    }

    private static function x(string $value): string
    {
        return htmlspecialchars($value, ENT_XML1 | ENT_COMPAT, 'UTF-8');
    }

    private static function line($value): string
    {
        $value = preg_replace('/\s+/u', ' ', trim((string)$value)) ?? '';
        return trim($value);
    }

    private static function periodPart($value): string
    {
        $value = trim((string)$value);
        if ($value === '') return 'не указано';
        try {
            $date = new DateTimeImmutable($value);
        } catch (Throwable) {
            return $value;
        }
        return $date->format('H:i') . ' ч. ' . $date->format('d.m.Y') . ' г.';
    }

    private static function supplyPhrase(string $reason): string
    {
        $reason = mb_strtolower($reason);
        if (mb_strpos($reason, 'гвс') !== false || mb_strpos($reason, 'горяч') !== false) return 'горячего водоснабжения';
        if (mb_strpos($reason, 'тепл') !== false) return 'теплоснабжения';
        if (mb_strpos($reason, 'хвс') !== false || mb_strpos($reason, 'холодн') !== false) return 'холодного водоснабжения';
        return '';
    }

    /* ---------- части пакета DOCX ---------- */

    private static function contentTypes(): string
    {
        return self::xmlHeader()
            . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            . '<Default Extension="xml" ContentType="application/xml"/>'
            . '<Default Extension="png" ContentType="image/png"/>'
            . '<Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/>'
            . '<Override PartName="/word/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.styles+xml"/>'
            . '</Types>';
    }

    private static function rootRels(): string
    {
        return self::xmlHeader()
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="word/document.xml"/>'
            . '</Relationships>';
    }

    private static function documentRels(): string
    {
        return self::xmlHeader()
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
            . '<Relationship Id="' . self::IMAGE_REL . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/image" Target="media/image1.png"/>'
            . '</Relationships>';
    }

    private static function styles(): string
    {
        return self::xmlHeader()
            . '<w:styles xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main">'
            . '<w:docDefaults><w:rPrDefault><w:rPr>'
            . '<w:rFonts w:ascii="Times New Roman" w:eastAsia="Times New Roman" w:hAnsi="Times New Roman" w:cs="Times New Roman"/>'
            . '<w:sz w:val="24"/><w:szCs w:val="24"/><w:lang w:val="ru-RU"/>'
            . '</w:rPr></w:rPrDefault>'
            . '<w:pPrDefault><w:pPr><w:spacing w:line="360" w:lineRule="auto"/></w:pPr></w:pPrDefault>'
            . '</w:docDefaults>'
            . '<w:style w:type="paragraph" w:default="1" w:styleId="Normal"><w:name w:val="Normal"/><w:qFormat/></w:style>'
            . '</w:styles>';
    }

    /* ---------- минимальный ZIP-архив без расширения ZipArchive ---------- */

    private static function zip(array $files): string
    {
        $local = '';
        $central = '';
        $offset = 0;

        foreach ($files as $name => $data) {
            $crc = crc32($data);
            if ($crc < 0) $crc += 4294967296;
            $size = strlen($data);
            $nameLength = strlen($name);

            $local .= pack(
                'VvvvvvVVVvv',
                0x04034b50, 20, 0, 0, 0, 0,
                $crc, $size, $size, $nameLength, 0
            ) . $name . $data;

            $central .= pack(
                'VvvvvvvVVVvvvvvVV',
                0x02014b50, 20, 20, 0, 0, 0, 0,
                $crc, $size, $size, $nameLength, 0, 0, 0, 0, 0, $offset
            ) . $name;

            $offset += 30 + $nameLength + $size;
        }

        $centralSize = strlen($central);
        $end = pack('VvvvvVVv', 0x06054b50, 0, 0, count($files), count($files), $centralSize, $offset, 0);
        return $local . $central . $end;
    }
}
