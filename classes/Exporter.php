<?php
declare(strict_types=1);

/**
 * Streams report data as CSV, Markdown or XLSX downloads.
 *
 * Works on a simple tabular model — a title, a header row and data rows — so
 * any future report can be exported by producing that shape. The XLSX writer
 * builds a minimal but valid spreadsheet using the bundled ZipArchive
 * extension (no Composer / PhpSpreadsheet dependency); if ZipArchive is
 * missing it transparently falls back to CSV.
 */
final class Exporter
{
    /**
     * Flatten a weekly report into a tabular structure for export.
     *
     * @return array{title:string,headers:string[],rows:array<int,array<int,string|float>>}
     */
    public static function weeklyTable(array $report): array
    {
        $headers = ['Ticket', 'Summary'];
        foreach ($report['days'] as $day) {
            $headers[] = $day['label'];
        }
        $headers[] = 'Weekly Total';

        $rows = [];
        foreach ($report['rows'] as $row) {
            $line = [$row['ticket'], $row['summary']];
            foreach ($report['days'] as $day) {
                $line[] = self::num($row['cells'][$day['date']] ?? 0);
            }
            $line[] = self::num($row['total']);
            $rows[] = $line;
        }

        // Daily totals footer.
        $totals = ['Daily Total', ''];
        foreach ($report['days'] as $day) {
            $totals[] = self::num($report['dailyTotals'][$day['date']] ?? 0);
        }
        $totals[] = self::num($report['weeklyTotal']);
        $rows[] = $totals;

        return ['title' => 'Weekly Timesheet ' . $report['label'], 'headers' => $headers, 'rows' => $rows];
    }

    /**
     * Flatten a monthly report into a tabular structure for export.
     *
     * @return array{title:string,headers:string[],rows:array<int,array<int,string|float>>}
     */
    public static function monthlyTable(array $report): array
    {
        $headers = ['Date', 'Ticket', 'Summary', 'Hours', 'Comment'];
        $rows = [];
        foreach ($report['groups'] as $group) {
            foreach ($group['rows'] as $row) {
                $rows[] = [
                    $row['date'],
                    $row['ticket'],
                    $row['summary'],
                    self::num($row['hours']),
                    $row['comment'],
                ];
            }
            $rows[] = [$group['date'], '', 'Daily Total', self::num($group['dailyTotal']), ''];
        }
        $rows[] = ['', '', 'Monthly Total', self::num($report['monthlyTotal']), ''];

        return ['title' => 'Monthly Timesheet ' . $report['label'], 'headers' => $headers, 'rows' => $rows];
    }

    // ---------------------------------------------------------------------
    // Format writers — each sends headers + body, then the caller exits.
    // ---------------------------------------------------------------------

    public static function csv(array $table, string $filename): void
    {
        self::download('text/csv; charset=utf-8', $filename . '.csv');
        $out = fopen('php://output', 'wb');
        fputcsv($out, $table['headers']);
        foreach ($table['rows'] as $row) {
            fputcsv($out, $row);
        }
        fclose($out);
    }

    public static function markdown(array $table, string $filename): void
    {
        self::download('text/markdown; charset=utf-8', $filename . '.md');

        $lines = [];
        $lines[] = '# ' . $table['title'];
        $lines[] = '';
        $lines[] = '| ' . implode(' | ', array_map([self::class, 'mdEscape'], $table['headers'])) . ' |';
        $lines[] = '| ' . implode(' | ', array_fill(0, count($table['headers']), '---')) . ' |';
        foreach ($table['rows'] as $row) {
            $cells = array_map(static fn($c) => self::mdEscape((string) $c), $row);
            $lines[] = '| ' . implode(' | ', $cells) . ' |';
        }
        echo implode("\n", $lines) . "\n";
    }

    public static function xlsx(array $table, string $filename): void
    {
        if (!class_exists('ZipArchive')) {
            // Graceful fallback when the zip extension is unavailable.
            self::csv($table, $filename);
            return;
        }

        $tmp = tempnam(sys_get_temp_dir(), 'xlsx');
        $zip = new ZipArchive();
        $zip->open($tmp, ZipArchive::OVERWRITE);

        $zip->addFromString('[Content_Types].xml', self::xlsxContentTypes());
        $zip->addFromString('_rels/.rels', self::xlsxRootRels());
        $zip->addFromString('xl/workbook.xml', self::xlsxWorkbook());
        $zip->addFromString('xl/_rels/workbook.xml.rels', self::xlsxWorkbookRels());
        $zip->addFromString('xl/worksheets/sheet1.xml', self::xlsxSheet($table));
        $zip->close();

        self::download(
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            $filename . '.xlsx'
        );
        readfile($tmp);
        @unlink($tmp);
    }

    // ---------------------------------------------------------------------
    // XLSX part builders (inline strings — keeps it dependency-free)
    // ---------------------------------------------------------------------

    private static function xlsxSheet(array $table): string
    {
        $rowsXml = '';
        $r = 1;
        $rowsXml .= self::xlsxRow($table['headers'], $r++, true);
        foreach ($table['rows'] as $row) {
            $rowsXml .= self::xlsxRow($row, $r++, false);
        }

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<sheetData>' . $rowsXml . '</sheetData></worksheet>';
    }

    private static function xlsxRow(array $cells, int $rowNum, bool $header): string
    {
        $xml = '<row r="' . $rowNum . '">';
        $col = 0;
        foreach ($cells as $cell) {
            $ref = self::colLetter($col++) . $rowNum;
            if (!$header && is_numeric($cell) && $cell !== '') {
                $xml .= '<c r="' . $ref . '"><v>' . $cell . '</v></c>';
            } else {
                $xml .= '<c r="' . $ref . '" t="inlineStr"><is><t xml:space="preserve">'
                    . self::xmlEscape((string) $cell) . '</t></is></c>';
            }
        }
        return $xml . '</row>';
    }

    private static function colLetter(int $index): string
    {
        $letter = '';
        $index++;
        while ($index > 0) {
            $mod = ($index - 1) % 26;
            $letter = chr(65 + $mod) . $letter;
            $index = intdiv($index - 1, 26);
        }
        return $letter;
    }

    private static function xlsxContentTypes(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            . '<Default Extension="xml" ContentType="application/xml"/>'
            . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            . '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            . '</Types>';
    }

    private static function xlsxRootRels(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            . '</Relationships>';
    }

    private static function xlsxWorkbook(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" '
            . 'xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<sheets><sheet name="Timesheet" sheetId="1" r:id="rId1"/></sheets></workbook>';
    }

    private static function xlsxWorkbookRels(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
            . '</Relationships>';
    }

    // ---------------------------------------------------------------------
    // Small helpers
    // ---------------------------------------------------------------------

    private static function download(string $contentType, string $filename): void
    {
        header('Content-Type: ' . $contentType);
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Cache-Control: no-store');
    }

    private static function num($value): string
    {
        return number_format((float) $value, 2, '.', '');
    }

    private static function mdEscape(string $value): string
    {
        return str_replace(['|', "\n", "\r"], ['\\|', ' ', ''], $value);
    }

    private static function xmlEscape(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_XML1, 'UTF-8');
    }
}
