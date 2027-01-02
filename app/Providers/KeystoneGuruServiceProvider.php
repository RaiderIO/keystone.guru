<?php

namespace App\Providers;

use App\Http\View\Composers\AdminDungeonMappingVersionsComposer;
use App\Http\View\Composers\AdminMessageBannerComposer;
use App\Http\View\Composers\AdminNpcEditComposer;
use App\Http\View\Composers\AdminNpcHealthEditComposer;
use App\Http\View\Composers\AdminSpellEditComposer;
use App\Http\View\Composers\AffixesComposer;
use App\Http\View\Composers\AppLayoutComposer;
use App\Http\View\Composers\AuthFormComposer;
use App\Http\View\Composers\CompositionComposer;
use App\Http\View\Composers\CreateRouteFormComposer;
use App\Http\View\Composers\DiscoverAffixGroupComposer;
use App\Http\View\Composers\DungeonDifficultySelectComposer;
use App\Http\View\Composers\DungeonGridTabsComposer;
use App\Http\View\Composers\DungeonSelectComposer;
use App\Http\View\Composers\DungeonStartSelectComposer;
use App\Http\View\Composers\EmbedComposer;
use App\Http\View\Composers\FeaturedCreatorsComposer;
use App\Http\View\Composers\GameVersionsNavComposer;
use App\Http\View\Composers\GlobalComposer;
use App\Http\View\Composers\HeaderComposer;
use App\Http\View\Composers\HeatmapSearchComposer;
use App\Http\View\Composers\MapComposer;
use App\Http\View\Composers\MappingVersionComposer;
use App\Http\View\Composers\OAuthRegisterFormComposer;
use App\Http\View\Composers\ProfileEditComposer;
use App\Http\View\Composers\ProfileNewRouteStyleComposer;
use App\Http\View\Composers\PullsComposer;
use App\Http\View\Composers\PullsWorkbenchComposer;
use App\Http\View\Composers\RouteAttributesComposer;
use App\Http\View\Composers\RouteCoverageAffixGroupComposer;
use App\Http\View\Composers\RoutePublishComposer;
use App\Http\View\Composers\RouteTierComposer;
use App\Http\View\Composers\SentryBrowserComposer;
use App\Http\View\Composers\SimulateOptionsComposer;
use App\Http\View\Composers\TeamSelectComposer;
use App\Logic\Utils\Counter;
use App\Logic\Utils\Stopwatch;
use App\Repositories\Interfaces\Notification\GlobalNotificationReadRepositoryInterface;
use App\Repositories\Interfaces\Notification\NotificationMessageRepositoryInterface;
use App\Repositories\Interfaces\Notification\UserNotificationPreferenceRepositoryInterface;
use App\Repositories\Interfaces\Notification\UserNotificationRepositoryInterface;
use App\Service\AffixGroup\AffixGroupEaseTierService;
use App\Service\AffixGroup\AffixGroupEaseTierServiceInterface;
use App\Service\AffixGroup\ArchonApiService;
use App\Service\AffixGroup\ArchonApiServiceInterface;
use App\Service\Aws\AwsMetricsService;
use App\Service\Aws\AwsMetricsServiceInterface;
use App\Service\BannedIpAddress\BannedIpAddressService;
use App\Service\BannedIpAddress\BannedIpAddressServiceInterface;
use App\Service\BattleNet\BattleNetAccountLinkService;
use App\Service\BattleNet\BattleNetAccountLinkServiceInterface;
use App\Service\BattleNet\BattleNetOAuthService;
use App\Service\BattleNet\BattleNetOAuthServiceInterface;
use App\Service\BattleNet\BattleNetProfileService;
use App\Service\BattleNet\BattleNetProfileServiceInterface;
use App\Service\Cache\CacheService;
use App\Service\Cache\CacheServiceInterface;
use App\Service\Cache\DevCacheService;
use App\Service\Cache\Redis\PHPRedisService;
use App\Service\Cache\Redis\RedisServiceInterface;
use App\Service\ChallengeModeRunData\ChallengeModeRunDataService;
use App\Service\ChallengeModeRunData\ChallengeModeRunDataServiceInterface;
use App\Service\Cloudflare\CloudflareService;
use App\Service\Cloudflare\CloudflareServiceInterface;
use App\Service\CombatLog\CombatLogActivityEventService;
use App\Service\CombatLog\CombatLogActivityEventServiceInterface;
use App\Service\CombatLog\CombatLogDataExtractionService;
use App\Service\CombatLog\CombatLogDataExtractionServiceInterface;
use App\Service\CombatLog\CombatLogMappingVersionService;
use App\Service\CombatLog\CombatLogMappingVersionServiceInterface;
use App\Service\CombatLog\CombatLogParsingCriteriaService;
use App\Service\CombatLog\CombatLogParsingCriteriaServiceInterface;
use App\Service\CombatLog\CombatLogPollingBandService;
use App\Service\CombatLog\CombatLogPollingBandServiceInterface;
use App\Service\CombatLog\CombatLogPollingHealthService;
use App\Service\CombatLog\CombatLogPollingHealthServiceInterface;
use App\Service\CombatLog\CombatLogRouteDungeonRouteService;
use App\Service\CombatLog\CombatLogRouteDungeonRouteServiceInterface;
use App\Service\CombatLog\CombatLogRouteEnemyFailureAnalysisService;
use App\Service\CombatLog\CombatLogRouteEnemyFailureAnalysisServiceInterface;
use App\Service\CombatLog\CombatLogRouteEnemyFailureService;
use App\Service\CombatLog\CombatLogRouteEnemyFailureServiceInterface;
use App\Service\CombatLog\CombatLogRouteEnemyResolutionAnalysisService;
use App\Service\CombatLog\CombatLogRouteEnemyResolutionAnalysisServiceInterface;
use App\Service\CombatLog\CombatLogRouteEnemyResolutionService;
use App\Service\CombatLog\CombatLogRouteEnemyResolutionServiceInterface;
use App\Service\CombatLog\CombatLogService;
use App\Service\CombatLog\CombatLogServiceInterface;
use App\Service\CombatLog\CombatLogSplitService;
use App\Service\CombatLog\CombatLogSplitServiceInterface;
use App\Service\CombatLog\DataExtractors\DataExtractorFactory;
use App\Service\CombatLog\DataExtractors\DataExtractorFactoryInterface;
use App\Service\CombatLog\FactSet\FactSetProcess;
use App\Service\CombatLog\FactSet\FactSetProcessInterface;
use App\Service\CombatLog\NpcHealthExtractionService;
use App\Service\CombatLog\NpcHealthExtractionServiceInterface;
use App\Service\CombatLog\ResultEventDungeonRouteService;
use App\Service\CombatLog\ResultEventDungeonRouteServiceInterface;
use App\Service\CombatLogEvent\CombatLogEventService;
use App\Service\CombatLogEvent\CombatLogEventServiceInterface;
use App\Service\Compendium\NpcCompendiumService;
use App\Service\Compendium\NpcCompendiumServiceInterface;
use App\Service\Compendium\SpellCompendiumService;
use App\Service\Compendium\SpellCompendiumServiceInterface;
use App\Service\Cookies\CookieService;
use App\Service\Cookies\CookieServiceInterface;
use App\Service\Cookies\GuestContext;
use App\Service\Coordinates\CoordinatesService;
use App\Service\Coordinates\CoordinatesServiceInterface;
use App\Service\Creator\CreatorDirectoryService;
use App\Service\Creator\CreatorDirectoryServiceInterface;
use App\Service\Creator\CreatorFollowService;
use App\Service\Creator\CreatorFollowServiceInterface;
use App\Service\Database\OrphanAuditService;
use App\Service\Database\OrphanAuditServiceInterface;
use App\Service\Discord\DiscordApiService;
use App\Service\Discord\DiscordApiServiceInterface;
use App\Service\Dungeon\DungeonNavigationGameVersionService;
use App\Service\Dungeon\DungeonNavigationGameVersionServiceInterface;
use App\Service\Dungeon\DungeonService;
use App\Service\Dungeon\DungeonServiceInterface;
use App\Service\DungeonRoute\CoverageService;
use App\Service\DungeonRoute\CoverageServiceInterface;
use App\Service\DungeonRoute\DiscoverService;
use App\Service\DungeonRoute\DiscoverServiceInterface;
use App\Service\DungeonRoute\DungeonRouteCollectionService;
use App\Service\DungeonRoute\DungeonRouteCollectionServiceInterface;
use App\Service\DungeonRoute\DungeonRouteKillZoneService;
use App\Service\DungeonRoute\DungeonRouteKillZoneServiceInterface;
use App\Service\DungeonRoute\DungeonRouteSaveService;
use App\Service\DungeonRoute\DungeonRouteSaveServiceInterface;
use App\Service\DungeonRoute\DungeonRouteSearchService;
use App\Service\DungeonRoute\DungeonRouteSearchServiceInterface;
use App\Service\DungeonRoute\DungeonRouteSeasonContinuationService;
use App\Service\DungeonRoute\DungeonRouteSeasonContinuationServiceInterface;
use App\Service\DungeonRoute\DungeonRouteService;
use App\Service\DungeonRoute\DungeonRouteServiceInterface;
use App\Service\DungeonRoute\DungeonRouteUpgradeDraftService;
use App\Service\DungeonRoute\DungeonRouteUpgradeDraftServiceInterface;
use App\Service\DungeonRoute\MapDrawingService;
use App\Service\DungeonRoute\MapDrawingServiceInterface;
use App\Service\DungeonRoute\MappingVersionUpgradeDiffService;
use App\Service\DungeonRoute\MappingVersionUpgradeDiffServiceInterface;
use App\Service\DungeonRoute\TestDungeonRouteGeneratorService;
use App\Service\DungeonRoute\TestDungeonRouteGeneratorServiceInterface;
use App\Service\DungeonRoute\ThumbnailGenerationToggleService;
use App\Service\DungeonRoute\ThumbnailGenerationToggleServiceInterface;
use App\Service\DungeonRoute\ThumbnailService;
use App\Service\DungeonRoute\ThumbnailServiceInterface;
use App\Service\DungeonStart\DungeonStartNavigationService;
use App\Service\DungeonStart\DungeonStartNavigationServiceInterface;
use App\Service\DungeonTransport\DungeonTransportNavigationService;
use App\Service\DungeonTransport\DungeonTransportNavigationServiceInterface;
use App\Service\EnemyForces\EnemyForcesDb2Service;
use App\Service\EnemyForces\EnemyForcesDb2ServiceInterface;
use App\Service\Expansion\ExpansionService;
use App\Service\Expansion\ExpansionServiceInterface;
use App\Service\Floor\FloorResolutionService;
use App\Service\Floor\FloorResolutionServiceInterface;
use App\Service\GameVersion\GameVersionService;
use App\Service\GameVersion\GameVersionServiceInterface;
use App\Service\Health\HealthCheckService;
use App\Service\Health\HealthCheckServiceInterface;
use App\Service\Image\ImageService;
use App\Service\Image\ImageServiceInterface;
use App\Service\KillZone\KillZoneService;
use App\Service\KillZone\KillZoneServiceInterface;
use App\Service\LiveSession\LiveSessionBufferProcessingService;
use App\Service\LiveSession\LiveSessionBufferProcessingServiceInterface;
use App\Service\LiveSession\LiveSessionCombatStateService;
use App\Service\LiveSession\LiveSessionCombatStateServiceInterface;
use App\Service\LiveSession\LiveSessionOverpullDetectionService;
use App\Service\LiveSession\LiveSessionOverpullDetectionServiceInterface;
use App\Service\LiveSession\LiveSessionStateService;
use App\Service\LiveSession\LiveSessionStateServiceInterface;
use App\Service\LiveSession\OverpulledEnemyService;
use App\Service\LiveSession\OverpulledEnemyServiceInterface;
use App\Service\MapContext\MapContextService;
use App\Service\MapContext\MapContextServiceInterface;
use App\Service\Mapping\MappingExportService;
use App\Service\Mapping\MappingExportServiceInterface;
use App\Service\Mapping\MappingService;
use App\Service\Mapping\MappingServiceInterface;
use App\Service\MDT\MDTAddonVersionService;
use App\Service\MDT\MDTAddonVersionServiceInterface;
use App\Service\MDT\MDTExportStringService;
use App\Service\MDT\MDTExportStringServiceInterface;
use App\Service\MDT\MDTImportStringService;
use App\Service\MDT\MDTImportStringServiceInterface;
use App\Service\MDT\MDTMappingExportService;
use App\Service\MDT\MDTMappingExportServiceInterface;
use App\Service\MDT\MDTMappingImportService;
use App\Service\MDT\MDTMappingImportServiceInterface;
use App\Service\MDT\MDTMappingVersionService;
use App\Service\MDT\MDTMappingVersionServiceInterface;
use App\Service\MDT\MDTNpcSpellService;
use App\Service\MDT\MDTNpcSpellServiceInterface;
use App\Service\MessageBanner\MessageBannerService;
use App\Service\MessageBanner\MessageBannerServiceInterface;
use App\Service\Metric\MetricService;
use App\Service\Metric\MetricServiceInterface;
use App\Service\Notification\AdFreeGiveaway\AdFreeGiveawayNotificationService;
use App\Service\Notification\AdFreeGiveaway\AdFreeGiveawayNotificationServiceInterface;
use App\Service\Notification\Channel\InternalNotificationChannel;
use App\Service\Notification\FavoriteRoute\FavoriteRouteUnavailableNotificationService;
use App\Service\Notification\FavoriteRoute\FavoriteRouteUnavailableNotificationServiceInterface;
use App\Service\Notification\Logging\NotificationServiceLoggingInterface;
use App\Service\Notification\MappingVersion\MappingVersionNotificationService;
use App\Service\Notification\MappingVersion\MappingVersionNotificationServiceInterface;
use App\Service\Notification\NotificationRenderService;
use App\Service\Notification\NotificationRenderServiceInterface;
use App\Service\Notification\NotificationService;
use App\Service\Notification\NotificationServiceInterface;
use App\Service\Notification\NotificationVolumeService;
use App\Service\Notification\NotificationVolumeServiceInterface;
use App\Service\Notification\Renderer\AdFreeGiveawayChangedNotificationRenderer;
use App\Service\Notification\Renderer\AdminCustomNotificationRenderer;
use App\Service\Notification\Renderer\CreatorRouteChangedNotificationRenderer;
use App\Service\Notification\Renderer\FavoriteRouteChangedNotificationRenderer;
use App\Service\Notification\Renderer\FavoriteRouteUnavailableNotificationRenderer;
use App\Service\Notification\Renderer\MajorReleaseNotificationRenderer;
use App\Service\Notification\Renderer\MappingVersionUpgradableNotificationRenderer;
use App\Service\Notification\RouteChange\RouteChangeNotificationScanService;
use App\Service\Notification\RouteChange\RouteChangeNotificationScanServiceInterface;
use App\Service\Npc\NpcEncounterMechanicService;
use App\Service\Npc\NpcEncounterMechanicServiceInterface;
use App\Service\Npc\NpcService;
use App\Service\Npc\NpcServiceInterface;
use App\Service\Npc\NpcWorthMetricService;
use App\Service\Npc\NpcWorthMetricServiceInterface;
use App\Service\Npc\NpcWorthScoreService;
use App\Service\Npc\NpcWorthScoreServiceInterface;
use App\Service\Patreon\PatreonApiService;
use App\Service\Patreon\PatreonApiServiceInterface;
use App\Service\Patreon\PatreonDiagnosticsService;
use App\Service\Patreon\PatreonDiagnosticsServiceInterface;
use App\Service\Patreon\PatreonService;
use App\Service\Patreon\PatreonServiceInterface;
use App\Service\RaiderIO\RaiderIOApiService;
use App\Service\RaiderIO\RaiderIOApiServiceInterface;
use App\Service\RaiderIO\RaiderIOHeatmapGridService;
use App\Service\RaiderIO\RaiderIOHeatmapGridServiceInterface;
use App\Service\RaiderIO\RaiderIOKeystoneGuruApiService;
use App\Service\ReadOnlyMode\ReadOnlyModeService;
use App\Service\ReadOnlyMode\ReadOnlyModeServiceInterface;
use App\Service\Reverb\ReverbHttpApiService;
use App\Service\Reverb\ReverbHttpApiServiceInterface;
use App\Service\Season\SeasonAffixGroupService;
use App\Service\Season\SeasonAffixGroupServiceInterface;
use App\Service\Season\SeasonService;
use App\Service\Season\SeasonServiceInterface;
use App\Service\SimulationCraft\RaidEventsService;
use App\Service\SimulationCraft\RaidEventsServiceInterface;
use App\Service\SimulationCraft\TravelDelayCalibrationService;
use App\Service\SimulationCraft\TravelDelayCalibrationServiceInterface;
use App\Service\Spell\Cooldown\SpellCooldownImportService;
use App\Service\Spell\Cooldown\SpellCooldownImportServiceInterface;
use App\Service\Spell\Description\SpellDamageCalibrationService;
use App\Service\Spell\Description\SpellDamageCalibrationServiceInterface;
use App\Service\Spell\Description\SpellDescriptionImportService;
use App\Service\Spell\Description\SpellDescriptionImportServiceInterface;
use App\Service\Spell\Description\SpellDescriptionParser;
use App\Service\Spell\Description\SpellDescriptionParserInterface;
use App\Service\Spell\Description\SpellDescriptionPatchCheckService;
use App\Service\Spell\Description\SpellDescriptionPatchCheckServiceInterface;
use App\Service\Spell\DuplicateSpellService;
use App\Service\Spell\DuplicateSpellServiceInterface;
use App\Service\Spell\SpellService;
use App\Service\Spell\SpellServiceInterface;
use App\Service\Spell\Tuning\SpellTuningDiffService;
use App\Service\Spell\Tuning\SpellTuningDiffServiceInterface;
use App\Service\Spell\Tuning\SpellTuningSnapshotLoader;
use App\Service\Spell\Tuning\SpellTuningSnapshotLoaderInterface;
use App\Service\StructuredLogging\StructuredLoggingService;
use App\Service\StructuredLogging\StructuredLoggingServiceInterface;
use App\Service\Team\TeamAssignedRouteContinuationService;
use App\Service\Team\TeamAssignedRouteContinuationServiceInterface;
use App\Service\Team\TeamAssignedRouteService;
use App\Service\Team\TeamAssignedRouteServiceInterface;
use App\Service\Team\TeamLineupService;
use App\Service\Team\TeamLineupServiceInterface;
use App\Service\Team\TeamMemberService;
use App\Service\Team\TeamMemberServiceInterface;
use App\Service\Team\TeamOverviewService;
use App\Service\Team\TeamOverviewServiceInterface;
use App\Service\Telemetry\TelemetryService;
use App\Service\Telemetry\TelemetryServiceInterface;
use App\Service\Translation\TranslationCatalogService;
use App\Service\Translation\TranslationCatalogServiceInterface;
use App\Service\UrlThreat\UrlThreatService;
use App\Service\UrlThreat\UrlThreatServiceInterface;
use App\Service\User\UserService;
use App\Service\User\UserServiceInterface;
use App\Service\User\UserSlugService;
use App\Service\User\UserSlugServiceInterface;
use App\Service\UserCharacter\UserCharacterBestRunsService;
use App\Service\UserCharacter\UserCharacterBestRunsServiceInterface;
use App\Service\UserCharacter\UserCharacterScoreService;
use App\Service\UserCharacter\UserCharacterScoreServiceInterface;
use App\Service\View\RequestViewContext;
use App\Service\View\RequestViewContextInterface;
use App\Service\View\ViewService;
use App\Service\View\ViewServiceInterface;
use App\Service\WagoTools\WagoToolsService;
use App\Service\WagoTools\WagoToolsServiceInterface;
use App\Service\Wowhead\WowheadService;
use App\Service\Wowhead\WowheadServiceInterface;
use App\Service\Wowhead\WowheadTranslationService;
use App\Service\Wowhead\WowheadTranslationServiceInterface;
use Aws\CloudWatch\CloudWatchClient;
use Aws\Credentials\CredentialProvider;
use Aws\Ecs\EcsClient;
use Illuminate\Foundation\Application;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\ServiceProvider;
use Override;

