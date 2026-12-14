<?php

namespace App\Service\Telemetry\Dtos;

/**
 * The median duration of one scheduled command's successful runs over a time range.
 */
final readonly class SchedulerCommandRunMedian
{
    /**
     * @param float|null $medianMs Null when there were no runs in the range
     */
    public function __construct(
        public int    $runs,
        public ?float $medianMs,
    ) {
    }

    /**
     * @return array{runs: int, medianMs: float|null}
     */
    public function toArray(): array
    {
        return [
            'runs'     => $this->runs,
            'medianMs' => $this->medianMs,
        ];
    }

    /**
     * @param array{runs: int, medianMs: float|null} $data
     */
    public static function fromArray(array $data): self
    {
        return new self($data['runs'], $data['medianMs']);
    }
}
