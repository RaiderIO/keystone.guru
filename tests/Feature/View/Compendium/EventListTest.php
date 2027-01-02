<?php

namespace Tests\Feature\View\Compendium;

use App\Models\Characteristic;
use App\Models\CombatLog\CombatLogNpcEvent;
use App\Models\CombatLog\CombatLogNpcEventType;
use App\Models\GameVersion\GameVersion;
use App\Models\Npc\Npc;
use App\Models\Npc\NpcType;
use App\Models\Spell\Spell;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Event;
use Illuminate\View\View;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('Compendium')]
#[Group(Tier::FULL)]
final class EventListTest extends PublicTestCase
{
    private const int NPC_ID = 9995199;

    #[Test]
    public function render_givenEventWithDensity_showsTheEvidenceLine(): void
    {
        // Arrange
        $event = $this->makeNpcEvent(18, 22);

        // Act
        $result = $this->render($event);

        // Assert
        $this->assertStringContainsString('compendium_log_evidence', $result);
        $this->assertStringContainsString(
            __('view_compendium.event.evidence_npc', ['fact' => 18, 'subject' => 22]),
            $result,
        );
    }

    #[Test]
    public function render_givenEventForAFactWithNoEarlierDays_showsTheFirstSeenLine(): void
    {
        // Arrange
        $event = $this->makeNpcEvent(0, 22, CombatLogNpcEventType::CharacteristicAdded);

        // Act
        $result = $this->render($event);

        // Assert
        $this->assertStringContainsString(trans_choice('view_compendium.event.evidence_new_npc', 22, ['subject' => 22]), $result);
        $this->assertStringNotContainsString(
            __('view_compendium.event.evidence_npc', ['fact' => 0, 'subject' => 22]),
            $result,
        );
    }

    #[Test]
    public function render_givenEventForAFactOnASubjectSeenOnOneEarlierDay_showsTheSingularFirstSeenLine(): void
    {
        // Arrange - the common case now that a new fact needs only one earlier day of its subject
        $event = $this->makeNpcEvent(0, 1, CombatLogNpcEventType::CharacteristicAdded);

        // Act
        $result = $this->render($event);

        // Assert
        $this->assertStringContainsString(trans_choice('view_compendium.event.evidence_new_npc', 1, ['subject' => 1]), $result);
        $this->assertStringNotContainsString(trans_choice('view_compendium.event.evidence_new_npc', 2, ['subject' => 1]), $result);
    }

    #[Test]
    public function render_givenRemovalWithNoFactDays_showsTheSeenOnLine(): void
    {
        // Arrange - only reachable with event_min_fact_ratio at 0; a removal is never a first sighting
        $event = $this->makeNpcEvent(0, 22);

        // Act
        $result = $this->render($event);

        // Assert
        $this->assertStringContainsString(__('view_compendium.event.evidence_npc', ['fact' => 0, 'subject' => 22]), $result);
        $this->assertStringNotContainsString(trans_choice('view_compendium.event.evidence_new_npc', 22, ['subject' => 22]), $result);
    }

    #[Test]
    public function render_givenEventWithoutDensity_showsNoEvidenceLine(): void
    {
        // Arrange - events written before the gate, or with the gate off, carry no density
        $event = $this->makeNpcEvent(null, null);

        // Act
        $result = $this->render($event);

        // Assert
        $this->assertStringContainsString('compendium_log_row', $result);
        $this->assertStringNotContainsString('compendium_log_evidence', $result);
    }

    #[Test]
    public function render_givenSeveralEventsOfTheSameSpellAndNpc_rendersEachLinkOnce(): void
    {
        // Arrange - three assignments: the same NPC twice, and the same spell for all of them
        $spell  = new Spell(['id' => 9995198, 'name' => 'Repeated Spell', 'icon_name' => 'inv_misc_questionmark', 'dispel_type' => '', 'schools_mask' => 1]);
        $events = collect([self::NPC_ID, self::NPC_ID, self::NPC_ID + 1])->map(function (int $npcId) use ($spell): CombatLogNpcEvent {
            $event = $this->makeNpcEvent(null, null, CombatLogNpcEventType::SpellAssigned);
            $npc   = new Npc(['id' => $npcId, 'name' => sprintf('Npc %d', $npcId), 'classification_id' => 1, 'npc_type_id' => NpcType::HUMANOID]);
            $npc->load(['classification', 'type'])
                ->setRelation('characteristics', new EloquentCollection())
                ->setRelation('npcHealths', new EloquentCollection());

            return $event->setRelation('model', $spell)->setRelation('npc', $npc);
        });

        /** @var array<string, int> $renders */
        $renders = ['common.spell.link' => 0, 'common.npc.link' => 0];
        Event::listen(['composing: common.spell.link', 'composing: common.npc.link'], static function (View $view) use (&$renders): void {
            $renders[$view->name()]++;
        });

        // Act
        $result = view('compendium.sections.event_list', [
            'events'                 => $events,
            'emptyKey'               => 'view_compendium.activity.empty',
            'showNpcSubject'         => true,
            'currentUserGameVersion' => GameVersion::getDefaultGameVersion(),
        ])->render();

        // Assert
        $this->assertSame(['common.spell.link' => 1, 'common.npc.link' => 2], $renders);
        $this->assertSame(3, substr_count($result, 'Repeated Spell</a>'));
        $this->assertSame(2, substr_count($result, sprintf('Npc %d', self::NPC_ID) . "\n"));
        $this->assertSame(1, substr_count($result, sprintf('Npc %d', self::NPC_ID + 1) . "\n"));
    }

    private function makeNpcEvent(
        ?int                  $factDays,
        ?int                  $subjectDays,
        CombatLogNpcEventType $eventType = CombatLogNpcEventType::CharacteristicRemoved,
    ): CombatLogNpcEvent {
        $event = new CombatLogNpcEvent([
            'npc_id'       => self::NPC_ID,
            'event_type'   => $eventType,
            'model_class'  => Characteristic::class,
            'model_id'     => Characteristic::ALL[Characteristic::CHARACTERISTIC_SILENCE],
            'fact_days'    => $factDays,
            'subject_days' => $subjectDays,
        ]);
        $event->created_at = Carbon::now();

        return $event;
    }

    private function render(CombatLogNpcEvent $event): string
    {
        return view('compendium.sections.event_list', [
            'events'   => collect([$event]),
            'emptyKey' => 'view_compendium.activity.empty',
        ])->render();
    }
}
