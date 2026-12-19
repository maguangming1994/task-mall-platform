<?php

namespace App\Common\Support;

use DOMDocument;
use DOMElement;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use ZipArchive;

/**
 * 轻量表格读写工具：支持 XLSX（ZipArchive + DOM）与 CSV，避免引入额外的表格扩展依赖。
 */
class XlsxSpreadsheet
{
    private const NS = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';

    private const REL_NS = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';

    /** 单个 XML 部件的解压体积上限，避免压缩炸弹把内存打满。 */
    private const MAX_ENTRY_BYTES = 10 * 1024 * 1024;

    /**
     * 读取表格，首行作为表头；按扩展名自动区分 XLSX 与 CSV。
     *
     * @return array<int,array<string,string>>
     */
    public static function read(UploadedFile $file): array
    {
        if (self::isCsv($file)) {
            return self::readCsv($file);
        }

        if (! class_exists(ZipArchive::class)) {
            throw ValidationException::withMessages(['file' => ['服务器未启用 ZipArchive，无法读取 XLSX。']]);
        }
        $zip = new ZipArchive;
        if ($zip->open($file->getRealPath()) !== true) {
            throw ValidationException::withMessages(['file' => ['文件无法打开，请使用下载的 .xlsx 模板。']]);
        }

        try {
            $sheet = self::entry($zip, 'xl/worksheets/sheet1.xml');
            if (! is_string($sheet)) {
                throw ValidationException::withMessages(['file' => ['XLSX 缺少第一个工作表，请重新下载模板填写。']]);
            }

            $shared = [];
            $sharedXml = self::entry($zip, 'xl/sharedStrings.xml');
            if (is_string($sharedXml)) {
                $document = self::xml($sharedXml);
                foreach ($document->getElementsByTagNameNS('*', 'si') as $item) {
                    $shared[] = $item->textContent;
                }
            }

            $document = self::xml($sheet);
            $records = [];
            $headers = null;
            foreach ($document->getElementsByTagNameNS('*', 'row') as $row) {
                /** @var DOMElement $row */
                $values = [];
                foreach ($row->getElementsByTagNameNS('*', 'c') as $cell) {
                    /** @var DOMElement $cell */
                    $reference = $cell->getAttribute('r');
                    preg_match('/^[A-Z]+/i', $reference, $matches);
                    $index = self::columnIndex($matches[0] ?? 'A');
                    $type = $cell->getAttribute('t');
                    if ($type === 'inlineStr') {
                        $value = $cell->getElementsByTagNameNS('*', 'is')->item(0)?->textContent ?? '';
                    } else {
                        $value = $cell->getElementsByTagNameNS('*', 'v')->item(0)?->textContent ?? '';
                        if ($type === 's' && $value !== '') {
                            $value = $shared[(int) $value] ?? '';
                        }
                    }
                    $values[$index] = trim((string) $value);
                }
                if ($values === [] || implode('', $values) === '') {
                    continue;
                }
                $rowNumber = (int) ($row->getAttribute('r') ?: count($records) + 1);
                if ($headers === null) {
                    $headers = $values;

                    continue;
                }
                $record = ['_row' => (string) $rowNumber];
                foreach ($headers as $index => $header) {
                    $record[self::normalizeHeader($header)] = $values[$index] ?? '';
                }
                if (count($records) >= 2000) {
                    throw ValidationException::withMessages(['file' => ['单次最多导入 2000 行。']]);
                }
                $records[] = $record;
            }

            return $records;
        } finally {
            $zip->close();
        }
    }

    /** 读取压缩包内单个部件：先按解压体积上限校验，超限直接拒绝。 */
    private static function entry(ZipArchive $zip, string $name): ?string
    {
        $stat = $zip->statName($name);
        if ($stat === false) {
            return null;
        }
        if ((int) ($stat['size'] ?? 0) > self::MAX_ENTRY_BYTES) {
            throw ValidationException::withMessages(['file' => ['XLSX 内容过大，请拆分后分批导入。']]);
        }
        $content = $zip->getFromName($name);

        return is_string($content) ? $content : null;
    }

    /** 是否为 CSV 文件；优先看扩展名，缺失时按 MIME 判断。 */
    public static function isCsv(UploadedFile $file): bool
    {
        $extension = strtolower((string) $file->getClientOriginalExtension());
        if ($extension !== '') {
            return $extension === 'csv';
        }

        return in_array(strtolower((string) $file->getMimeType()), ['text/csv', 'application/csv', 'text/plain'], true);
    }

