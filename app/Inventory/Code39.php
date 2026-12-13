<?php

namespace App\Inventory;

class Code39
{
    private const ALPHABET = '0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZ-. $/+%*';

    private const PATTERNS = [
        0x034, 0x121, 0x061, 0x160, 0x031, 0x130, 0x070, 0x025, 0x124, 0x064,
        0x109, 0x049, 0x148, 0x019, 0x118, 0x058, 0x00D, 0x10C, 0x04C, 0x01C,
        0x103, 0x043, 0x142, 0x013, 0x112, 0x052, 0x007, 0x106, 0x046, 0x016,
        0x181, 0x0C1, 0x1C0, 0x091, 0x190, 0x0D0, 0x085, 0x184, 0x0C4, 0x0A8,
        0x0A2, 0x08A, 0x02A, 0x094,
    ];

    public static function encode(string $code): ?array
    {
        if ($code === '' || strspn($code, rtrim(self::ALPHABET, '*')) !== strlen($code)) {
            return null;
        }

        $bars = [];
        $offset = 10;

        foreach (str_split('*'.$code.'*') as $character) {
            $pattern = self::PATTERNS[strpos(self::ALPHABET, $character)];

            for ($element = 0; $element < 9; $element++) {
                $width = ($pattern & (1 << (8 - $element))) ? 3 : 1;
                if ($element % 2 === 0) {
                    $bars[] = [$offset, $width];
                }
                $offset += $width;
            }

            $offset++;
        }

        return ['bars' => $bars, 'width' => $offset + 9];
    }
}