class KeystoneGuruServiceProvider extends ServiceProvider
{
    /**
     * Register services.
     */
    #[Override]
    public function register(): void
    {
        // External communication - no dependencies
        $this->app->bind(DiscordApiServiceInterface::class, DiscordApiService::class);
        $this->app->bind(ArchonApiServiceInterface::class, ArchonApiService::class);
        $this->app->bind(PatreonApiServiceInterface::class, PatreonApiService::class);
        $this->app->bind(WagoToolsServiceInterface::class, WagoToolsService::class);
        $this->app->bind(UrlThreatServiceInterface::class, UrlThreatService::class);
        $this->app->bind(BattleNetProfileServiceInterface::class, BattleNetProfileService::class);
        $this->app->bind(UserCharacterBestRunsServiceInterface::class, UserCharacterBestRunsService::class);
        $this->app->bind(UserCharacterScoreServiceInterface::class, UserCharacterScoreService::class);
        $this->app->bind(BattleNetOAuthServiceInterface::class, BattleNetOAuthService::class);
        $this->app->bind(BattleNetAccountLinkServiceInterface::class, BattleNetAccountLinkService::class);
        $this->app->bind(OrphanAuditServiceInterface::class, OrphanAuditService::class);
        $this->app->bind(CreatorDirectoryServiceInterface::class, CreatorDirectoryService::class);
        $this->app->bind(CreatorFollowServiceInterface::class, CreatorFollowService::class);
        $this->app->bind(WowheadServiceInterface::class, WowheadService::class);
        $this->app->bind(WowheadTranslationServiceInterface::class, WowheadTranslationService::class);
        if (
            app()->runningUnitTests()
            || (app()->environment('local') && config('keystoneguru.raiderio.use_local_mock_service'))
        ) {
            $this->app->bind(RaiderIOApiServiceInterface::class, RaiderIOKeystoneGuruApiService::class);
        } else {
            $this->app->bind(RaiderIOApiServiceInterface::class, RaiderIOApiService::class);
        }
        $this->app->bind(RaiderIOHeatmapGridServiceInterface::class, RaiderIOHeatmapGridService::class);
        $this->app->bind(CloudflareServiceInterface::class, CloudflareService::class);

        // Bind the interface to the actual service
        $this->app->bind(ReverbHttpApiServiceInterface::class, ReverbHttpApiService::class);

        // Internals
        $this->app->bind(CoordinatesServiceInterface::class, CoordinatesService::class);
        $this->app->bind(FloorResolutionServiceInterface::class, FloorResolutionService::class);
        $this->app->bind(DungeonNavigationGameVersionServiceInterface::class, DungeonNavigationGameVersionService::class);
        $this->app->bind(DungeonStartNavigationServiceInterface::class, DungeonStartNavigationService::class);
        $this->app->bind(DungeonTransportNavigationServiceInterface::class, DungeonTransportNavigationService::class);
        $this->app->bind(ThumbnailServiceInterface::class, ThumbnailService::class);
        $this->app->bind(PatreonServiceInterface::class, PatreonService::class);
        $this->app->bind(PatreonDiagnosticsServiceInterface::class, PatreonDiagnosticsService::class);
        $this->app->bind(MetricServiceInterface::class, MetricService::class);
        $this->app->bind(TelemetryServiceInterface::class, TelemetryService::class);
        $this->app->bind(EcsClient::class, static fn(): EcsClient => new EcsClient(self::getAwsClientConfig(
            config('keystoneguru.telemetry.aws.region'),
        )));
        // S3 publishes a bucket's storage metrics to CloudWatch in the bucket's own region
        $this->app->bind(CloudWatchClient::class, static fn(): CloudWatchClient => new CloudWatchClient(self::getAwsClientConfig(
            config('filesystems.disks.s3_user_uploads.region') ?: config('keystoneguru.telemetry.aws.region'),
        )));
        $this->app->bind(AwsMetricsServiceInterface::class, AwsMetricsService::class);
        $this->app->bind(CombatLogServiceInterface::class, CombatLogService::class);
        $this->app->bind(CombatLogSplitServiceInterface::class, CombatLogSplitService::class);
        $this->app->bind(CombatLogMappingVersionServiceInterface::class, CombatLogMappingVersionService::class);
        $this->app->bind(CombatLogParsingCriteriaServiceInterface::class, CombatLogParsingCriteriaService::class);
        $this->app->bind(CombatLogPollingBandServiceInterface::class, CombatLogPollingBandService::class);
        $this->app->bind(CombatLogPollingHealthServiceInterface::class, CombatLogPollingHealthService::class);
        $this->app->bind(CombatLogActivityEventServiceInterface::class, CombatLogActivityEventService::class);
        $this->app->bind(UserServiceInterface::class, UserService::class);
        $this->app->bind(UserSlugServiceInterface::class, UserSlugService::class);
        $this->app->bind(TeamMemberServiceInterface::class, TeamMemberService::class);
        $this->app->bind(TeamLineupServiceInterface::class, TeamLineupService::class);
        $this->app->bind(TeamAssignedRouteServiceInterface::class, TeamAssignedRouteService::class);
        $this->app->bind(TeamAssignedRouteContinuationServiceInterface::class, TeamAssignedRouteContinuationService::class);
        $this->app->bind(TeamOverviewServiceInterface::class, TeamOverviewService::class);
        $this->app->bind(StructuredLoggingServiceInterface::class, StructuredLoggingService::class);
        $this->app->bind(SpellServiceInterface::class, SpellService::class);
        $this->app->bind(MDTNpcSpellServiceInterface::class, MDTNpcSpellService::class);
        $this->app->scoped(DuplicateSpellServiceInterface::class, DuplicateSpellService::class);
        $this->app->bind(SpellDescriptionParserInterface::class, SpellDescriptionParser::class);
        // Depends on WagoToolsService, SpellDescriptionParser
        $this->app->bind(SpellDescriptionImportServiceInterface::class, SpellDescriptionImportService::class);
        $this->app->bind(SpellCooldownImportServiceInterface::class, SpellCooldownImportService::class);
        // Depends on WowheadService
        $this->app->bind(SpellDamageCalibrationServiceInterface::class, SpellDamageCalibrationService::class);
        // Depends on WagoToolsService
        $this->app->bind(SpellDescriptionPatchCheckServiceInterface::class, SpellDescriptionPatchCheckService::class);
        // Depends on SpellDescriptionImportStateRepository
        $this->app->bind(SpellTuningSnapshotLoaderInterface::class, SpellTuningSnapshotLoader::class);
        // Depends on SpellTuningBuildRepository, SpellTuningChangeRepository
        $this->app->bind(SpellTuningDiffServiceInterface::class, SpellTuningDiffService::class);
        $this->app->bind(ChallengeModeRunDataServiceInterface::class, ChallengeModeRunDataService::class);
        $this->app->bind(CombatLogEventServiceInterface::class, CombatLogEventService::class);
        $this->app->bind(DungeonServiceInterface::class, DungeonService::class);
        $this->app->bind(CookieServiceInterface::class, CookieService::class);
        $this->app->bind(DungeonRouteSaveServiceInterface::class, DungeonRouteSaveService::class);
        $this->app->bind(DungeonRouteServiceInterface::class, DungeonRouteService::class);
        // Depends on DungeonRouteService, ThumbnailService
        $this->app->bind(DungeonRouteUpgradeDraftServiceInterface::class, DungeonRouteUpgradeDraftService::class);
        // Depends on CoordinatesService, DungeonRouteService
        $this->app->bind(MappingVersionUpgradeDiffServiceInterface::class, MappingVersionUpgradeDiffService::class);
        // Depends on DungeonRouteSaveService, DungeonRouteService
        $this->app->bind(DungeonRouteSeasonContinuationServiceInterface::class, DungeonRouteSeasonContinuationService::class);
        $this->app->bind(DungeonRouteSearchServiceInterface::class, DungeonRouteSearchService::class);
        $this->app->bind(DungeonRouteKillZoneServiceInterface::class, DungeonRouteKillZoneService::class);
        $this->app->bind(TestDungeonRouteGeneratorServiceInterface::class, TestDungeonRouteGeneratorService::class);
        $this->app->bind(ImageServiceInterface::class, ImageService::class);
        $this->app->bind(MessageBannerServiceInterface::class, MessageBannerService::class);
        $this->app->bind(MapDrawingServiceInterface::class, MapDrawingService::class);

        $this->app->bind(GameVersionServiceInterface::class, GameVersionService::class);

        // Depends on CoordinatesService
        $this->app->bind(RaidEventsServiceInterface::class, RaidEventsService::class);
        $this->app->bind(TravelDelayCalibrationServiceInterface::class, TravelDelayCalibrationService::class);
        // Depends on CoordinatesService
        $this->app->bind(KillZoneServiceInterface::class, KillZoneService::class);

        // Model helpers
        if (in_array(config('app.env'), [
            'local',
            'testing',
        ])) {
            $this->app->bind(CacheServiceInterface::class, DevCacheService::class);
            $this->app->bind(DiscoverServiceInterface::class, DiscoverService::class);
        } else {
            $this->app->bind(CacheServiceInterface::class, CacheService::class);
            $this->app->bind(DiscoverServiceInterface::class, DiscoverService::class);
        }
        $this->app->bind(RedisServiceInterface::class, PHPRedisService::class);

        $this->app->bind(EnemyForcesDb2ServiceInterface::class, EnemyForcesDb2Service::class);
        // Both the interface and the concrete class are registered so that the request-scoped
        // caches inside them are shared by every caller, however it asks for the service (#4587)
        $this->app->scoped(ExpansionService::class);
        $this->app->scoped(ExpansionServiceInterface::class, ExpansionService::class);
        $this->app->bind(NpcCompendiumServiceInterface::class, NpcCompendiumService::class);
        $this->app->bind(SpellCompendiumServiceInterface::class, SpellCompendiumService::class);
        $this->app->bind(NpcServiceInterface::class, NpcService::class);
        $this->app->bind(NpcEncounterMechanicServiceInterface::class, NpcEncounterMechanicService::class);
        $this->app->bind(NpcWorthMetricServiceInterface::class, NpcWorthMetricService::class);
        $this->app->bind(NpcWorthScoreServiceInterface::class, NpcWorthScoreService::class);
        $this->app->bind(HealthCheckServiceInterface::class, HealthCheckService::class);

        // Depends on CacheService
        $this->app->bind(ReadOnlyModeServiceInterface::class, ReadOnlyModeService::class);
        $this->app->bind(ThumbnailGenerationToggleServiceInterface::class, ThumbnailGenerationToggleService::class);
        $this->app->bind(BannedIpAddressServiceInterface::class, BannedIpAddressService::class);

        // Notifications. The renderer and channel lists are tagged rather than injected directly so
        // a new notification type or delivery channel is one registration here and nothing else
        $this->app->tag([
            AdminCustomNotificationRenderer::class,
            CreatorRouteChangedNotificationRenderer::class,
            MajorReleaseNotificationRenderer::class,
            FavoriteRouteChangedNotificationRenderer::class,
            FavoriteRouteUnavailableNotificationRenderer::class,
            MappingVersionUpgradableNotificationRenderer::class,
            AdFreeGiveawayChangedNotificationRenderer::class,
        ], 'notification.renderers');
        $this->app->tag([InternalNotificationChannel::class], 'notification.channels');
        $this->app->bind(NotificationRenderServiceInterface::class, static fn(Application $app): NotificationRenderService => new NotificationRenderService(
            iterator_to_array($app->tagged('notification.renderers')),
        ));
        $this->app->bind(NotificationServiceInterface::class, static fn(Application $app): NotificationService => new NotificationService(
            $app->make(NotificationMessageRepositoryInterface::class),
            $app->make(UserNotificationRepositoryInterface::class),
            $app->make(GlobalNotificationReadRepositoryInterface::class),
            $app->make(UserNotificationPreferenceRepositoryInterface::class),
            $app->make(NotificationRenderServiceInterface::class),
            $app->make(CacheServiceInterface::class),
            $app->make(NotificationServiceLoggingInterface::class),
            iterator_to_array($app->tagged('notification.channels')),
        ));
        $this->app->bind(RouteChangeNotificationScanServiceInterface::class, RouteChangeNotificationScanService::class);
        $this->app->bind(MappingVersionNotificationServiceInterface::class, MappingVersionNotificationService::class);
        $this->app->bind(NotificationVolumeServiceInterface::class, NotificationVolumeService::class);
        $this->app->bind(FavoriteRouteUnavailableNotificationServiceInterface::class, FavoriteRouteUnavailableNotificationService::class);
        $this->app->bind(AdFreeGiveawayNotificationServiceInterface::class, AdFreeGiveawayNotificationService::class);

        // Depends on CacheService, CoordinatesService
        $this->app->bind(MDTMappingVersionServiceInterface::class, MDTMappingVersionService::class);
        $this->app->bind(MDTMappingExportServiceInterface::class, MDTMappingExportService::class);
        $this->app->bind(MDTMappingImportServiceInterface::class, MDTMappingImportService::class);

        // Depends on ExpansionService
        $this->app->scoped(SeasonService::class);
        $this->app->scoped(SeasonServiceInterface::class, SeasonService::class);
        $this->app->bind(OverpulledEnemyServiceInterface::class, OverpulledEnemyService::class);
        $this->app->bind(LiveSessionCombatStateServiceInterface::class, LiveSessionCombatStateService::class);
        $this->app->bind(LiveSessionStateServiceInterface::class, LiveSessionStateService::class);
        $this->app->bind(LiveSessionOverpullDetectionServiceInterface::class, LiveSessionOverpullDetectionService::class);
        $this->app->bind(LiveSessionBufferProcessingServiceInterface::class, LiveSessionBufferProcessingService::class);

        // Depends on SeasonService
        $this->app->bind(SeasonAffixGroupServiceInterface::class, SeasonAffixGroupService::class);
        $this->app->bind(MappingServiceInterface::class, MappingService::class);
        $this->app->bind(MappingExportServiceInterface::class, MappingExportService::class);
        $this->app->bind(CoverageServiceInterface::class, CoverageService::class);

        // Depends on SeasonService
        $this->app->bind(AffixGroupEaseTierServiceInterface::class, AffixGroupEaseTierService::class);
        $this->app->bind(DungeonRouteCollectionServiceInterface::class, DungeonRouteCollectionService::class);

        // Depends on CacheService, CoordinatesService, OverpulledEnemyService, SeasonService
        $this->app->bind(MapContextServiceInterface::class, MapContextService::class);

        // Depends on SeasonService, CacheService, CoordinatesService
        $this->app->bind(MDTImportStringServiceInterface::class, MDTImportStringService::class);
        $this->app->bind(MDTExportStringServiceInterface::class, MDTExportStringService::class);
        $this->app->bind(MDTAddonVersionServiceInterface::class, MDTAddonVersionService::class);

        // Depends on CombatLogService, SeasonService, CoordinatesService
        $this->app->bind(CombatLogRouteDungeonRouteServiceInterface::class, CombatLogRouteDungeonRouteService::class);
        $this->app->bind(CombatLogRouteEnemyFailureServiceInterface::class, CombatLogRouteEnemyFailureService::class);
        $this->app->bind(CombatLogRouteEnemyResolutionServiceInterface::class, CombatLogRouteEnemyResolutionService::class);
        $this->app->bind(CombatLogRouteEnemyFailureAnalysisServiceInterface::class, CombatLogRouteEnemyFailureAnalysisService::class);
        $this->app->bind(CombatLogRouteEnemyResolutionAnalysisServiceInterface::class, CombatLogRouteEnemyResolutionAnalysisService::class);
        $this->app->bind(ResultEventDungeonRouteServiceInterface::class, ResultEventDungeonRouteService::class);

        $this->app->bind(TranslationCatalogServiceInterface::class, TranslationCatalogService::class);

        // Depends on all of the above - pretty much
        $this->app->bind(ViewServiceInterface::class, ViewService::class);

        // Request-scoped so per-request memoized values are reset between requests under Octane
        $this->app->scoped(RequestViewContextInterface::class, RequestViewContext::class);
        // From the request rather than $_COOKIE, which Octane does not fill from the Swoole request
        $this->app->scoped(GuestContext::class, static function (Application $app): GuestContext {
            $cookies        = $app->make('request')->cookies;
            $gameVersionKey = $cookies->get(GuestContext::GAME_VERSION_COOKIE);
            $dungeonKey     = $cookies->get(GuestContext::DUNGEON_CONTEXT_COOKIE);

            return new GuestContext(
                is_string($gameVersionKey) ? $gameVersionKey : null,
                is_string($dungeonKey) ? $dungeonKey : null,
            );
        });

        // Depends on CombatLogService, SeasonService, WowheadService
        $this->app->bind(DataExtractorFactoryInterface::class, DataExtractorFactory::class);
        $this->app->bind(CombatLogDataExtractionServiceInterface::class, CombatLogDataExtractionService::class);
        // A singleton so a missing binary is reported once per queue worker process rather than per file; Octane
        // forgets it after each request, so a web request reports it again
        $this->app->singleton(FactSetProcessInterface::class, static fn() => new FactSetProcess(
            (string)config('keystoneguru.combat_log_facts_subprocess.binary_path'),
            (int)config('keystoneguru.combat_log_facts_subprocess.timeout_seconds'),
        ));
        $this->app->bind(NpcHealthExtractionServiceInterface::class, NpcHealthExtractionService::class);
    }

