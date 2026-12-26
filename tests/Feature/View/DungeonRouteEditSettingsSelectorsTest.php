<?php

namespace Tests\Feature\View;

use App\Models\Affix;
use App\Models\AffixGroup\AffixGroup;
use App\Models\Dungeon;
use App\Models\DungeonDifficulty;
use App\Models\DungeonKey;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\DungeonRoute\DungeonRouteAffixGroup;
use App\Models\Laratrust\Role;
use App\Models\Season;
use App\Models\Team;
use App\Models\Team\TeamUserRole;
use App\Models\User;
use App\Service\Season\SeasonServiceInterface;
use Dom\Element;
use Dom\HTMLDocument;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Traits\ProvidesDungeon;
use Tests\Fixtures\Traits\CreatesDungeon;
use Tests\TestCases\PublicTestCase;

/**
 * The edit page holds the route settings, and the create route modal is loaded into the same page later. Both are the
 * same form, so the scripts of each may only find their own.
 */
#[Group('View')]
#[Group('DungeonRoute')]
#[Group('full')]
final class DungeonRouteEditSettingsSelectorsTest extends PublicTestCase
{
    use CreatesDungeon;
    use ProvidesDungeon;

    #[Test]
    public function edit_givenTheCreateRouteModalInThePage_passesSelectorsThatOnlyFindTheirOwnForm(): void
    {
        // Arrange
        $owner        = null;
        $team         = null;
        $dungeonRoute = null;
        $partySize    = config('keystoneguru.party_size');
        $expected     = [
            'teamSelector'              => 1,
            'titleSelector'             => 1,
            'descriptionSelector'       => 1,
            'vanityKeySelector'         => 1,
            'levelSelector'             => 1,
            'attributesSelector'        => 1,
            'dungeonStartSelector'      => 1,
            'dungeonDifficultySelector' => 1,
            'demoSelector'              => 1,
            'affixesSelector'           => 1,
            'factionSelector'           => 1,
            'classSelector'             => $partySize,
            'specializationSelector'    => $partySize,
            'raceSelector'              => $partySize,
            'undoPartySelector'         => 1,
            'saveSelector'              => 1,
            'savingSelector'            => 1,
        ];

        try {
            // An admin with a team gets every optional field
            $owner = User::factory()->create();
            $owner->addRole(Role::query()->where('name', Role::ROLE_ADMIN)->firstOrFail());
            $team = Team::create([
                'public_key'   => Team::generateRandomPublicKey(),
                'name'         => 'Route settings selectors',
                'description'  => '',
                'invite_code'  => Team::generateRandomPublicKey(12, 'invite_code'),
                'default_role' => TeamUserRole::Member->value,
            ]);
            $team->addMember($owner, TeamUserRole::Admin);
            [$dungeon, $mappingVersion] = $this->findDungeon(
                facadeEnabled:       false,
                dungeonActive:       true,
                requireDefaultFloor: true,
                constraint:          static fn($query) => $query->has('seasonDungeons'),
            );
            $dungeonRoute = DungeonRoute::factory()->create([
                'author_id'          => $owner->id,
                'dungeon_id'         => $dungeon->id,
                'mapping_version_id' => $mappingVersion->id,
                'expires_at'         => null,
                'dungeon_difficulty' => DungeonDifficulty::TWENTY_FIVE_MAN->value,
            ]);

            // Act
            $editPage = $this->actingAs($owner)->followingRedirects()->get(route('dungeonroute.edit', [
                'dungeon'      => $dungeonRoute->dungeon,
                'dungeonroute' => $dungeonRoute,
                'title'        => $dungeonRoute->getTitleSlug(),
            ]));
            $createModal = $this->actingAs($owner)->get(
                route('ajax.view', ['view' => 'common.modal.createroute']),
                ['X-Requested-With' => 'XMLHttpRequest'],
            );

            // Assert
            $editPage->assertOk();
            $createModal->assertOk();
            $document = HTMLDocument::createFromString((string)$editPage->content(), LIBXML_NOERROR);
            $modal    = $document->getElementById('create_route_modal');
            $this->assertNotNull($modal);
            $modal->innerHTML = (string)$createModal->content();

            $this->assertSame([], $this->findDuplicateIds($document));

            $options = $this->findInlineOptions((string)$editPage->content(), 'dungeonroute/edit');
            $found   = [];
            foreach (array_keys($expected) as $option) {
                $found[$option] = isset($options[$option]) ? $document->querySelectorAll($options[$option])->length : null;
            }
            $this->assertSame($expected, $found);

            $difficultySelect = 'common/dungeonroute/create/dungeondifficultyselect';
            $this->assertSame(
                DungeonDifficulty::TWENTY_FIVE_MAN->value,
                $this->findInlineOptions((string)$editPage->content(), $difficultySelect)['selectedDungeonDifficulty'] ?? null,
            );
            $this->assertNull($this->findInlineOptions((string)$createModal->content(), $difficultySelect)['selectedDungeonDifficulty']);

            foreach (['edit_route_settings_modal' => $editPage, 'create' => $createModal] as $formId => $response) {
                $content = (string)$response->content();
                $form    = $document->getElementById($formId);
                $this->assertNotNull($form);
                $this->assertScriptsFindTheirFieldsIn($form, $document, [
                    ...array_intersect_key($this->findInlineOptions($content, 'common/forms/createroute'), array_flip(['levelSelector', 'dungeonSelector'])),
                    ...array_intersect_key($this->findInlineOptions($content, 'common/group/affixes'), array_flip(['selectSelector'])),
                    ...array_intersect_key($this->findInlineOptions($content, 'common/group/composition'), array_flip(['rootSelector', 'factionSelector'])),
                ]);
                $this->assertEveryLabelHasAField($form);
                $this->assertCount(1, $form->querySelectorAll('select[name="attributes[]"]'));
                $this->assertCount(1, $form->querySelectorAll('select[name="route_select_affixes[]"]'));
            }
        } finally {
            $dungeonRoute?->delete();
            $team?->delete();
            $owner?->delete();
        }
    }

