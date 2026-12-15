<?php

namespace Tests\Feature\View;

use App\Models\CharacterClass;
use App\Models\Dungeon;
use App\Models\Expansion;
use App\Models\GameVersion\GameVersion;
use App\Models\Laratrust\Role;
use App\Models\Npc\Npc;
use App\Models\Team;
use App\Models\Team\TeamUserRole;
use App\Models\TeamUser;
use App\Models\User;
use Dom\Element;
use Dom\HTMLDocument;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Fixtures\Traits\GeneratesRetailCompendiumUrls;
use Tests\TestCases\PublicTestCase;

/**
 * Every sitepage renders exactly one h1, content headings never skip a level, and the breadcrumb
 * trail only holds linked or plain parent crumbs.
 */
#[Group('PageHeader')]
final class PageHeadingStructureTest extends PublicTestCase
{
    use GeneratesRetailCompendiumUrls;

    /**
     * @param array<string, string> $parameters
     */
    #[Test]
    #[DataProvider('heroPageProvider')]
    public function page_givenHeroPage_rendersOneVisuallyHiddenH1(string $routeName, array $parameters, string $expectedHeading): void
    {
        // Arrange
        $url = route($routeName, $parameters);

        // Act
        $document = $this->renderDocument($url);

        // Assert
        $headings = $document->querySelectorAll('h1');
        $this->assertCount(1, $headings);
        $this->assertSame(__($expectedHeading), trim((string)$headings->item(0)?->textContent));
        $this->assertSame('visually-hidden', $headings->item(0)?->getAttribute('class'));
    }

    /**
     * @return array<string, array{string, array<string, string>, string}>
     */
    public static function heroPageProvider(): array
    {
        return [
            'home'    => ['home', [], 'view_home.header'],
            'popular' => ['dungeonroutes.popular', ['gameVersion' => GameVersion::GAME_VERSION_RETAIL], 'controller.dungeonroutediscover.popular'],
            'affixes' => ['misc.affixes', [], 'view_misc.affixes.title'],
        ];
    }

    #[Test]
    public function discoverExpansion_givenGuest_rendersOneVisibleH1NamingTheExpansion(): void
    {
        // Arrange
        $expansion = Expansion::query()->where('key', Expansion::EXPANSION_TWW)->firstOrFail();
        $url       = route('dungeonroutes.expansion', ['expansion' => $expansion]);

        // Act
        $document = $this->renderDocument($url);

        // Assert
        $headings = $document->querySelectorAll('h1');
        $this->assertCount(1, $headings);
        $heading = $headings->item(0);
        $this->assertNotNull($heading);
        $this->assertSame(sprintf('%s routes', __($expansion->name)), trim((string)$heading->textContent));
        $this->assertNotContains('visually-hidden', explode(' ', (string)$heading->getAttribute('class')));
        $this->assertNotNull($heading->closest('.page_header'));
    }

    #[Test]
    public function discoverDungeon_givenGuest_rendersOneVisibleH1NamingTheDungeon(): void
    {
        // Arrange
        /** @var Dungeon $dungeon */
        $dungeon = Dungeon::query()
            ->where('active', true)
            ->whereNotNull('challenge_mode_id')
            ->get()
            ->first(static fn(Dungeon $dungeon) => $dungeon->getCurrentMappingVersion(null, null) !== null);
        $url = route('dungeonroutes.discoverdungeon', [
            'gameVersion' => GameVersion::findOrFail(self::currentMappingVersion($dungeon)->game_version_id),
            'dungeon'     => $dungeon,
        ]);

        // Act
        $document = $this->renderDocument($url);

        // Assert
        $headings = $document->querySelectorAll('h1');
        $this->assertCount(1, $headings);
        $heading = $headings->item(0);
        $this->assertNotNull($heading);
        $this->assertSame(sprintf('%s routes', __($dungeon->name)), trim((string)$heading->textContent));
        $this->assertNotContains('visually-hidden', explode(' ', (string)$heading->getAttribute('class')));
        $this->assertNotNull($heading->closest('.page_header'));
    }

