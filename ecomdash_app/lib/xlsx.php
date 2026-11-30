<?php
declare(strict_types=1);
/**
 * Minimal single-file XLSX reader/writer (SimpleXLSX-style). Pure PHP, no Composer.
 * Reader: first (or named) worksheet, shared & inline strings, numbers, booleans, date cells -> 'Y-m-d H:i:s'.
 */
require_once __DIR__ . '/ziplite.php';

final class XlsxLite
{
    /** @return array<int,array<int,string>> rows (0-indexed cols) */
    public static function readFile(string $path, int $sheetIndex = 0): array
    {
        $files = ZipLite::read((string)file_get_contents($path));
        $get = fn($n) => $files[$n] ?? $files[ltrim($n, '/')] ?? null;
        $wb = $get('xl/workbook.xml');
        if ($wb === null) throw new RuntimeException('Not an .xlsx workbook');
        $rels = [];
        if ($r = $get('xl/_rels/workbook.xml.rels')) {
            $x = self::xml($r);
            foreach ($x->Relationship as $rel) $rels[(string)$rel['Id']] = (string)$rel['Target'];
        }
        $wx = self::xml($wb);
        $sheets = [];
        foreach ($wx->sheets->sheet as $s) {
            $rid = (string)$s->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships')['id'];
            $t = $rels[$rid] ?? '';
            $t = str_starts_with($t, '/') ? ltrim($t, '/') : 'xl/' . $t;
            $sheets[] = $t;
        }
        $sheetPath = $sheets[$sheetIndex] ?? 'xl/worksheets/sheet1.xml';
        $shared = [];
        if ($ss = $get('xl/sharedStrings.xml')) {
            foreach (self::xml($ss)->si as $si) $shared[] = self::siText($si);
        }
        $dateStyles = self::dateStyles($get('xl/styles.xml'));
        $sx = $get($sheetPath);
        if ($sx === null) throw new RuntimeException('Worksheet not found');
        $rows = [];
        foreach (self::xml($sx)->sheetData->row as $row) {
            $ri = (int)$row['r'] - 1;
            $cur = [];
            $ci = 0;
            foreach ($row->c as $c) {
                if (isset($c['r'])) $ci = self::colIndex((string)$c['r']);
                $t = (string)$c['t'];
                $v = isset($c->v) ? (string)$c->v : '';
                if ($t === 's') $v = $shared[(int)$v] ?? '';
                elseif ($t === 'inlineStr') $v = self::siText($c->is);
                elseif ($t === 'b') $v = $v === '1' ? 'TRUE' : 'FALSE';
                elseif ($t === '' || $t === 'n') {
                    $st = (int)$c['s'];
                    if ($v !== '' && is_numeric($v) && isset($dateStyles[$st])) $v = self::serialToDate((float)$v);
                    elseif ($v !== '' && is_numeric($v) && str_contains($v, 'E')) $v = rtrim(rtrim(sprintf('%.10F', (float)$v), '0'), '.');
                }
                $cur[$ci] = $v;
                $ci++;
            }
            if ($cur) {
                $max = max(array_keys($cur));
                $line = [];
                for ($i = 0; $i <= $max; $i++) $line[] = $cur[$i] ?? '';
                $rows[$ri >= 0 ? $ri : count($rows)] = $line;
            }
        }
        ksort($rows);
        return array_values($rows);
    }

    public static function serialToDate(float $serial): string
    {
        $ts = (int)round(($serial - 25569) * 86400);
        return gmdate(fmod($serial, 1.0) == 0.0 ? 'Y-m-d' : 'Y-m-d H:i:s', $ts);
    }