    #[Test]
    #[DataProvider('ownSeasonDataProvider')]
    public function edit_givenRouteOfASeasonBeforeTheDungeonsNewest_offersTheAffixGroupsAndKeyLevelsOfItsOwn(int $seasonId, bool $teeming): void
    {
        // Arrange
        $season        = Season::with('affixGroups')->findOrFail($seasonId);
        $affixGroupIds = array_values($season->affixGroups
            ->filter(static fn(AffixGroup $affixGroup): bool => $affixGroup->hasAffix(Affix::AFFIX_TEEMING) === $teeming)
            ->pluck('id')
            ->all());
        $this->assertNotEmpty($affixGroupIds);
        $dungeonRoute = $this->createRouteForSettings(['season_id' => $seasonId, 'teeming' => $teeming]);
        DungeonRouteAffixGroup::create(['dungeon_route_id' => $dungeonRoute->id, 'affix_group_id' => $affixGroupIds[0]]);

        try {
            // Act
            $content = $this->getEditPage($dungeonRoute);

            // Assert
            $this->assertSame($affixGroupIds, $this->findOfferedAffixGroupIds($content));
            $affixOptions = $this->findInlineOptions($content, 'common/group/affixes');
            $this->assertSame([$dungeonRoute->dungeon_id => $seasonId], $affixOptions['dungeonSeasonIds']);
            $this->assertSame($affixGroupIds, array_column($affixOptions['seasons'][$seasonId]['affix_groups'], 'id'));
            $this->assertSame([$affixGroupIds[0]], $affixOptions['defaultSelected']);
            $this->assertSame(
                ['key_level_min' => $season->key_level_min, 'key_level_max' => $season->key_level_max],
                $this->findInlineOptions($content, 'common/forms/createroute')['routeSeason'],
            );
        } finally {
            $dungeonRoute->delete();
        }
    }

    /**
     * @return array<string, array{0: int, 1: bool}> Season id, and whether the route has teeming.
     */
    public static function ownSeasonDataProvider(): array
    {
        return [
            'season with other key levels'          => [Season::SEASON_DF_S1, false],
            'season with teeming, route without it' => [Season::SEASON_BFA_S4, false],
            'season with teeming, route with it'    => [Season::SEASON_BFA_S4, true],
        ];
    }

