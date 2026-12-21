<?php

namespace Tests\Feature\Mcp\Tools\GameData;

use App\Mcp\Servers\KeystoneGuruServer;
use App\Mcp\Tools\GameData\GetNpcTool;
use App\Mcp\Tools\GameData\ListAffixesTool;
use App\Mcp\Tools\GameData\ListClassSpellsTool;
use App\Mcp\Tools\GameData\ListDungeonNpcsTool;
use App\Mcp\Tools\GameData\ListSeasonsTool;
use App\Models\Affix;
use App\Models\CharacterClass;
use App\Models\CharacterClassSpecialization;
use App\Models\Characteristic;
use App\Models\Dungeon;
use App\Models\GameServerRegion;
use App\Models\Mapping\MappingVersion;
use App\Models\Npc\Npc;
use App\Models\Npc\NpcCharacteristic;
use App\Models\Npc\NpcClassification;
use App\Models\Npc\NpcEnemyForces;
use App\Models\Npc\NpcHealth;
use App\Models\Npc\NpcSpell;
use App\Models\Patreon\PatreonBenefit;
use App\Models\Patreon\PatreonUserBenefit;
use App\Models\Patreon\PatreonUserLink;
use App\Models\Spell\Spell;
use App\Models\Spell\SpellCategory;
use App\Models\Spell\SpellCooldownSource;
use App\Models\Spell\SpellSpecialization;
use App\Models\User;
use App\Service\Season\SeasonServiceInterface;
use App\Service\User\ApiTokenScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Laravel\Mcp\Server\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Mcp\McpTestCase;
use Tests\Fixtures\Traits\CreatesSpell;

/**
 * The read-only game data tools: class spells, NPCs per dungeon with scaled health, seasons and affixes.
 */
#[Group('Mcp')]
#[Group('McpGameData')]
final class GameDataReferenceToolsTest extends McpTestCase
{
    use CreatesSpell;

    /** @var array<int, PatreonUserLink> */
    private array $createdPatreonUserLinks = [];

    #[\Override]
    protected function tearDown(): void
    {
        foreach ($this->createdPatreonUserLinks as $patreonUserLink) {
            PatreonUserBenefit::query()->where('patreon_user_link_id', $patreonUserLink->id)->delete();
            $patreonUserLink->delete();
        }
        $this->createdPatreonUserLinks = [];

        parent::tearDown();
    }

    #[Test]
    public function listClassSpells_givenClass_listsOnlyThatClassesNonPvpSpells(): void
    {
        // Arrange
        $this->actingAsMcpUser($this->createUser(), [ApiTokenScope::RoutesRead]);
        $pvpTalent   = $this->createSpell(['category' => SpellCategory::Mage->translationKey(), 'is_pvp_talent' => true]);
        $expectedIds = Spell::query()
            ->where('category', SpellCategory::Mage->translationKey())
            ->where('is_pvp_talent', false)
            ->pluck('id')
            ->map(static fn($id) => (int)$id)
            ->sort()
            ->values()
            ->all();
        $this->assertNotEmpty($expectedIds, 'The seed has no mage spells');

        // Act
        $response = KeystoneGuruServer::tool(ListClassSpellsTool::class, ['class' => SpellCategory::Mage->value]);

        // Assert
        $response->assertHasNoErrors();
        $ids = array_column($this->structuredContent($response)['spells'], 'id');
        sort($ids);
        $this->assertSame($expectedIds, $ids);
        $this->assertNotContains($pvpTalent->id, $ids);
    }