    private static function xml(string $s): SimpleXMLElement
    {
        $x = simplexml_load_string($s, 'SimpleXMLElement', LIBXML_NONET | LIBXML_COMPACT);
        if ($x === false) throw new RuntimeException('Invalid XML in workbook');
        return $x;
    }
    private static function siText(?SimpleXMLElement $si): string
    {
        if (!$si) return '';
        if (isset($si->t)) return (string)$si->t;
        $s = '';
        foreach ($si->r as $r) $s .= (string)$r->t;
        return $s;
    }
    private static function colIndex(string $ref): int
    {
        $letters = preg_replace('/\d+/', '', $ref);
        $n = 0;
        foreach (str_split(strtoupper($letters)) as $ch) $n = $n * 26 + (ord($ch) - 64);
        return $n - 1;
    }
    private static function dateStyles(?string $styles): array
    {
        if (!$styles) return [];
        $x = self::xml($styles);
        $custom = [];
        if (isset($x->numFmts)) foreach ($x->numFmts->numFmt as $f) {
            $code = strtolower(preg_replace('/"[^"]*"|\[[^\]]*\]/', '', (string)$f['formatCode']));
            if (preg_match('/[dmy]/', $code) && !preg_match('/^[#0.,%]+$/', $code)) $custom[(int)$f['numFmtId']] = true;
        }
        $out = [];
        $i = 0;
        if (isset($x->cellXfs)) foreach ($x->cellXfs->xf as $xf) {
            $id = (int)$xf['numFmtId'];
            if (($id >= 14 && $id <= 22) || ($id >= 45 && $id <= 47) || isset($custom[$id])) $out[$i] = true;
            $i++;
        }
        return $out;
    }

    /** Build an .xlsx (single sheet) from rows. First row is bold header. Numeric strings become numbers. */
    public static function build(array $rows, string $sheetName = 'Sheet1'): string
    {
        return self::buildWorkbook([['name' => $sheetName, 'rows' => $rows, 'freeze' => true]]);
    }

    public static function colName(int $i): string { $s = ''; $i++; while ($i > 0) { $m = ($i - 1) % 26; $s = chr(65 + $m) . $s; $i = intdiv($i - 1, 26); } return $s; }

