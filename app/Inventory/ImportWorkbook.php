<?php

namespace App\Inventory;

use RuntimeException;
use ZipArchive;

class ImportWorkbook
{
    public static function create(array $headers, array $records): string
    {
        $path = tempnam(sys_get_temp_dir(), 'pos-xlsx-');
        if ($path === false) {
            throw new RuntimeException('Could not create the workbook.');
        }
        $zip = new ZipArchive;
        try {
            if ($zip->open($path, ZipArchive::OVERWRITE) !== true) {
                throw new RuntimeException('Could not open the workbook.');
            }
            foreach (self::parts($headers, $records) as $name => $contents) {
                if (! $zip->addFromString($name, $contents)) {
                    throw new RuntimeException('Could not write the workbook.');
                }
            }
            if (! $zip->close()) {
                throw new RuntimeException('Could not finish the workbook.');
            }
        } catch (\Throwable $failure) {
            unlink($path);
            throw $failure;
        }

        clearstatcache(true, $path);

        return $path;
    }

    private static function parts(array $headers, array $records): array
    {
        $rows = [$headers];
        foreach ($records as $record) {
            $rows[] = array_map(fn ($header) => $record[$header] ?? '', $headers);
        }

        $data = '';
        foreach ($rows as $offset => $row) {
            $number = $offset + 1;
            $data .= "<row r=\"$number\">";
            foreach ($row as $index => $value) {
                $cell = chr(65 + $index).$number;
                $text = htmlspecialchars((string) $value, ENT_XML1 | ENT_QUOTES, 'UTF-8');
                $data .= "<c r=\"$cell\" t=\"inlineStr\"><is><t>$text</t></is></c>";
            }
            $data .= '</row>';
        }
        $textColumns = '';
        foreach ($headers as $index => $header) {
            $column = $index + 1;
            $text = in_array($header, ['code', 'starts_on', 'ends_on'], true);
            $width = max(15, strlen($header) + 3);
            $textColumns .= "<col min=\"$column\" max=\"$column\" width=\"$width\" customWidth=\"1\"".($text ? ' style="1"' : '').'/>';
        }

        $sheetNamespace = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
        $officeRelationships = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
        $packageRelationships = 'http://schemas.openxmlformats.org/package/2006/relationships';
        $contentType = 'application/vnd.openxmlformats-officedocument.spreadsheetml';
        $xml = '<?xml version="1.0" encoding="UTF-8"?>';

        return [
            '[Content_Types].xml' => $xml.'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
                .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
                .'<Default Extension="xml" ContentType="application/xml"/>'
                ."<Override PartName=\"/xl/workbook.xml\" ContentType=\"$contentType.sheet.main+xml\"/>"
                ."<Override PartName=\"/xl/worksheets/sheet1.xml\" ContentType=\"$contentType.worksheet+xml\"/>"
                ."<Override PartName=\"/xl/styles.xml\" ContentType=\"$contentType.styles+xml\"/></Types>",
            '_rels/.rels' => $xml."<Relationships xmlns=\"$packageRelationships\">"
                ."<Relationship Id=\"rId1\" Type=\"$officeRelationships/officeDocument\" Target=\"xl/workbook.xml\"/></Relationships>",
            'xl/workbook.xml' => $xml."<workbook xmlns=\"$sheetNamespace\" xmlns:r=\"$officeRelationships\">"
                .'<bookViews><workbookView/></bookViews><sheets><sheet name="Import" sheetId="1" r:id="rId1"/></sheets></workbook>',
            'xl/_rels/workbook.xml.rels' => $xml."<Relationships xmlns=\"$packageRelationships\">"
                ."<Relationship Id=\"rId1\" Type=\"$officeRelationships/worksheet\" Target=\"worksheets/sheet1.xml\"/>"
                ."<Relationship Id=\"rId2\" Type=\"$officeRelationships/styles\" Target=\"styles.xml\"/></Relationships>",
            'xl/styles.xml' => $xml."<styleSheet xmlns=\"$sheetNamespace\">"
                .'<fonts count="1"><font><sz val="11"/><name val="Calibri"/></font></fonts>'
                .'<fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills>'
                .'<borders count="1"><border/></borders><cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
                .'<cellXfs count="2"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
                .'<xf numFmtId="49" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/></cellXfs>'
                .'<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles></styleSheet>',
            'xl/worksheets/sheet1.xml' => $xml."<worksheet xmlns=\"$sheetNamespace\">"
                ."<sheetViews><sheetView workbookViewId=\"0\"><pane ySplit=\"1\" topLeftCell=\"A2\" activePane=\"bottomLeft\" state=\"frozen\"/></sheetView></sheetViews>"
                ."<cols>$textColumns</cols><sheetData>$data</sheetData></worksheet>",
        ];
    }
}
