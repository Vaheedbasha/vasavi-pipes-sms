<?php

namespace App\Services\Exports;

use RuntimeException;
use XMLWriter;
use ZipArchive;

/**
 * A minimal one-sheet .xlsx writer that streams rows to disk, so a register of tens of thousands of lines
 * never has to fit in memory (PhpSpreadsheet would). Text is written as inline strings; numbers, dates and
 * money are real numeric cells with number formats, so Excel can sum, sort and filter them.
 */
class XlsxStreamWriter
{
    // Cell style indexes in styles.xml below.
    public const S_DEFAULT = 0;

    public const S_HEADER = 1;

    public const S_TITLE = 2;

    public const S_QTY = 3;

    public const S_MONEY = 4;

    public const S_DATE = 5;

    public const S_DATETIME = 6;

    public const S_NOTE = 7;

    private XMLWriter $sheet;

    private string $sheetPath;

    private int $row = 0;

    private int $headerRow = 0;

    private int $columns = 0;

    /** @param  list<float>  $widths column widths in characters */
    public function __construct(private readonly string $sheetName, private readonly array $widths)
    {
        $this->sheetPath = tempnam(sys_get_temp_dir(), 'smsx');
        $this->sheet = new XMLWriter;
        $this->sheet->openUri($this->sheetPath);
        $this->sheet->startDocument('1.0', 'UTF-8', 'yes');
        $this->sheet->startElement('worksheet');
        $this->sheet->writeAttribute('xmlns', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
        $this->columns = count($widths);
    }

    /** Opens <sheetData>. Call once, before any row; freeze row is the header row (known only after the intro rows). */
    public function begin(int $freezeAfterRow): void
    {
        // sheetViews and cols must precede sheetData.
        $this->sheet->startElement('sheetViews');
        $this->sheet->startElement('sheetView');
        $this->sheet->writeAttribute('workbookViewId', '0');
        $this->sheet->startElement('pane');
        $this->sheet->writeAttribute('ySplit', (string) $freezeAfterRow);
        $this->sheet->writeAttribute('topLeftCell', 'A'.($freezeAfterRow + 1));
        $this->sheet->writeAttribute('activePane', 'bottomLeft');
        $this->sheet->writeAttribute('state', 'frozen');
        $this->sheet->endElement();
        $this->sheet->endElement();
        $this->sheet->endElement();

        $this->sheet->startElement('cols');
        foreach ($this->widths as $i => $w) {
            $this->sheet->startElement('col');
            $this->sheet->writeAttribute('min', (string) ($i + 1));
            $this->sheet->writeAttribute('max', (string) ($i + 1));
            $this->sheet->writeAttribute('width', (string) $w);
            $this->sheet->writeAttribute('customWidth', '1');
            $this->sheet->endElement();
        }
        $this->sheet->endElement();

        $this->sheet->startElement('sheetData');
    }

    /** @param  list<array{0: mixed, 1?: int}>  $cells value and optional style per cell */
    public function row(array $cells): void
    {
        $this->row++;
        $this->sheet->startElement('row');
        $this->sheet->writeAttribute('r', (string) $this->row);
        foreach ($cells as $i => $cell) {
            [$value, $style] = [$cell[0], $cell[1] ?? self::S_DEFAULT];
            if ($value === null || $value === '') {
                continue;
            }
            $ref = self::column($i).$this->row;
            $this->sheet->startElement('c');
            $this->sheet->writeAttribute('r', $ref);
            if ($style !== self::S_DEFAULT) {
                $this->sheet->writeAttribute('s', (string) $style);
            }
            if (is_int($value) || is_float($value)) {
                $this->sheet->writeElement('v', (string) $value);
            } else {
                $this->sheet->writeAttribute('t', 'inlineStr');
                $this->sheet->startElement('is');
                $this->sheet->startElement('t');
                $this->sheet->writeAttribute('xml:space', 'preserve');
                $this->sheet->text($this->clean((string) $value));
                $this->sheet->endElement();
                $this->sheet->endElement();
            }
            $this->sheet->endElement();
        }
        $this->sheet->endElement();
    }

    public function markHeader(): void
    {
        $this->headerRow = $this->row;
    }

    public function rowNumber(): int
    {
        return $this->row;
    }

    /** Finishes the workbook and returns the path of the .xlsx file (caller deletes it). */
    public function finish(): string
    {
        $this->sheet->endElement(); // sheetData
        if ($this->headerRow > 0 && $this->row > $this->headerRow) {
            $this->sheet->startElement('autoFilter');
            $this->sheet->writeAttribute('ref', 'A'.$this->headerRow.':'.self::column($this->columns - 1).$this->row);
            $this->sheet->endElement();
        }
        $this->sheet->startElement('pageMargins');
        foreach (['left' => '0.4', 'right' => '0.4', 'top' => '0.5', 'bottom' => '0.5', 'header' => '0.3', 'footer' => '0.3'] as $k => $v) {
            $this->sheet->writeAttribute($k, $v);
        }
        $this->sheet->endElement();
        $this->sheet->endElement(); // worksheet
        $this->sheet->endDocument();
        $this->sheet->flush();

        $path = tempnam(sys_get_temp_dir(), 'smsz');
        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Could not create the Excel file.');
        }
        $name = htmlspecialchars(mb_substr(preg_replace('/[\\\\\/?*\[\]:]/', ' ', $this->sheetName), 0, 31), ENT_XML1);
        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/></Types>');
        $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>');
        $zip->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="'.$name.'" sheetId="1" r:id="rId1"/></sheets></workbook>');
        $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/><Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>');
        $zip->addFromString('xl/styles.xml', self::styles());
        $zip->addFile($this->sheetPath, 'xl/worksheets/sheet1.xml');
        $zip->close();
        @unlink($this->sheetPath);

        return $path;
    }

