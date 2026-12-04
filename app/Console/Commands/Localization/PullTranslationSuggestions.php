<?php

namespace App\Console\Commands\Localization;

use App\Service\Translation\Dtos\TranslationSuggestionCursor;
use App\Service\Translation\TranslationCatalogServiceInterface;
use Illuminate\Console\Command;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Pulls the translations users suggested on a keystone.guru deployment into this checkout's human locale files
 * (`lang/<locale>/<group>.php`), for review in a pull request. Every page is fetched before the first file is
 * written, so a failed download leaves the lang files and the cursor untouched.
 */
class PullTranslationSuggestions extends Command
{
    public const string CURSOR_FILE_NAME = '.translation_suggestions_cursor';

    private const string PATH_SEGMENT_PATTERN = '/^[A-Za-z0-9_-]+$/';

    /** Stops a deployment that keeps answering full pages from looping forever. */
    private const int MAX_PAGES = 1000;

    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'translation:pullsuggestions
        {--url= : The deployment to pull from; defaults to TRANSLATION_PULL_URL, production. Another deployment needs --lang-path too, so it cannot move the cursor in lang}
        {--lang-path= : The lang directory to write to; defaults to lang}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Pulls the translation suggestions made since the last pull from a keystone.guru deployment into the lang files.';

    public function handle(TranslationCatalogServiceInterface $translationCatalogService): int
    {
        $authorization = $this->readAuthorization();
        if ($authorization === null) {
            return self::FAILURE;
        }

        $configuredUrl     = rtrim((string)config('keystoneguru.translations.pull_url'), '/');
        $baseUrl           = rtrim((string)($this->option('url') ?? $configuredUrl), '/');
        $langPath          = rtrim((string)($this->option('lang-path') ?? lang_path()), '/');
        $isDefaultLangPath = realpath($langPath) === realpath(lang_path());
        if ($baseUrl !== $configuredUrl && $isDefaultLangPath) {
            $this->error(sprintf(
                '--url %s is not the configured deployment %s, whose cursor lives in %s; pass --lang-path to pull it into another directory',
                $baseUrl,
                $configuredUrl,
                lang_path(self::CURSOR_FILE_NAME),
            ));

            return self::FAILURE;
        }

        $project    = $translationCatalogService->getProject();
        $cursorPath = sprintf('%s/%s', $langPath, self::CURSOR_FILE_NAME);

        try {
            $cursor = TranslationSuggestionCursor::read($cursorPath);
        } catch (InvalidArgumentException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        if ($cursor !== null && $cursor->project !== $project) {
            $this->error(sprintf('The cursor in %s belongs to project %s, not %s', $cursorPath, $cursor->project, $project));

            return self::FAILURE;
        }

        $afterId = $cursor->id ?? 0;
        $fetched = $this->fetchSuggestions($baseUrl, $authorization, $project, $afterId);
        if ($fetched === null) {
            $this->error('No lang files were written');

            return self::FAILURE;
        }

        [$deployment, $suggestions] = $fetched;
        if ($cursor !== null && $cursor->deployment !== $deployment) {
            $this->error(sprintf(
                '%s is a %s deployment, but the cursor in %s holds ids of a %s deployment; no lang files were written',
                $baseUrl,
                $deployment,
                $cursorPath,
                $cursor->deployment,
            ));

            return self::FAILURE;
        }

        if ($suggestions === []) {
            $this->info(sprintf('%s has no suggestions after id %d', $baseUrl, $afterId));

            return self::SUCCESS;
        }

        $locales       = $translationCatalogService->getLocales();
        $sourceLocale  = (string)config('app.fallback_locale');
        $sourceStrings = [];

        /** @var array<string, array<string, array<string, array<string, mixed>>>> $accepted locale => group => key in group => suggestion */
        $accepted = [];
        foreach ($suggestions as $suggestion) {
            $id     = (int)$suggestion['id'];
            $locale = (string)$suggestion['locale'];
            $key    = (string)$suggestion['key'];
            $group  = Str::before($key, '.');
            $subKey = Str::after($key, '.');

            if (!$locales->has($locale) || preg_match(self::PATH_SEGMENT_PATTERN, $group) !== 1 || !str_contains($key, '.')) {
                $this->warn(sprintf('Skipped #%d %s %s: not a locale or key suggestions are taken for', $id, $locale, $key));

                continue;
            }

            $sourceStrings[$group] ??= Arr::dot($this->readGroup($langPath, $sourceLocale, $group));
            $source = $sourceStrings[$group][$subKey] ?? null;
            if (!is_string($source)) {
                $this->warn(sprintf('Skipped #%d %s %s: the key does not exist in %s', $id, $locale, $key, $sourceLocale));

                continue;
            }

            if ($source !== (string)$suggestion['source']) {
                $this->warn(sprintf('Skipped #%d %s %s: the English text changed since it was suggested', $id, $locale, $key));

                continue;
            }

            $superseded = $accepted[$locale][$group][$subKey] ?? null;
            if ($superseded !== null) {
                $this->comment(sprintf(
                    'Not used #%d %s %s by %s: "%s" - #%d is newer',
                    $superseded['id'],
                    $locale,
                    $key,
                    self::authorName($superseded),
                    $superseded['suggestion'],
                    $id,
                ));
            }

            $accepted[$locale][$group][$subKey] = $suggestion;
        }

        foreach ($accepted as $locale => $groups) {
            foreach ($groups as $group => $groupSuggestions) {
                $translations = $this->readGroup($langPath, $locale, $group);
                foreach ($groupSuggestions as $subKey => $suggestion) {
                    Arr::set($translations, $subKey, (string)$suggestion['suggestion']);
                    $this->line(sprintf('#%d %s %s.%s by %s', $suggestion['id'], $locale, $group, $subKey, self::authorName($suggestion)));
                }

                $filePath = self::groupPath($langPath, $locale, $group);
                File::ensureDirectoryExists(dirname($filePath));
                File::put($filePath, self::encodeGroup($translations));
                $this->info(sprintf('Wrote %s', $filePath));
            }
        }

        $lastId = (int)$suggestions[count($suggestions) - 1]['id'];
        (new TranslationSuggestionCursor($deployment, $project, $lastId))->write($cursorPath);
        $this->info(sprintf('Pulled %d suggestion(s); the next pull starts after id %d', count($suggestions), $lastId));

        return self::SUCCESS;
    }

    /**
     * @return string|null The `Authorization` header value, or null (after printing why) when there is none.
     */
    private function readAuthorization(): ?string
    {
        $credentialsPath = (string)config('keystoneguru.translations.pull_credentials_path');
        if (str_starts_with($credentialsPath, '~/')) {
            $credentialsPath = sprintf('%s%s', getenv('HOME') ?: '', substr($credentialsPath, 1));
        }

        if (!is_file($credentialsPath) || !is_readable($credentialsPath)) {
            $this->error(sprintf(
                'Credentials file %s does not exist or is not readable; point TRANSLATION_PULL_CREDENTIALS_PATH at it',
                $credentialsPath,
            ));

            return null;
        }

        $credentials = trim(File::get($credentialsPath));
        if (preg_match('/^(Basic|Bearer)\s+\S+$/i', $credentials) === 1) {
            return $credentials;
        }

        if (str_contains($credentials, ':') && preg_match('/[\r\n]/', $credentials) !== 1) {
            return sprintf('Basic %s', base64_encode($credentials));
        }

        $this->error(sprintf(
            'Credentials file %s must hold an Authorization header value ("Bearer <token>") or one "user:password" line',
            $credentialsPath,
        ));

        return null;
    }

    /**
     * @return array{string, list<array<string, mixed>>}|null The `app.type` the deployment reported and every
     *                                                        suggestion after the cursor in ascending id order, or
     *                                                        null (after printing why) when a page could not be fetched.
     */
    private function fetchSuggestions(string $baseUrl, string $authorization, string $project, int $cursor): ?array
    {
        $url         = sprintf('%s/api/v1/translation-suggestions', $baseUrl);
        $deployment  = null;
        $suggestions = [];

        for ($page = 0; $page < self::MAX_PAGES; $page++) {
            try {
                $response = Http::withHeaders(['Authorization' => $authorization])
                    ->acceptJson()
                    ->timeout(120)
                    ->get($url, ['project' => $project, 'after_id' => $cursor]);
            } catch (ConnectionException $exception) {
                $this->error(sprintf('The suggestions could not be fetched from %s: %s', $url, $exception->getMessage()));

                return null;
            }

            $data = $response->json('data');
            if (!$response->successful() || !is_array($data)) {
                $this->error(sprintf('The suggestions could not be fetched from %s (HTTP %d)', $url, $response->status()));

                return null;
            }

            $pageDeployment = $response->json('deployment');
            if (!is_string($pageDeployment) || $pageDeployment === '' || ($deployment !== null && $pageDeployment !== $deployment)) {
                $this->error(sprintf('%s did not answer which deployment it is, or answered another one than on its first page', $url));

                return null;
            }

            $deployment = $pageDeployment;

            if ($data === []) {
                break;
            }

            foreach ($data as $suggestion) {
                if (!is_array($suggestion) ||
                    array_diff(['id', 'locale', 'key', 'source', 'suggestion'], array_keys($suggestion)) !== [] ||
                    (int)$suggestion['id'] <= $cursor) {
                    $this->error(sprintf('%s answered a malformed suggestion', $url));

                    return null;
                }

                $cursor        = (int)$suggestion['id'];
                $suggestions[] = $suggestion;
            }
        }

        return [$deployment, $suggestions];
    }

    /**
     * @return array<array-key, mixed> The group's translations, empty when the locale has no such file.
     */
    private function readGroup(string $langPath, string $locale, string $group): array
    {
        $filePath = self::groupPath($langPath, $locale, $group);
        if (!File::exists($filePath)) {
            return [];
        }

        $translations = File::getRequire($filePath);

        return is_array($translations) ? $translations : [];
    }

    private static function groupPath(string $langPath, string $locale, string $group): string
    {
        return sprintf('%s/%s/%s.php', $langPath, $locale, $group);
    }

    /**
     * @param array<string, mixed> $suggestion
     */
    private static function authorName(array $suggestion): string
    {
        $author = is_array($suggestion['author'] ?? null) ? $suggestion['author'] : [];

        return sprintf('%s (user %d)', (string)($author['name'] ?? 'unknown'), (int)($author['id'] ?? 0));
    }

    /**
     * @param array<array-key, mixed> $translations
     */
    private static function encodeGroup(array $translations): string
    {
        return sprintf("<?php\n\nreturn [\n\n%s];\n", self::encodeEntries($translations, 1));
    }

    /**
     * Formats like the existing lang files: the arrows of consecutive entries are aligned, and a nested array ends
     * the run it is in.
     *
     * @param array<array-key, mixed> $entries
     */
    private static function encodeEntries(array $entries, int $depth): string
    {
        $indent = str_repeat('    ', $depth);
        $result = '';

        /** @var array<int, array{0: string, 1: mixed}> $run */
        $run   = [];
        $flush = static function () use (&$run, &$result, $indent, $depth): void {
            $width = $run === [] ? 0 : max(array_map(static fn(array $entry): int => mb_strlen($entry[0]), $run));
            foreach ($run as [$key, $value]) {
                $padding = str_repeat(' ', $width - mb_strlen($key));
                $result .= is_array($value)
                    ? ($value === []
                        ? sprintf("%s%s%s => [],\n", $indent, $key, $padding)
                        : sprintf("%s%s%s => [\n%s%s],\n", $indent, $key, $padding, self::encodeEntries($value, $depth + 1), $indent))
                    : sprintf("%s%s%s => %s,\n", $indent, $key, $padding, var_export($value, true));
            }

            $run = [];
        };

        foreach ($entries as $key => $value) {
            $run[] = [var_export($key, true), $value];
            if (is_array($value) && $value !== []) {
                $flush();
            }
        }

        $flush();

        return $result;
    }
}
