<?php

namespace App\Console\Commands\WalkGraph;

use App\Console\Commands\Traits\ReadsAuthorizationCredentials;
use App\Service\RemoteApi\Exceptions\RemoteApiException;
use App\Service\RemoteApi\RemoteApiClient;
use Database\Seeders\WalkGraphSeeder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

/**
 * Downloads walk graphs from a keystone.guru deployment's `api/v1/walkgraphs` export into the
 * `dungeondata/<expansion>/<dungeon>/walk_graphs.json` files `WalkGraphSeeder` loads. A downloaded graph replaces the
 * file's entry for its ui map; entries for ui maps it did not download are kept. Every graph is downloaded and every
 * file read before the first file is written, so a failure leaves the dungeon data untouched.
 */
class ImportWalkGraphs extends Command
{
    use ReadsAuthorizationCredentials;

    /** An entry's keys, in the order they are written so a refresh only changes the values. */
    private const array FILE_KEYS = [
        'ui_map_id',
        'cell_size',
        'run_count',
        'node_count',
        'edge_count',
        'largest_component_node_count',
        'built_at',
        'edges',
    ];

    private const string DIRECTORY_NAME_PATTERN = '/^[A-Za-z0-9_-]+$/';

    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'walkgraph:import
        {--ui-map=* : Ui map id to import; repeatable}
        {--dungeon= : Dungeon key; imports every graph the export lists for this dungeon}
        {--dungeondata-path= : The dungeon data directory to write to; defaults to database/seeders/dungeondata}
        {--credentials-stdin : Read the credentials from stdin instead of WALK_GRAPH_IMPORT_CREDENTIALS_PATH}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Downloads walk graphs from a keystone.guru deployment into the dungeon seeder files. Without --ui-map or --dungeon it imports every graph the export lists.';

    public function handle(): int
    {
        $authorization = $this->readAuthorization();
        if ($authorization === null) {
            return self::FAILURE;
        }

        $baseUrl = rtrim((string)config('keystoneguru.walk_graph.import_url'), '/');
        $client  = new RemoteApiClient($baseUrl, $authorization);

        $dungeonKey = $this->option('dungeon') === null ? null : (string)$this->option('dungeon');
        $uiMapIds   = $this->resolveUiMapIds($client, $baseUrl, $dungeonKey);
        if ($uiMapIds === null) {
            return self::FAILURE;
        }

        if ($uiMapIds === []) {
            $this->info(sprintf('%s exports no walk graphs, nothing to import', $baseUrl));

            return self::SUCCESS;
        }

        $dungeonDataPath = rtrim((string)($this->option('dungeondata-path') ?? database_path('seeders/dungeondata')), '/');

        /** @var array<string, array<int, array<string, mixed>>> $downloadedEntries File path => ui map id => entry */
        $downloadedEntries = [];
        foreach ($uiMapIds as $uiMapId) {
            $walkGraphEntry = $this->downloadWalkGraphEntry($client, $uiMapId, $dungeonKey, $dungeonDataPath);
            if ($walkGraphEntry === null) {
                $this->error('No walk graph files were written');

                return self::FAILURE;
            }

            [$filePath, $entry]                     = $walkGraphEntry;
            $downloadedEntries[$filePath][$uiMapId] = $entry;
        }

        /** @var array<string, string> $fileContents File path => contents */
        $fileContents = [];
        foreach ($downloadedEntries as $filePath => $entries) {
            $existingEntries = $this->readExistingEntries($filePath);
            if ($existingEntries === null) {
                $this->error('No walk graph files were written');

                return self::FAILURE;
            }

            $fileContents[$filePath] = self::encodeEntries(array_replace($existingEntries, $entries));
        }

        foreach ($fileContents as $filePath => $contents) {
            File::put($filePath, $contents);
            $this->info(sprintf('Wrote %s', $filePath));
        }

        return self::SUCCESS;
    }

    /**
     * @return string|null The `Authorization` header value, or null (after printing why) when there is none.
     */
    private function readAuthorization(): ?string
    {
        if ($this->option('credentials-stdin')) {
            $credentials = $this->readPipedCredentials(sprintf(
                'Nothing piped on stdin; pipe the credentials file, e.g. docker compose exec -T app php artisan %s --credentials-stdin < ~/.config/keystone-guru/combatlog-production-basic-auth',
                $this->getName(),
            ));

            return $credentials === null ? null : $this->toAuthorization($credentials, 'stdin');
        }

        return $this->readAuthorizationFromFile(
            (string)config('keystoneguru.walk_graph.import_credentials_path'),
            'point WALK_GRAPH_IMPORT_CREDENTIALS_PATH at it, or pipe it in with --credentials-stdin',
        );
    }

    /**
     * @return array<int, int>|null The ui map ids to import, or null (after printing why) when they could not be resolved.
     */
    private function resolveUiMapIds(RemoteApiClient $client, string $baseUrl, ?string $dungeonKey): ?array
    {
        $uiMapIds = [];
        foreach ((array)$this->option('ui-map') as $uiMapId) {
            if (!ctype_digit((string)$uiMapId)) {
                $this->error(sprintf('Ui map id "%s" is not a number', $uiMapId));

                return null;
            }

            $uiMapIds[] = (int)$uiMapId;
        }

        if ($uiMapIds !== [] && $dungeonKey === null) {
            return array_values(array_unique($uiMapIds));
        }

        $index = $this->getData($client, 'api/v1/walkgraphs', 'The walk graph index');
        if ($index === null) {
            return null;
        }

        $dungeonUiMapCount = 0;
        foreach ($index as $summary) {
            $summaryDungeonKeys = array_column(is_array($summary['dungeons'] ?? null) ? $summary['dungeons'] : [], 'key');
            if ($dungeonKey === null || in_array($dungeonKey, $summaryDungeonKeys, true)) {
                $uiMapIds[] = (int)($summary['ui_map_id'] ?? 0);
                $dungeonUiMapCount++;
            }
        }

        if ($dungeonKey !== null && $dungeonUiMapCount === 0) {
            $this->error(sprintf('%s exports no walk graph for dungeon %s', $baseUrl, $dungeonKey));

            return null;
        }

        return array_values(array_unique($uiMapIds));
    }