    /**
     * Multi-sheet workbook writer.
     * Sheet: name, rows, freeze (bool, header row), cols ([width,...]), state ('hidden'), header_styles ([colIndex => styleId]),
     *        row_styles ([rowIndex => styleId]), text_cols ([colIndex,...] never converted to numbers),
     *        validations ([['sqref' => 'B2:B1000', 'formula' => 'Lists!$A$2:$A$9', 'title' => .., 'prompt' => ..], ...]).
     * Styles: 0 normal, 1 bold, 2 header required (white on teal), 3 header optional (grey), 4 wrap, 5 title, 6 text (@)
     */
    public static function buildWorkbook(array $sheets): string
    {
        $esc = fn($s) => htmlspecialchars((string)$s, ENT_XML1 | ENT_QUOTES, 'UTF-8');
        $files = [];
        $ct = ''; $wbSheets = ''; $rels = '';
        foreach (array_values($sheets) as $si => $sh) {
            $n = $si + 1;
            $textCols = array_flip($sh['text_cols'] ?? []);
            $sd = '';
            foreach (array_values($sh['rows']) as $ri => $row) {
                $rowStyle = $sh['row_styles'][$ri] ?? null;
                $sd .= '<row r="' . ($ri + 1) . '">';
                foreach (array_values($row) as $ci => $v) {
                    if ($v === null || $v === '') { if ($rowStyle === null && !($ri === 0 && !empty($sh['freeze']))) continue; }
                    $ref = self::colName($ci) . ($ri + 1);
                    $st = $rowStyle ?? ($ri === 0 && !empty($sh['freeze']) ? ($sh['header_styles'][$ci] ?? 1) : (isset($textCols[$ci]) ? 6 : 0));
                    $style = $st ? ' s="' . $st . '"' : '';
                    if ($ri > 0 && !isset($textCols[$ci]) && (is_int($v) || is_float($v) || (is_string($v) && preg_match('/^-?(0|[1-9]\d{0,14})(\.\d+)?$/', $v)))) {
                        $sd .= '<c r="' . $ref . '"' . $style . '><v>' . $v . '</v></c>';
                    } else {
                        $sd .= '<c r="' . $ref . '" t="inlineStr"' . $style . '><is><t xml:space="preserve">' . $esc($v) . '</t></is></c>';
                    }
                }
                $sd .= '</row>';
            }
            $x = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">';
            $x .= '<sheetViews><sheetView workbookViewId="0"' . ($si === 0 ? ' tabSelected="1"' : '') . '>' . (!empty($sh['freeze']) ? '<pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/>' : '') . '</sheetView></sheetViews>';
            if (!empty($sh['cols'])) {
                $x .= '<cols>';
                foreach (array_values($sh['cols']) as $ci => $w) $x .= '<col min="' . ($ci + 1) . '" max="' . ($ci + 1) . '" width="' . (float)$w . '" customWidth="1"' . (isset($textCols[$ci]) ? ' style="6"' : '') . '/>';
                $x .= '</cols>';
            }
            $x .= '<sheetData>' . $sd . '</sheetData>';
            if (!empty($sh['validations'])) {
                $x .= '<dataValidations count="' . count($sh['validations']) . '">';
                foreach ($sh['validations'] as $v) {
                    $x .= '<dataValidation type="list" allowBlank="1" showInputMessage="1" showErrorMessage="1" errorStyle="' . ($v['strict'] ?? true ? 'stop' : 'warning') . '"'
                        . ' errorTitle="Not in list" error="' . $esc($v['error'] ?? 'Choose a value from the dropdown (see the Instructions sheet).') . '"'
                        . (isset($v['title']) ? ' promptTitle="' . $esc(mb_substr($v['title'], 0, 32)) . '"' : '') . (isset($v['prompt']) ? ' prompt="' . $esc(mb_substr($v['prompt'], 0, 250)) . '"' : '')
                        . ' sqref="' . $esc($v['sqref']) . '"><formula1>' . $esc($v['formula']) . '</formula1></dataValidation>';
                }
                $x .= '</dataValidations>';
            }
            $x .= '</worksheet>';
            $files["xl/worksheets/sheet$n.xml"] = $x;
            $ct .= '<Override PartName="/xl/worksheets/sheet' . $n . '.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
            $wbSheets .= '<sheet name="' . $esc(mb_substr((string)$sh['name'], 0, 31)) . '" sheetId="' . $n . '"' . (($sh['state'] ?? '') === 'hidden' ? ' state="hidden"' : '') . ' r:id="rId' . $n . '"/>';
            $rels .= '<Relationship Id="rId' . $n . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet' . $n . '.xml"/>';
        }
        $sc = count($sheets) + 1;
        $files['[Content_Types].xml'] = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>' . $ct . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/></Types>';
        $files['_rels/.rels'] = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>';
        $files['xl/workbook.xml'] = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><bookViews><workbookView activeTab="0"/></bookViews><sheets>' . $wbSheets . '</sheets></workbook>';
        $files['xl/_rels/workbook.xml.rels'] = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">' . $rels . '<Relationship Id="rId' . $sc . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>';
        $files['xl/styles.xml'] = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<fonts count="4"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font><font><b/><sz val="14"/><color rgb="FF0D9488"/><name val="Calibri"/></font></fonts>'
            . '<fills count="4"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill><fill><patternFill patternType="solid"><fgColor rgb="FF0D9488"/><bgColor indexed="64"/></patternFill></fill><fill><patternFill patternType="solid"><fgColor rgb="FFE2E8F0"/><bgColor indexed="64"/></patternFill></fill></fills>'
            . '<borders count="1"><border/></borders><cellStyleXfs count="1"><xf/></cellStyleXfs>'
            . '<cellXfs count="7"><xf/><xf fontId="1" applyFont="1"/><xf fontId="2" fillId="2" applyFont="1" applyFill="1"/><xf fontId="1" fillId="3" applyFont="1" applyFill="1"/>'
            . '<xf applyAlignment="1"><alignment wrapText="1" vertical="top"/></xf><xf fontId="3" applyFont="1"/><xf numFmtId="49" applyNumberFormat="1"/></cellXfs><cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles></styleSheet>';
        return ZipLite::write($files);
    }
}