    #[Test]
    public function listClassSpells_givenSpellWithCooldownAndSpecializations_returnsThem(): void
    {
        // Arrange
        $this->actingAsMcpUser($this->createUser(), [ApiTokenScope::RoutesRead]);
        $fire  = $this->getSpecialization(CharacterClass::CHARACTER_CLASS_MAGE, 'fire');
        $spell = $this->createSpell([
            'category'        => SpellCategory::Mage->translationKey(),
            'cooldown_ms'     => 120000,
            'charges'         => 1,
            'cooldown_source' => SpellCooldownSource::Db2,
        ]);

        try {
            SpellSpecialization::create(['spell_id' => $spell->id, 'character_class_specialization_id' => $fire->id]);

            // Act
            $response = KeystoneGuruServer::tool(ListClassSpellsTool::class, ['class' => SpellCategory::Mage->value]);

            // Assert
            $response->assertHasNoErrors();
            $formatted = $this->findSpell($response, $spell->id);
            $this->assertSame(120, $formatted['cooldown_seconds']);
            $this->assertSame(1, $formatted['charges']);
            $this->assertSame(SpellCooldownSource::Db2->value, $formatted['cooldown_source']);
            $this->assertSame([['id' => $fire->id, 'class' => CharacterClass::CHARACTER_CLASS_MAGE, 'key' => 'fire']], $formatted['specializations']);
        } finally {
            SpellSpecialization::query()->where('spell_id', $spell->id)->delete();
        }
    }

    #[Test]
    public function listClassSpells_givenSpellWithCharges_returnsTheChargeRecoveryAsItsCooldown(): void
    {
        // Arrange
        $this->actingAsMcpUser($this->createUser(), [ApiTokenScope::RoutesRead]);
        $spell = $this->createSpell([
            'category'           => SpellCategory::Mage->translationKey(),
            'cooldown_ms'        => 500,
            'charges'            => 2,
            'charge_cooldown_ms' => 14500,
            'cooldown_source'    => SpellCooldownSource::Db2,
        ]);

        // Act
        $response = KeystoneGuruServer::tool(ListClassSpellsTool::class, ['class' => SpellCategory::Mage->value]);

        // Assert
        $response->assertHasNoErrors();
        $formatted = $this->findSpell($response, $spell->id);
        $this->assertSame(14.5, $formatted['cooldown_seconds']);
        $this->assertSame(2, $formatted['charges']);
    }

    #[Test]
    public function listClassSpells_givenSpellWithUnknownCooldown_returnsNullRatherThanLeavingItOut(): void
    {
        // Arrange
        $this->actingAsMcpUser($this->createUser(), [ApiTokenScope::RoutesRead]);
        $spell = $this->createSpell(['category' => SpellCategory::Mage->translationKey()]);

        // Act
        $response = KeystoneGuruServer::tool(ListClassSpellsTool::class, ['class' => SpellCategory::Mage->value]);

        // Assert
        $response->assertHasNoErrors();
        $formatted = $this->findSpell($response, $spell->id);
        $this->assertSame(
            ['cooldown_seconds' => null, 'charges' => null, 'cooldown_source' => null, 'specializations' => null],
            array_intersect_key($formatted, array_flip(['cooldown_seconds', 'charges', 'cooldown_source', 'specializations'])),
        );
    }

    #[Test]
    public function listClassSpells_givenSpecialization_listsItsSpellsAndThoseWithUnknownSpecializations(): void
    {
        // Arrange
        $this->actingAsMcpUser($this->createUser(), [ApiTokenScope::RoutesRead]);
        $fire         = $this->getSpecialization(CharacterClass::CHARACTER_CLASS_MAGE, 'fire');
        $frost        = $this->getSpecialization(CharacterClass::CHARACTER_CLASS_MAGE, 'frost');
        $fireSpell    = $this->createSpell(['category' => SpellCategory::Mage->translationKey()]);
        $frostSpell   = $this->createSpell(['category' => SpellCategory::Mage->translationKey()]);
        $unknownSpell = $this->createSpell(['category' => SpellCategory::Mage->translationKey()]);

        try {
            SpellSpecialization::create(['spell_id' => $fireSpell->id, 'character_class_specialization_id' => $fire->id]);
            SpellSpecialization::create(['spell_id' => $frostSpell->id, 'character_class_specialization_id' => $frost->id]);

            // Act
            $response = KeystoneGuruServer::tool(ListClassSpellsTool::class, [
                'class'             => SpellCategory::Mage->value,
                'specialization_id' => $fire->id,
            ]);

            // Assert
            $response->assertHasNoErrors();
            $ids = array_column($this->structuredContent($response)['spells'], 'id');
            $this->assertContains($fireSpell->id, $ids);
            $this->assertContains($unknownSpell->id, $ids);
            $this->assertNotContains($frostSpell->id, $ids);
        } finally {
            SpellSpecialization::query()->whereIn('spell_id', [$fireSpell->id, $frostSpell->id])->delete();
        }
    }

