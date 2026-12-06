<?php

namespace App\Dto\Request\CombatLog\Route;

use App\Dto\Request\RequestDto;
use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Support\Carbon;

/**
 * @OA\Schema(schema="CombatLogRoutePlayerDeath",required={"characterId","classId","specId","itemLevel","diedAt","coord"})
 * @OA\Property(property="characterId",type="integer")
 * @OA\Property(property="classId",type="integer")
 * @OA\Property(property="specId",type="integer")
 * @OA\Property(property="itemLevel",type="number",format="float")
 * @OA\Property(property="diedAt",type="string",format="date-time")
 * @OA\Property(property="coord",type="object",ref="#/components/schemas/CombatLogRouteCoord")
 * @implements Arrayable<string, mixed>
 */
class CombatLogRoutePlayerDeathRequestDto extends RequestDto implements Arrayable
{
    private Carbon $diedAtCarbon;

//    private ?Enemy $resolvedEnemy = null;

    public function __construct(
        public ?int                           $characterId = null,
        public ?int                           $classId = null,
        public ?int                           $specId = null,
        public ?float                         $itemLevel = null,
        public ?string                        $diedAt = null,
        public ?CombatLogRouteCoordRequestDto $coord = null,
    ) {
    }

    public function getDiedAt(): Carbon
    {
        return $this->diedAtCarbon ??
            $this->diedAtCarbon = $this->parseDateTime(CombatLogRouteRequestDto::DATE_TIME_FORMAT, $this->diedAt, 'diedAt');
    }

    public function getCoord(): CombatLogRouteCoordRequestDto
    {
        return $this->requireValue($this->coord, 'coord');
    }
}
