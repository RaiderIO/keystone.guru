<?php

namespace Tests\Feature\Controller\Compendium;

use App\Models\CombatLog\CombatLogNpcEvent;
use App\Models\CombatLog\CombatLogNpcEventType;
use App\Models\Dungeon;
use App\Models\GameVersion\GameVersion;
use App\Models\Npc\Npc;
use App\Models\Npc\NpcSpell;
use App\Models\Spell\KnownSpell;
use App\Models\Spell\Spell;
use App\Models\Spell\SpellDungeon;
use App\Models\Spell\SpellTuningChange;
use App\Models\Translation\Translation;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Traits\ProvidesDungeon;
use Tests\Feature\Traits\ReadsDungeonSelect;
use Tests\Fixtures\Traits\CreatesDungeon;
use Tests\Fixtures\Traits\CreatesNpc;
use Tests\Fixtures\Traits\CreatesSpell;
use Tests\Fixtures\Traits\GeneratesRetailCompendiumUrls;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('Controller')]
#[Group('Compendium')]
#[Group(Tier::FULL)]
final class SpellCompendiumControllerTest extends PublicTestCase
{
    use GeneratesRetailCompendiumUrls;

    use CreatesDungeon;
    use CreatesNpc;
    use CreatesSpell;
    use ProvidesDungeon;
    use ReadsDungeonSelect;