    /**
     * @return array{0: string, 1: array<string, mixed>}|null [file path, entry], or null (after printing why) when the
     *                                                        graph cannot be written.
     */
    private function downloadWalkGraphEntry(
        RemoteApiClient $client,
        int             $uiMapId,
        ?string         $dungeonKey,
        string          $dungeonDataPath,
    ): ?array {
        $description = sprintf('The walk graph of ui map %d', $uiMapId);
        $walkGraph   = $this->getData($client, sprintf('api/v1/walkgraphs/%d', $uiMapId), $description);
        if ($walkGraph === null) {
            return null;
        }

        $missingKeys = array_diff([...self::FILE_KEYS, 'dungeons'], array_keys($walkGraph));
        if ($missingKeys !== [] || base64_decode((string)$walkGraph['edges'], true) === false) {
            $this->error(sprintf('%s is malformed: missing %s or invalid base64 edges', $description, implode(', ', $missingKeys) ?: 'nothing'));

            return null;
        }

        $dungeons = is_array($walkGraph['dungeons']) ? array_values($walkGraph['dungeons']) : [];
        $dungeon  = collect($dungeons)->firstWhere('key', $dungeonKey) ?? $dungeons[0] ?? null;
        if (!is_array($dungeon)) {
            $this->error(sprintf('%s is not used by any dungeon', $description));

            return null;
        }

        $expansion = (string)($dungeon['expansion'] ?? '');
        $key       = (string)($dungeon['key'] ?? '');
        $directory = sprintf('%s/%s/%s', $dungeonDataPath, $expansion, $key);
        if (preg_match(self::DIRECTORY_NAME_PATTERN, $expansion) !== 1 ||
            preg_match(self::DIRECTORY_NAME_PATTERN, $key) !== 1 ||
            !is_dir($directory)) {
            $this->error(sprintf('%s belongs to dungeon directory %s, which does not exist', $description, $directory));

            return null;
        }

        $entry = [
            'ui_map_id'                    => (int)$walkGraph['ui_map_id'],
            'cell_size'                    => (float)$walkGraph['cell_size'],
            'run_count'                    => (int)$walkGraph['run_count'],
            'node_count'                   => (int)$walkGraph['node_count'],
            'edge_count'                   => (int)$walkGraph['edge_count'],
            'largest_component_node_count' => (int)$walkGraph['largest_component_node_count'],
            'built_at'                     => (string)$walkGraph['built_at'],
            'edges'                        => (string)$walkGraph['edges'],
        ];

        return [sprintf('%s/%s', $directory, WalkGraphSeeder::FILE_NAME), $entry];
    }

    /**
     * @return array<int, array<string, mixed>>|null The file's entries by ui map id, empty when there is no file yet,
     *                                               or null (after printing why) when the file cannot be read.
     */
    private function readExistingEntries(string $filePath): ?array
    {
        if (!File::exists($filePath)) {
            return [];
        }

        $entries = json_decode(File::get($filePath), true);
        if (!is_array($entries) || !array_is_list($entries)) {
            $this->error(sprintf('%s is not a JSON array of walk graphs', $filePath));

            return null;
        }

        $entriesByUiMapId = [];
        foreach ($entries as $entry) {
            if (!is_array($entry) || !isset($entry['ui_map_id'])) {
                $this->error(sprintf('%s holds an entry without a ui_map_id', $filePath));

                return null;
            }

            $entriesByUiMapId[(int)$entry['ui_map_id']] = $entry;
        }

        return $entriesByUiMapId;
    }

    /**
     * @return array<array-key, mixed>|null The response's `data`, or null (after printing why) when the request failed.
     */
    private function getData(RemoteApiClient $client, string $path, string $description): ?array
    {
        try {
            return $client->get($path)['data'];
        } catch (RemoteApiException $exception) {
            $this->error(match ($exception->status) {
                null     => sprintf('%s could not be downloaded from %s: %s', $description, $exception->url, $exception->getMessage()),
                404      => sprintf('%s does not exist on %s (HTTP 404)', $description, $exception->url),
                401, 403 => sprintf(
                    '%s was refused by %s (HTTP %d): the credentials are wrong or lack the admin or ai_agent role',
                    $description,
                    $exception->url,
                    $exception->status,
                ),
                default => sprintf('%s could not be downloaded from %s (HTTP %d)', $description, $exception->url, $exception->status),
            });

            return null;
        }
    }

    /**
     * @param array<int, array<string, mixed>> $entriesByUiMapId
     */
    private static function encodeEntries(array $entriesByUiMapId): string
    {
        ksort($entriesByUiMapId);

        return sprintf(
            "%s\n",
            json_encode(array_values($entriesByUiMapId), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR),
        );
    }
}
