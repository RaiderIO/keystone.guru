<?php

namespace App\Logic\Utils;

class Utf8
{
    /**
     * Replaces every maximal invalid UTF-8 subsequence with U+FFFD, as Rust's String::from_utf8_lossy does. Applied
     * once to each combat log line where it is read, as rust/ingest does, so every extractor and collector receives
     * valid UTF-8 that matches rust/ingest and fits a utf8mb4 column.
     */
    public static function toValidUtf8(string $value): string
    {
        if (mb_check_encoding($value, 'UTF-8')) {
            return $value;
        }

        $substituteCharacter = mb_substitute_character();
        mb_substitute_character(0xFFFD);

        try {
            return mb_scrub($value, 'UTF-8');
        } finally {
            mb_substitute_character($substituteCharacter);
        }
    }
}