    /**
     * @param list<int> $storedAffixGroupIds
     * @param list<int> $expectedAffixGroupIds
     */
    #[Test]
    #[DataProvider('storedAffixGroupsDataProvider')]
    public function edit_givenStoredAffixGroups_offersThemWithTheRestOfTheirSeason(?int $seasonId, bool $teeming, array $storedAffixGroupIds, array $expectedAffixGroupIds): void
    {
        // Arrange
        $dungeonRoute = $this->createRouteForSettings(['season_id' => $seasonId, 'teeming' => $teeming]);
        foreach ($storedAffixGroupIds as $affixGroupId) {
            DungeonRouteAffixGroup::create(['dungeon_route_id' => $dungeonRoute->id, 'affix_group_id' => $affixGroupId]);
        }

        try {
            // Act
            $content = $this->getEditPage($dungeonRoute);

            // Assert
            $this->assertSame($expectedAffixGroupIds, $this->findOfferedAffixGroupIds($content));
            $affixOptions    = $this->findInlineOptions($content, 'common/group/affixes');
            $offeredSeasonId = array_key_first($affixOptions['seasons']);
            $this->assertSame([$dungeonRoute->dungeon_id => $offeredSeasonId], $affixOptions['dungeonSeasonIds']);
            $this->assertSame($expectedAffixGroupIds, array_column($affixOptions['seasons'][$offeredSeasonId]['affix_groups'], 'id'));
            $this->assertSame($storedAffixGroupIds, $affixOptions['defaultSelected']);
        } finally {
            $dungeonRoute->delete();
        }
    }

    /**
     * @return array<string, array{0: int|null, 1: bool, 2: list<int>, 3: list<int>}> Season id of the route, whether it
     *                                                                                has teeming, its affix groups, and
     *                                                                                the ones offered.
     */
    public static function storedAffixGroupsDataProvider(): array
    {
        $bfaS1WithoutTeeming = [1, 2, 4, 5, 7, 8, 9, 10, 12];

        return [
            'no season'                           => [null, false, [1, 2], $bfaS1WithoutTeeming],
            'season none of them is of'           => [Season::SEASON_DF_S2, false, [1, 2], $bfaS1WithoutTeeming],
            'most of one season'                  => [null, false, [1, 2, 109], [...$bfaS1WithoutTeeming, 109]],
            'as many of two seasons'              => [null, false, [1, 109], [1, ...range(109, 118)]],
            'most of another season than its own' => [Season::SEASON_DF_S2, false, [1, 2, 109], [1, 2, ...range(109, 118)]],
            'teeming in a season without it'      => [Season::SEASON_DF_S2, true, [109], range(109, 118)],
            'teeming group without teeming'       => [Season::SEASON_BFA_S1, false, [3], [1, 2, 3, 4, 5, 7, 8, 9, 10, 12]],
        ];
    }

    #[Test]
    public function edit_givenRouteWithoutSeasonAndAffixGroups_offersThoseOfTheDungeonsNewestSeason(): void
    {
        // Arrange
        $dungeonRoute = $this->createRouteForSettings(['season_id' => null]);

        try {
            $seasonService = app(SeasonServiceInterface::class);
            $newestSeason  = $seasonService->getUpcomingSeasonForDungeon($dungeonRoute->dungeon)
                ?? $seasonService->getMostRecentSeasonForDungeon($dungeonRoute->dungeon)
                ?? $this->fail('The dungeon has no season');

            // Act
            $content = $this->getEditPage($dungeonRoute);

            // Assert
            $this->assertSame($newestSeason->affixGroups->pluck('id')->all(), $this->findOfferedAffixGroupIds($content));
            $affixOptions = $this->findInlineOptions($content, 'common/group/affixes');
            $this->assertSame([$dungeonRoute->dungeon_id => $newestSeason->id], $affixOptions['dungeonSeasonIds']);
            $this->assertSame([], $affixOptions['defaultSelected']);
            $this->assertNull($this->findInlineOptions($content, 'common/forms/createroute')['routeSeason']);
        } finally {
            $dungeonRoute->delete();
        }
    }

