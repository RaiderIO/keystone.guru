<?php

return [
    'index' => [
        'title'       => 'Traduire',
        'header'      => 'Traduire',
        'description' => 'La majeure partie de Keystone.guru est traduite par IA. Si une traduction vous semble incorrecte, vous pouvez en suggérer une meilleure ici. Les suggestions sont examinées avant d\'être intégrées au site ; elles n\'apparaissent donc pas immédiatement.',
        'choose'      => 'Choisissez la langue pour laquelle vous souhaitez aider :',
    ],
    'progress' => [
        'summary'     => ':human% par des humains, :ai% par IA',
        'human_label' => 'Traduit par des humains',
        'ai_label'    => 'Traduit uniquement par IA',
    ],
    'locale' => [
        'title'       => 'Traduire en :language',
        'header'      => 'Traduire en :language',
        'description' => 'Les textes du site sont répartis en sections. Choisissez celle sur laquelle vous souhaitez travailler.',
    ],
    'group' => [
        'title'              => ':group - :language',
        'header'             => ':group - :language',
        'search_label'       => 'Rechercher dans ces textes',
        'search_placeholder' => 'Rechercher en anglais, dans la traduction ou dans la clé',
        'search_submit'      => 'Rechercher',
        'empty'              => 'Cette section n\'a aucun texte à traduire.',
        'empty_for_search'   => 'Aucun texte ne correspond à « :search ».',
        'english'            => 'Anglais',
        'current'            => 'Traduction actuelle',
        'current_human'      => 'Rédigée par une personne',
        'current_ai'         => 'IA',
        'current_none'       => 'Pas encore traduit, le site affiche le texte anglais.',
        'suggestion_label'   => 'Votre suggestion',
        'suggestion_help'    => 'Conservez :placeholders et les balises HTML exactement tels qu\'ils figurent dans le texte anglais.',
        'suggestion_submit'  => 'Suggérer',
        'suggestion_pending' => 'Vous avez suggéré ceci le :date. Cette suggestion est en attente d\'examen.',
        'login'              => 'Connectez-vous pour suggérer une traduction',
    ],
];
