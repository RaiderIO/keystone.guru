<?php

namespace Tests\Unit\Architecture;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;
use Tests\TestCase;

/**
 * Enforces `.claude/CLAUDE.md` "Request state stays in the request layer": nothing below the request
 * layer reads the current user, request, session or cookies.
 */
#[Group('Architecture')]
final class RequestStateBoundaryTest extends TestCase
{
    private const string RULE = '.claude/CLAUDE.md "Request state stays in the request layer"';

    /**
     * The request layer: the only `app/` directories allowed to read request state. Every other directory
     * under `app/` is scanned, including ones added later.
     *
     * @var array<int, string>
     */
    private const array REQUEST_LAYER_DIRECTORIES = [
        'Http',
        'Mcp',
        'Policies',
        'Providers',
    ];

    /** @var array<int, string> */
    private const array REQUEST_LAYER_FILES = [
        'app/Service/View/RequestViewContext.php',
    ];

    /**
     * Files below the request layer that still read request state, with how many reads they hold. Only
     * ever shrinks: a fix lowers or removes its entry, and nothing is added.
     *
     * @var array<string, int>
     */
    private const array BASELINE = [
        'app/Console/Commands/CombatLog/IngestCombatLogRouteJson.php'        => 1,
        'app/Exceptions/Handler.php'                                         => 2,
        'app/Features/WalkGraphLayer.php'                                    => 1,
        'app/Helpers/CustomHelper.php'                                       => 1,
        'app/Models/Dungeon.php'                                             => 1,
        'app/Models/DungeonRoute/DungeonRoute.php'                           => 4,
        'app/Models/DungeonRoute/DungeonRouteCollection.php'                 => 1,
        'app/Models/GameServerRegion.php'                                    => 2,
        'app/Models/PageView.php'                                            => 2,
        'app/Models/Team.php'                                                => 1,
        'app/Models/User.php'                                                => 4,
        'app/Rules/MapIconTypeRoleCheckRule.php'                             => 2,
        'app/Service/Cookies/CookieService.php'                              => 1,
        'app/Service/Dungeon/DungeonService.php'                             => 3,
        'app/Service/DungeonRoute/DungeonRouteSaveService.php'               => 2,
        'app/Service/DungeonRoute/DungeonRouteSeasonContinuationService.php' => 1,
        'app/Service/GameVersion/GameVersionService.php'                     => 3,
        'app/Service/KillZone/KillZoneService.php'                           => 4,
        'app/Service/KillZonePath/KillZonePathService.php'                   => 1,
        'app/Service/SimulationCraft/RaidEventsService.php'                  => 1,
        'app/Service/User/UserService.php'                                   => 2,
        'app/Traits/UserCurrentTime.php'                                     => 1,
    ];

    #[Test]
    public function scan_givenTheApplicationBelowTheRequestLayer_returnsOnlyTheBaseline(): void
    {
        // Arrange
        $root = base_path();

        // Act
        $hitsByFile = [];
        foreach ($this->filesBelowTheRequestLayer($root) as $relativePath) {
            $hits = RequestStateDetector::detect((string)file_get_contents(sprintf('%s/%s', $root, $relativePath)));
            if ($hits !== []) {
                $hitsByFile[$relativePath] = $hits;
            }
        }

        // Assert
        $violations = [];
        foreach ($hitsByFile as $relativePath => $hits) {
            $allowed = self::BASELINE[$relativePath] ?? 0;
            if (count($hits) > $allowed) {
                $violations[] = sprintf(
                    '%s has %d request-state read(s), the baseline allows %d: %s',
                    $relativePath,
                    count($hits),
                    $allowed,
                    implode(', ', array_map(
                        static fn(array $hit): string => sprintf('line %d (%s)', $hit['line'], $hit['form']),
                        $hits,
                    )),
                );
            }
        }

        foreach (self::BASELINE as $relativePath => $allowed) {
            $actual = count($hitsByFile[$relativePath] ?? []);
            if ($actual < $allowed) {
                $violations[] = sprintf(
                    '%s is baselined at %d request-state read(s) but has %d - lower its BASELINE entry to %d%s',
                    $relativePath,
                    $allowed,
                    $actual,
                    $actual,
                    $actual === 0 ? ' by removing it' : '',
                );
            }
        }

        $this->assertSame([], $violations, sprintf(
            "Request state is read below the request layer, see %s:\n%s",
            self::RULE,
            implode("\n", $violations),
        ));
    }

    /**
     * @param list<string> $expectedForms
     */
    #[Test]
    #[DataProvider('detectProvider')]
    public function detect_givenSource_returnsItsRequestStateReads(string $body, array $expectedForms): void
    {
        // Arrange
        $source = sprintf("<?php\n\nnamespace App\\Service\\Example;\n\n%s\n", $body);

        // Act
        $hits = RequestStateDetector::detect($source);

        // Assert
        $this->assertSame($expectedForms, array_column($hits, 'form'));
    }

