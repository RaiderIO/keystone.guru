<?php

namespace App\Console\Commands\CombatLog;

use App\Models\CombatLog\CombatLogRouteEnemyResolution;
use App\Models\Dungeon;
use Illuminate\Console\Command;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Pulls the Auto Route Creator enemy resolutions of one dungeon from another keystone.guru deployment (production by
 * default) into the local combat_log_route_enemy_resolutions table, so they can be analysed locally - the admin
 * distance heatmap and ad-hoc queries work on the local table only. These are the matches that did resolve, but to an
 * enemy far enough away to be worth a second look. Optionally also downloads the request bodies those routes were
 * built from, for replay with combatlog:ingestcombatlogroutejson.
 *
 * Imported rows carry the host they came from in `source` (production/staging; locally recorded rows have null), and
 * keep the remote dungeon_route_id / mapping_version_id. The former never resolves locally (the sidebar's
 * "matching routes" links stay empty for imported rows) - `source` + the route's public key are what you need to fetch
 * its post body from the right deployment later; the latter only matches when both databases were seeded from the
 * same seeder state. A run first deletes the local rows carrying this host's name, so rows recorded locally or
 * imported from another host survive it untouched.
 */
class ImportEnemyResolutions extends Command
{
    private const int INSERT_CHUNK_SIZE = 500;

    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'combatlog:importenemyresolutions
        {dungeon : Dungeon key}
        {--host=production : Which deployment to pull from - a key of config keystoneguru.remote_hosts}
        {--credentials-file= : File holding one "user:password" line for HTTP Basic auth; read from stdin when omitted}
        {--mapping-version= : Only import resolutions of this (remote) mapping version id; local rows of that version are replaced instead of all of the dungeon\'s}
        {--since= : Only import resolutions recorded at or after this date/time}
        {--min-distance= : Only import resolutions at least this far off, judged on the same kill priority weighted distance the matcher used}
        {--page-size=1000 : Rows per API request, at most 1000}
        {--download-post-bodies= : Also download every affected route\'s ARC request body as <dir>/<public key>.json}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Replaces the local combat log route enemy resolutions of a dungeon previously imported from a keystone.guru deployment with that deployment\'s current ones. Run by hand on a developer machine, before looking at them in the admin distance heatmap or combatlog:analyzeenemyresolutions.';

    public function handle(): int
    {
        $dungeonKey = (string)$this->argument('dungeon');
        /** @var Dungeon|null $dungeon */
        $dungeon = Dungeon::query()->where('key', $dungeonKey)->first();
        if ($dungeon === null) {
            $this->error(sprintf('Unknown dungeon key "%s"', $dungeonKey));

            return self::FAILURE;
        }

        $host    = (string)$this->option('host');
        $baseUrl = config(sprintf('keystoneguru.remote_hosts.%s.base_url', $host));
        if (!is_string($baseUrl) || $baseUrl === '') {
            $this->error(sprintf('Unknown host "%s" - add it to config keystoneguru.remote_hosts', $host));

            return self::FAILURE;
        }

        $credentials = $this->readCredentials();
        if ($credentials === null) {
            return self::FAILURE;
        }
        [$user, $password] = $credentials;

        $mappingVersionId = $this->option('mapping-version') === null ? null : (int)$this->option('mapping-version');
        $since            = $this->option('since') === null ? null : (string)$this->option('since');
        $minDistance      = $this->option('min-distance') === null ? null : (float)$this->option('min-distance');
        $pageSize         = max(1, min(1000, (int)$this->option('page-size')));
        $postBodiesDir    = $this->option('download-post-bodies') === null ? null : (string)$this->option('download-post-bodies');

        // Retry only what a retry can fix - a connection failure or a 5xx - never a 4xx (a 404 post body is an answer)
        $http = Http::withBasicAuth($user, $password)
            ->acceptJson()
            ->timeout(120)
            ->retry(
                2,
                500,
                static fn(Throwable $exception): bool => $exception instanceof ConnectionException ||
                    ($exception instanceof RequestException && $exception->response->serverError()),
                throw: false,
            );

        $resolutionsUrl = sprintf('%s/api/v1/combatlog/enemy-resolutions/%s', rtrim($baseUrl, '/'), $dungeon->slug);
        $this->info(sprintf('Importing enemy resolutions for %s (%d) from %s', $dungeonKey, $dungeon->id, $resolutionsUrl));

        $afterId          = 0;
        $importedCount    = 0;
        $localRowsDeleted = false;
        /** @var array<string, true> $routePublicKeys */
        $routePublicKeys = [];

        do {
            $query = array_filter([
                'after_id'           => $afterId,
                'limit'              => $pageSize,
                'mapping_version_id' => $mappingVersionId,
                'since'              => $since,
                'min_distance'       => $minDistance,
            ], static fn($value) => $value !== null);

            $response = $this->get($http, $resolutionsUrl, $query);
            if ($response === null || !$response->successful()) {
                $this->error(sprintf('Request failed: %s', $response === null ? 'could not connect' : sprintf('HTTP %d %s', $response->status(), $this->describeErrorResponse($response))));
                if ($localRowsDeleted) {
                    $this->warn(sprintf('The local rows were already replaced - %d rows imported before the failure, the rest is missing. Re-run to retry.', $importedCount));
                }

                return self::FAILURE;
            }

            /** @var array<string, mixed> $body */
            $body = $response->json();
            /** @var array<int, array<string, mixed>> $rows */
            $rows = $body['data'] ?? [];
            /** @var array{count?: int, next_after_id?: int|null, has_more?: bool} $meta */
            $meta = $body['meta'] ?? [];

            // Only once the remote answered do we touch the local table - a dead host or bad credentials must not
            // leave us with an empty table. Only rows imported from this same host are replaced.
            if (!$localRowsDeleted) {
                $deleted = CombatLogRouteEnemyResolution::query()
                    ->where('dungeon_id', $dungeon->id)
                    ->where('source', $host)
                    ->when($mappingVersionId !== null, static fn($builder) => $builder->where('mapping_version_id', $mappingVersionId))
                    ->delete();
                $this->comment(sprintf('Deleted %d local rows previously imported from %s', $deleted, $host));
                $localRowsDeleted = true;
            }

            foreach (array_chunk($rows, self::INSERT_CHUNK_SIZE) as $chunk) {
                CombatLogRouteEnemyResolution::query()->insert(array_map(
                    static fn(array $row): array => [
                        'dungeon_route_id'   => $row['dungeon_route_id'],
                        'source'             => $host,
                        'dungeon_id'         => $dungeon->id,
                        'floor_id'           => $row['floor_id'],
                        'mapping_version_id' => $row['mapping_version_id'],
                        'npc_id'             => $row['npc_id'],
                        'enemy_id'           => $row['enemy_id'],
                        'lat'                => $row['lat'],
                        'lng'                => $row['lng'],
                        'enemy_lat'          => $row['enemy_lat'],
                        'enemy_lng'          => $row['enemy_lng'],
                        'distance'           => $row['distance'],
                        'weighted_distance'  => $row['weighted_distance'],
                        'created_at'         => $row['created_at'],
                        'updated_at'         => $row['created_at'],
                    ],
                    $chunk,
                ));
            }

            foreach ($rows as $row) {
                if (!empty($row['dungeon_route_public_key'])) {
                    $routePublicKeys[$row['dungeon_route_public_key']] = true;
                }
            }

            $importedCount += count($rows);
            $this->comment(sprintf('Imported %d rows so far', $importedCount));

            $afterId = $meta['next_after_id'] ?? null;
        } while (($meta['has_more'] ?? false) && $afterId !== null);

        $this->info(sprintf('Imported %d enemy resolutions from %d distinct routes', $importedCount, count($routePublicKeys)));

        if ($postBodiesDir !== null) {
            $this->downloadPostBodies($http, rtrim($baseUrl, '/'), array_keys($routePublicKeys), $postBodiesDir);
        }

        return self::SUCCESS;
    }

    /**
     * @return array{0: string, 1: string}|null [user, password], or null (after printing why) when none could be read
     */
    private function readCredentials(): ?array
    {
        $credentialsFile = $this->option('credentials-file');

        if ($credentialsFile !== null) {
            if (!is_readable((string)$credentialsFile)) {
                $this->error(sprintf('Credentials file %s does not exist or is not readable', $credentialsFile));

                return null;
            }

            $line = (string)file_get_contents((string)$credentialsFile);
        } else {
            if (function_exists('posix_isatty') && posix_isatty(STDIN)) {
                $this->error('No --credentials-file given and nothing piped on stdin. Pipe a "user:password" line, e.g.: ' .
                    'docker compose exec -T app php artisan combatlog:importenemyresolutions <dungeon> < ~/.config/keystone-guru/combatlog-production-basic-auth');

                return null;
            }

            $line = (string)stream_get_contents(STDIN);
        }

        $line = trim($line);
        if ($line === '' || !str_contains($line, ':')) {
            $this->error('Credentials must be a single "user:password" line');

            return null;
        }

        [$user, $password] = explode(':', $line, 2);

        return [$user, $password];
    }

    /**
     * @param string[] $publicKeys
     */
    private function downloadPostBodies(PendingRequest $http, string $baseUrl, array $publicKeys, string $directory): void
    {
        File::ensureDirectoryExists($directory);

        $downloaded = 0;
        $skipped    = 0;
        $missing    = 0;

        foreach ($publicKeys as $publicKey) {
            $target = sprintf('%s/%s.json', rtrim($directory, '/'), $publicKey);
            if (File::exists($target)) {
                $skipped++;

                continue;
            }

            $response = $this->get($http, sprintf('%s/api/v1/combatlog/route/%s/post-body', $baseUrl, $publicKey));
            if ($response === null) {
                $this->error(sprintf('Post body request for %s failed: could not connect', $publicKey));

                continue;
            }

            if ($response->status() === 404) {
                $this->warn(sprintf('Route %s has no stored post body', $publicKey));
                $missing++;

                continue;
            }

            if (!$response->successful()) {
                $this->error(sprintf('Post body request for %s failed: HTTP %d %s', $publicKey, $response->status(), $this->describeErrorResponse($response)));

                continue;
            }

            File::put($target, $response->body());
            $downloaded++;
        }

        $this->info(sprintf('Post bodies: %d downloaded to %s, %d already present, %d without a stored body', $downloaded, $directory, $skipped, $missing));
    }

    /**
     * A GET that answers null instead of throwing when the host stays unreachable after the retries - with throw: false
     * the client still throws ConnectionException once the retries are exhausted, only response errors are suppressed.
     *
     * @param array<string, mixed> $query
     */
    private function get(PendingRequest $http, string $url, array $query = []): ?Response
    {
        try {
            return $http->get($url, $query);
        } catch (ConnectionException $exception) {
            $this->warn(sprintf('%s: %s', $url, $exception->getMessage()));

            return null;
        }
    }

    private function describeErrorResponse(Response $response): string
    {
        $error = $response->json('error') ?? $response->json('message');

        return is_string($error) ? sprintf('(%s)', $error) : '';
    }
}