    /**
     * Bootstrap services.
     */
    public function boot(ViewServiceInterface $viewService): void
    {
        // There really is nothing here that's useful for console apps - migrations may fail trying to do the below anyway
        if (!app()->runningUnitTests()) {
            if (app()->runningInConsole()) {
                return;
            }

            if (!$viewService->shouldLoadViewVariables(request()->getPathInfo())) {
                return;
            }

            $this->configureSessionCookie();
        }

        // https://laravel.com/docs/8.x/upgrade#pagination
        Paginator::useBootstrap();

        // Register a dedicated composer class per view; each pulls only the data its view needs,
        // lazily resolved from the granular cached getters instead of one eager multi-MB blob.
        view()->composer('*', GlobalComposer::class);

        // Main view
        view()->composer([
            'layouts.app',
            'layouts.sitepage',
            'layouts.map',
        ], AppLayoutComposer::class);

        view()->composer('common.maps.map', MapComposer::class);

        view()->composer('common.layout.nav.gameversions', GameVersionsNavComposer::class);

        view()->composer('common.layout.header', HeaderComposer::class);

        view()->composer('misc.embedheatmap', EmbedComposer::class);

        view()->composer([
            'dungeonroute.discover.category',
            'dungeonroute.discover.season.category',
            'misc.affixes',
            'dungeonroute.discover.discover',
            'dungeonroute.discover.dungeon.overview',
        ], DiscoverAffixGroupComposer::class);

        view()->composer('creator.featured', FeaturedCreatorsComposer::class);

        view()->composer('common.dungeonroute.create.dungeondifficultyselect', DungeonDifficultySelectComposer::class);

        view()->composer('common.dungeonroute.create.dungeonstartselect', DungeonStartSelectComposer::class);

        view()->composer([
            'common.forms.oauth',
            'common.forms.register',
        ], OAuthRegisterFormComposer::class);

        view()->composer([
            'common.forms.login',
            'common.forms.register',
        ], AuthFormComposer::class);

        view()->composer([
            'common.forms.createroute',
            'common.forms.createroutetemporary',
        ], CreateRouteFormComposer::class);

        // Displaying affixes
        view()->composer('common.group.affixes', AffixesComposer::class);

        // Displaying a composition
        view()->composer(['common.group.composition', 'team.edittabs.lineups'], CompositionComposer::class);

        // Dungeon grid display
        view()->composer('common.dungeon.gridtabs', DungeonGridTabsComposer::class);

        // Dungeon selector
        view()->composer('common.dungeon.select', DungeonSelectComposer::class);

        // Dungeonroute attributes selector, Dungeonroute table
        view()->composer([
            'common.dungeonroute.attributes',
            'common.dungeonroute.table',
            'common.dungeonroute.tablefilters',
        ], RouteAttributesComposer::class);

        view()->composer('common.dungeonroute.publish', RoutePublishComposer::class);

        view()->composer('common.dungeonroute.tier', RouteTierComposer::class);

        view()->composer('common.dungeonroute.coverage.affixgroup', RouteCoverageAffixGroupComposer::class);

        // Maps
        view()->composer('common.maps.controls.heatmapsearch', HeatmapSearchComposer::class);

        view()->composer('common.maps.controls.pulls', PullsComposer::class);

        view()->composer('common.maps.controls.pullsworkbench', PullsWorkbenchComposer::class);

        // Admin
        view()->composer('admin.dungeon.mappingversions', AdminDungeonMappingVersionsComposer::class);

        view()->composer('admin.npc.edit', AdminNpcEditComposer::class);

        view()->composer('admin.npchealth.edit', AdminNpcHealthEditComposer::class);

        view()->composer('admin.spell.edit', AdminSpellEditComposer::class);

        view()->composer('admin.tools.messagebanner.set', AdminMessageBannerComposer::class);

        // Team selector
        view()->composer('common.team.select', TeamSelectComposer::class);

        // Simulation

        view()->composer('common.modal.simulateoptions.default', SimulateOptionsComposer::class);

        view()->composer([
            'common.modal.mappingversion',
            'common.mappingversion.select',
        ], MappingVersionComposer::class);

        // Thirdparty
        view()->composer('common.thirdparty.sentry.browser', SentryBrowserComposer::class);

        // Profile pages
        view()->composer('profile.edit', ProfileEditComposer::class);

        view()->composer([
            'profile.overview',
            'common.dungeonroute.coverage.affixgroup',
        ], ProfileNewRouteStyleComposer::class);

        // Custom blade directives
        $expressionToStringContentsParser = static function ($expression, $callback) {
            $parameters = collect(explode(', ', $expression));
            foreach ($parameters as $parameter) {
                $callback(trim($parameter, '\'"'));
            }
        };

        Blade::directive('count', static function ($expression) use ($expressionToStringContentsParser) {
            $expressionToStringContentsParser($expression, static function ($parameter) {
                Counter::increase($parameter);
            });
        });

        Blade::directive('measure', static function ($expression) use ($expressionToStringContentsParser) {
            $expressionToStringContentsParser($expression, static function ($parameter) {
                Stopwatch::start($parameter);
            });
        });

        Blade::directive('endmeasure', static function ($expression) use ($expressionToStringContentsParser) {
            $expressionToStringContentsParser($expression, static function ($parameter) {
                Stopwatch::pause($parameter);
            });
        });
    }

