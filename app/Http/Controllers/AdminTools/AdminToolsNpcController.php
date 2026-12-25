<?php

namespace App\Http\Controllers\AdminTools;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Traits\ChangesMapping;
use App\Logic\Spell\DuplicateSpells\DuplicateSpellGroup;
use App\Logic\Spell\DuplicateSpells\MissingSpell;
use App\Models\Dungeon;
use App\Models\Npc\NpcAggressiveness;
use App\Models\Npc\NpcClassification;
use App\Models\Npc\NpcType;
use App\Repositories\Interfaces\DungeonRepositoryInterface;
use App\Repositories\Interfaces\Npc\NpcDungeonRepositoryInterface;
use App\Repositories\Interfaces\Npc\NpcRepositoryInterface;
use App\Repositories\Interfaces\SpellRepositoryInterface;
use App\Service\Mapping\MappingExportServiceInterface;
use App\Service\Spell\DuplicateSpellServiceInterface;
use Exception;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

class AdminToolsNpcController extends Controller
{
    use ChangesMapping;

    public function npcimport(): View
    {
        return view('admin.tools.npc.import');
    }

    public function npcimportsubmit(
        Request                       $request,
        DungeonRepositoryInterface    $dungeonRepository,
        NpcRepositoryInterface        $npcRepository,
        NpcDungeonRepositoryInterface $npcDungeonRepository,
    ): void {
        $importString = $request->get('import_string');

        // Correct the string since wowhead sucks
        $importString = str_replace('[Listview.extraCols.popularity]', '["Listview.extraCols.popularity"]', (string)$importString);

        $decoded = json_decode($importString, true);

        $log = [];

        // Wowhead type => keystone.guru type
        $npcTypeMapping = [
            15 => NpcType::ABERRATION,
            1  => NpcType::BEAST,
            8  => NpcType::CRITTER,
            3  => NpcType::DEMON,
            2  => NpcType::DRAGONKIN,
            4  => NpcType::ELEMENTAL,
            5  => NpcType::GIANT,
            7  => NpcType::HUMANOID,
            9  => NpcType::MECHANICAL,
            6  => NpcType::UNDEAD,
            10 => NpcType::UNCATEGORIZED,
            // 12 => NpcType::BATTLE_PET,
        ];

        $aggressivenessMapping = [
            -1 => NpcAggressiveness::Aggressive,
            0  => NpcAggressiveness::Neutral,
            1  => NpcAggressiveness::Friendly,
        ];

        $classificationMapping = [
            0 => NpcClassification::ALL[NpcClassification::NPC_CLASSIFICATION_NORMAL],
            1 => NpcClassification::ALL[NpcClassification::NPC_CLASSIFICATION_NORMAL],
            2 => NpcClassification::ALL[NpcClassification::NPC_CLASSIFICATION_ELITE],
            3 => NpcClassification::ALL[NpcClassification::NPC_CLASSIFICATION_BOSS],
            4 => NpcClassification::ALL[NpcClassification::NPC_CLASSIFICATION_RARE],
        ];

        try {
            foreach ($decoded['data'] as $npcData) {
                $npcCandidate = $npcRepository->findOrNew($npcData['id']);

                $beforeModel = $npcCandidate->exists ? clone $npcCandidate : null;

                /** @var Dungeon $dungeon */
                $dungeons = $dungeonRepository->getByZoneIds($npcData['location']);
                if ($dungeons->isEmpty()) {
                    $log[] = sprintf('*** Unable to find dungeon(s) with zone_id(s) %s; npc %s (%s) NOT added; needs manual work', implode(', ', $npcData['location']), $npcData['id'], $npcData['name']);

                    continue;
                }

                if (!isset($npcTypeMapping[$npcData['type']])) {
                    $log[] = sprintf('*** Unable to find npc type %s; npc %s (%s) NOT added; needs manual work', $npcData['type'], $npcData['id'], $npcData['name']);

                    continue;
                }

                $npcCandidate->id                = $npcData['id'];
                $npcCandidate->classification_id = $classificationMapping[($npcData['classification'] ?? 0) + ($npcData['boss'] ?? 0) + 1];
                // Bosses
                if ($npcCandidate->classification_id >= NpcClassification::ALL[NpcClassification::NPC_CLASSIFICATION_BOSS]) {
                    $npcCandidate->dangerous = true;
                }

                $npcCandidate->npc_type_id = $npcTypeMapping[(int)$npcData['type']];
                // This will be converted to a translation with localization:exportnpcnames!
                $npcCandidate->name = $npcData['name'];

                $npcCandidate->aggressiveness = isset($npcData['react']) && is_array($npcData['react']) ? $aggressivenessMapping[$npcData['react'][0] ?? -1] : NpcAggressiveness::Aggressive;

                $existed = $npcCandidate->exists;
                if ($npcCandidate->save()) {
                    foreach ($dungeons as $dungeon) {
                        $npcDungeonRepository->firstOrCreateLink($npcCandidate->id, $dungeon->id);

                        if ($existed) {
                            $log[] = sprintf('Updated NPC %s (%s) in %s', $npcData['id'], $npcData['name'], __($dungeon->name));
                        } else {
                            // Now create new enemy forces. Default to 0
                            $npcCandidate->createNpcEnemyForcesForExistingMappingVersions();

                            $log[] = sprintf('Inserted NPC %s (%s) in %s', $npcData['id'], $npcData['name'], __($dungeon->name));
                        }
                    }
                } else {
                    $log[] = sprintf('*** Error saving NPC %s (%s)', $npcData['id'], $npcData['name']);
                }

                // Changed the mapping; so make sure we synchronize it
                $this->mappingChanged($beforeModel, $npcCandidate);
            }

            // Cannot do this automatically due to permission issues
            $log[] = '';
            $log[] = 'You can now run php artisan localization:exportnpcnames to export the NPC names to the localization files.';
            $log[] = 'You can now run php artisan localization:importnpcnames to convert the NPC names to translation keys in the database.';
        } catch (Exception $exception) {
            dump($exception);
        } finally {
            dump($log);
        }
    }

