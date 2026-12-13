<?php

namespace App\Operations;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class BankStatementCsv
{
    public const HEADERS = ['payment_reference', 'bank_date', 'amount'];

    public static function read(UploadedFile $upload): array
    {
        $file = fopen($upload->getPathname(), 'r');
        if ($file === false) {
            throw ValidationException::withMessages(['statement' => 'The uploaded CSV could not be read.']);
        }

        try {
            if (fread($file, 3) !== "\xEF\xBB\xBF") {
                rewind($file);
            }
            $header = fgetcsv($file, escape: '') ?: [];
            $header = array_map(fn ($value) => trim((string) $value), $header);
            $columns = array_flip($header);
            if (count($header) !== count(self::HEADERS) || array_diff(self::HEADERS, $header)) {
                throw ValidationException::withMessages(['statement' => 'Use the CSV template headers: payment_reference, bank_date, amount.']);
            }

            $rows = [];
            for ($line = 2; ($cells = fgetcsv($file, escape: '')) !== false; $line++) {
                if ($cells === [null]) {
                    continue;
                }
                if (count($rows) === 1000) {
                    throw ValidationException::withMessages(['statement' => 'Upload at most 1,000 bank entries per CSV.']);
                }
                if (count($cells) !== count($header)) {
                    throw ValidationException::withMessages(['statement' => "CSV row $line must have exactly three columns."]);
                }
                $data = [
                    'payment_reference' => trim($cells[$columns['payment_reference']]),
                    'bank_date' => trim($cells[$columns['bank_date']]),
                    'amount' => trim($cells[$columns['amount']]),
                ];
                $validator = Validator::make($data, [
                    'payment_reference' => ['required', 'string', 'max:150', 'regex:/^[^\p{C}]+$/uD'],
                    'bank_date' => 'required|date_format:Y-m-d',
                    'amount' => ['required', 'regex:/^[0-9]{1,11}$/D', 'numeric', 'min:1', 'max:24999999975'],
                ]);
                if ($validator->fails()) {
                    throw ValidationException::withMessages(['statement' => "CSV row $line: ".$validator->errors()->first()]);
                }
                $data['amount'] = (int) $data['amount'];
                $rows[] = $data;
            }

            if (! $rows) {
                throw ValidationException::withMessages(['statement' => 'The CSV contains no bank entries.']);
            }

            return $rows;
        } finally {
            fclose($file);
        }
    }
}
