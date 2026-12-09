<?php

namespace App\Logic\CombatLog\CombatEvents\Suffixes;

use App\Logic\CombatLog\CombatEvents\Interfaces\HasParameters;
use Override;

/**
 * Suffix fields: amount, powerType, extraAmount, maxPower (https://warcraft.wiki.gg/wiki/COMBAT_LOG_EVENT)
 */
class Drain extends Leech
{
    private ?int $maxPower = null;

    /**
     * Null when the line has no maxPower field.
     */
    public function getMaxPower(): ?int
    {
        return $this->maxPower;
    }

    #[Override]
    public function setParameters(array $parameters): HasParameters
    {
        parent::setParameters($parameters);

        if (isset($parameters[3])) {
            $this->maxPower = (int)$parameters[3];
        }

        return $this;
    }

    #[Override]
    public function getOptionalParameterCount(): int
    {
        return 1;
    }

    #[Override]
    public function getParameterCount(): int
    {
        return 4;
    }
}
