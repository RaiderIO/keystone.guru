<?php

namespace Tests\Feature\View;

use App\Models\Dungeon;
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
 * The edit page tells its script where the fields of the route settings are. The create route modal, loaded into the
 * same page later, holds the same form with the same ids.
 */
#[Group('View')]
#[Group('DungeonRoute')]
final class DungeonRouteEditSettingsSelectorsTest extends PublicTestCase
{
    use ProvidesDungeon;

    #[Test]
    public function edit_givenASecondRouteFormInThePage_passesSelectorsThatOnlyFindTheSettingsForm(): void
    {
        // Arrange
        $owner        = null;
        $team         = null;
        $dungeonRoute = null;
        $partySize    = config('keystoneguru.party_size');
        $expected     = [
            'teamSelector'           => 1,
            'titleSelector'          => 1,
            'descriptionSelector'    => 1,
            'vanityKeySelector'      => 1,
            'levelSelector'          => 1,
            'attributesSelector'     => 1,
            'dungeonStartSelector'   => 1,
            'demoSelector'           => 1,
            'affixesSelector'        => 1,
            'factionSelector'        => 1,
            'classSelector'          => $partySize,
            'specializationSelector' => $partySize,
            'raceSelector'           => $partySize,
            'undoPartySelector'      => 1,
            'saveSelector'           => 1,
            'savingSelector'         => 1,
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
            ]);

            // Act
            $response = $this->actingAs($owner)->followingRedirects()->get(route('dungeonroute.edit', [
                'dungeon'      => $dungeonRoute->dungeon,
                'dungeonroute' => $dungeonRoute,
                'title'        => $dungeonRoute->getTitleSlug(),
            ]));

            // Assert
            $response->assertOk();
            $content = (string)$response->content();
            $this->assertTrue(preg_match("/_inlineManager\\.init\\('[^']+', 'dungeonroute\\/edit', (.+)\\);/", $content, $matches) === 1);
            $options = json_decode($matches[1], true, flags: JSON_THROW_ON_ERROR);

            $document     = HTMLDocument::createFromString($content, LIBXML_NOERROR);
            $settingsForm = $document->getElementById('edit_route_settings_modal');
            $this->assertNotNull($settingsForm);
            $secondForm = $settingsForm->cloneNode(true);
            $this->assertInstanceOf(Element::class, $secondForm);
            $secondForm->setAttribute('id', 'create_route_modal');
            $document->querySelector('body')?->prepend($secondForm);

            $found = [];
            foreach (array_keys($expected) as $option) {
                $found[$option] = isset($options[$option]) ? $document->querySelectorAll($options[$option])->length : null;
            }
            $this->assertSame($expected, $found);
        } finally {
            $dungeonRoute?->delete();
            $team?->delete();
            $owner?->delete();
        }
    }
}
