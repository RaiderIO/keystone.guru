<?php

namespace App\Logic\MDT\IO;

/**
 * A recognisable way in which a user's paste of a real `!~MDT2~` export got mangled between MDT and the
 * import box. detect() is only consulted after MDT2Codec failed to decode the string, so a defect it
 * reports never applies to a string that imports.
 */
enum MDTPasteDefect: string
{
    case Truncated   = 'truncated';
    case PastedTwice = 'pasted_twice';

    /**
     * Mirrors MDT2Codec's own decompression cap, so inspecting a crafted payload costs no more than
     * decoding it would have.
     */
    private const MAX_INFLATED_BYTES = 1048576;

    /**
     * Raw DEFLATE input fed to zlib per call: bounds the output of a single inflate_add() call, so the cap
     * above is checked before a crafted payload can blow far past it.
     */
    private const INFLATE_CHUNK_BYTES = 1024;

    /**
     * CBOR major type of a map, the root item of every MDT preset.
     */
    private const CBOR_MAJOR_TYPE_MAP = 5;

    /**
     * @param string $string An MDT2 export string MDT2Codec::decode() could not decode
     */
    public static function detect(string $string): ?self
    {
        $string = trim($string);

        if (!str_starts_with($string, MDT2Codec::PREFIX)) {
            return null;
        }

        if (self::containsMultipleExports($string)) {
            return self::PastedTwice;
        }

        return self::isTruncatedDeflateStream(substr($string, strlen(MDT2Codec::PREFIX))) ? self::Truncated : null;
    }

    /**
     * Unlike detect(), also true for a string MDT2Codec decodes by recovering its first export.
     *
     * @param string $string A (potential) MDT export string, e.g. pasted user input
     */
    public static function containsMultipleExports(string $string): bool
    {
        // `!` and `~` fall outside the Base64 alphabet, so a second prefix can only be a second export
        return substr_count($string, MDT2Codec::PREFIX) > 1;
    }

    /**
     * True when the payload is a raw DEFLATE stream that inflates without error into the start of a CBOR
     * map, yet never reaches the stream's end marker - what a real export cut short looks like. Garbage
     * either fails to inflate or does not start with a map header; a payload cut within its first few
     * dozen characters has not inflated any bytes yet and is not recognised either.
     */
    private static function isTruncatedDeflateStream(string $payload): bool
    {
        // A trailing partial Base64 quantum is the cut itself; the complete quanta before it still decode
        $binary = base64_decode(substr($payload, 0, strlen($payload) - strlen($payload) % 4), true);
        if ($binary === false || $binary === '') {
            return false;
        }

        $context = inflate_init(ZLIB_ENCODING_RAW);
        if ($context === false) {
            return false;
        }

        $inflated = '';
        foreach (str_split($binary, self::INFLATE_CHUNK_BYTES) as $chunk) {
            $output = @inflate_add($context, $chunk, ZLIB_SYNC_FLUSH);
            if ($output === false) {
                return false;
            }

            $inflated .= $output;
            if (strlen($inflated) > self::MAX_INFLATED_BYTES || inflate_get_status($context) === ZLIB_STREAM_END) {
                return false;
            }
        }

        return $inflated !== '' && (ord($inflated[0]) >> 5) === self::CBOR_MAJOR_TYPE_MAP;
    }
}
