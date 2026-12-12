<?php

namespace App\Service\Wowhead\Exceptions;

use App\Exceptions\Interfaces\ConvertsToHttpExceptionInterface;
use Exception;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * The Wowhead page that was posted carries no data for the spell or NPC it is about.
 */
class WowheadPageDataNotFoundException extends Exception implements ConvertsToHttpExceptionInterface
{
    public function toHttpException(): HttpException
    {
        return new HttpException(Response::HTTP_UNPROCESSABLE_ENTITY, $this->getMessage(), $this);
    }

    public static function forSpell(int $spellId): self
    {
        return new self(sprintf('Unable to find data for spell %d on the page', $spellId));
    }

    public static function forNpc(int $npcId): self
    {
        return new self(sprintf('Unable to find data for npc %d on the page', $npcId));
    }
}