    #[Test]
    public function listClassSpells_givenSpecializationOfAnotherClass_returnsAnError(): void
    {
        // Arrange
        $this->actingAsMcpUser($this->createUser(), [ApiTokenScope::RoutesRead]);
        $restoration = $this->getSpecialization(CharacterClass::CHARACTER_CLASS_SHAMAN, 'restoration');

        // Act
        $response = KeystoneGuruServer::tool(ListClassSpellsTool::class, [
            'class'             => SpellCategory::Mage->value,
            'specialization_id' => $restoration->id,
        ]);

        // Assert
        $response->assertHasErrors([__('mcp.error.specialization_not_of_spell_class', [
            'specialization' => $restoration->id,
            'class'          => SpellCategory::Mage->value,
        ])]);
    }

    #[Test]
    public function listDungeonNpcs_givenKeyLevel_returnsEveryNpcWithScaledHealth(): void
    {
        // Arrange
        // A trash NPC at a key level where Fortified applies only when it is the week's affix
        /** @var Npc $npc */
        [$dungeon, $mappingVersion, $npc] = $this->findPackDungeon(
            resolve: fn(Dungeon $dungeon, MappingVersion $mappingVersion) => $this->findTrashNpcWithReportedHealth($mappingVersion),
        );
        $this->actingAsMcpUser($this->createUser(), [ApiTokenScope::RoutesRead]);
        $npcIds            = $this->getNpcIds($mappingVersion);
        $expectedHealth    = (int)$npc->calculateHealthForKey($mappingVersion->gameVersion, 8, [Affix::AFFIX_FORTIFIED]);
        $unfortifiedHealth = (int)$npc->calculateHealthForKey($mappingVersion->gameVersion, 8);
        $this->assertNotSame($unfortifiedHealth, $expectedHealth, 'Fortified must change this NPC\'s health at this key level');
        $npcIndex = $npcIds->search($npc->id);
        $this->assertIsInt($npcIndex);
        // npc_characteristics is filled from combat logs, so the seed holds none: give the NPC one of its own
        $npcCharacteristic = NpcCharacteristic::create(['npc_id' => $npc->id, 'characteristic_id' => Characteristic::query()->orderBy('id')->firstOrFail()->id]);

        try {
            // Act
            $response = KeystoneGuruServer::tool(ListDungeonNpcsTool::class, [
                'dungeon'   => $dungeon->key,
                'key_level' => 8,
                'affixes'   => [Affix::AFFIX_FORTIFIED],
                'page'      => intdiv($npcIndex, (int)config('keystoneguru.api.mcp.npcs_per_page')) + 1,
            ]);

            // Assert
            $response->assertHasNoErrors();
            $content = $this->structuredContent($response);
            $this->assertSame($npcIds->count(), $content['total']);
            /** @var array<int, array<string, mixed>> $npcs */
            $npcs      = $content['npcs'];
            $npcOutput = collect($npcs)->firstWhere('id', $npc->id);
            $this->assertNotNull($npcOutput);
            $this->assertSame($expectedHealth, $npcOutput['health_at_key_level']);
            $this->assertGreaterThan($npcOutput['base_health'], $npcOutput['health_at_key_level']);
            $this->assertSame($mappingVersion->enemies()->where('npc_id', $npc->id)->count(), $npcOutput['enemy_count']);
            $this->assertArrayNotHasKey('characteristics', $npcOutput);
        } finally {
            $npcCharacteristic->delete();
        }
    }

