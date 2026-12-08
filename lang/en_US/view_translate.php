<?php

return [
    'index' => [
        'title'       => 'Translate',
        'header'      => 'Translate',
        'description' => 'Most of Keystone.guru is translated by AI. If a translation reads wrong, you can suggest a better one here. Suggestions are reviewed before they become part of the site, so they do not show up right away.',
        'choose'      => 'Choose the language you want to help with:',
    ],
    'progress' => [
        'summary'     => ':human% by people, :ai% AI',
        'human_label' => 'Translated by people',
        'ai_label'    => 'Translated by AI only',
    ],
    'locale' => [
        'title'       => 'Translate to :language',
        'header'      => 'Translate to :language',
        'description' => 'The texts of the site are split into sections. Pick the one you want to work on.',
    ],
    'group' => [
        'title'              => ':group - :language',
        'header'             => ':group - :language',
        'search_label'       => 'Search these texts',
        'search_placeholder' => 'Search in English, the translation or the key',
        'search_submit'      => 'Search',
        'empty'              => 'This section has no texts to translate.',
        'empty_for_search'   => 'No texts found matching ":search".',
        'english'            => 'English',
        'current'            => 'Current translation',
        'current_human'      => 'Written by a person',
        'current_ai'         => 'AI',
        'current_none'       => 'Not translated yet, the site shows the English text.',
        'suggestion_label'   => 'Your suggestion',
        'suggestion_help'    => 'Keep :placeholders and HTML tags exactly as they are in the English text.',
        'suggestion_submit'  => 'Suggest',
        'suggestion_pending' => 'You suggested this on :date. It is waiting for review.',
        'login'              => 'Log in to suggest a translation',
    ],
];
