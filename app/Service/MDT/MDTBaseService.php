<?php

namespace App\Service\MDT;

use App\Logic\MDT\Exception\CliWeakaurasParserNotFoundException;
use App\Logic\MDT\Exception\LegacyMDTDecodeException;
use App\Logic\MDT\Exception\MDT2DecodeException;
use App\Logic\MDT\Exception\MDTStringPasteDefectException;
use App\Logic\MDT\Exception\MDTStringPastedTwiceException;
use App\Logic\MDT\Exception\MDTStringTruncatedException;
use App\Logic\MDT\IO\MDTPasteDefect;
use App\Logic\MDT\IO\MDTStringFormat;
use App\Service\MDT\Logging\MDTBaseServiceLoggingInterface;
use Illuminate\Support\Facades\File;
use Lua;
use Throwable;

abstract class MDTBaseService
{
    public function __construct(private readonly MDTBaseServiceLoggingInterface $log)
    {
    }

    /**
     * Gets a Lua instance and load all the required files in it.
     */
    protected function getLua(): Lua
    {
        $lua = new Lua();

        // Load libraries (yeah can do this with ->library function as well)
        $lua->eval(File::get(base_path('app/Logic/MDT/Lua/LibStub.lua')));
        $lua->eval(File::get(base_path('app/Logic/MDT/Lua/LibCompress.lua')));
        $lua->eval(File::get(base_path('app/Logic/MDT/Lua/LibDeflate.lua')));
        $lua->eval(File::get(base_path('app/Logic/MDT/Lua/AceSerializer.lua')));
        $lua->eval(File::get(base_path('app/Logic/MDT/Lua/MDTTransmission.lua')));

        return $lua;
    }

    /**
     * @param  array<string, mixed>                $contents
     * @param  MDTStringFormat                     $format   Which MDT export-string format to encode into. Defaults to
     *                                                       the legacy format until MDT drops legacy import support with
     *                                                       WoW 12.2.
     * @throws CliWeakaurasParserNotFoundException
     * @throws Throwable
     */
    protected function encode(array $contents, MDTStringFormat $format = MDTStringFormat::Legacy): string
    {
        return $format->codec()->encode($contents);
    }

    /**
     * @return array<int|string, mixed>|null       Null if the string could not be decoded
     * @throws CliWeakaurasParserNotFoundException
     * @throws MDTStringPasteDefectException       When the string looks like a real export that was truncated or pasted twice
     */
    protected function decode(string $string): ?array
    {
        try {
            return MDTStringFormat::detect($string)->codec()->decode($string);
        } catch (CliWeakaurasParserNotFoundException $cliWeakaurasParserNotFoundException) {
            throw $cliWeakaurasParserNotFoundException;
        } catch (Throwable $throwable) {
            $this->handleDecodeFailure($string, $throwable);

            return null;
        }
    }

    /**
     * Whether the string plausibly claims to be an MDT export string at all, and whether the codec itself
     * rejected it, decide whether a decode failure is worth alerting on - see the logging methods for the
     * reasoning behind each level.
     *
     * @throws MDTStringPasteDefectException When the string looks like a real export that was truncated or pasted twice
     */
    private function handleDecodeFailure(string $string, Throwable $throwable): void
    {
        // Truncated: the input is unvalidated user input of arbitrary size.
        $truncatedString = substr($string, 0, 2048);

        if (!MDTStringFormat::isValid($string)) {
            $this->log->decodeInvalidStringFailed($truncatedString, $throwable::class, $throwable->getMessage());
        } elseif (!($throwable instanceof MDT2DecodeException) && !($throwable instanceof LegacyMDTDecodeException)) {
            $this->log->decodeUnexpectedExceptionFailed($truncatedString, $throwable::class, $throwable->getMessage());
        } elseif (($pasteDefect = MDTPasteDefect::detect($string)) !== null) {
            $this->log->decodePasteDefectFailed($truncatedString, $throwable::class, $throwable->getMessage(), $pasteDefect->value);

            throw match ($pasteDefect) {
                MDTPasteDefect::Truncated   => new MDTStringTruncatedException(),
                MDTPasteDefect::PastedTwice => new MDTStringPastedTwiceException(),
            };
        } else {
            $this->log->decodeFailed($truncatedString, $throwable::class, $throwable->getMessage());
        }
    }
}