    #[Test]
    public function getNpc_givenPlaceholderHealth_returnsNoHealth(): void
    {
        // Arrange
        [$dungeon, $mappingVersion] = $this->findPackDungeon();
        $this->actingAsMcpUser($this->createUser(), [ApiTokenScope::RoutesRead]);
        $npcId     = $this->getNpcIds($mappingVersion)->first();
        $npcHealth = NpcHealth::query()->where('npc_id', $npcId)->where('game_version_id', $mappingVersion->game_version_id)->first();
        $original  = $npcHealth?->only(['health', 'percentage']);

        try {
            if ($npcHealth === null) {
                $npcHealth = NpcHealth::create(['npc_id' => $npcId, 'game_version_id' => $mappingVersion->game_version_id, 'health' => NpcHealth::HEALTH_PLACEHOLDER]);
            } else {
                $npcHealth->update(['health' => NpcHealth::HEALTH_PLACEHOLDER, 'percentage' => null]);
            }

            // Act
            $response = KeystoneGuruServer::tool(GetNpcTool::class, ['npc_id' => $npcId, 'dungeon' => $dungeon->key, 'key_level' => 10]);

            // Assert
            $response->assertHasNoErrors();
            $content = $this->structuredContent($response);
            $this->assertSame($npcId, $content['id']);
            $this->assertArrayNotHasKey('base_health', $content);
            $this->assertArrayNotHasKey('health_at_key_level', $content);
        } finally {
            if ($original === null) {
                $npcHealth?->delete();
            } else {
                $npcHealth->update($original);
            }
        }
    }

    #[Test]
    public function listDungeonNpcs_givenSecondPage_returnsTheNextNpcs(): void
    {
        // Arrange
        config(['keystoneguru.api.mcp.npcs_per_page' => 2]);
        [$dungeon, $mappingVersion] = $this->findPackDungeon();
        $this->actingAsMcpUser($this->createUser(), [ApiTokenScope::RoutesRead]);
        $npcIds = $this->getNpcIds($mappingVersion);
        $this->assertGreaterThan(2, $npcIds->count(), 'The picked dungeon has too few NPCs for a second page');

        // Act
        $response = KeystoneGuruServer::tool(ListDungeonNpcsTool::class, ['dungeon' => $dungeon->key, 'page' => 2]);

        // Assert
        $response->assertHasNoErrors();
        $this->assertSame($npcIds->slice(2, 2)->values()->all(), array_column($this->structuredContent($response)['npcs'], 'id'));
    }

    #[Test]
    public function getNpc_givenPatronWithoutCompendiumBenefit_returnsEnemyForcesWithoutSpellsOrCharacteristics(): void
    {
        // Arrange - npc_spells and npc_characteristics are filled from combat logs, so the seed holds none
        [$dungeon, $npcEnemyForces] = $this->findNpcEnemyForces();
        $npcId                      = $npcEnemyForces->npc_id;
        $spell                      = $this->createSpell();
        $characteristicId           = Characteristic::query()->orderBy('id')->firstOrFail()->id;
        $otherBenefits              = array_values(array_diff(array_keys(PatreonBenefit::ALL), [PatreonBenefit::NPC_COMPENDIUM_MCP]));
        $this->actingAsMcpUser($this->createPatreonUser($otherBenefits), [ApiTokenScope::RoutesRead]);
        $npcSpell          = null;
        $npcCharacteristic = null;

        try {
            $npcSpell          = NpcSpell::create(['npc_id' => $npcId, 'spell_id' => $spell->id]);
            $npcCharacteristic = NpcCharacteristic::create(['npc_id' => $npcId, 'characteristic_id' => $characteristicId]);

            // Act
            $response = KeystoneGuruServer::tool(GetNpcTool::class, ['npc_id' => $npcId, 'dungeon' => $dungeon->key]);

            // Assert
            $response->assertHasNoErrors();
            $content = $this->structuredContent($response);
            $this->assertSame($npcId, $content['id']);
            $this->assertSame($npcEnemyForces->enemy_forces, $content['enemy_forces']);
            $this->assertArrayNotHasKey('spells', $content);
            $this->assertArrayNotHasKey('characteristics', $content);
        } finally {
            $npcSpell?->delete();
            $npcCharacteristic?->delete();
        }
    }

