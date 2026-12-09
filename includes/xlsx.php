<?php
// Bộ ghi tệp Excel .xlsx tối giản, không cần thư viện ngoài (chỉ cần tiện ích zip có sẵn trong XAMPP).
// Mỗi sheet: dòng tiêu đề in đậm + các dòng dữ liệu; số được ghi dạng số, còn lại là chuỗi.

final class SimpleXlsx
{
    private array $sheets = [];

    /** $rows: mảng các dòng (mảng giá trị). $widths: độ rộng cột (tùy chọn). */
    public function addSheet(string $name, array $header, array $rows, array $widths = []): void
    {
        $name = mb_substr(preg_replace('/[\[\]\*\?\/\\\\:]/u', ' ', $name), 0, 31);
        $this->sheets[] = compact('name', 'header', 'rows', 'widths');
    }

    public function save(string $path): void
    {
        if (!class_exists('ZipArchive')) throw new RuntimeException('PHP chưa bật tiện ích zip (extension=zip trong php.ini).');
        $zip = new ZipArchive();
        if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) throw new RuntimeException('Không tạo được tệp Excel.');

        $n = count($this->sheets);
        $ct = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/>'
            . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>';
        $wbSheets = $wbRels = '';
        for ($i = 1; $i <= $n; $i++) {
            $ct .= '<Override PartName="/xl/worksheets/sheet' . $i . '.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
            $wbSheets .= '<sheet name="' . $this->x($this->sheets[$i - 1]['name']) . '" sheetId="' . $i . '" r:id="rId' . $i . '"/>';
            $wbRels .= '<Relationship Id="rId' . $i . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet' . $i . '.xml"/>';
        }
        $zip->addFromString('[Content_Types].xml', $ct . '</Types>');
        $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>');
        $zip->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets>'
            . $wbSheets . '</sheets></workbook>');
        $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . $wbRels . '<Relationship Id="rId' . ($n + 1) . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>');
        // Kiểu 0: thường; kiểu 1: tiêu đề đậm, nền đỏ nhạt
        $zip->addFromString('xl/styles.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><color rgb="FF721B30"/><name val="Calibri"/></font></fonts>'
            . '<fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill><fill><patternFill patternType="solid"><fgColor rgb="FFF7E9EC"/></patternFill></fill></fills>'
            . '<borders count="1"><border/></borders><cellStyleXfs count="1"><xf/></cellStyleXfs>'
            . '<cellXfs count="2"><xf/><xf fontId="1" fillId="2" applyFont="1" applyFill="1"/></cellXfs></styleSheet>');

        foreach ($this->sheets as $i => $s) $zip->addFromString('xl/worksheets/sheet' . ($i + 1) . '.xml', $this->sheetXml($s));
        $zip->close();
    }

    private function sheetXml(array $s): string
    {
        $h = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>';
        $cols = count($s['header']);
        $h .= '<cols>';
        for ($c = 0; $c < $cols; $c++) {
            $w = $s['widths'][$c] ?? max(10, min(45, mb_strlen((string)$s['header'][$c]) + 4));
            $h .= '<col min="' . ($c + 1) . '" max="' . ($c + 1) . '" width="' . $w . '" customWidth="1"/>';
        }
        $h .= '</cols><sheetData>' . $this->row(1, $s['header'], 1);
        foreach ($s['rows'] as $r => $row) $h .= $this->row($r + 2, array_values($row), 0);
        return $h . '</sheetData></worksheet>';
    }

    private function row(int $r, array $vals, int $style): string
    {
        $h = '<row r="' . $r . '">';
        foreach ($vals as $c => $v) {
            $ref = $this->col($c) . $r;
            $st = $style ? ' s="' . $style . '"' : '';
            if ($v === null || $v === '') continue;
            if (!$style && (is_int($v) || is_float($v))) $h .= '<c r="' . $ref . '"' . $st . '><v>' . $v . '</v></c>';
            else $h .= '<c r="' . $ref . '"' . $st . ' t="inlineStr"><is><t xml:space="preserve">' . $this->x((string)$v) . '</t></is></c>';
        }
        return $h . '</row>';
    }

    private function col(int $i): string
    {
        $s = '';
        for ($i++; $i > 0; $i = intdiv($i - 1, 26)) $s = chr(65 + ($i - 1) % 26) . $s;
        return $s;
    }

    private function x(string $s): string
    {
        // Bỏ ký tự điều khiển không hợp lệ trong XML. Ô chuỗi (inlineStr) không bao giờ được Excel hiểu là công thức.
        $s = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $s);
        return htmlspecialchars($s, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }
}
