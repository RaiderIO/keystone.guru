<?php

namespace Tests\Feature\Breadcrumbs;

use Diglactic\Breadcrumbs\Breadcrumbs;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;

#[Group('Breadcrumbs')]
final class CanonicalPageNameTest extends PublicTestCase
{
    #[Test]
    #[DataProvider('sitePageProvider')]
    public function breadcrumbGenerate_givenSitePage_returnsTheNameOfItsTitleAndHeader(
        string  $breadcrumbName,
        string  $titleKey,
        string  $headerKey,
        ?string $linkKey,
    ): void {
        // Act
        $crumbTitle = Breadcrumbs::generate($breadcrumbName)->last()->title;

        // Assert
        $this->assertSame(__($headerKey), __($titleKey), sprintf('<title> and h1 of %s differ', $breadcrumbName));
        $this->assertSame(__($headerKey), $crumbTitle, sprintf('Breadcrumb and h1 of %s differ', $breadcrumbName));
        if ($linkKey !== null) {
            $this->assertSame(__($headerKey), __($linkKey), sprintf('Link to and h1 of %s differ', $breadcrumbName));
        }
    }

    /**
     * @return array<string, array{string, string, string, string|null}>
     */
    public static function sitePageProvider(): array
    {
        return [
            'terms'                                               => ['legal.terms', 'view_legal.terms.title', 'view_legal.terms.header', 'view_common.layout.footer.terms_of_service'],
            'privacy'                                             => ['legal.privacy', 'view_legal.privacy.title', 'view_legal.privacy.header', 'view_common.layout.footer.privacy_policy'],
            'cookies'                                             => ['legal.cookies', 'view_legal.cookies.title', 'view_legal.cookies.header', 'view_common.layout.footer.cookie_policy'],
            'about'                                               => ['misc.about', 'view_misc.about.title', 'view_misc.about.header', 'view_common.layout.footer.about'],
            'credits'                                             => ['misc.credits', 'view_misc.credits.title', 'view_misc.credits.header', 'view_common.layout.footer.credits'],
            'translate'                                           => ['translate.index', 'view_translate.index.title', 'view_translate.index.header', null],
            'class compendium'                                    => ['compendium.class.index', 'view_compendium.class.index.title', 'view_compendium.class.index.header', null],
            'spell tuning'                                        => ['compendium.tuning.index', 'view_compendium.tuning.index.title', 'view_compendium.tuning.index.header', null],
            'admin expansions'                                    => ['admin.expansion.list', 'view_admin.expansion.list.title', 'view_admin.expansion.list.header', 'view_common.layout.nav.user.view_expansions'],
            'admin dungeons'                                      => ['admin.dungeon.list', 'view_admin.dungeon.list.title', 'view_admin.dungeon.list.header', 'view_common.layout.nav.user.view_dungeons'],
            'admin affixes'                                       => ['admin.affix.list', 'view_admin.affix.list.title', 'view_admin.affix.list.header', 'view_common.layout.nav.user.view_affixes'],
            'admin seasons'                                       => ['admin.season.list', 'view_admin.season.list.title', 'view_admin.season.list.header', 'view_common.layout.nav.user.view_seasons'],
            'admin npcs'                                          => ['admin.npc.list', 'view_admin.npc.list.title', 'view_admin.npc.list.header', 'view_common.layout.nav.user.view_npcs'],
            'admin spells'                                        => ['admin.spell.list', 'view_admin.spell.list.title', 'view_admin.spell.list.header', 'view_common.layout.nav.user.view_spells'],
            'admin users'                                         => ['admin.user.list', 'view_admin.user.list.title', 'view_admin.user.list.header', 'view_common.layout.nav.user.view_users'],
            'admin reports'                                       => ['admin.userreport.list', 'view_admin.userreport.list.title', 'view_admin.userreport.list.header', 'view_common.layout.nav.user.view_user_reports'],
            'admin telemetry'                                     => ['admin.tools.telemetry', 'view_admin.tools.telemetry.title', 'view_admin.tools.telemetry.header', 'view_common.layout.nav.user.view_telemetry'],
            'admin.tools.dungeonroute.generatetestroutes'         => ['admin.tools.dungeonroute.generatetestroutes', 'view_admin.tools.dungeonroute.generatetestroutes.title', 'view_admin.tools.dungeonroute.generatetestroutes.header', null],
            'admin.tools.dungeonroute.mappingversions'            => ['admin.tools.dungeonroute.mappingversions', 'view_admin.tools.dungeonroute.mappingversions.title', 'view_admin.tools.dungeonroute.mappingversions.header', null],
            'admin.tools.dungeonroute.view'                       => ['admin.tools.dungeonroute.view', 'view_admin.tools.dungeonroute.view.title', 'view_admin.tools.dungeonroute.view.header', null],
            'admin.tools.thumbnails.regenerate'                   => ['admin.tools.thumbnails.regenerate', 'view_admin.tools.thumbnails.regenerate.title', 'view_admin.tools.thumbnails.regenerate.header', null],
            'admin.tools.combatlog.rundata'                       => ['admin.tools.combatlog.rundata', 'view_admin.tools.combatlog.rundata.title', 'view_admin.tools.combatlog.rundata.header', null],
            'admin.tools.combatlog.criteria'                      => ['admin.tools.combatlog.criteria', 'view_admin.tools.combatlog.criteria.title', 'view_admin.tools.combatlog.criteria.header', null],
            'admin.tools.combatlog.regenerate'                    => ['admin.tools.combatlog.regenerate', 'view_admin.tools.combatlog.regenerate.title', 'view_admin.tools.combatlog.regenerate.header', null],
            'admin.tools.combatlog.route.coverage'                => ['admin.tools.combatlog.route.coverage', 'view_admin.tools.combatlog.route.coverage.title', 'view_admin.tools.combatlog.route.coverage.header', null],
            'admin.tools.features.list'                           => ['admin.tools.features.list', 'view_admin.tools.features.list.title', 'view_admin.tools.features.list.header', null],
            'admin.tools.spells.showmissingspellinfo'             => ['admin.tools.spells.showmissingspellinfo', 'view_admin.tools.spells.showmissingspellinfo.title', 'view_admin.tools.spells.showmissingspellinfo.header', null],
            'admin.tools.wagogg.importingamecoordinates'          => ['admin.tools.wagogg.importingamecoordinates', 'view_admin.tools.wagogg.importingamecoordinates.title', 'view_admin.tools.wagogg.importingamecoordinates.header', null],
            'admin.tools.exception.select'                        => ['admin.tools.exception.select', 'view_admin.tools.exception.select.title', 'view_admin.tools.exception.select.header', null],
            'admin.tools.datadump.viewexporteddungeondata'        => ['admin.tools.datadump.viewexporteddungeondata', 'view_admin.tools.datadump.viewexporteddungeondata.title', 'view_admin.tools.datadump.viewexporteddungeondata.header', null],
            'admin.tools.notifications.list'                      => ['admin.tools.notifications.list', 'view_admin.tools.notifications.list.title', 'view_admin.tools.notifications.list.header', null],
            'admin.tools.mdt.dungeonmappingversionaccuracy'       => ['admin.tools.mdt.dungeonmappingversionaccuracy', 'view_admin.tools.mdt.dungeonmappingversionaccuracy.title', 'view_admin.tools.mdt.dungeonmappingversionaccuracy.header', null],
            'admin.tools.mdt.dungeonmappinghash'                  => ['admin.tools.mdt.dungeonmappinghash', 'view_admin.tools.mdt.dungeonmappinghash.title', 'view_admin.tools.mdt.dungeonmappinghash.header', null],
            'admin.tools.mdt.dungeonmappingversiontomdtmapping'   => ['admin.tools.mdt.dungeonmappingversiontomdtmapping', 'view_admin.tools.mdt.dungeonmappingversiontomdtmapping.title', 'view_admin.tools.mdt.dungeonmappingversiontomdtmapping.header', null],
            'admin.tools.mdt.diff'                                => ['admin.tools.mdt.diff', 'view_admin.tools.mdt.diff.title', 'view_admin.tools.mdt.diff.header', null],
            'admin.tools.mdt.string'                              => ['admin.tools.mdt.string', 'view_admin.tools.mdt.string.title', 'view_admin.tools.mdt.string.header', null],
            'admin.tools.mdt.list'                                => ['admin.tools.mdt.list', 'view_admin.tools.mdt.list.title', 'view_admin.tools.mdt.list.header', null],
            'admin.tools.mdt.dungeonroute'                        => ['admin.tools.mdt.dungeonroute', 'view_admin.tools.mdt.dungeonroute.title', 'view_admin.tools.mdt.dungeonroute.header', null],
            'admin.tools.messagebanner.set'                       => ['admin.tools.messagebanner.set', 'view_admin.tools.messagebanner.set.title', 'view_admin.tools.messagebanner.set.header', null],
            'admin.tools.artisancommands.backfillkillzoneenemyid' => ['admin.tools.artisancommands.backfillkillzoneenemyid', 'view_admin.tools.artisancommands.backfillkillzoneenemyid.title', 'view_admin.tools.artisancommands.backfillkillzoneenemyid.header', null],
            'admin.tools.list'                                    => ['admin.tools.list', 'view_admin.tools.list.title', 'view_admin.tools.list.header', null],
            'admin.tools.enemyforces.recalculate'                 => ['admin.tools.enemyforces.recalculate', 'view_admin.tools.enemyforces.recalculate.title', 'view_admin.tools.enemyforces.recalculate.header', null],
            'admin.tools.npc.showmissingdisplayid'                => ['admin.tools.npc.showmissingdisplayid', 'view_admin.tools.npcs.showmissingdisplayid.title', 'view_admin.tools.npcs.showmissingdisplayid.header', null],
            'admin.tools.npc.managespellvisibility'               => ['admin.tools.npc.managespellvisibility', 'view_admin.tools.npc.managespellvisibility.title', 'view_admin.tools.npc.managespellvisibility.header', null],
            'admin.tools.npc.import'                              => ['admin.tools.npc.import', 'view_admin.tools.npc.import.title', 'view_admin.tools.npc.import.header', null],
        ];
    }
}