    #[Test]
    public function getNpc_givenPatronWithCompendiumBenefit_returnsSpellsIncludingHiddenOnesAndCharacteristics(): void
    {
        // Arrange - npc_spells and npc_characteristics are filled from combat logs, so the seed holds none
        [$dungeon, $npcEnemyForces] = $this->findNpcEnemyForces();
        $npcId                      = $npcEnemyForces->npc_id;
        $visibleSpell               = $this->createSpell();
        $hiddenSpell                = $this->createSpell(['hidden_on_map' => true]);
        $hiddenForNpcSpell          = $this->createSpell();
        $characteristic             = Characteristic::query()->orderBy('id')->firstOrFail();
        $this->actingAsMcpUser($this->createPatreonUser([PatreonBenefit::NPC_COMPENDIUM_MCP]), [ApiTokenScope::RoutesRead]);
        $npcSpells         = [];
        $npcCharacteristic = null;

        try {
            foreach ([$visibleSpell, $hiddenSpell] as $spell) {
                $npcSpells[] = NpcSpell::create(['npc_id' => $npcId, 'spell_id' => $spell->id]);
            }
            $npcSpells[]       = NpcSpell::create(['npc_id' => $npcId, 'spell_id' => $hiddenForNpcSpell->id, 'hidden_for_npc' => true]);
            $npcCharacteristic = NpcCharacteristic::create(['npc_id' => $npcId, 'characteristic_id' => $characteristic->id]);

            // Act
            $response = KeystoneGuruServer::tool(GetNpcTool::class, ['npc_id' => $npcId, 'dungeon' => $dungeon->key]);

            // Assert
            $response->assertHasNoErrors();
            $content = $this->structuredContent($response);
            $this->assertSame($npcEnemyForces->enemy_forces, $content['enemy_forces']);
            $this->assertArrayHasKey('characteristics', $content);
            $this->assertContains($characteristic->key, $content['characteristics']);
            $this->assertArrayHasKey('spells', $content);
            $this->assertArrayNotHasKey('hidden_on_map', $this->findSpell($response, $visibleSpell->id));
            $this->assertTrue($this->findSpell($response, $hiddenSpell->id)['hidden_on_map'] ?? false);
            $this->assertArrayNotHasKey('hidden_for_npc', $this->findSpell($response, $visibleSpell->id));
            $this->assertTrue($this->findSpell($response, $hiddenForNpcSpell->id)['hidden_for_npc'] ?? false);
        } finally {
            foreach ($npcSpells as $npcSpell) {
                $npcSpell->delete();
            }
            $npcCharacteristic?->delete();
        }
    }

