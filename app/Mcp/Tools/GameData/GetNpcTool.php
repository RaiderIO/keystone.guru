<?php

namespace App\Mcp\Tools\GameData;

use App\Mcp\Exceptions\McpToolException;
use App\Mcp\Support\NpcFormatter;
use App\Mcp\Support\NpcWorthFormatter;
use App\Mcp\Support\SpellFormatter;
use App\Mcp\Tools\McpTool;
use App\Models\Affix;
use App\Models\GameVersion\GameVersion;
use App\Models\Patreon\PatreonBenefit;
use App\Models\Spell\Spell;
use App\Models\User;
use App\Repositories\Interfaces\DungeonRepositoryInterface;
use App\Repositories\Interfaces\DungeonRoute\DungeonRouteRepositoryInterface;
use App\Repositories\Interfaces\Npc\NpcEnemyForcesRepositoryInterface;
use App\Repositories\Interfaces\Npc\NpcRepositoryInterface;
use App\Service\User\ApiTokenScope;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Validation\Rule;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Description(<<<'TEXT'
    Returns one NPC by id: name, classification, type, level, base health and combat flags. Give the dungeon for its
    enemy forces there, and a key level (with affix keys) for its scaled health. For users with the NPC Compendium
    Patreon benefit it also returns the NPC's characteristics (e.g. stunnable, incorporeal) and the spells it has been
    seen casting (name, description, school, dispel type, mechanic, cast time and duration in milliseconds;
    hidden_on_map marks spells the site does not show on the map for any NPC, hidden_for_npc the ones it does not
    show for this NPC because another of its spells shares the name). Given the dungeon, it also returns the NPC's
    worth there.
    TEXT . "\n" . NpcWorthFormatter::DESCRIPTION)]
#[IsReadOnly]
#[IsIdempotent]
class GetNpcTool extends McpTool
{
    protected string $name = 'get_npc';

    public function __construct(
        private readonly NpcFormatter                      $npcFormatter,
        private readonly SpellFormatter                    $spellFormatter,
        private readonly NpcRepositoryInterface            $npcRepository,
        private readonly NpcEnemyForcesRepositoryInterface $npcEnemyForcesRepository,
        private readonly NpcWorthFormatter                 $npcWorthFormatter,
        DungeonRouteRepositoryInterface                    $dungeonRouteRepository,
        DungeonRepositoryInterface                         $dungeonRepository,
    ) {
        parent::__construct($dungeonRouteRepository, $dungeonRepository);
    }

    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'npc_id'    => $schema->integer()->description('The NPC id, from get_dungeon_packs or list_dungeon_npcs.')->required(),
            'dungeon'   => $schema->string()->description('The dungeon key or slug, for the NPC\'s enemy forces there.'),
            'key_level' => $schema->integer()->min(1)->max(40)->description('The keystone level to scale health to.'),
            'affixes'   => $schema->array()->items($schema->string())->description('Affix keys the key runs with, e.g. Fortified or Tyrannical.'),
        ];
    }

    protected function requiredScope(): ApiTokenScope
    {
        return ApiTokenScope::RoutesRead;
    }

    protected function run(Request $request, User $user): Response|ResponseFactory
    {
        $validated = $request->validate([
            'npc_id'    => ['required', 'integer'],
            'dungeon'   => ['nullable', 'string', 'max:255'],
            'key_level' => ['nullable', 'integer', 'min:1', 'max:40'],
            'affixes'   => ['nullable', 'array', 'max:10'],
            'affixes.*' => ['string', Rule::exists(Affix::class, 'key')],
        ]);

        $includeCompendiumData = $user->hasPatreonBenefit(PatreonBenefit::NPC_COMPENDIUM_MCP);

        $npc = $this->npcRepository->findWithRelations($validated['npc_id'], NpcFormatter::getRelations($includeCompendiumData));
        if ($npc === null) {
            throw new McpToolException(__('mcp.error.npc_not_found', ['npc' => $validated['npc_id']]));
        }

        $gameVersion    = GameVersion::getUserOrDefaultGameVersion($user);
        $npcEnemyForces = null;
        $worth          = null;
        if (isset($validated['dungeon'])) {
            $dungeon        = $this->findActiveDungeon($validated['dungeon']);
            $mappingVersion = $dungeon->getCurrentMappingVersion(null, $user);
            if ($mappingVersion !== null) {
                $gameVersion    = $mappingVersion->gameVersion;
                $npcEnemyForces = $this->npcEnemyForcesRepository->findByMappingVersionAndNpcId($mappingVersion, $npc->id);
                $worth          = $this->npcWorthFormatter->formatForMappingVersion($dungeon, $mappingVersion)[$npc->id] ?? null;
            }
        }

        $result = $this->npcFormatter->format(
            $npc,
            $gameVersion,
            $npcEnemyForces,
            $validated['key_level'] ?? null,
            $validated['affixes'] ?? [],
            $includeCompendiumData,
        );

        if ($worth !== null) {
            $result['worth'] = $worth;
        }

        if ($includeCompendiumData) {
            $result['spells'] = $npc->spells(false)->with(SpellFormatter::RELATIONS)->get()->map(fn(Spell $spell) => array_merge(
                $this->spellFormatter->format($spell),
                $spell->hidden_on_map ? ['hidden_on_map' => true] : [],
                $spell->getRelation('pivot')->getAttribute('hidden_for_npc') ? ['hidden_for_npc' => true] : [],
            ))->values()->all();
        }

        return Response::structured($result);
    }
}
