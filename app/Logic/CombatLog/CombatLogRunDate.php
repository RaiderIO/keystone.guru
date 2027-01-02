<?php

namespace App\Logic\CombatLog;

use Illuminate\Support\Carbon;

/**
 * When a combat log says its run was played, read from the timestamp that starts every line. Only a timestamp that
 * carries a year counts: older clients write `m/d H:i:s.v`, which the parser completes with the current year.
 */
final class CombatLogRunDate
{
    /** Every combat log line is timestamped; the limit only bounds a file that is not a combat log */
    private const int MAX_LINES_READ = 50;

    private const string DATED_LINE_PATTERN = '/^(\d{1,2})\/(\d{1,2})\/(\d{4}) (\d{1,2}):(\d{2}):(\d{2})/';

    /**
     * The trailing UTC offset of the timestamp is ignored: a few hours do not move a run across a season's window.
     */
    public static function fromLine(string $line): ?Carbon
    {
        if (!preg_match(self::DATED_LINE_PATTERN, ltrim($line, "\u{FEFF} \t"), $matches)) {
            return null;
        }

        [, $month, $day, $year, $hour, $minute, $second] = array_map(intval(...), $matches);
        if (!checkdate($month, $day, $year) || $hour > 23 || $minute > 59 || $second > 59) {
            return null;
        }

        return Carbon::create($year, $month, $day, $hour, $minute, $second, 'UTC');
    }

    public static function fromFile(string $filePath): ?Carbon
    {
        $handle = @fopen($filePath, 'rb');
        if ($handle === false) {
            return null;
        }

        try {
            for ($lineNr = 0; $lineNr < self::MAX_LINES_READ && ($line = fgets($handle)) !== false; $lineNr++) {
                $result = self::fromLine($line);
                if ($result !== null) {
                    return $result;
                }
            }
        } finally {
            fclose($handle);
        }

        return null;
    }
}