    #[Test]
    public function listDungeonNpcs_givenPatronWithCompendiumBenefit_returnsCharacteristics(): void
    {
        // Arrange
        config(['keystoneguru.api.mcp.npcs_per_page' => 2]);
        [$dungeon, $mappingVersion] = $this->findPackDungeon();
        $npcId                      = $this->getNpcIds($mappingVersion)->first();
        $characteristic             = Characteristic::query()->orderBy('id')->firstOrFail();
        $this->actingAsMcpUser($this->createPatreonUser([PatreonBenefit::NPC_COMPENDIUM_MCP]), [ApiTokenScope::RoutesRead]);
        $npcCharacteristic = NpcCharacteristic::create(['npc_id' => $npcId, 'characteristic_id' => $characteristic->id]);

        try {
            // Act
            $response = KeystoneGuruServer::tool(ListDungeonNpcsTool::class, ['dungeon' => $dungeon->key]);

            // Assert
            $response->assertHasNoErrors();
            /** @var array<int, array<string, mixed>> $npcs */
            $npcs      = $this->structuredContent($response)['npcs'];
            $npcOutput = collect($npcs)->firstWhere('id', $npcId);
            $this->assertNotNull($npcOutput);
            $this->assertArrayHasKey('characteristics', $npcOutput);
            $this->assertContains($characteristic->key, $npcOutput['characteristics']);
        } finally {
            $npcCharacteristic->delete();
        }
    }

    #[Test]
    public function listDungeonNpcs_givenNpcWithWorthScores_returnsItsWorth(): void
    {
        // Arrange
        [$dungeon, $mappingVersion] = $this->findPackDungeon();
        $this->actingAsMcpUser($this->createUser(), [ApiTokenScope::RoutesRead]);
        [$scoredNpcId, $unscoredNpcId] = $this->getNpcIds($mappingVersion)->take(2)->all();
        $this->mockNpcWorthScores($dungeon, $mappingVersion, [$scoredNpcId => [$this->createWorthBracket(2, null, 0.8)]]);

        // Act
        $response = KeystoneGuruServer::tool(ListDungeonNpcsTool::class, ['dungeon' => $dungeon->key]);

        // Assert
        $response->assertHasNoErrors();
        /** @var array<int, array<string, mixed>> $npcs */
        $npcs = $this->structuredContent($response)['npcs'];
        $this->assertSame(
            [['key_level_min' => 2, 'run_count' => 42, 'score' => 0.8, 'kill_rate' => 0.97]],
            collect($npcs)->firstWhere('id', $scoredNpcId)['worth'] ?? null,
        );
        $unscoredNpcOutput = collect($npcs)->firstWhere('id', $unscoredNpcId);
        $this->assertNotNull($unscoredNpcOutput);
        $this->assertArrayNotHasKey('worth', $unscoredNpcOutput);
    }

    #[Test]
    public function getNpc_givenDungeonAndWorthScores_returnsTheNpcsWorthThere(): void
    {
        // Arrange
        [$dungeon, $mappingVersion] = $this->findPackDungeon();
        $this->actingAsMcpUser($this->createUser(), [ApiTokenScope::RoutesRead]);
        [$npcId, $otherNpcId] = $this->getNpcIds($mappingVersion)->take(2)->all();
        $this->mockNpcWorthScores($dungeon, $mappingVersion, [
            $npcId      => [$this->createWorthBracket(2, 9, 2.1)],
            $otherNpcId => [$this->createWorthBracket(2, 9, -1.7)],
        ]);

        // Act
        $response = KeystoneGuruServer::tool(GetNpcTool::class, ['npc_id' => $npcId, 'dungeon' => $dungeon->key]);

        // Assert
        $response->assertHasNoErrors();
        $this->assertSame(
            [['key_level_min' => 2, 'key_level_max' => 9, 'run_count' => 42, 'score' => 2.1, 'kill_rate' => 0.97]],
            $this->structuredContent($response)['worth'] ?? null,
        );
    }

    #[Test]
    public function getNpc_givenNoDungeon_returnsNoWorth(): void
    {
        // Arrange
        [$dungeon, $mappingVersion] = $this->findPackDungeon();
        $this->actingAsMcpUser($this->createUser(), [ApiTokenScope::RoutesRead]);
        $npcId = (int)$this->getNpcIds($mappingVersion)->first();
        $this->mockNpcWorthScores($dungeon, $mappingVersion, [$npcId => [$this->createWorthBracket(2, 9, 2.1)]]);

        // Act
        $response = KeystoneGuruServer::tool(GetNpcTool::class, ['npc_id' => $npcId]);

        // Assert
        $response->assertHasNoErrors();
        $content = $this->structuredContent($response);
        $this->assertSame($npcId, $content['id']);
        $this->assertArrayNotHasKey('worth', $content);
    }

