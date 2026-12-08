<?php

namespace App\Service\Translation\Dtos;

final readonly class TranslationProgress
{
    public function __construct(
        /** English strings that can be translated. */
        public int $total,
        /** Strings a person translated. */
        public int $human,
        /** Strings only the locale's AI sibling translated. */
        public int $aiOnly,
    ) {
    }

    public function add(TranslationProgress $other): TranslationProgress
    {
        return new TranslationProgress(
            $this->total + $other->total,
            $this->human + $other->human,
            $this->aiOnly + $other->aiOnly,
        );
    }

    public function humanPercentage(): int
    {
        return $this->percentageOf($this->human);
    }

    public function aiOnlyPercentage(): int
    {
        return $this->percentageOf($this->aiOnly);
    }

    /**
     * Rounded down, so a locale or group only shows 100% when every string is done.
     */
    private function percentageOf(int $count): int
    {
        return $this->total === 0 ? 0 : intdiv($count * 100, $this->total);
    }
}
