<?php

namespace App\Console\Commands\Scheduler\Translation;

use App\Console\Commands\Localization\PullTranslationSuggestions;
use App\Console\Commands\Scheduler\SchedulerCommand;
use App\Repositories\Interfaces\Translation\TranslationSuggestionRepositoryInterface;
use App\Service\Translation\TranslationCatalogServiceInterface;
use Illuminate\Support\Facades\File;

/**
 * Deletes the translation suggestions that `translation:pullsuggestions` has already pulled. The pull's cursor is
 * committed with the pulled lang files, so on a deployed release it marks every suggestion that was either merged
 * into the lang files or rejected in the pull's review.
 */
class PruneSuggestions extends SchedulerCommand
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'translation:prunesuggestions
        {--lang-path= : The lang directory holding the pull cursor; defaults to lang}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Deletes the translation suggestions at or below the pull cursor committed in the lang files.';

    public function handle(
        TranslationCatalogServiceInterface       $translationCatalogService,
        TranslationSuggestionRepositoryInterface $translationSuggestionRepository,
    ): int {
        return $this->trackTime(function () use ($translationCatalogService, $translationSuggestionRepository): int {
            $langPath   = rtrim((string)($this->option('lang-path') ?? lang_path()), '/');
            $cursorPath = sprintf('%s/%s', $langPath, PullTranslationSuggestions::CURSOR_FILE_NAME);
            if (!File::exists($cursorPath)) {
                $this->info(sprintf('No pull cursor at %s, nothing to prune', $cursorPath));

                return self::SUCCESS;
            }

            $cursor = (int)trim(File::get($cursorPath));
            if ($cursor <= 0) {
                $this->error(sprintf('The pull cursor at %s holds no valid id', $cursorPath));

                return self::FAILURE;
            }

            $deleted = $translationSuggestionRepository->deleteUpToId($cursor, $translationCatalogService->getProject());

            $this->info(sprintf('Pruned %d translation suggestions at or below id %d', $deleted, $cursor));

            return self::SUCCESS;
        });
    }
}
