<?php

namespace App\Logic\CombatLog\CombatEvents\Suffixes;

use App\Logic\CombatLog\CombatEvents\Interfaces\HasParameters;
use Override;

/**
 * Suffix fields: amount, powerType, extraAmount (https://warcraft.wiki.gg/wiki/COMBAT_LOG_EVENT)
 */
class Leech extends Suffix
{
    private int $amount;

    private int $powerType;

    private int $extraAmount;

    public function getAmount(): int
    {
        return $this->amount;
    }

    public function getPowerType(): int
    {
        return $this->powerType;
    }

    public function getExtraAmount(): int
    {
        return $this->extraAmount;
    }

    /**
     * @return HasParameters|$this
     */
    #[Override]
    public function setParameters(array $parameters): HasParameters
    {
        parent::setParameters($parameters);

        $this->amount      = (int)$parameters[0];
        $this->powerType   = (int)$parameters[1];
        $this->extraAmount = (int)$parameters[2];

        return $this;
    }

    public function getOptionalParameterCount(): int
    {
        return 1;
    }

    public function getParameterCount(): int
    {
        return 4;
    }
}
