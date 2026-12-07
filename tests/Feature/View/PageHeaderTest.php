<?php

namespace Tests\Feature\View;

use App\Models\Laratrust\Role;
use App\Models\Npc\Npc;
use App\Models\User;
use Dom\Element;
use Dom\HTMLDocument;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;

/**
 * The page header every sitepage view renders: a trail of parent pages (left out when the only parent
 * is the home page), a left-aligned h1 and the page's actions on the same row.
 */
#[Group('PageHeader')]
final class PageHeaderTest extends PublicTestCase
{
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
        $user = User::factory()->create(['legal_agreed' => true]);
        $user->addRole(Role::ROLE_USER);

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
            $user->delete();
        }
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