    /**
     * @return array<string, array{string, list<string>}>
     */
    public static function detectProvider(): array
    {
        return [
            'Auth facade, imported'                 => ["use Illuminate\\Support\\Facades\\Auth;\n\$user = Auth::user();", [RequestStateDetector::FORM_AUTH_FACADE]],
            'Auth facade, imported under an alias'  => ["use Illuminate\\Support\\Facades\\Auth as Authentication;\n\$user = Authentication::user();", [RequestStateDetector::FORM_AUTH_FACADE]],
            'Pennant, group import'                 => ["use Laravel\\Pennant\\{Feature, FeatureManager};\n\$active = Feature::active(Example::class);", [RequestStateDetector::FORM_PENNANT_FEATURE]],
            'Auth global alias, fully qualified'    => ['$id = \\Auth::id();', [RequestStateDetector::FORM_AUTH_FACADE]],
            'Auth global alias, not imported'       => ['$loggedIn = Auth::check();', [RequestStateDetector::FORM_AUTH_FACADE]],
            'Auth global alias, imported'           => ["use Auth;\n\$id = Auth::id();", [RequestStateDetector::FORM_AUTH_FACADE]],
            'Request facade'                        => ["use Illuminate\\Support\\Facades\\Request;\n\$ip = Request::ip();", [RequestStateDetector::FORM_REQUEST_FACADE]],
            'Session facade, fully qualified'       => ['$value = \\Illuminate\\Support\\Facades\\Session::get(\'key\');', [RequestStateDetector::FORM_SESSION_FACADE]],
            'Cookie facade'                         => ["use Illuminate\\Support\\Facades\\Cookie;\n\$value = Cookie::get('key');", [RequestStateDetector::FORM_COOKIE_FACADE]],
            'Gate facade without forUser'           => ["use Illuminate\\Support\\Facades\\Gate;\n\$allowed = Gate::allows('edit', \$route);", [RequestStateDetector::FORM_GATE_FACADE]],
            'Pennant without for'                   => ["use Laravel\\Pennant\\Feature;\n\$active = Feature::active(Example::class);", [RequestStateDetector::FORM_PENNANT_FEATURE]],
            'Pennant imported under an alias'       => ["use Laravel\\Pennant\\Feature as Pennant;\n\$active = Pennant::active(Example::class);", [RequestStateDetector::FORM_PENNANT_FEATURE]],
            'auth helper'                           => ['$user = auth()->user();', [RequestStateDetector::FORM_HELPER_AUTH]],
            'auth helper, fully qualified'          => ['$user = \\auth()->user();', [RequestStateDetector::FORM_HELPER_AUTH]],
            'request helper'                        => ['$input = request(\'key\');', [RequestStateDetector::FORM_HELPER_REQUEST]],
            'session helper'                        => ['$value = session(\'key\');', [RequestStateDetector::FORM_HELPER_SESSION]],
            'cookie helper'                         => ['$value = cookie(\'key\');', [RequestStateDetector::FORM_HELPER_COOKIE]],
            '$_COOKIE'                              => ['$theme = $_COOKIE[\'theme\'] ?? null;', [RequestStateDetector::FORM_SUPERGLOBAL_COOKIE]],
            '$_SESSION'                             => ['$value = $_SESSION[\'key\'] ?? null;', [RequestStateDetector::FORM_SUPERGLOBAL_SESSION]],
            'RequestViewContextInterface injected'  => ["use App\\Service\\View\\RequestViewContextInterface;\nclass Example { public function __construct(private RequestViewContextInterface \$context) {} }", [RequestStateDetector::FORM_REQUEST_VIEW_CONTEXT]],
            'RequestViewContext, fully qualified'   => ['$context = app(\\App\\Service\\View\\RequestViewContext::class);', [RequestStateDetector::FORM_REQUEST_VIEW_CONTEXT]],
            'Http Request constant'                 => ["use Illuminate\\Http\\Request;\n\$method = Request::METHOD_GET;", []],
            'Http Request static call'              => ["use Illuminate\\Http\\Request;\n\$request = Request::create('/');", []],
            'Request constant via the global alias' => ['$method = \\Request::METHOD_GET;', []],
            'Auth class constant'                   => ["use Illuminate\\Support\\Facades\\Auth;\n\$class = Auth::class;", []],
            'class ending in Session'               => ["class LiveSession { public static function start(): void {} }\nLiveSession::start();", []],
            'model named Session'                   => ["use App\\Models\\Session;\n\$session = Session::query()->first();", []],
            'model named Feature'                   => ["use App\\Models\\Feature\\Feature;\n\$feature = Feature::where('name', 'x')->first();", []],
            'Gate forUser'                          => ["use Illuminate\\Support\\Facades\\Gate;\n\$allowed = Gate::forUser(\$user)->allows('edit', \$route);", []],
            'Pennant for'                           => ["use Laravel\\Pennant\\Feature;\n\$active = Feature::for(\$user)->active(Example::class);", []],
            'methods named like the helpers'        => ["class Example { public function request(): void {} public function run(): void { \$this->request(); \$this->auth?->session(); Other::cookie(); } }", []],
            'namespaced function named like helper' => ['$value = \\Some\\Package\\session(\'key\');', []],
            'other superglobals'                    => ['$host = $_SERVER[\'HTTP_HOST\'] ?? $cookie;', []],
            'strings and comments'                  => ["// Auth::user() and request()\n/** \$_COOKIE */\n\$text = 'Auth::user() auth() \$_SESSION';", []],
            'RequestViewContext declared'           => ["namespace App\\Service\\View;\ninterface RequestViewContextInterface {}\nclass RequestViewContext {}", []],
        ];
    }

    /**
     * @return list<string> Paths relative to the project root.
     */
    private function filesBelowTheRequestLayer(string $root): array
    {
        $files = [];
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(sprintf('%s/app', $root), RecursiveDirectoryIterator::SKIP_DOTS)) as $file) {
            /** @var SplFileInfo $file */
            if ($file->getExtension() !== 'php') {
                continue;
            }

            $relativePath = substr($file->getPathname(), strlen($root) + 1);
            $topDirectory = explode('/', $relativePath)[1];

            if (in_array($topDirectory, self::REQUEST_LAYER_DIRECTORIES, true) || in_array($relativePath, self::REQUEST_LAYER_FILES, true)) {
                continue;
            }

            $files[] = $relativePath;
        }

        sort($files);

        return $files;
    }
}
