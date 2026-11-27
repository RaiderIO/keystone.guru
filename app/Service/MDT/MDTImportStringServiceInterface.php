<?php

namespace App\Service\MDT;

use App\Logic\MDT\Exception\CliWeakaurasParserNotFoundException;
use App\Logic\MDT\Exception\ImportError;
use App\Logic\MDT\Exception\ImportWarning;
use App\Logic\MDT\Exception\InvalidMDTDungeonException;
use App\Logic\MDT\Exception\InvalidMDTStringException;
use App\Logic\MDT\Exception\MDTStringParseException;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\GameServerRegion;
use App\Models\GameVersion\GameVersion;
use App\Models\User;
use App\Service\MDT\Models\ImportStringDetails;
use Illuminate\Support\Collection;

interface MDTImportStringServiceInterface
{
    /**
     * @return array<int|string, mixed>|null
     */
    public function getDecoded(): ?array;

    /**
     * @param  Collection<int, ImportWarning>      $warnings
     * @param  Collection<int, ImportError>        $errors
     * @throws InvalidMDTDungeonException
     * @throws InvalidMDTStringException
     * @throws MDTStringParseException
     * @param  GameServerRegion|null               $region      The region whose current affix group counts; null for the default region.
     * @param  GameVersion|null                    $gameVersion The game version whose mapping the string is read against; null for the default.
     * @throws CliWeakaurasParserNotFoundException
     */
    public function getDetails(
        Collection        $warnings,
        Collection        $errors,
        ?GameServerRegion $region = null,
        ?GameVersion      $gameVersion = null,
    ): ImportStringDetails;

    /**
     * @param Collection<int, ImportWarning> $warnings
     * @param Collection<int, ImportError>   $errors
     * @param GameServerRegion|null          $region      The region whose current affix group counts; null for the default region.
     * @param GameVersion|null               $gameVersion The game version whose mapping the route is built on; null for the default.
     */
    public function getDungeonRoute(
        Collection        $warnings,
        Collection        $errors,
        bool              $sandbox = false,
        bool              $save = false,
        bool              $assignNotesToPulls = true,
        bool              $importAsThisWeek = false,
        ?User             $user = null,
        ?GameServerRegion $region = null,
        ?GameVersion      $gameVersion = null,
    ): DungeonRoute;

    public function setEncodedString(string $encodedString): self;
}