    public function manageSpellVisibility(
        Request                  $request,
        NpcRepositoryInterface   $npcRepository,
        SpellRepositoryInterface $spellRepository,
        ?Dungeon                 $dungeon = null,
    ): View {
        return view('admin.tools.npc.managespellvisibility', [
            'npcs'    => $npcRepository->paginateWithSpells($dungeon, 50),
            'spells'  => $spellRepository->getAllWithGameVersionKeyedById($dungeon),
            'dungeon' => $dungeon,
        ]);
    }

    public function manageSpellVisibilitySubmit(Request $request, DungeonRepositoryInterface $dungeonRepository): RedirectResponse
    {
        $dungeonId = (int)$request->get('dungeon_id');
        $dungeon   = null;
        if ($dungeonId !== -1) {
            $dungeon = $dungeonRepository->findOrFail($dungeonId);
        }

        return redirect()->route('admin.tools.npc.managespellvisibility', ['dungeon' => $dungeon]);
    }

    public function duplicateSpells(NpcRepositoryInterface $npcRepository, DuplicateSpellServiceInterface $duplicateSpellService): View
    {
        $groups     = $duplicateSpellService->getGroups();
        $candidates = $groups->filter(static fn(DuplicateSpellGroup $group): bool => $group->isCandidate())
            // The easiest choices first; sortBy() keeps the order by name within each half
            ->sortBy(static fn(DuplicateSpellGroup $group): int => $group->suggestion?->differsInCombatLogFlagsOnly() ? 0 : 1)
            ->values();
        $missing    = $duplicateSpellService->getMissing();
        $npcIds     = $candidates
            ->flatMap(static fn(DuplicateSpellGroup $group): array => array_merge(...$group->npcIdsBySpellId))
            ->merge($missing->flatMap(static fn(MissingSpell $missingSpell): array => $missingSpell->npcIds))
            ->unique();

        return view('admin.tools.npc.duplicatespells', [
            'candidates'   => $candidates,
            'missing'      => $missing,
            'npcNamesById' => $npcRepository->getNamesById($npcIds->values()),
            'numToHide'    => $groups->sum(static fn(DuplicateSpellGroup $group): int => count($group->keptIdByHiddenId)),
        ]);
    }

    public function npcsShowMissingDisplayId(NpcRepositoryInterface $npcRepository): View
    {
        return view('admin.tools.npc.showmissingdisplayid', [
            'npcs' => $npcRepository->getWithoutDisplayId(),
        ]);
    }

    public function npcsSaveToSeeder(MappingExportServiceInterface $mappingExportService): Response
    {
        return response(json_encode($mappingExportService->serializeNpcs(), JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR), 200, [
            'Content-Type'        => 'application/json',
            'Content-Disposition' => 'attachment; filename="npcs.json"',
        ]);
    }
}