    /** @var array<string, mixed> */
    private array $datatableParams = [
        'draw'    => 1,
        'start'   => 0,
        'length'  => 25,
        'search'  => ['value' => ''],
        'columns' => [
            ['name' => 'name',      'search' => ['value' => ''], 'searchable' => 'true',  'orderable' => 'true'],
            ['name' => 'dungeon_id', 'search' => ['value' => ''], 'searchable' => 'false', 'orderable' => 'false'],
            ['name' => 'npcs',      'search' => ['value' => ''], 'searchable' => 'false', 'orderable' => 'false'],
        ],
    ];

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::findOrFail(1));
    }

    #[Test]
    public function index_givenNoAuth_returnsOk(): void
    {
        // Arrange
        $this->actingAsGuest();

        // Act
        $response = $this->get(route('spell.compendium.index.dungeon', ['dungeon' => Dungeon::active()->firstOrFail()]));

        // Assert
        $response->assertOk();
    }

    #[Test]
    public function index_givenAdmin_returnsOk(): void
    {
        // Act
        $response = $this->get(route('spell.compendium.index.dungeon', ['dungeon' => Dungeon::active()->firstOrFail()]));

        // Assert
        $response->assertOk();
    }

    #[Test]
    public function index_givenNoDungeonInUrl_redirectsToContextDungeon(): void
    {
        // Arrange
        $dungeon           = Dungeon::active()->firstOrFail();
        $user              = User::findOrFail(1);
        $originalDungeonId = $user->dungeon_id;
        $user->dungeon_id  = $dungeon->id;
        $user->save();

        try {
            // Act
            $response = $this->actingAs(self::freshModel($user))->get(route('spell.compendium.index'));

            // Assert - a 302, not a 301: the target depends on the visitor's own context dungeon
            $response->assertRedirect(route('spell.compendium.index.dungeon', ['dungeon' => $dungeon]));
            $response->assertStatus(302);
        } finally {
            $user->dungeon_id = $originalDungeonId;
            $user->save();
        }
    }

    #[Test]
    public function indexDungeon_givenDungeonOtherThanContextDungeon_rendersThatDungeonAndMakesItTheContext(): void
    {
        // Arrange - two different dungeons, so the URL is provably what decides what is rendered. Both must
        // be ones the filter actually offers, or no option renders as selected and there is nothing to read.
        $user             = User::findOrFail(1);
        $gameVersion      = GameVersion::getUserOrDefaultGameVersion($user);
        $contextDungeon   = $this->dungeonsOfferedByDungeonSelect($gameVersion)->orderBy('id')->firstOrFail();
        $requestedDungeon = $this->dungeonsOfferedByDungeonSelect($gameVersion)->where('id', '!=', $contextDungeon->id)->orderBy('id')->firstOrFail();

        $originalDungeonId = $user->dungeon_id;
        $user->dungeon_id  = $contextDungeon->id;
        $user->save();

        try {
            // Act
            $response = $this->actingAs(self::freshModel($user))->get(route('spell.compendium.index.dungeon', ['dungeon' => $requestedDungeon]));

            // Assert
            $response->assertOk();
            $this->assertSame($requestedDungeon->id, $this->getSelectedDungeonId($response->content()));
            $this->assertSame($requestedDungeon->id, User::findOrFail(1)->dungeon_id);
        } finally {
            $user->dungeon_id = $originalDungeonId;
            $user->save();
        }
    }

    #[Test]
    public function indexDungeon_givenDungeonNotOfferedByTheFilter_stillDrivesTheTableFromTheUrlDungeon(): void
    {
        // Arrange - the dungeon filter only lists the current season's dungeons, so a Retail dungeon outside it is
        // not among its options. The table must still show the URL's dungeon
        $dungeon = $this->createDungeon(
            ['active' => true],
            mappingVersionAttributes: ['game_version_id' => GameVersion::ALL[GameVersion::GAME_VERSION_RETAIL]],
        );

        // Act
        $response = $this->get(route('spell.compendium.index.dungeon', ['dungeon' => $dungeon]));

        // Assert
        $response->assertOk();
        $this->assertNoDungeonSelected($response->content());
        $response->assertSee(sprintf('const contextDungeonId = %d;', $dungeon->id), false);
    }

    #[Test]
    public function indexDungeon_givenUnknownDungeonSlug_returnsNotFound(): void
    {
        // Act
        $response = $this->get('/compendium/retail/dungeon/not-a-dungeon/spell');

        // Assert
        $response->assertNotFound();
    }

    #[Test]
    public function show_givenValidSpell_returnsOk(): void
    {
        // Arrange
        $spell = Spell::where('hidden_on_map', false)->first();
        $this->assertNotNull($spell);

        // Act
        $response = $this->get(route('spell.compendium.show', $spell));

        // Assert
        $response->assertOk();
        $response->assertSeeText(__($spell->name));
    }

    #[Test]
    public function show_givenABlockedSpellAssignedToAnNpc_listsNoNpcsAndNoEvents(): void
    {
        // Arrange - the same NPC on an ordinary spell is the control that it would be listed
        $npc            = Npc::query()->firstOrFail();
        $blockedSpell   = Spell::query()->findOrFail(KnownSpell::MeerahsJukebox->value);
        $blockedSpellId = $blockedSpell->id;
        $otherSpell     = Spell::query()
            ->where('hidden_on_map', false)
            ->where('id', '!=', $blockedSpell->id)
            ->whereNotIn('id', NpcSpell::query()->where('npc_id', $npc->id)->select('spell_id'))
            ->firstOrFail();

        DB::beginTransaction();
        DB::connection('combatlog')->beginTransaction();

        try {
            foreach ([$blockedSpellId, $otherSpell->id] as $spellId) {
                NpcSpell::create(['npc_id' => $npc->id, 'spell_id' => $spellId]);
                CombatLogNpcEvent::create([
                    'npc_id'          => $npc->id,
                    'event_type'      => CombatLogNpcEventType::SpellAssigned,
                    'model_class'     => Spell::class,
                    'model_id'        => $spellId,
                    'combat_log_path' => '/tmp/test.log',
                ]);
            }

            // Act
            $blockedResponse = $this->get(route('spell.compendium.show', $blockedSpell));
            $otherResponse   = $this->get(route('spell.compendium.show', $otherSpell));

            // Assert
            $blockedResponse->assertOk();
            $blockedResponse->assertViewHas('npcs', static fn($npcs) => $npcs->isEmpty());
            $blockedResponse->assertViewHas('eventFeed', static fn($eventFeed) => $eventFeed->isEmpty());
            $otherResponse->assertViewHas('npcs', static fn($npcs) => $npcs->contains('id', $npc->id));
            $otherResponse->assertViewHas('eventFeed', static fn($eventFeed) => $eventFeed->contains('npc_id', $npc->id));
        } finally {
            DB::rollBack();
            DB::connection('combatlog')->rollBack();
        }
    }

    #[Test]
    public function show_givenCorrectSlug_returnsOk(): void
    {
        // Arrange
        $spell = Spell::where('hidden_on_map', false)->first();
        $this->assertNotNull($spell);

        // Act
        $response = $this->get(route('spell.compendium.show', $spell));

        // Assert
        $response->assertOk();
    }

    #[Test]
    public function show_givenIdOnly_redirectsToCanonicalUrl(): void
    {
        // Arrange
        $spell = Spell::where('hidden_on_map', false)->first();
        $this->assertNotNull($spell);

        // Act
        $response = $this->get(sprintf('/compendium/retail/spell/%d', $spell->id));

        // Assert
        $response->assertRedirect(route('spell.compendium.show', $spell));
        $response->assertStatus(301);
    }

    #[Test]
    public function show_givenWrongSlug_redirectsToCanonicalUrl(): void
    {
        // Arrange
        $spell = Spell::where('hidden_on_map', false)->first();
        $this->assertNotNull($spell);

        // Act
        $response = $this->get(sprintf('/compendium/retail/spell/%d-wrong-slug', $spell->id));

        // Assert
        $response->assertRedirect(route('spell.compendium.show', $spell));
        $response->assertStatus(301);
    }

    #[Test]
    public function show_givenValidSpell_rendersEventFeedSection(): void
    {
        // Arrange
        $spell = Spell::where('hidden_on_map', false)->first();
        $this->assertNotNull($spell);

        // Act
        $response = $this->get(route('spell.compendium.show', $spell));

        // Assert
        $response->assertOk();
        $response->assertSeeText(__('view_compendium.spell.sections.event_feed.title'));
    }

    #[Test]
    public function show_givenSpellWithTuningChanges_rendersThemNewestBuildFirst(): void
    {
        // Arrange
        $spell = Spell::where('hidden_on_map', false)->first();
        $this->assertNotNull($spell);
        $created = [];

        try {
            $created[] = SpellTuningChange::factory()->create(['spell_id' => $spell->id, 'from_build' => '0.0.0.00001', 'to_build' => '0.0.0.00002', 'to_build_number' => 2, 'old_text' => '11,111', 'new_text' => '22,222', 'delta' => 1.0]);
            $created[] = SpellTuningChange::factory()->create(['spell_id' => $spell->id, 'from_build' => '0.0.0.00002', 'to_build' => '0.0.0.00003', 'to_build_number' => 3, 'kind' => 'duration', 'old_coefficient' => null, 'new_coefficient' => null, 'old_text' => '10 sec', 'new_text' => '25 sec', 'delta' => null]);

            // Act
            $response = $this->get(route('spell.compendium.show', $spell));

            // Assert
            $response->assertOk();
            $response->assertSeeText(__('view_compendium.spell.sections.tuning_changes.title'));
            $response->assertSeeTextInOrder([
                __('view_compendium.spell.sections.tuning_changes.build_header', ['from' => '0.0.0.00002', 'to' => '0.0.0.00003']),
                '10 sec',
                '25 sec',
                __('view_compendium.spell.sections.tuning_changes.build_header', ['from' => '0.0.0.00001', 'to' => '0.0.0.00002']),
                '11,111',
                '22,222',
                '+100%',
            ]);
            $response->assertDontSeeText(__('view_compendium.spell.sections.tuning_changes.empty'));
        } finally {
            foreach ($created as $change) {
                $change->delete();
            }
        }
    }

    #[Test]
    public function show_givenTuningChangeWithReleasedAt_rendersTheDateNextToItsBuild(): void
    {
        // Arrange
        $spell = Spell::where('hidden_on_map', false)->first();
        $this->assertNotNull($spell);
        $created = [];

        try {
            $created[] = SpellTuningChange::factory()->create(['spell_id' => $spell->id, 'from_build' => '0.0.0.00001', 'to_build' => '0.0.0.00002', 'to_build_number' => 2, 'to_build_released_at' => '2001-02-03 04:05:06']);

            // Act
            $response = $this->get(route('spell.compendium.show', $spell));

            // Assert
            $response->assertOk();
            $response->assertSeeTextInOrder([
                __('view_compendium.spell.sections.tuning_changes.build_header', ['from' => '0.0.0.00001', 'to' => '0.0.0.00002']),
                __('view_compendium.sections.tuning_build_released_at.went_live', ['date' => 'Feb 3, 2001']),
            ]);
        } finally {
            foreach ($created as $change) {
                $change->delete();
            }
        }
    }

    #[Test]
    public function show_givenSpellWithoutTuningChanges_rendersEmptyState(): void
    {
        // Arrange
        $spell = $this->createSpell();

        // Act
        $response = $this->get(route('spell.compendium.show', $spell));

        // Assert
        $response->assertOk();
        $response->assertSeeText(__('view_compendium.spell.sections.tuning_changes.empty'));
    }

    #[Test]
    public function show_givenInvalidSpell_returnsNotFound(): void
    {
        // Act
        $response = $this->get(route('spell.compendium.show', ['spell' => 0]));

        // Assert
        $response->assertNotFound();
    }

    #[Test]
    public function show_givenHiddenSpellWithOneVisibleSpellOfItsName_redirectsToThatSpell(): void
    {
        // Arrange
        $npc    = $this->createNpcInDatabase();
        $hidden = $this->createSpell(['name' => 'Test Redirect Spell', 'hidden_on_map' => true]);
        $shown  = $this->createSpell(['name' => 'Test Redirect Spell']);
        $other  = $this->createSpell(['name' => 'Test Other Spell']);

        try {
            foreach ([$hidden, $shown, $other] as $spell) {
                NpcSpell::query()->create(['npc_id' => $npc->id, 'spell_id' => $spell->id]);
            }

            // Act
            $response = $this->get(route('spell.compendium.show', $hidden));

            // Assert
            $response->assertStatus(301);
            $response->assertRedirect(route('spell.compendium.show', $shown));
        } finally {
            NpcSpell::query()->where('npc_id', $npc->id)->delete();
        }
    }

    #[Test]
    public function show_givenHiddenSpellWithTwoVisibleSpellsOfItsName_returnsNotFound(): void
    {
        // Arrange
        $npc    = $this->createNpcInDatabase();
        $hidden = $this->createSpell(['name' => 'Test Redirect Spell', 'hidden_on_map' => true]);

        try {
            foreach ([$hidden, $this->createSpell(['name' => 'Test Redirect Spell']), $this->createSpell(['name' => 'Test Redirect Spell'])] as $spell) {
                NpcSpell::query()->create(['npc_id' => $npc->id, 'spell_id' => $spell->id]);
            }

            // Act
            $response = $this->get(route('spell.compendium.show', $hidden));

            // Assert
            $response->assertNotFound();
        } finally {
            NpcSpell::query()->where('npc_id', $npc->id)->delete();
        }
    }

    #[Test]
    public function show_givenHiddenSpell_returnsNotFound(): void
    {
        // Arrange
        $spell = $this->createSpell(['hidden_on_map' => true]);

        // Act
        $response = $this->get(route('spell.compendium.show', $spell));

        // Assert
        $response->assertNotFound();
    }

    #[Test]
    public function get_givenNoDungeonId_returnsAllSpells(): void
    {
        // Act
        $response = $this->call('GET', route('ajax.spell.compendium.search'), $this->datatableParams, [], [], [
            'HTTP_X-Requested-With' => 'XMLHttpRequest',
        ]);

        // Assert
        $response->assertOk();
        $data = $response->json();
        $this->assertArrayHasKey('data', $data);
        $this->assertArrayHasKey('recordsTotal', $data);
        $this->assertGreaterThan(0, $data['recordsTotal']);
    }

    #[Test]
    public function get_givenNonExistentDungeonId_returnsUnprocessableContent(): void
    {
        // Arrange
        $params = array_merge($this->datatableParams, ['dungeon_id' => -1]);

        // Act
        $response = $this->call('GET', route('ajax.spell.compendium.search'), $params, [], [], [
            'HTTP_X-Requested-With' => 'XMLHttpRequest',
        ]);

        // Assert
        $response->assertUnprocessable();
    }

    #[Test]
    public function get_givenDungeonFilter_returnsOnlySpellsForDungeon(): void
    {
        // Arrange - the couplings are created here rather than picked out of the seed data. Since #3989
        // stopped MDT coupling NPC spells, `spell_dungeons` seeds empty, so every dungeon returned zero
        // rows and the loop below asserted nothing at all. Two dungeons, so the filter is provably
        // filtering rather than just returning everything it has
        [$dungeon]      = $this->findDungeon(dungeonActive: true);
        [$otherDungeon] = $this->findDungeon(dungeonActive: true, constraint: static fn(Builder $query) => $query->where('id', '!=', $dungeon->id));

        // An empty search still ORs `LIKE '%%'` over the spell and dungeon name translations, which drops a row
        // where both are NULL - and the drawn dungeon's name is not guaranteed to be a translated key
        $translatedName = Translation::query()->where('locale', 'en_US')->orderBy('id')->value('key');
        $this->assertNotNull($translatedName);

        $includedSpell = $this->createSpell(['name' => $translatedName]);
        $excludedSpell = $this->createSpell(['name' => $translatedName]);

        // Collected as they are created, so a throw on the second one still hands the first to the finally.
        // `spell_dungeons` seeds empty on a shared MySQL server, so a leak here is permanent
        $couplings = collect();

        try {
            $couplings->push(SpellDungeon::create(['spell_id' => $includedSpell->id, 'dungeon_id' => $dungeon->id]));
            $couplings->push(SpellDungeon::create(['spell_id' => $excludedSpell->id, 'dungeon_id' => $otherDungeon->id]));

            // Act
            $response = $this->call('GET', route('ajax.spell.compendium.search'), array_merge($this->datatableParams, [
                'dungeon_id' => $dungeon->id,
            ]), [], [], ['HTTP_X-Requested-With' => 'XMLHttpRequest']);

            // Assert
            $response->assertOk();
            $data = $response->json();
            $this->assertArrayHasKey('data', $data);

            $returnedSpellIds = array_column($data['data'], 'id');

            // Page 1 holds the whole result set, so the two checks below are not at pagination's mercy
            $this->assertSame(count($returnedSpellIds), $data['recordsFiltered']);
            $this->assertContains($includedSpell->id, $returnedSpellIds);
            $this->assertNotContains($excludedSpell->id, $returnedSpellIds);

            foreach ($data['data'] as $spell) {
                $this->assertTrue(
                    SpellDungeon::where('spell_id', $spell['id'])
                        ->where('dungeon_id', $dungeon->id)
                        ->exists(),
                );
            }
        } finally {
            SpellDungeon::query()->whereIn('id', $couplings->pluck('id'))->delete();
        }
    }

    #[Test]
    public function get_givenHiddenSpellInDungeon_omitsItFromTheResults(): void
    {
        // Arrange - a visible spell alongside it, so an empty result cannot pass for the hidden one being filtered
        [$dungeon] = $this->findDungeon(dungeonActive: true);

        $translatedName = Translation::query()->where('locale', 'en_US')->orderBy('id')->value('key');
        $this->assertNotNull($translatedName);

        $visibleSpell = $this->createSpell(['name' => $translatedName]);
        $hiddenSpell  = $this->createSpell(['name' => $translatedName, 'hidden_on_map' => true]);

        $couplings = collect();

        try {
            $couplings->push(SpellDungeon::create(['spell_id' => $visibleSpell->id, 'dungeon_id' => $dungeon->id]));
            $couplings->push(SpellDungeon::create(['spell_id' => $hiddenSpell->id, 'dungeon_id' => $dungeon->id]));

            // Act
            $response = $this->call('GET', route('ajax.spell.compendium.search'), array_merge($this->datatableParams, [
                'dungeon_id' => $dungeon->id,
                'length'     => 500,
            ]), [], [], ['HTTP_X-Requested-With' => 'XMLHttpRequest']);

            // Assert
            $response->assertOk();
            $returnedSpellIds = array_column($response->json('data'), 'id');
            $this->assertContains($visibleSpell->id, $returnedSpellIds);
            $this->assertNotContains($hiddenSpell->id, $returnedSpellIds);
        } finally {
            SpellDungeon::query()->whereIn('id', $couplings->pluck('id'))->delete();
        }
    }

    #[Test]
    #[DataProvider('localizedSpellNameProvider')]
    public function get_givenNonEnglishLocale_returnsSpellNameInThatLocaleOrEnglish(string $localizedName, string $expectedName): void
    {
        // Arrange
        [$dungeon] = $this->findDungeon(dungeonActive: true);
        $nameKey   = sprintf('spells.test_%d', random_int(100_000_000, 999_999_999));
        $spell     = $this->createSpell(['name' => $nameKey]);

        $translations = collect();
        $couplings    = collect();

        try {
            $translations->push(Translation::create(['locale' => 'en_US', 'key' => $nameKey, 'translation' => 'English Spell Name']));
            $translations->push(Translation::create(['locale' => 'de_DE_ai', 'key' => $nameKey, 'translation' => $localizedName]));
            $couplings->push(SpellDungeon::create(['spell_id' => $spell->id, 'dungeon_id' => $dungeon->id]));

            // Act
            $response = $this->call('GET', route('ajax.spell.compendium.search'), array_merge($this->datatableParams, [
                'dungeon_id' => $dungeon->id,
                'lang'       => 'de_DE_ai',
            ]), [], [], ['HTTP_X-Requested-With' => 'XMLHttpRequest']);

            // Assert
            $response->assertOk();
            /** @var list<array<string, mixed>> $rows */
            $rows  = $response->json('data');
            $names = array_column($rows, 'name', 'id');
            $this->assertArrayHasKey($spell->id, $names);
            $this->assertSame($expectedName, $names[$spell->id]);
        } finally {
            SpellDungeon::query()->whereIn('id', $couplings->pluck('id'))->delete();
            Translation::query()->whereIn('id', $translations->pluck('id'))->delete();
        }
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function localizedSpellNameProvider(): array
    {
        return [
            'translated'   => ['Deutscher Zaubername', 'Deutscher Zaubername'],
            'untranslated' => ['', 'English Spell Name'],
        ];
    }

    #[Test]
    public function get_givenNonEnglishLocaleAndEnglishNameSearch_findsSpell(): void
    {
        // Arrange
        [$dungeon] = $this->findDungeon(dungeonActive: true);
        $nameKey   = sprintf('spells.test_%d', random_int(100_000_000, 999_999_999));
        $spell     = $this->createSpell(['name' => $nameKey]);

        $translations = collect();
        $couplings    = collect();

        try {
            $translations->push(Translation::create(['locale' => 'en_US', 'key' => $nameKey, 'translation' => 'Xyzzy English Spell Name']));
            $translations->push(Translation::create(['locale' => 'de_DE_ai', 'key' => $nameKey, 'translation' => 'Deutscher Zaubername']));
            $couplings->push(SpellDungeon::create(['spell_id' => $spell->id, 'dungeon_id' => $dungeon->id]));

            $params                    = array_merge($this->datatableParams, ['dungeon_id' => $dungeon->id, 'lang' => 'de_DE_ai']);
            $params['search']['value'] = 'Xyzzy English';

            // Act
            $response = $this->call('GET', route('ajax.spell.compendium.search'), $params, [], [], ['HTTP_X-Requested-With' => 'XMLHttpRequest']);

            // Assert
            $response->assertOk();
            $this->assertSame([$spell->id], array_column($response->json('data'), 'id'));
            $this->assertSame('Deutscher Zaubername', $response->json('data.0.name'));
        } finally {
            SpellDungeon::query()->whereIn('id', $couplings->pluck('id'))->delete();
            Translation::query()->whereIn('id', $translations->pluck('id'))->delete();
        }
    }

    #[Test]
    public function get_givenNonEnglishLocaleAndDungeonWithoutTranslation_showsAndFindsEnglishDungeonName(): void
    {
        // Arrange
        $dungeonNameKey = sprintf('dungeons.test_%d', random_int(100_000_000, 999_999_999));
        $spellNameKey   = sprintf('spells.test_%d', random_int(100_000_000, 999_999_999));
        $dungeon        = $this->createDungeon(['active' => true, 'name' => $dungeonNameKey], withMappingVersion: false, withDefaultFloor: false);
        $spell          = $this->createSpell(['name' => $spellNameKey]);

        $translations = collect();
        $couplings    = collect();

        try {
            $translations->push(Translation::create(['locale' => 'en_US', 'key' => $dungeonNameKey, 'translation' => 'Xyzzy English Dungeon']));
            $translations->push(Translation::create(['locale' => 'de_DE_ai', 'key' => $dungeonNameKey, 'translation' => '']));
            $translations->push(Translation::create(['locale' => 'en_US', 'key' => $spellNameKey, 'translation' => 'English Spell Name']));
            $couplings->push(SpellDungeon::create(['spell_id' => $spell->id, 'dungeon_id' => $dungeon->id]));

            $params                    = array_merge($this->datatableParams, ['dungeon_id' => $dungeon->id, 'lang' => 'de_DE_ai']);
            $params['search']['value'] = 'Xyzzy English Dungeon';

            // Act
            $response = $this->call('GET', route('ajax.spell.compendium.search'), $params, [], [], ['HTTP_X-Requested-With' => 'XMLHttpRequest']);

            // Assert
            $response->assertOk();
            $this->assertSame([$spell->id], array_column($response->json('data'), 'id'));
            $this->assertSame('Xyzzy English Dungeon', $response->json('data.0.dungeon_names'));
        } finally {
            SpellDungeon::query()->whereIn('id', $couplings->pluck('id'))->delete();
            Translation::query()->whereIn('id', $translations->pluck('id'))->delete();
        }
    }

    #[Test]
    #[DataProvider('localizedSpellNameProvider')]
    public function show_givenNonEnglishLocale_rendersSpellNameInThatLocaleOrEnglish(string $localizedName, string $expectedName): void
    {
        // Arrange
        $nameKey = sprintf('spells.%d', random_int(100_000_000, 999_999_999));
        app('translator')->addLines([$nameKey => 'English Spell Name'], 'en_US');
        app('translator')->addLines([$nameKey => $localizedName], 'de_DE_ai');
        $spell = $this->createSpell(['name' => $nameKey]);
        // The canonical slug is the name in the visitor's locale, so the URL is built in that locale too
        app()->setLocale('de_DE_ai');
        $url = route('spell.compendium.show', ['spell' => $spell, 'lang' => 'de_DE_ai']);

        // Act
        $response = $this->get($url);

        // Assert
        $response->assertOk();
        $response->assertSee(sprintf('<h1 class="h2 compendium_identity_title">%s</h1>', $expectedName), false);
    }

    #[Test]
    public function get_givenNameSearch_returnsValidResponse(): void
    {
        // Arrange
        $params                    = $this->datatableParams;
        $params['search']['value'] = 'a';

        // Act
        $response = $this->call('GET', route('ajax.spell.compendium.search'), $params, [], [], [
            'HTTP_X-Requested-With' => 'XMLHttpRequest',
        ]);

        // Assert
        $response->assertOk();
        $data = $response->json();
        $this->assertArrayHasKey('data', $data);
        $this->assertArrayHasKey('recordsTotal', $data);
    }
}
