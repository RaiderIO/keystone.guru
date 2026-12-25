// @vitest-environment node
import {describe, expect, it} from 'vitest';
import {FAILED, failingTests, isComplete, parseJunit, PASSED, SKIPPED} from './junit.mjs';

// Lines of a php-tests run's phpunit-junit artifact, shortened; the failing case is from run 51664687861.
const RECORDED = `<?xml version="1.0" encoding="UTF-8"?>
<testsuites>
  <testsuite name="" tests="5" assertions="8" errors="1" failures="0" skipped="1" time="1.3">
    <testcase name="handle_givenUnknownDungeonKey_returnsFailure" class="Tests\\Feature\\AnalyzeCommandTest" classname="Tests.Feature.AnalyzeCommandTest" file="/home/runner/work/AnalyzeCommandTest.php" line="66" assertions="1" time="0.691516"/>
    <testcase name="resolve_givenAdminSwitchOn_resolvesPerRole with data set &quot;Creator -&gt; Profiles, beta&quot;" class="Tests\\Feature\\EarlyAccessTest" file="/x.php" line="9" assertions="1" time="0.1"/>
    <testcase name="resolve_givenAdminSwitchOn_resolvesPerRole with data set #1" class="Tests\\Feature\\EarlyAccessTest" file="/x.php" line="9" assertions="1" time="0.1">
      <failure type="PHPUnit\\Framework\\ExpectationFailedException">Failed asserting that 'secret-value' is null.</failure>
    </testcase>
    <testcase name="handle_givenSwooleServerBound_returnsHeader" class="Tests\\Unit\\PoweredBySwooleTest" file="/y.php" line="3" assertions="0" time="0.0">
      <skipped/>
    </testcase>
    <testcase name="createDraft_givenImportFailing_removesPartialRoute" class="Tests\\Feature\\DraftTest" file="/z.php" line="70" assertions="2" time="0.4">
      <error type="TypeError">App\\Service\\ObjectImporter::__construct(): Argument #2 must be of type FacadeFloorHint</error>
    </testcase>
  </testsuite>
</testsuites>`;

describe('parseJunit', () => {
    it('reads each test\'s outcome from a recorded log', () => {
        expect(Object.fromEntries(parseJunit(RECORDED))).toEqual({
            'Tests\\Feature\\AnalyzeCommandTest::handle_givenUnknownDungeonKey_returnsFailure': PASSED,
            'Tests\\Feature\\EarlyAccessTest::resolve_givenAdminSwitchOn_resolvesPerRole': FAILED,
            'Tests\\Unit\\PoweredBySwooleTest::handle_givenSwooleServerBound_returnsHeader': SKIPPED,
            'Tests\\Feature\\DraftTest::createDraft_givenImportFailing_removesPartialRoute': FAILED,
        });
    });

    it('keeps markup out of a test name', () => {
        const results = parseJunit('<testcase name="a`|@someone[x](y)" class="Tests\\Foo"/>');

        expect([...results.keys()]).toEqual(['Tests\\Foo::asomeonexy']);
    });
});

describe('isComplete', () => {
    it.each([
        ['a finished log', `${RECORDED}\n`, true],
        ['a run without tests', '<?xml version="1.0" encoding="UTF-8"?>\n<testsuites/>\n', true],
        ['an empty file', '', false],
        ['a log that stops halfway', RECORDED.slice(0, 900), false],
    ])('tells %s', (_, xml, complete) => {
        expect(isComplete(xml)).toBe(complete);
    });
});

describe('failingTests', () => {
    it('lists failures and errors, sorted', () => {
        expect(failingTests(parseJunit(RECORDED))).toEqual([
            'Tests\\Feature\\DraftTest::createDraft_givenImportFailing_removesPartialRoute',
            'Tests\\Feature\\EarlyAccessTest::resolve_givenAdminSwitchOn_resolvesPerRole',
        ]);
    });
});
