<?php

namespace App\Service\Telemetry\Dtos;

use Illuminate\Support\Carbon;

/**
 * The most recent data point of one (measurement, name, tag) combination within a time range.
 */
final readonly class TelemetryLatestValue
{
    public function __construct(
        public string  $measurement,
        public string  $name,
        public ?string $tag,
        public float   $value,
        public Carbon  $recordedAt,
    ) {
    }

    public function getKey(): string
    {
        return self::createKey($this->measurement, $this->name, $this->tag);
    }

    public static function createKey(string $measurement, string $name, ?string $tag): string
    {
        return sprintf('%s|%s|%s', $measurement, $name, $tag ?? '');
    }
}
