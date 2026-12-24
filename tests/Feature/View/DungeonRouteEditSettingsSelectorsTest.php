<?php

namespace Tests\Feature\View;

use App\Models\Dungeon;
use App\Models\DungeonDifficulty;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\Laratrust\Role;
use App\Models\Team;
use App\Models\Team\TeamUserRole;
use App\Models\User;
use Dom\Element;
use Dom\HTMLDocument;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Traits\ProvidesDungeon;
use Tests\TestCases\PublicTestCase;

/**
 * The edit page holds the route settings, and the create route modal is loaded into the same page later. Both are the
 * same form, so the scripts of each may only find their own.
 */
#[Group('View')]
#[Group('DungeonRoute')]
final class DungeonRouteEditSettingsSelectorsTest extends PublicTestCase
{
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
                resolve:             static fn(Dungeon $dungeon) => true,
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
