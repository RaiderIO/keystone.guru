<?php

namespace Tests\Feature\Controller\Api\V1\APICombatLogController\CorrectEvents;

use PHPUnit\Framework\Attributes\Group;
use Tests\Feature\Controller\Api\V1\APICombatLogController\APICombatLogControllerTestBase;

#[Group('Controller')]
#[Group('API')]
#[Group('APICombatLog')]
#[Group('CorrectEvents')]
abstract class APICombatLogControllerCorrectEventsTestBase extends APICombatLogControllerTestBase
{
    /**
     * Asserts the corrected events for $fixtureName against its committed `_corrected` fixture.
     *
     * A missing `_corrected` fixture fails the test. To capture a new dungeon's expectations, or to regenerate an
     * existing fixture, delete it and run the test with `UPDATE_GOLDEN=1`: the missing fixture is written from the
     * response and the test reports incomplete, so review the file, then re-run without the flag to assert against it.
     *
     * Rewriting a fixture in place is deliberately not offered. An assertion that overwrites what it asserts
     * against cannot fail, so a mapping change that moves these coordinates would land with nothing to catch it.
     */
    protected function executeTest(string $fixtureName): void
    {
        // Arrange
        $correctedFixtureName = sprintf('%s_corrected', $fixtureName);
        $postBody             = $this->getJsonData($fixtureName, '../../');

        // Act
        $response = $this->post(route('api.v1.combatlog.event.correct'), $postBody);

        // Assert
        $response->assertOk();

        $responseArr = json_decode($response->content(), true);

        if (!$this->hasJsonData($correctedFixtureName, '../../')) {
            if (getenv('UPDATE_GOLDEN') !== '1') {
                $this->fail(sprintf(
                    'The fixture %s is missing. Run this test with UPDATE_GOLDEN=1 to write it from the response, then review it.',
                    $correctedFixtureName,
                ));
            }

            $this->writeJsonData($correctedFixtureName, $responseArr, '../../');

            $this->markTestIncomplete(sprintf(
                'Wrote a new fixture for %s - review it, then re-run without UPDATE_GOLDEN to assert against it.',
                $correctedFixtureName,
            ));
        }

        $this->assertEqualsCanonicalizing(
            $this->getJsonData($correctedFixtureName, '../../'),
            $responseArr,
        );
    }
}