    #[Test]
    #[DataProvider('seasonMembershipDataProvider')]
    public function edit_givenRoute_offersKeyLevelsAndAffixesOnlyForADungeonOfASeason(bool $hasBeenInSeason, int $expectedFields): void
    {
        // Arrange
        $attributes = [];
        if (!$hasBeenInSeason) {
            $dungeon    = $this->createDungeon(['active' => true]);
            $attributes = ['dungeon_id' => $dungeon->id, 'mapping_version_id' => $dungeon->getCurrentMappingVersionOrFail()->id, 'season_id' => null];
        }
        $dungeonRoute = $this->createRouteForSettings($attributes);

        try {
            // Act
            $document = HTMLDocument::createFromString($this->getEditPage($dungeonRoute), LIBXML_NOERROR);

            // Assert
            $this->assertCount(1, $document->querySelectorAll('#route_settings_dungeon_route_title'));
            $this->assertCount($expectedFields, $document->querySelectorAll('#route_settings_dungeon_route_level'));
            $this->assertCount($expectedFields, $document->querySelectorAll('#route_settings_route_select_affixes'));
        } finally {
            $dungeonRoute->delete();
        }
    }

    /**
     * @return array<string, array{0: bool, 1: int}>
     */
    public static function seasonMembershipDataProvider(): array
    {
        return [
            'dungeon of a season'     => [true, 1],
            'dungeon outside seasons' => [false, 0],
        ];
    }

    /**
     * A route for a dungeon that is in the current season.
     *
     * @param array<string, mixed> $attributes
     */
    private function createRouteForSettings(array $attributes): DungeonRoute
    {
        $dungeon = Dungeon::where('key', DungeonKey::RUBY_LIFE_POOLS->value)->firstOrFail();

        return DungeonRoute::factory()->create([
            'author_id'          => User::query()->firstOrFail()->id,
            'dungeon_id'         => $dungeon->id,
            'mapping_version_id' => $dungeon->getCurrentMappingVersionOrFail()->id,
            'expires_at'         => null,
            ...$attributes,
        ]);
    }

    private function getEditPage(DungeonRoute $dungeonRoute): string
    {
        $response = $this->actingAs($dungeonRoute->author ?? $this->fail('The route has no author'))->followingRedirects()->get(route('dungeonroute.edit', [
            'dungeon'      => $dungeonRoute->dungeon,
            'dungeonroute' => $dungeonRoute,
            'title'        => $dungeonRoute->getTitleSlug(),
        ]));
        $response->assertOk();

        return (string)$response->content();
    }

    /**
     * @return list<int>
     */
    private function findOfferedAffixGroupIds(string $content): array
    {
        $ids      = [];
        $document = HTMLDocument::createFromString($content, LIBXML_NOERROR);
        foreach ($document->querySelectorAll('#route_settings_route_select_affixes_list_custom .affix_list_row') as $row) {
            $ids[] = (int)$row->getAttribute('data-id');
        }

        return $ids;
    }

    /**
     * @return array<string, mixed>
     */
    private function findInlineOptions(string $content, string $path): array
    {
        $pattern = sprintf("/_inlineManager\\.init\\('[^']+', '%s', (.+)\\);/", preg_quote($path, '/'));
        $this->assertTrue(preg_match($pattern, $content, $matches) === 1, sprintf('No inline code for %s', $path));

        return json_decode($matches[1], true, flags: JSON_THROW_ON_ERROR);
    }

    /**
     * @return list<string>
     */
    private function findDuplicateIds(HTMLDocument $document): array
    {
        $ids = [];
        foreach ($document->querySelectorAll('[id]') as $element) {
            $ids[] = (string)$element->getAttribute('id');
        }
        $this->assertNotEmpty($ids);

        return array_keys(array_filter(array_count_values($ids), static fn(int $count): bool => $count > 1));
    }

    /**
     * @param array<string, string> $selectors
     */
    private function assertScriptsFindTheirFieldsIn(Element $form, HTMLDocument $document, array $selectors): void
    {
        $this->assertCount(5, $selectors);
        foreach ($selectors as $option => $selector) {
            $elements = $document->querySelectorAll($selector);
            $this->assertCount(1, $elements, sprintf('%s: %s', $option, $selector));
            $this->assertTrue($form->contains($elements->item(0)), sprintf('%s finds another form: %s', $option, $selector));
        }
    }

    private function assertEveryLabelHasAField(Element $form): void
    {
        $without = [];
        $labels  = $form->querySelectorAll('label[for]');
        $this->assertGreaterThan(0, $labels->length);
        foreach ($labels as $label) {
            $for = (string)$label->getAttribute('for');
            if ($form->querySelector(sprintf('[id="%s"]', $for)) === null) {
                $without[] = $for;
            }
        }
        $this->assertSame([], $without);
    }
}
