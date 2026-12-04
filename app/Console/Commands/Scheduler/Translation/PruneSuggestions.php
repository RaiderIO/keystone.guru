<?php

namespace App\Console\Commands\Scheduler\Translation;

use App\Console\Commands\Localization\PullTranslationSuggestions;
use App\Console\Commands\Scheduler\SchedulerCommand;
use App\Repositories\Interfaces\Translation\TranslationSuggestionRepositoryInterface;
use App\Service\Translation\Dtos\TranslationSuggestionCursor;
use App\Service\Translation\TranslationCatalogServiceInterface;
use RuntimeException;

/**
 * Deletes the translation suggestions that `translation:pullsuggestions` has already pulled. The pull's cursor is
 * committed with the pulled lang files, so on a deployed release it marks every suggestion that was either merged
 * into the lang files or rejected in the pull's review. The cursor must name this deployment's `app.type` and project:
 * its ids mean nothing on another deployment's database.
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
            $cursor     = TranslationSuggestionCursor::read($cursorPath);
            if ($cursor === null) {
                $this->info(sprintf('No pull cursor at %s, nothing to prune', $cursorPath));

                return self::SUCCESS;
            }

            $deployment = (string)config('app.type');
            $project    = $translationCatalogService->getProject();
            if ($cursor->deployment !== $deployment || $cursor->project !== $project) {
                throw new RuntimeException(sprintf(
                    'The pull cursor at %s holds ids of %s on a %s deployment, not of %s on this %s deployment; nothing was pruned',
                    $cursorPath,
                    $cursor->project,
                    $cursor->deployment,
                    $project,
                    $deployment,
                ));
            }

            $deleted = $translationSuggestionRepository->deleteUpToId($cursor->id, $project);

            $this->info(sprintf('Pruned %d translation suggestions at or below id %d', $deleted, $cursor->id));

            return self::SUCCESS;
        });
    }
}
