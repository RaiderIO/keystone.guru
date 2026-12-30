<?php

use Illuminate\Support\Facades\File;
use Ramsey\Uuid\Uuid;
use Swoole\Http\Server;

$GLOBALS['correlationId'] = Uuid::uuid4()->toString();

/**
 * @return string The current correlationID of the request.
 */
function correlationId(): string
{
    return $GLOBALS['correlationId'];
}

/**
 * Get the initials from a name - at most two letters, so they fit the fixed-size avatar circles
 * they are rendered in.
 */
function initials(string $name): string
{
    // Ensure we're working in UTF‑8
    $name = trim($name);

    if ($name === '') {
        return '';
    }

    $parts = preg_split('/\s+/u', $name) ?: [];

    if (count($parts) > 1) {
        // First character of the first and of the last word (multibyte‑safe)
        $result = mb_substr($parts[0], 0, 1, 'UTF-8') . mb_substr($parts[count($parts) - 1], 0, 1, 'UTF-8');
    } else {
        // Single word: first two characters (multibyte‑safe)
        $result = mb_substr($name, 0, 2, 'UTF-8');
    }

    return mb_strtoupper($result, 'UTF-8');
}

/**
 * @link https://stackoverflow.com/a/10797086
 */
function isValidBase64(string $string): bool
{
    $decoded = base64_decode($string, true);

    return $decoded !== false && base64_encode($decoded) === $string;
}

/**
 * @param  non-empty-string               $delimiter
 * @return array<int, array<int, string>>
 */
function str_getcsv_assoc(
    string $csv_string,
    string $delimiter = ',',
    bool   $skip_empty_lines = true,
    bool   $trim_fields = true,
): array {
    $enc = preg_replace('/(?<!")""/', '!!Q!!', $csv_string);
    $enc = preg_replace_callback(
        '/"(.*?)"/s',
        static fn($field) => urlencode(mb_convert_encoding($field[1], 'UTF-8', 'ISO-8859-1')),
        (string)$enc,
    );
    $lines = preg_split($skip_empty_lines ? ($trim_fields ? '/( *\R)+/s' : '/\R+/s') : '/\R/s', (string)$enc);
    if ($lines === false) {
        throw new RuntimeException('Unable to split the CSV string into lines');
    }

    return array_map(
        static function ($line) use ($delimiter, $trim_fields) {
            $fields = $trim_fields ? array_map(trim(...), explode($delimiter, $line)) : explode($delimiter, $line);

            return array_map(
                static fn($field) => str_replace('!!Q!!', '"', mb_convert_encoding(urldecode($field), 'ISO-8859-1')),
                $fields,
            );
        },
        $lines,
    );
}

if (!function_exists('servedByOctane')) {
    function servedByOctane(): bool
    {
        return isset($_SERVER['LARAVEL_OCTANE']) && ((int)$_SERVER['LARAVEL_OCTANE'] === 1);
    }
}

if (!function_exists('onSwooleServer')) {
    function onSwooleServer(): bool
    {
        return (extension_loaded('swoole') || extension_loaded('openswoole')) && app()->bound(Server::class);
    }
}

function ksgAsset(string $path): string
{
    return sprintf('%s/%s', config('keystoneguru.assets_base_url'), $path);
}

/**
 * Retains functionality of locally compiled assets but also allows for assets to be served from a CDN in non-local environments.
 *
 * @param  string $path
 * @return string
 */
function ksgCompiledAsset(string $path): string
{
    if (app()->environment('local')) {
        return asset($path);
    }

    $revision = trim(File::get(base_path('version')));

    return sprintf('%s/compiled/%s/%s', config('keystoneguru.assets_base_url'), $revision, $path);
}

function ksgAssetImage(string $path = ''): string
{
    return sprintf('%s/%s', config('keystoneguru.images_base_url'), trim($path, '/'));
}

/**
 * Insert an associative array after a specific key (string-keyed arrays).
 * If $afterKey isn't found, the $insert array is appended at the end.
 * For duplicate keys, values from $insert take precedence.
 *
 * @param  array<string, mixed> $array
 * @param  array<string, mixed> $insert
 * @return array<string, mixed>
 */
function array_insert_after(array $array, string $afterKey, array $insert): array
{
    if ($insert === []) {
        return $array;
    }

    $keys = array_keys($array);
    $pos  = array_search($afterKey, $keys, true);

    if ($pos === false) {
        // Append; let $insert override duplicates
        return array_merge(
            array_diff_key($array, $insert),
            $insert,
        );
    }

    $before = array_slice($array, 0, $pos + 1, true);
    $after  = array_slice($array, $pos + 1, null, true);

    // Ensure $insert wins on duplicates by removing overlapping keys first
    $before = array_diff_key($before, $insert);
    $after  = array_diff_key($after, $insert);

    return array_merge($before, $insert, $after);
}

/**
 * Formats a number in a compact human-readable form (6800 -> 6.8K) without requiring ext-intl.
 */
function abbreviateNumber(int $number): string
{
    if ($number >= 1000000) {
        return sprintf('%sM', rtrim(rtrim(number_format($number / 1000000, 1, '.', ''), '0'), '.'));
    }

    if ($number >= 1000) {
        return sprintf('%sK', rtrim(rtrim(number_format($number / 1000, 1, '.', ''), '0'), '.'));
    }

    return (string)$number;
}

/**
 * Cuts plain text to a width, in which a Chinese or Korean character counts double, between two words where it can.
 *
 * Str::limit() can do neither when it has to preserve words: it takes "<20%" for a html tag and drops the text behind it,
 * and cuts a text without spaces back to nothing.
 */
function limitPlainText(string $text, int $width): string
{
    if (mb_strwidth($text) <= $width) {
        return $text;
    }

    $limited       = mb_strimwidth($text, 0, $width);
    $nextCharacter = mb_substr($text, mb_strlen($limited), 1);
    $lastSpace     = mb_strrpos($limited, ' ');

    // No word is this long: the text is in a language that does not put spaces between words
    $maxWordWidth = 40;
    if ($nextCharacter !== ' ' && $lastSpace !== false && mb_strwidth(mb_substr($limited, $lastSpace)) <= $maxWordWidth) {
        $limited = mb_substr($limited, 0, $lastSpace);
    }

    return sprintf('%s...', rtrim($limited));
}