    /**
     * Output sent before the providers boot (e.g. a PHP startup warning for a POST body over
     * post_max_size under FPM) makes session_set_cookie_params() throw, which would abort boot()
     * before any view composer is registered and crash the error page on an undefined variable.
     */
    protected function configureSessionCookie(): void
    {
        if ($this->headersAlreadySent()) {
            return;
        }

        session_set_cookie_params([
            'secure'   => true,
            'httponly' => false,
            'samesite' => 'None',
        ]);
    }

    protected function headersAlreadySent(): bool
    {
        return headers_sent();
    }

    /**
     * @return array<string, mixed>
     */
    private static function getAwsClientConfig(string $region): array
    {
        // The SDK's default credential chain ends at the EC2 instance metadata endpoint, which outside AWS hangs on
        // connect for minutes. On ECS only the task role is used, elsewhere only env credentials.
        $onEcs = getenv('AWS_CONTAINER_CREDENTIALS_RELATIVE_URI') !== false || getenv('AWS_CONTAINER_CREDENTIALS_FULL_URI') !== false;

        return [
            'version'     => 'latest',
            'region'      => $region,
            'credentials' => CredentialProvider::memoize($onEcs ? CredentialProvider::ecsCredentials() : CredentialProvider::env()),
            'http'        => [
                'connect_timeout' => 5,
                'timeout'         => 15,
            ],
        ];
    }
}
