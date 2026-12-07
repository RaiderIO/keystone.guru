<?php

namespace App\Dto\Request\CombatLog\Route;

/**
 * This class is used when Raider.io sends combat log info to our API, we then push it through ARC and this correction class
 * is used to give info back about its original coordinate AND the corrected coordinate:
 *
 * {
 *     "npcId": 190342,
 *     "spawnUid": "00023C8AAD",
 *     "engagedAt": "2023-07-22T19:04:45.134+00:00",
 *     "diedAt": "2023-07-22T19:05:08.545+00:00",
 *     "coord": {
 *         "x": -184.38,
 *         "y": -17.76,
 *         "uiMapId": 2082
 *     },
 *     "coordEnemy": {
 *         "x": -187.4,
 *         "y": -27.2,
 *         "uiMapId": 2082
 *     }
 * }
 *
 * @OA\Schema(schema="CombatLogRouteNpcCorrection")
 * @OA\Property(property="npcId",type="integer")
 * @OA\Property(property="spawnUid",type="string")
 * @OA\Property(property="engagedAt",type="string",format="date-time")
 * @OA\Property(property="diedAt",type="string",format="date-time")
 * @OA\Property(property="coord",type="object",ref="#/components/schemas/CombatLogRouteCoord")
 * @OA\Property(property="coordEnemy",type="object",ref="#/components/schemas/CombatLogRouteCoord")
 * @OA\Property(property="gridCoord",type="object",ref="#/components/schemas/CombatLogRouteCoord")
 * @OA\Property(property="gridCoordEnemy",type="object",ref="#/components/schemas/CombatLogRouteCoord")
 */
class CombatLogRouteNpcCorrectionRequestDto extends CombatLogRouteNpcRequestDto
{
    public function __construct(
        ?int                                  $npcId = null,
        ?string                               $spawnUid = null,
        ?string                               $engagedAt = null,
        ?string                               $diedAt = null,
        ?CombatLogRouteCoordRequestDto        $coord = null,
        public ?CombatLogRouteCoordRequestDto $coordEnemy = null,
        public ?CombatLogRouteCoordRequestDto $gridCoord = null,
        public ?CombatLogRouteCoordRequestDto $gridCoordEnemy = null,
    ) {
        parent::__construct(
            $npcId,
            $spawnUid,
            $engagedAt,
            $diedAt,
            $coord,
        );
    }

    public function getCoordEnemy(): CombatLogRouteCoordRequestDto
    {
        return $this->requireValue($this->coordEnemy, 'coordEnemy');
    }

    public function getGridCoord(): CombatLogRouteCoordRequestDto
    {
        return $this->requireValue($this->gridCoord, 'gridCoord');
    }

    public function getGridCoordEnemy(): CombatLogRouteCoordRequestDto
    {
        return $this->requireValue($this->gridCoordEnemy, 'gridCoordEnemy');
    }
}
