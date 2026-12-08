<?php

return [
    'index' => [
        'title'       => 'Traduzir',
        'header'      => 'Traduzir',
        'description' => 'A maior parte do Keystone.guru é traduzida por IA. Se uma tradução parecer errada, você pode sugerir uma melhor aqui. As sugestões são revisadas antes de passarem a fazer parte do site, então elas não aparecem imediatamente.',
        'choose'      => 'Escolha o idioma com o qual você quer ajudar:',
    ],
    'progress' => [
        'summary'     => ':human% por pessoas, :ai% por IA',
        'human_label' => 'Traduzido por pessoas',
        'ai_label'    => 'Traduzido apenas por IA',
    ],
    'locale' => [
        'title'       => 'Traduzir para :language',
        'header'      => 'Traduzir para :language',
        'description' => 'Os textos do site são divididos em seções. Escolha aquela em que você quer trabalhar.',
    ],
    'group' => [
        'title'              => ':group - :language',
        'header'             => ':group - :language',
        'search_label'       => 'Pesquisar nestes textos',
        'search_placeholder' => 'Pesquise em inglês, na tradução ou na chave',
        'search_submit'      => 'Pesquisar',
        'empty'              => 'Esta seção não tem textos para traduzir.',
        'empty_for_search'   => 'Nenhum texto encontrado correspondendo a ":search".',
        'english'            => 'Inglês',
        'current'            => 'Tradução atual',
        'current_human'      => 'Escrita por uma pessoa',
        'current_ai'         => 'IA',
        'current_none'       => 'Ainda não traduzido, o site mostra o texto em inglês.',
        'suggestion_label'   => 'Sua sugestão',
        'suggestion_help'    => 'Mantenha :placeholders e as tags HTML exatamente como estão no texto em inglês.',
        'suggestion_submit'  => 'Sugerir',
        'suggestion_pending' => 'Você sugeriu isto em :date. Está aguardando revisão.',
        'login'              => 'Faça login para sugerir uma tradução',
    ],
];
