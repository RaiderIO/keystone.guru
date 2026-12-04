<?php

namespace App\Dto\Request\CombatLog\Route;

use App\Dto\Request\RequestDto;
use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Support\Carbon;

/**
 * @OA\Schema(schema="CombatLogRouteChallengeMode",required={"start","end","success","durationMs","timerFraction","challengeModeId","level","affixes"})
 * @OA\Property(property="start",type="string",format="date-time")
 * @OA\Property(property="end",type="string",format="date-time")
 * @OA\Property(property="success",type="boolean",nullable=true)
 * @OA\Property(property="durationMs",type="integer")
 * @OA\Property(property="parTimeMs",type="integer")
 * @OA\Property(property="timerFraction",type="number",format="float")
 * @OA\Property(property="challengeModeId",type="integer")
 * @OA\Property(property="level",type="integer")
 * @OA\Property(property="numDeaths",type="integer")
 * @OA\Property(property="affixes",type="array", @OA\Items(type="integer"), nullable=true)
 * @implements Arrayable<string, mixed>
 */
class CombatLogRouteChallengeModeRequestDto extends RequestDto implements Arrayable
{
    /**
     * @param array<int>|null $affixes
     */
    public function __construct(
        public ?string $start = null,
        public ?string $end = null,
        public ?bool   $success = null,
        public ?int    $durationMs = null,
        public ?int    $parTimeMs = null,
        public ?float  $timerFraction = null,
        public ?int    $challengeModeId = null,
        public ?int    $level = null,
        public ?int    $numDeaths = null,
        public ?array  $affixes = null,
    ) {
    }

    public function getStartCarbon(): Carbon
    {
        return $this->parseDateTime(CombatLogRouteRequestDto::DATE_TIME_FORMAT, $this->start, 'start');
    }

    public function getEndCarbon(): Carbon
    {
        return $this->parseDateTime(CombatLogRouteRequestDto::DATE_TIME_FORMAT, $this->end, 'end');
    }

    public function getChallengeModeId(): int
    {
        return $this->requireValue($this->challengeModeId, 'challengeModeId');
    }
}
