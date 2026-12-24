<?php

namespace Tests\Unit\App\Logging;

use App\Logging\Attributes\StripSecret;

class TestableStripSecretLogging extends TestableStructuredLogging
{
    /**
     * @param string|array<array-key, mixed>|null $marked
     */
    public function somethingHappened(string $level, #[StripSecret] string|array|null $marked, string $unmarked): void
    {
        $this->{$level}(__METHOD__, get_defined_vars());
    }

    public function jobStart(#[StripSecret] string $marked, string $unmarked): void
    {
        $this->start(__METHOD__, get_defined_vars());
    }

    public function jobEnd(#[StripSecret] string $markedResult): void
    {
        $this->end(__METHOD__, get_defined_vars());
    }
}
