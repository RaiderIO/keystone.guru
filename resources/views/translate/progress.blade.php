<?php

use App\Service\Translation\Dtos\TranslationProgress;

/**
 * @var TranslationProgress $progress
 */
$humanPercentage  = $progress->humanPercentage();
$aiOnlyPercentage = $progress->aiOnlyPercentage();
?>
<div class="translate_progress row align-items-center g-1">
    <div class="col-12 col-sm-6 col-lg-8">
        <div class="progress-stacked">
            <div class="progress" role="progressbar" style="width: {{ $humanPercentage }}%"
                 aria-label="{{ __('view_translate.progress.human_label') }}"
                 aria-valuenow="{{ $humanPercentage }}" aria-valuemin="0" aria-valuemax="100">
                <div class="progress-bar bg-success"></div>
            </div>
            <div class="progress" role="progressbar" style="width: {{ $aiOnlyPercentage }}%"
                 aria-label="{{ __('view_translate.progress.ai_label') }}"
                 aria-valuenow="{{ $aiOnlyPercentage }}" aria-valuemin="0" aria-valuemax="100">
                <div class="progress-bar bg-info"></div>
            </div>
        </div>
    </div>
    <div class="translate_progress_label col-12 col-sm-6 col-lg-4 text-sm-end text-nowrap small text-body-secondary">
        {{ __('view_translate.progress.summary', ['human' => $humanPercentage, 'ai' => $aiOnlyPercentage]) }}
    </div>
</div>
