<?php

namespace App\Inventory;

use Illuminate\Validation\ValidationException;
use SimpleXMLElement;
use ZipArchive;

class ImportSpreadsheet
{
    private const RELATIONSHIPS = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';

    public static function writeCsv(string $path, $output): void
    {
        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            self::fail('Upload a valid Excel .xlsx workbook.');
        }

        try {
            $workbook = self::xml($zip, 'xl/workbook.xml');
            $sheet = $workbook->sheets->sheet[0] ?? null;
            $id = $sheet ? (string) $sheet->attributes(self::RELATIONSHIPS)->id : '';
            $relationships = self::xml($zip, 'xl/_rels/workbook.xml.rels');
            $sheetPath = null;
            foreach ($relationships->Relationship as $relation) {
                if ((string) $relation['Id'] === $id && (string) $relation['Type'] === self::RELATIONSHIPS.'/worksheet'
                    && (string) $relation['TargetMode'] !== 'External') {
                    $target = (string) $relation['Target'];
                    $sheetPath = str_starts_with($target, '/') ? substr($target, 1) : 'xl/'.$target;
                    break;
                }
            }
            if ($sheetPath === null || ! preg_match('~^xl/worksheets/[a-zA-Z0-9_.-]+\.xml$~D', $sheetPath)) {
                self::fail('The first tab must be a worksheet. Use the downloadable Excel template.');
            }
            $shared = [];
            if ($zip->locateName('xl/sharedStrings.xml') !== false) {
                foreach (self::xml($zip, 'xl/sharedStrings.xml')->si as $entry) {
                    $shared[] = self::text($entry);
                }
            }
            self::writeSheet(self::xml($zip, $sheetPath), $shared, $output);
        } finally {
            $zip->close();
        }
    }

    private static function writeSheet(SimpleXMLElement $sheet, array $shared, $output): void
    {
        $written = 0;
        $width = 0;
        foreach ($sheet->sheetData->row as $node) {
            $line = isset($node['r']) ? (int) $node['r'] : $written + 1;
            if ($line <= $written || $line > 2000) {
                self::fail('Keep the import data within the first 2,000 spreadsheet rows.');
            }
            $values = [];
            foreach ($node->c as $cell) {
                if (isset($cell->f)) {
                    self::fail("Excel row $line contains a formula. Paste its result as a value first.");
                }
                $type = (string) $cell['t'];
                $raw = (string) $cell->v;
                $value = match ($type) {
                    'inlineStr' => isset($cell->is) ? self::text($cell->is) : '',
                    's' => $shared[(int) $raw] ?? self::fail("Excel row $line contains invalid text."),
                    'e' => self::fail("Excel row $line contains a cell error."),
                    default => $raw,
                };
                if (strlen($value) > 8000) {
                    self::fail("Excel row $line contains a cell longer than the import limit.");
                }
                if ($value === '') {
                    continue;
                }
                if (! preg_match('/^([A-Z])\d+$/D', (string) $cell['r'], $parts)) {
                    self::fail("Excel row $line has data outside the template columns.");
                }
                $values[ord($parts[1]) - 65] = $value;
            }
            while (++$written < $line) {
                fputcsv($output, [''], escape: '');
            }
            $columns = $values === [] ? 0 : max(array_keys($values)) + 1;
            $width = $line === 1 ? $columns : $width;
            $cells = [];
            for ($i = 0; $i < max($columns, $width); $i++) {
                $cells[] = $values[$i] ?? '';
            }
            fputcsv($output, $cells, escape: '');
            if (ftell($output) > 4 * 1024 * 1024) {
                self::fail('The Excel worksheet contains too much data. Split it into smaller files.');
            }
        }
    }

    private static function text(SimpleXMLElement $entry): string
    {
        $text = (string) $entry->t;
        foreach ($entry->r as $run) {
            $text .= (string) $run->t;
        }

        return $text;
    }

    private static function xml(ZipArchive $zip, string $name): SimpleXMLElement
    {
        $meta = $zip->statName($name);
        if (! $meta || $meta['size'] > 4 * 1024 * 1024) {
            self::fail('The Excel workbook is invalid or too large.');
        }
        $data = $zip->getFromName($name);
        if ($data === false || str_contains($data, "\0") || stripos($data, '<!DOCTYPE') !== false) {
            self::fail('The Excel workbook could not be read.');
        }
        $xml = simplexml_load_string($data, options: LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        if ($xml === false) {
            self::fail('The Excel workbook could not be read.');
        }

        return $xml;
    }

    private static function fail(string $message): never
    {
        throw ValidationException::withMessages(['file' => $message]);
    }
}