    /**
     * 读取 CSV 第一张表，首行作为表头；兼容 UTF-8 BOM 与 Excel 中文环境常见的 GBK 编码。
     *
     * @return array<int,array<string,string>>
     */
    public static function readCsv(UploadedFile $file): array
    {
        $content = file_get_contents($file->getRealPath());
        if (! is_string($content) || trim($content) === '') {
            return [];
        }
        $content = preg_replace('/^\xEF\xBB\xBF/', '', $content) ?? $content;
        if (! mb_check_encoding($content, 'UTF-8')) {
            $content = mb_convert_encoding($content, 'UTF-8', 'GB18030');
        }

        $stream = fopen('php://temp', 'r+');
        if ($stream === false) {
            throw ValidationException::withMessages(['file' => ['无法读取 CSV 文件。']]);
        }
        fwrite($stream, $content);
        rewind($stream);

        $delimiter = self::csvDelimiter(strtok($content, "\n") ?: $content);
        $headers = null;
        $records = [];
        $rowNumber = 0;
        try {
            while (($values = fgetcsv($stream, null, $delimiter, '"', '')) !== false) {
                $rowNumber++;
                $values = array_map(fn (mixed $value): string => trim((string) $value), $values);
                if (implode('', $values) === '') {
                    continue;
                }
                if ($headers === null) {
                    $headers = $values;

                    continue;
                }
                $record = ['_row' => (string) $rowNumber];
                foreach ($headers as $index => $header) {
                    $record[self::normalizeHeader((string) $header)] = $values[$index] ?? '';
                }
                if (count($records) >= 2000) {
                    throw ValidationException::withMessages(['file' => ['单次最多导入 2000 行。']]);
                }
                $records[] = $record;
            }
        } finally {
            fclose($stream);
        }

        return $records;
    }

    /**
     * 生成单表 CSV 模板；带 UTF-8 BOM，Excel 打开中文不乱码。
     *
     * @param  array<int,array<int,string|int|float|null>>  $rows
     */
    public static function writeCsv(array $rows): string
    {
        $stream = fopen('php://temp', 'r+');
        if ($stream === false) {
            throw ValidationException::withMessages(['file' => ['无法生成 CSV 文件。']]);
        }
        foreach ($rows as $row) {
            fputcsv($stream, $row, ',', '"', '');
        }
        rewind($stream);
        $content = (string) stream_get_contents($stream);
        fclose($stream);

        return "\xEF\xBB\xBF".str_replace("\n", "\r\n", $content);
    }

    private static function csvDelimiter(string $line): string
    {
        $counts = [];
        foreach ([',', ';', "\t"] as $candidate) {
            $counts[$candidate] = substr_count($line, $candidate);
        }
        $max = max($counts);

        return $max === 0 ? ',' : (string) array_search($max, $counts, true);
    }