    #[Test]
    public function getNpc_givenUnknownNpc_returnsNpcNotFound(): void
    {
        // Arrange
        $this->actingAsMcpUser($this->createUser(), [ApiTokenScope::RoutesRead]);
        $unknownId = (int)Npc::query()->max('id') + 1000;

        // Act
        $response = KeystoneGuruServer::tool(GetNpcTool::class, ['npc_id' => $unknownId]);

        // Assert
        $response->assertHasErrors([__('mcp.error.npc_not_found', ['npc' => $unknownId])]);
    }

    #[Test]
    public function listSeasons_givenRequest_marksTheCurrentSeason(): void
    {
        // Arrange
        $this->actingAsMcpUser($this->createUser(), [ApiTokenScope::RoutesRead]);
        $currentSeason = app(SeasonServiceInterface::class)->getCurrentSeason(GameServerRegion::getDefaultRegion());
        $this->assertNotNull($currentSeason, 'The seed has no current season');

        // Act
        $response = KeystoneGuruServer::tool(ListSeasonsTool::class);

        // Assert
        $response->assertHasNoErrors();
        /** @var array<int, array<string, mixed>> $seasonRows */
        $seasonRows = $this->structuredContent($response)['seasons'];
        $seasons    = collect($seasonRows);
        $this->assertSame([$currentSeason->id], $seasons->where('is_current', true)->pluck('id')->values()->all());
        $this->assertSame(
            $currentSeason->dungeons()->pluck('key')->all(),
            $seasons->where('id', $currentSeason->id)->firstOrFail()['dungeons'],
        );
        $this->assertSame(
            $currentSeason->start(GameServerRegion::getUserOrDefaultRegion(null))->toIso8601String(),
            $seasons->where('id', $currentSeason->id)->firstOrFail()['start'],
        );
    }

    #[Test]
    public function listSeasons_givenUserInEurope_returnsSeasonStartsInEurope(): void
    {
        // Arrange
        $user = $this->createUser();
        $user->update(['game_server_region_id' => GameServerRegion::ALL[GameServerRegion::EUROPE]]);
        $this->actingAsMcpUser($user, [ApiTokenScope::RoutesRead]);
        $europe        = GameServerRegion::query()->findOrFail(GameServerRegion::ALL[GameServerRegion::EUROPE]);
        $currentSeason = app(SeasonServiceInterface::class)->getCurrentSeason($europe);
        $this->assertNotNull($currentSeason, 'The seed has no current season');

        // Act
        $response = KeystoneGuruServer::tool(ListSeasonsTool::class);

        // Assert
        $response->assertHasNoErrors();
        $content = $this->structuredContent($response);
        /** @var array<int, array<string, mixed>> $seasonRows */
        $seasonRows = $content['seasons'];
        $this->assertSame(GameServerRegion::EUROPE, $content['region']);
        $this->assertSame(
            $currentSeason->start($europe)->toIso8601String(),
            collect($seasonRows)->where('id', $currentSeason->id)->firstOrFail()['start'],
        );
    }

    #[Test]
    public function listAffixes_givenRequest_listsEveryAffix(): void
    {
        // Arrange
        $this->actingAsMcpUser($this->createUser(), [ApiTokenScope::RoutesRead]);

        // Act
        $response = KeystoneGuruServer::tool(ListAffixesTool::class);

        // Assert
        $response->assertHasNoErrors();
        $this->assertSame(Affix::query()->count(), count($this->structuredContent($response)['affixes']));
        $this->assertContains(Affix::AFFIX_FORTIFIED, array_column($this->structuredContent($response)['affixes'], 'key'));
    }

