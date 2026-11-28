<?php

namespace App\Modules\CampusAddress\Services;

use App\Modules\Campus\Models\Campus;
use App\Modules\CampusAddress\Models\CampusAddressNode;
use DOMDocument;
use DOMElement;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use ZipArchive;

class CampusAddressSpreadsheetService
{
    private const NS = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';

    public function template(Campus $campus, Collection $nodes, CampusAddressService $addresses): string
    {
        $rows = [['节点ID', '校区', '楼栋', '点位', '配送费(元)', '跑腿费(元)']];
        foreach ($nodes as $node) {
            /** @var CampusAddressNode $node */
            $rows[] = [
                $node->public_id, $campus->name, $node->parent?->name ?? ($node->level === 2 ? $node->name : ''),
                $node->level === 3 ? $node->name : '',
                $node->delivery_fee_cents === null ? '' : $this->money((int) $node->delivery_fee_cents),
                $node->runner_fee_cents === null ? '' : $this->money((int) $node->runner_fee_cents),
            ];
        }

        return $this->write($rows);
    }

    /** @return array<int,array<string,mixed>> */
    public function read(UploadedFile $file): array
    {
        if (! class_exists(ZipArchive::class)) {
            throw ValidationException::withMessages(['file' => ['服务器未启用 ZipArchive，无法读取 XLSX。']]);
        }
        $zip = new ZipArchive();
        if ($zip->open($file->getRealPath()) !== true) {
            throw ValidationException::withMessages(['file' => ['XLSX 文件无法打开，请使用下载的模板。']]);
        }
        try {
            $sheet = $zip->getFromName('xl/worksheets/sheet1.xml');
            if (! is_string($sheet)) {
                throw ValidationException::withMessages(['file' => ['XLSX 缺少第一个工作表。']]);
            }
            $shared = [];
            $sharedXml = $zip->getFromName('xl/sharedStrings.xml');
            if (is_string($sharedXml)) {
                $document = $this->xml($sharedXml);
                foreach ($document->getElementsByTagNameNS('*', 'si') as $item) {
                    $shared[] = $item->textContent;
                }
            }
            $document = $this->xml($sheet);
            $result = [];
            $headers = null;
            foreach ($document->getElementsByTagNameNS('*', 'row') as $row) {
                $values = [];
                foreach ($row->getElementsByTagNameNS('*', 'c') as $cell) {
                    /** @var DOMElement $cell */
                    $reference = $cell->getAttribute('r');
                    preg_match('/^[A-Z]+/i', $reference, $matches);
                    $index = $this->columnIndex($matches[0] ?? 'A');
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
                $rowNumber = (int) ($row->getAttribute('r') ?: count($result) + 1);
                if ($headers === null) {
                    $headers = $values;
                    foreach (['节点ID', '配送费(元)', '跑腿费(元)'] as $required) {
                        if (! in_array($required, $headers, true)) {
                            throw ValidationException::withMessages(['file' => ["模板缺少“{$required}”列，请重新下载模板。"]]);
                        }
                    }
                    continue;
                }
                $record = ['_row' => $rowNumber];
                foreach ($headers as $index => $header) {
                    $record[$header] = $values[$index] ?? '';
                }
                if (count($result) >= 2000) {
                    throw ValidationException::withMessages(['file' => ['单次最多导入 2000 行。']]);
                }
                $result[] = $record;
            }

            return $result;
        } finally {
            $zip->close();
        }
    }

    private function write(array $rows): string
    {
        if (! class_exists(ZipArchive::class)) {
            throw ValidationException::withMessages(['file' => ['服务器未启用 ZipArchive，无法生成 XLSX。']]);
        }
        $path = tempnam(sys_get_temp_dir(), 'campus-address-');
        if ($path === false) {
            throw ValidationException::withMessages(['file' => ['无法创建临时文件。']]);
        }
        $zip = new ZipArchive();
        $open = false;
        try {
            if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
                throw ValidationException::withMessages(['file' => ['无法生成 XLSX 文件。']]);
            }
            $open = true;
            $sheet = $this->document('worksheet');
            $data = $this->element($sheet, $sheet->documentElement, 'sheetData');
            foreach ($rows as $rowIndex => $values) {
                $row = $this->element($sheet, $data, 'row', ['r' => (string) ($rowIndex + 1)]);
                foreach ($values as $columnIndex => $value) {
                    $cell = $this->element($sheet, $row, 'c', ['r' => $this->columnName($columnIndex).($rowIndex + 1), 't' => 'inlineStr']);
                    $inline = $this->element($sheet, $cell, 'is');
                    $text = $this->element($sheet, $inline, 't');
                    $text->appendChild($sheet->createTextNode((string) $value));
                }
            }
            $zip->addFromString('xl/worksheets/sheet1.xml', $sheet->saveXML());
            $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/></Types>');
            $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>');
            $zip->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="地址费用" sheetId="1" r:id="rId1"/></sheets></workbook>');
            $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/></Relationships>');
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

    private function xml(string $content): DOMDocument
    {
        $document = new DOMDocument();
        if (! $document->loadXML($content, LIBXML_NONET | LIBXML_COMPACT)) {
            throw ValidationException::withMessages(['file' => ['XLSX XML 内容无效。']]);
        }

        return $document;
    }

    private function document(string $root): DOMDocument
    {
        $document = new DOMDocument('1.0', 'UTF-8');
        $document->appendChild($document->createElementNS(self::NS, $root));

        return $document;
    }

    private function element(DOMDocument $document, DOMElement $parent, string $name, array $attributes = []): DOMElement
    {
        $element = $document->createElementNS(self::NS, $name);
        foreach ($attributes as $key => $value) {
            $element->setAttribute($key, $value);
        }
        $parent->appendChild($element);

        return $element;
    }

    private function columnIndex(string $letters): int
    {
        $result = 0;
        foreach (str_split(strtoupper($letters)) as $letter) {
            $result = $result * 26 + ord($letter) - 64;
        }

        return $result - 1;
    }

    private function columnName(int $index): string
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

    private function money(int $cents): string
    {
        return number_format($cents / 100, 2, '.', '');
    }
}