    /** Excel column letters for a 0-based index. */
    public static function column(int $index): string
    {
        $s = '';
        for ($n = $index + 1; $n > 0; $n = intdiv($n - 1, 26)) {
            $s = chr(65 + (($n - 1) % 26)).$s;
        }

        return $s;
    }

    /** Control characters are not allowed in XML; they are dropped. */
    private function clean(string $v): string
    {
        return preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $v) ?? '';
    }

    private static function styles(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<numFmts count="4"><numFmt numFmtId="164" formatCode="#,##0.00"/><numFmt numFmtId="165" formatCode="&quot;₹&quot;#,##0.00"/><numFmt numFmtId="166" formatCode="dd\\ mmm\\ yyyy"/><numFmt numFmtId="167" formatCode="dd\\ mmm\\ yyyy\\ hh:mm"/></numFmts>'
            .'<fonts count="4"><font><sz val="10"/><name val="Calibri"/></font><font><b/><sz val="10"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font><font><b/><sz val="14"/><name val="Calibri"/></font><font><i/><sz val="9"/><color rgb="FF6B7280"/><name val="Calibri"/></font></fonts>'
            .'<fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill><fill><patternFill patternType="solid"><fgColor rgb="FF1D4F91"/></patternFill></fill></fills>'
            .'<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
            .'<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            .'<cellXfs count="8">'
            .'<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
            .'<xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1"><alignment vertical="center" wrapText="1"/></xf>'
            .'<xf numFmtId="0" fontId="2" fillId="0" borderId="0" xfId="0" applyFont="1"/>'
            .'<xf numFmtId="164" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>'
            .'<xf numFmtId="165" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>'
            .'<xf numFmtId="166" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>'
            .'<xf numFmtId="167" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>'
            .'<xf numFmtId="0" fontId="3" fillId="0" borderId="0" xfId="0" applyFont="1"/>'
            .'</cellXfs>'
            .'<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>'
            .'</styleSheet>';
    }
}