    /**
     * A user linked to Patreon who holds exactly the given benefits.
     *
     * @param array<int, string> $benefitKeys PatreonBenefit:: keys
     */
    private function createPatreonUser(array $benefitKeys): User
    {
        $user            = $this->createUser();
        $patreonUserLink = PatreonUserLink::create([
            'user_id'       => $user->id,
            'email'         => $user->email,
            'scope'         => 'identity identity[email] identity.memberships campaigns',
            'access_token'  => PatreonUserLink::PERMANENT_TOKEN,
            'refresh_token' => PatreonUserLink::PERMANENT_TOKEN,
            'version'       => '0.0.1',
            'expires_at'    => PatreonUserLink::PERMANENT_EXPIRES_AT,
        ]);
        $this->createdPatreonUserLinks[] = $patreonUserLink;

        foreach ($benefitKeys as $benefitKey) {
            PatreonUserBenefit::create(['patreon_user_link_id' => $patreonUserLink->id, 'patreon_benefit_id' => PatreonBenefit::ALL[$benefitKey]]);
        }

        $user->update(['patreon_user_link_id' => $patreonUserLink->id]);

        return $user->refresh();
    }

    /**
     * A pack dungeon and the lowest-id NPC of its current mapping that gives enemy forces there.
     *
     * @return array{0: Dungeon, 1: NpcEnemyForces}
     */
    private function findNpcEnemyForces(): array
    {
        /** @var NpcEnemyForces $npcEnemyForces */
        [$dungeon, $mappingVersion, $npcEnemyForces] = $this->findPackDungeon(
            resolve: fn(Dungeon $dungeon, MappingVersion $mappingVersion) => NpcEnemyForces::query()
                ->where('mapping_version_id', $mappingVersion->id)
                ->whereIn('npc_id', $this->getNpcIds($mappingVersion))
                ->where('enemy_forces', '>', 0)
                ->orderBy('npc_id')
                ->first(),
        );

        return [$dungeon, $npcEnemyForces];
    }

    /**
     * @return Collection<int, int> the mapping version's NPC ids, ascending
     */
    private function getNpcIds(MappingVersion $mappingVersion): Collection
    {
        return $mappingVersion->enemies()
            ->whereNotNull('npc_id')
            ->pluck('npc_id')
            ->map(static fn($id) => (int)$id)
            ->unique()
            ->sort()
            ->values();
    }

    /**
     * The mapping version's lowest-id trash NPC whose health the NPC tools report: a stored health for the mapping
     * version's game version (or its parent) that is not NpcHealth::HEALTH_PLACEHOLDER.
     */
    private function findTrashNpcWithReportedHealth(MappingVersion $mappingVersion): ?Npc
    {
        return Npc::query()
            ->with('npcHealths')
            ->whereIn('id', $this->getNpcIds($mappingVersion))
            ->where('classification_id', '<', NpcClassification::ALL[NpcClassification::NPC_CLASSIFICATION_BOSS])
            ->orderBy('id')
            ->get()
            ->first(static function (Npc $npc) use ($mappingVersion): bool {
                $npcHealth = $npc->getHealthByGameVersion($mappingVersion->gameVersion);

                return $npcHealth !== null && $npcHealth->health !== NpcHealth::HEALTH_PLACEHOLDER;
            });
    }

    private function getSpecialization(string $classKey, string $specializationKey): CharacterClassSpecialization
    {
        return CharacterClassSpecialization::query()
            ->whereHas('class', static fn(Builder $query) => $query->where('key', $classKey))
            ->where('key', $specializationKey)
            ->firstOrFail();
    }

    /**
     * @return array<string, mixed>
     */
    private function findSpell(TestResponse $response, int $spellId): array
    {
        $spells = array_values(array_filter(
            $this->structuredContent($response)['spells'],
            static fn(array $spell) => $spell['id'] === $spellId,
        ));
        $this->assertCount(1, $spells, sprintf('Spell %d is not listed', $spellId));

        return $spells[0];
    }
}
