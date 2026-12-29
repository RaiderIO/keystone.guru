<?php

namespace Tests\Feature\View;

use App\Features\CreatorProfiles;
use App\Models\DungeonRoute\DungeonRouteCollection;
use App\Models\Laratrust\Role;
use App\Models\Npc\Npc;
use App\Models\Team;
use App\Models\Team\TeamUserRole;
use App\Models\TeamUser;
use App\Models\User;
use Dom\Element;
use Dom\HTMLDocument;
use Laravel\Pennant\Feature;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Fixtures\Traits\GeneratesRetailCompendiumUrls;
use Tests\TestCases\PublicTestCase;

/**
 * The page header every sitepage view renders: a trail of parent pages (left out when the only parent
 * is the home page), a left-aligned h1 and the page's actions on the same row.
 */
#[Group('PageHeader')]
final class PageHeaderTest extends PublicTestCase
{
    use GeneratesRetailCompendiumUrls;

    #[Test]
    public function terms_givenGuest_rendersNoTrailAndOneLeftAlignedHeading(): void
    {
        // Arrange & Act
        $document = $this->renderDocument(route('legal.terms'));

        // Assert
        $this->assertCount(0, $document->querySelectorAll('nav[aria-label="breadcrumb"]'));

        $headings = $document->querySelectorAll('h1');
        $this->assertCount(1, $headings);
        $heading = $headings->item(0);
        $this->assertNotNull($heading);
        $this->assertSame(__('view_legal.terms.header'), trim((string)$heading->textContent));
        $this->assertContains('h3', $this->classesOf($heading));
        $this->assertNotNull($heading->closest('.page_header'));
        $this->assertNoCenteredAncestor($heading);
    }

    #[Test]
    public function npcCompendiumShow_givenNpc_rendersParentTrailWithoutTheCurrentPage(): void
    {
        // Arrange
        $npc = Npc::query()->has('dungeons')->firstOrFail();

        // Act
        $document = $this->renderDocument(route('npc.compendium.show', $npc));

        // Assert
        $trails = $document->querySelectorAll('nav[aria-label="breadcrumb"]');
        $this->assertCount(1, $trails);
        $trail = $trails->item(0);
        $this->assertNotNull($trail);
        $crumbs = array_map(
            static fn(Element $item) => trim((string)$item->textContent),
            iterator_to_array($trail->querySelectorAll('.breadcrumb-item')),
        );
        $this->assertSame([
            __('breadcrumbs.home.front_page'),
            __('breadcrumbs.home.compendium.npc'),
        ], $crumbs);
        $this->assertNull($trail->querySelector('[aria-current="page"]'));
    }

    #[Test]
    public function teamList_givenHeaderAddition_rendersTheActionsOnTheHeadingRow(): void
    {
        // Arrange
        $user = $this->createUser();
        $team = $this->createTeam($user);

        try {
            // Act
            $document = $this->renderDocument(route('team.list'), $user);

            // Assert
            $heading = $document->querySelector('h1');
            $this->assertNotNull($heading);
            $this->assertSame(__('view_team.list.header'), trim((string)$heading->textContent));
            $this->assertContains('me-auto', $this->classesOf($heading));

            $header = $heading->parentElement;
            $this->assertNotNull($header);
            $this->assertContains('page_header', $this->classesOf($header));
            $this->assertContains('d-flex', $this->classesOf($header));
            $action = $header->querySelector(sprintf('a[href="%s"]', route('team.new')));
            $this->assertNotNull($action, 'The header-addition action belongs in the page header');
            $this->assertSame($header, $action->parentElement?->parentElement);
            $this->assertNoCenteredAncestor($heading);
        } finally {
            $this->deleteTeam($team);
            $user->delete();
        }
    }

    #[Test]
    public function collectionEdit_givenOwner_rendersTheActionsAsAFlexGroupInReadingOrder(): void
    {
        // Arrange
        $user = User::factory()->create(['legal_agreed' => true]);
        $user->addRole(Role::ROLE_USER);
        Feature::for($user)->activate(CreatorProfiles::class);
        $dungeonRouteCollection = DungeonRouteCollection::factory()->create(['user_id' => $user->id]);

        try {
            // Act
            $document = $this->renderDocument(route('collection.edit', ['dungeonRouteCollection' => $dungeonRouteCollection]), $user);

            // Assert
            $actions = $document->querySelector('.page_header .page_header_actions');
            $this->assertNotNull($actions);
            $this->assertContains('d-flex', $this->classesOf($actions));

            $buttons = iterator_to_array($actions->querySelectorAll('.btn'));
            $this->assertSame([
                __('view_collection.edit.view_collection'),
                __('view_collection.edit.duplicate'),
            ], array_map(static fn(Element $button) => trim((string)$button->textContent), $buttons));
            foreach ($buttons as $button) {
                $this->assertNotContains('float-end', $this->classesOf($button), 'Floats reverse the visual order of the actions');
            }
        } finally {
            $dungeonRouteCollection->delete();
            Feature::for($user)->forget(CreatorProfiles::class);
            $user->delete();
        }
    }