    #[Test]
    #[DataProvider('compendiumShowProvider')]
    public function compendiumShow_givenSubject_rendersItsNameAsTheOnlyH1(string $routeName): void
    {
        // Arrange
        $npc            = Npc::query()->has('dungeons')->firstOrFail();
        $characterClass = CharacterClass::query()->firstOrFail();
        [$url, $name]   = match ($routeName) {
            'npc.compendium.show'   => [route($routeName, $npc), __($npc->name)],
            'compendium.class.show' => [route($routeName, $characterClass), __($characterClass->name)],
            default                 => $this->fail(sprintf('No subject for %s', $routeName)),
        };

        // Act
        $document = $this->renderDocument($url);

        // Assert
        $headings = $document->querySelectorAll('h1');
        $this->assertCount(1, $headings);
        $this->assertSame($name, trim((string)$headings->item(0)?->textContent));
        $this->assertNoSkippedHeadingLevel($document);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function compendiumShowProvider(): array
    {
        return [
            'npc'   => ['npc.compendium.show'],
            'class' => ['compendium.class.show'],
        ];
    }

    #[Test]
    public function login_givenGuest_rendersTheFormTitleAsTheOnlyH1(): void
    {
        // Arrange
        $url = route('login');

        // Act
        $document = $this->renderDocument($url);

        // Assert
        $headings = $document->querySelectorAll('h1');
        $this->assertCount(1, $headings);
        $this->assertSame('login_heading', $headings->item(0)?->getAttribute('id'));
        $this->assertNoSkippedHeadingLevel($document);
    }

    #[Test]
    public function errorPage_givenUnknownUrl_rendersTheMessageAsTheOnlyH1(): void
    {
        // Arrange
        $url = '/zz-page-heading-structure-unknown';

        // Act
        $content  = (string)$this->get($url)->assertNotFound()->getContent();
        $document = HTMLDocument::createFromString($content, LIBXML_NOERROR);

        // Assert
        $this->assertCount(1, $document->querySelectorAll('h1'));
    }

    #[Test]
    #[DataProvider('contentPageProvider')]
    public function contentPage_givenSections_neverSkipsAHeadingLevel(string $routeName): void
    {
        // Arrange
        $url = route($routeName);

        // Act
        $document = $this->renderDocument($url);

        // Assert
        $this->assertCount(1, $document->querySelectorAll('h1'));
        $this->assertNotEmpty($document->querySelectorAll('main h2'));
        $this->assertNoSkippedHeadingLevel($document);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function contentPageProvider(): array
    {
        return [
            'terms'   => ['legal.terms'],
            'cookies' => ['legal.cookies'],
            'about'   => ['misc.about'],
            'credits' => ['misc.credits'],
        ];
    }

    #[Test]
    #[DataProvider('signedInPageProvider')]
    public function signedInPage_givenUser_rendersOneH1(string $routeName, string $expectedHeading): void
    {
        // Arrange
        $user = $this->createUser();

        try {
            // Act
            $document = $this->renderDocument(route($routeName), $user);

            // Assert
            $headings = $document->querySelectorAll('h1');
            $this->assertCount(1, $headings);
            $this->assertSame(sprintf(__($expectedHeading), $user->name), trim((string)$headings->item(0)?->textContent));
        } finally {
            $user->delete();
        }
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function signedInPageProvider(): array
    {
        return [
            'profile edit' => ['profile.edit', 'view_profile.edit.menu_title'],
            'favorites'    => ['profile.favorites', 'view_profile.favorites.title'],
            'my routes'    => ['profile.routes', 'view_profile.overview.header'],
            'new route'    => ['dungeonroute.new', 'view_dungeonroute.new.title'],
        ];
    }

    #[Test]
    public function profileEdit_givenUser_namesThePageOnlyInTheHeaderH1(): void
    {
        // Arrange
        $user          = $this->createUser();
        $expectedTitle = sprintf(__('view_profile.edit.menu_title'), $user->name);

        try {
            // Act
            $document = $this->renderDocument(route('profile.edit'), $user);

            // Assert
            $heading = $document->querySelector('h1');
            $this->assertNotNull($heading);
            $this->assertSame($expectedTitle, trim((string)$heading->textContent));
            $this->assertNotNull($heading->closest('.page_header'), 'The h1 belongs in the page header, like every other sitepage');

            $namingHeadings = array_filter(
                iterator_to_array($document->querySelectorAll('h1, h2, h3, h4, h5, h6')),
                static fn(Element $element) => trim((string)$element->textContent) === $expectedTitle,
            );
            $this->assertCount(1, $namingHeadings, 'The menu and the profile tab repeat the page name');
        } finally {
            $user->delete();
        }
    }

    #[Test]
    public function teamEdit_givenTeamWithoutDescription_rendersTheTeamTitleAsTheOnlyH1(): void
    {
        // Arrange
        $user = $this->createUser();
        $team = Team::create([
            'public_key'   => Team::generateRandomPublicKey(),
            'name'         => sprintf('ZzHeading %s', substr(uniqid(), -8)),
            'description'  => null,
            'invite_code'  => Team::generateRandomPublicKey(12, 'invite_code'),
            'icon_file_id' => -1,
            'default_role' => TeamUserRole::Member,
        ]);
        TeamUser::create(['team_id' => $team->id, 'user_id' => $user->id, 'role' => TeamUserRole::Admin]);

        try {
            // Act
            $document = $this->renderDocument(route('team.edit', $team), $user);

            // Assert
            $headings = $document->querySelectorAll('h1');
            $this->assertCount(1, $headings);
            $this->assertSame(sprintf(__('view_team.edit.title'), $team->name), trim((string)$headings->item(0)?->textContent));
        } finally {
            TeamUser::query()->where('team_id', $team->id)->delete();
            $team->delete();
            $user->delete();
        }
    }

    #[Test]
    #[DataProvider('adminListProvider')]
    public function adminList_givenAdmin_rendersATextOnlyH1WithTheCreateActionBesideIt(string $model, string $listRouteName): void
    {
        // Arrange
        $admin = $this->createUser(Role::ROLE_ADMIN);

        try {
            // Act
            $document = $this->renderDocument(route($listRouteName), $admin);

            // Assert
            $headings = $document->querySelectorAll('h1');
            $this->assertCount(1, $headings);
            $heading = $headings->item(0);
            $this->assertNotNull($heading);
            $this->assertSame(0, $heading->childElementCount);
            $this->assertSame(__(sprintf('view_admin.%s.list.header', $model)), trim((string)$heading->textContent));

            $action = $heading->parentElement?->querySelector(sprintf('a[href="%s"]', route(sprintf('admin.%s.new', $model))));
            $this->assertNotNull($action, 'The create action belongs in the page header next to the h1');
            $this->assertNotContains(
                'text-white',
                explode(' ', (string)$action->getAttribute('class')),
                'A forced white label measures 1.5-2.5:1 on the themes\' success green',
            );
        } finally {
            $admin->delete();
        }
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function adminListProvider(): array
    {
        return [
            'expansion' => ['expansion', 'admin.expansions'],
            'affix'     => ['affix', 'admin.affixes'],
            'season'    => ['season', 'admin.seasons'],
        ];
    }

    #[Test]
    public function adminTrail_givenAdminListPage_linksTheAdminCrumbToTheAdminTools(): void
    {
        // Arrange
        $admin = $this->createUser(Role::ROLE_ADMIN);

        try {
            // Act
            $document = $this->renderDocument(route('admin.expansions'), $admin);

            // Assert
            $trail = $document->querySelector('.page_header nav');
            $this->assertNotNull($trail);
            $adminCrumb = null;
            foreach ($trail->querySelectorAll('.breadcrumb-item') as $item) {
                if (trim((string)$item->textContent) === __('breadcrumbs.home.admin.tools.admin_tools')) {
                    $adminCrumb = $item;
                }
            }
            $this->assertNotNull($adminCrumb, 'The admin trail holds an Admin tools crumb');
            $this->assertSame(route('admin.tools'), $adminCrumb->querySelector('a')?->getAttribute('href'));
        } finally {
            $admin->delete();
        }
    }

    #[Test]
    public function adminTrail_givenAdminListPage_marksNoParentCrumbAsTheCurrentPage(): void
    {
        // Arrange
        $admin = $this->createUser(Role::ROLE_ADMIN);

        try {
            // Act
            $document = $this->renderDocument(route('admin.expansions'), $admin);

            // Assert
            $trail = $document->querySelector('.page_header nav');
            $this->assertNotNull($trail);
            $this->assertCount(2, $trail->querySelectorAll('.breadcrumb-item'));
            $this->assertCount(0, $document->querySelectorAll('[aria-current="page"]'));
        } finally {
            $admin->delete();
        }
    }

    #[Test]
    public function trail_givenUrlLessParentCrumb_rendersItAsPlainTextThatIsNotTheCurrentPage(): void
    {
        // Arrange
        $breadcrumbs = collect([
            (object)['title' => 'ZzHome', 'url' => 'https://example.com/'],
            (object)['title' => 'ZzSection', 'url' => null],
            (object)['title' => 'ZzCurrent', 'url' => 'https://example.com/current'],
        ]);

        // Act
        $html     = view('common.layout.breadcrumbs', ['breadcrumbs' => $breadcrumbs])->render();
        $document = HTMLDocument::createFromString(sprintf('<!DOCTYPE html><body>%s</body>', $html), LIBXML_NOERROR);

        // Assert
        $items = $document->querySelectorAll('.breadcrumb-item');
        $this->assertCount(2, $items);
        $this->assertSame('ZzSection', trim((string)$items->item(1)?->textContent));
        $this->assertCount(0, $document->querySelectorAll('[aria-current]'));
        $this->assertCount(0, $document->querySelectorAll('.breadcrumb-item.active'));
    }

    #[Test]
    public function trail_givenTranslatedLabel_namesTheNavigationLandmarkWithIt(): void
    {
        // Arrange
        $npc = Npc::query()->has('dungeons')->firstOrFail();
        __('view_common.layout.breadcrumbs.aria_label');
        app('translator')->addLines(['view_common.layout.breadcrumbs.aria_label' => 'ZzKruimelpad'], app()->getLocale());

        // Act
        $document = $this->renderDocument(route('npc.compendium.show', $npc));

        // Assert
        $this->assertCount(1, $document->querySelectorAll('nav[aria-label="ZzKruimelpad"]'));
    }

    private function createUser(string $role = Role::ROLE_USER): User
    {
        $user = User::factory()->create(['legal_agreed' => true]);
        $user->addRole($role);

        return $user;
    }

    private function renderDocument(string $url, ?User $user = null): HTMLDocument
    {
        if ($user !== null) {
            $this->actingAs($user);
        }

        $content = (string)$this->followingRedirects()->get($url)->assertOk()->getContent();

        return HTMLDocument::createFromString($content, LIBXML_NOERROR);
    }

    private function assertNoSkippedHeadingLevel(HTMLDocument $document): void
    {
        $previous = 0;
        /** @var Element $heading */
        foreach ($document->querySelectorAll('main h1, main h2, main h3, main h4, main h5, main h6') as $heading) {
            $level = (int)substr($heading->tagName, 1);
            $this->assertLessThanOrEqual(
                $previous + 1,
                $level,
                sprintf('"%s" (h%d) follows an h%d', trim((string)$heading->textContent), $level, $previous),
            );
            $previous = $level;
        }
    }
}