    /**
     * 生成多工作表 XLSX。
     *
     * @param  array<int,array{name:string,rows:array<int,array<int,string|int|float|null>>,widths?:array<int,int>}>  $sheets
     */
    public static function write(array $sheets): string
    {
        if (! class_exists(ZipArchive::class)) {
            throw ValidationException::withMessages(['file' => ['服务器未启用 ZipArchive，无法生成 XLSX。']]);
        }
        if ($sheets === []) {
            throw ValidationException::withMessages(['file' => ['没有可写入的工作表。']]);
        }

        $path = tempnam(sys_get_temp_dir(), 'store-product-');
        if ($path === false) {
            throw ValidationException::withMessages(['file' => ['无法创建临时文件。']]);
        }
        $zip = new ZipArchive;
        $open = false;

        try {
            if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
                throw ValidationException::withMessages(['file' => ['无法生成 XLSX 文件。']]);
            }
            $open = true;

            $contentTypes = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                .'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
                .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
                .'<Default Extension="xml" ContentType="application/xml"/>'
                .'<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
                .'<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>';
            foreach ($sheets as $index => $_) {
                $sheetNo = $index + 1;
                $contentTypes .= '<Override PartName="/xl/worksheets/sheet'.$sheetNo.'.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
            }
            $contentTypes .= '</Types>';

            $workbook = self::document('workbook');
            $books = $workbook->createElementNS(self::NS, 'sheets');
            $workbook->documentElement->appendChild($books);
            $workbookRels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">';
            foreach ($sheets as $index => $sheet) {
                $sheetNo = $index + 1;
                $element = $workbook->createElementNS(self::NS, 'sheet');
                $element->setAttribute('name', self::sheetName($sheet['name'], $index));
                $element->setAttribute('sheetId', (string) $sheetNo);
                $element->setAttributeNS(self::REL_NS, 'r:id', 'rId'.$sheetNo);
                $books->appendChild($element);
                $workbookRels .= '<Relationship Id="rId'.$sheetNo.'" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet'.$sheetNo.'.xml"/>';
            }
            $workbookRels .= '<Relationship Id="rId'.(count($sheets) + 1).'" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
                .'</Relationships>';

            foreach ($sheets as $index => $sheet) {
                $zip->addFromString('xl/worksheets/sheet'.($index + 1).'.xml', self::sheetXml($sheet));
            }
            $zip->addFromString('[Content_Types].xml', $contentTypes);
            $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>');
            $zip->addFromString('xl/workbook.xml', $workbook->saveXML());
            $zip->addFromString('xl/_rels/workbook.xml.rels', $workbookRels);
            $zip->addFromString('xl/styles.xml', self::stylesXml());

            if (! $zip->close()) {
                throw ValidationException::withMessages(['file' => ['XLSX 文件生成失败。']]);
            }
            $open = false;
            $content = file_get_contents($path);
            if (! is_string($content)) {
                throw ValidationException::withMessages(['file' => ['XLSX 文件生成失败。']]);
            }

            return $content;
        } finally {
            if ($open) {
                @$zip->close();
            }
            @unlink($path);
        }
    }

    public static function normalizeHeader(string $header): string
    {
        $header = preg_replace('/^\xEF\xBB\xBF/', '', $header) ?? $header;

        return trim(str_replace(["\r", "\n"], '', $header));
    }

    /** @param array{name:string,rows:array<int,array<int,string|int|float|null>>,widths?:array<int,int>} $sheet */
    private static function sheetXml(array $sheet): string
    {
        $document = self::document('worksheet');
        $root = $document->documentElement;

        $views = self::element($document, $root, 'sheetViews');
        $view = self::element($document, $views, 'sheetView', ['workbookViewId' => '0']);
        self::element($document, $view, 'pane', ['ySplit' => '1', 'topLeftCell' => 'A2', 'activePane' => 'bottomLeft', 'state' => 'frozen']);

        $widths = $sheet['widths'] ?? [];
        if ($widths !== []) {
            $cols = self::element($document, $root, 'cols');
            foreach ($widths as $index => $width) {
                self::element($document, $cols, 'col', [
                    'min' => (string) ($index + 1),
                    'max' => (string) ($index + 1),
                    'width' => (string) max(8, min(60, $width)),
                    'customWidth' => '1',
                ]);
            }
        }

        $data = self::element($document, $root, 'sheetData');
        foreach (array_values($sheet['rows']) as $rowIndex => $values) {
            $row = self::element($document, $data, 'row', ['r' => (string) ($rowIndex + 1)]);
            foreach (array_values($values) as $columnIndex => $value) {
                $style = $rowIndex === 0 ? '1' : '2';
                $cell = self::element($document, $row, 'c', [
                    'r' => self::columnName($columnIndex).($rowIndex + 1),
                    't' => 'inlineStr',
                    's' => $style,
                ]);
                $inline = self::element($document, $cell, 'is');
                $text = self::element($document, $inline, 't');
                $text->appendChild($document->createTextNode((string) $value));
            }
        }

        return $document->saveXML();
    }

    private static function stylesXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<styleSheet xmlns="'.self::NS.'">'
            .'<fonts count="2">'
            .'<font><sz val="11"/><name val="Arial"/></font>'
            .'<font><b/><sz val="11"/><color rgb="FFFFFFFF"/><name val="Arial"/></font>'
            .'</fonts>'
            .'<fills count="3">'
            .'<fill><patternFill patternType="none"/></fill>'
            .'<fill><patternFill patternType="gray125"/></fill>'
            .'<fill><patternFill patternType="solid"><fgColor rgb="FF2F6BFF"/><bgColor indexed="64"/></patternFill></fill>'
            .'</fills>'
            .'<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
            .'<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            .'<cellXfs count="3">'
            .'<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
            .'<xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1" applyAlignment="1"><alignment horizontal="center" vertical="center" wrapText="1"/></xf>'
            .'<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0" applyAlignment="1"><alignment vertical="top" wrapText="1"/></xf>'
            .'</cellXfs>'
            .'<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>'
            .'</styleSheet>';
    }

    private static function xml(string $content): DOMDocument
    {
        $document = new DOMDocument;
        if (! $document->loadXML($content, LIBXML_NONET | LIBXML_COMPACT)) {
            throw ValidationException::withMessages(['file' => ['XLSX XML 内容无效。']]);
        }

        return $document;
    }

    private static function document(string $root): DOMDocument
    {
        $document = new DOMDocument('1.0', 'UTF-8');
        $document->appendChild($document->createElementNS(self::NS, $root));

        return $document;
    }

    /** @param array<string,string> $attributes */
    private static function element(DOMDocument $document, DOMElement $parent, string $name, array $attributes = []): DOMElement
    {
        $element = $document->createElementNS(self::NS, $name);
        foreach ($attributes as $key => $value) {
            $element->setAttribute($key, $value);
        }
        $parent->appendChild($element);

        return $element;
    }

    private static function columnIndex(string $letters): int
    {
        $result = 0;
        foreach (str_split(strtoupper($letters)) as $letter) {
            $result = $result * 26 + ord($letter) - 64;
        }

        return $result - 1;
    }

    private static function columnName(int $index): string
    {
        $name = '';
        $index++;
        while ($index > 0) {
            $index--;
            $name = chr(65 + $index % 26).$name;
            $index = intdiv($index, 26);
        }

        return $name;
    }

    private static function sheetName(string $name, int $index): string
    {
        $name = trim(preg_replace('/[\\\\\\/\\?\\*\\[\\]:]/u', '', $name) ?? '');

        return $name === '' ? 'Sheet'.($index + 1) : mb_substr($name, 0, 31);
    }
}
