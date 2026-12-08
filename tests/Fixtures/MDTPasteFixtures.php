<?php

namespace Tests\Fixtures;

use App\Logic\MDT\IO\MDT2Codec;

/**
 * Mangled pastes of a real MDT2 export, built from the Mists of Tirna Scithe fixture the MDT2 import tests
 * already use.
 */
class MDTPasteFixtures
{
    private const MDT2_FIXTURE = __DIR__ . '/../Feature/App/Service/MDT/Fixtures/mdt_import_v507_mistsoftirnescithe_mdt2.txt';

    private const MDT2_PASTED_TWICE_FIXTURE = __DIR__ . '/../Feature/App/Service/MDT/Fixtures/mdt_import_mdt2_pasted_twice_kingsrest.txt';

    public static function validMdt2String(): string
    {
        return trim((string)file_get_contents(self::MDT2_FIXTURE));
    }

    /**
     * @param int $payloadLength How many Base64 characters after the prefix to keep; negative counts from the end
     */
    public static function truncatedMdt2String(int $payloadLength): string
    {
        $payload = substr(self::validMdt2String(), strlen(MDT2Codec::PREFIX));

        return sprintf('%s%s', MDT2Codec::PREFIX, substr($payload, 0, $payloadLength));
    }

    /**
     * The whole export pasted into the middle of itself, past the point where the first copy still inflates.
     */
    public static function mdt2StringPastedIntoItself(): string
    {
        $validString = self::validMdt2String();

        return sprintf('%s%s%s', substr($validString, 0, 901), $validString, substr($validString, 901));
    }

    /**
     * The whole export pasted twice in a row, which MDT2Codec recovers from by decoding the first copy.
     */
    public static function mdt2StringPastedTwiceInARow(): string
    {
        return sprintf('%s%s', self::validMdt2String(), self::validMdt2String());
    }

    /**
     * A King's Rest export pasted twice in a row, as a user pasted it into the import box on staging.
     */
    public static function reportedMdt2StringPastedTwiceInARow(): string
    {
        return trim((string)file_get_contents(self::MDT2_PASTED_TWICE_FIXTURE));
    }

    /**
     * Carries the MDT2 prefix and valid Base64, but the payload is not a DEFLATE stream.
     */
    public static function mdt2StringWithGarbagePayload(): string
    {
        return sprintf('%s%s', MDT2Codec::PREFIX, base64_encode('this is not a deflate stream'));
    }
}