    #[Test]
    public function profileEdit_givenSideMenu_rendersTheMenuAndContentInTheFullWidthContainer(): void
    {
        // Arrange
        $user = $this->createUser();

        try {
            // Act
            $document = $this->renderDocument(route('profile.edit'), $user);

            // Assert
            $wrapper = $this->classesOf($document->querySelector('.page_header')?->parentElement);
            $this->assertContains('container', $wrapper);
            $this->assertNotContains('col-md-8', $wrapper, 'The content needs the full container width');
            $this->assertNotNull($document->querySelector('.col-xl-2.rounded-start'), 'The menu column stays narrow');
            $this->assertNotNull($document->querySelector('.col-xl-10.rounded-end'), 'The content column keeps the rest of the row');
        } finally {
            $user->delete();
        }
    }

    #[Test]
    public function teamEdit_givenRoutesTable_rendersTheContentWiderThanTheDefaultColumn(): void
    {
        // Arrange
        $user = $this->createUser();
        $team = $this->createTeam($user);

        try {
            // Act
            $document = $this->renderDocument(route('team.edit', $team), $user);

            // Assert
            $wrapper = $this->classesOf($document->querySelector('.page_header')?->parentElement);
            $this->assertContains('container', $wrapper);
            $this->assertNotContains('col-md-8', $wrapper, 'The routes table needs more than the default column');
        } finally {
            $this->deleteTeam($team);
            $user->delete();
        }
    }

    #[Test]
    public function teamEdit_givenTrailToTheTeamList_rendersNoHeaderActionRepeatingIt(): void
    {
        // Arrange
        $user = $this->createUser();
        $team = $this->createTeam($user);

        try {
            // Act
            $document = $this->renderDocument(route('team.edit', $team), $user);

            // Assert
            $links = $document->querySelectorAll(sprintf('.page_header a[href="%s"]', route('team.list')));
            $this->assertCount(1, $links);
            $this->assertNotNull($links->item(0)?->closest('nav'), 'The only link back to the team list is its breadcrumb');
        } finally {
            $this->deleteTeam($team);
            $user->delete();
        }
    }

    #[Test]
    #[DataProvider('createActionProvider')]
    public function headerCreateAction_givenListPage_rendersTheSuccessButton(string $listRouteName, string $createRouteName): void
    {
        // Arrange
        $user = $this->createUser();
        $team = $this->createTeam($user);
        Feature::for($user)->activate(CreatorProfiles::class);

        try {
            // Act
            $document = $this->renderDocument(route($listRouteName), $user);

            // Assert
            $action = $document->querySelector(sprintf('.page_header_actions a[href="%s"]', route($createRouteName)));
            $this->assertNotNull($action);
            $this->assertContains('btn-success', $this->classesOf($action));
        } finally {
            Feature::for($user)->forget(CreatorProfiles::class);
            $this->deleteTeam($team);
            $user->delete();
        }
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function createActionProvider(): array
    {
        return [
            'team list'       => ['team.list', 'team.new'],
            'collection list' => ['collections.index', 'collection.new'],
        ];
    }

    private function createUser(): User
    {
        $user = User::factory()->create(['legal_agreed' => true]);
        $user->addRole(Role::ROLE_USER);

        return $user;
    }

    private function createTeam(User $admin): Team
    {
        $team = Team::create([
            'public_key'   => Team::generateRandomPublicKey(),
            'name'         => sprintf('ZzHeader %s', substr(uniqid(), -8)),
            'description'  => null,
            'invite_code'  => Team::generateRandomPublicKey(12, 'invite_code'),
            'icon_file_id' => -1,
        ]);
        TeamUser::create(['team_id' => $team->id, 'user_id' => $admin->id, 'role' => TeamUserRole::Admin]);

        return $team;
    }

    private function deleteTeam(Team $team): void
    {
        TeamUser::query()->where('team_id', $team->id)->delete();
        $team->delete();
    }

    private function renderDocument(string $url, ?User $user = null): HTMLDocument
    {
        if ($user !== null) {
            $this->actingAs($user);
        }

        $content = (string)$this->get($url)->assertOk()->getContent();

        return HTMLDocument::createFromString($content, LIBXML_NOERROR);
    }

    /**
     * @return list<string>
     */
    private function classesOf(?Element $element): array
    {
        return array_values(array_filter(explode(' ', $element?->getAttribute('class') ?? ''), static fn(string $class) => $class !== ''));
    }

    private function assertNoCenteredAncestor(Element $element): void
    {
        $this->assertNull($element->closest('.text-center'), 'The page heading must not be centered');
    }
}
