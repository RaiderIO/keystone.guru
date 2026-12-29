<?php

use App\Logic\Utils\HtmlSanitizer;
use App\Models\DungeonRoute\DungeonRoute;
use Illuminate\Support\Str;

/**
 * @var DungeonRoute $dungeonroute
 */

$intro = $dungeonroute->isSandbox() || $dungeonroute->author === null
    ? __('view_dungeonroute.sections.linkpreview.temporary_route', ['dungeon' => __($dungeonroute->dungeon->name)])
    : __('view_dungeonroute.sections.linkpreview.route', [
        'dungeon' => __($dungeonroute->dungeon->name),
        'author'  => $dungeonroute->author->name,
    ]);

// The description is stored as sanitized HTML, a meta tag shows text only
$htmlSanitizer     = new HtmlSanitizer();
$authorDescription = Str::squish($htmlSanitizer->toEditableText(
    $htmlSanitizer->stripAllTags(str_replace('<br>', ' ', (string)$dungeonroute->description)),
));
?>
@include('common.general.linkpreview', [
    'title' => $dungeonroute->title,
    'description' => Str::limit(
        sprintf('%s %s', $intro, $authorDescription ?: __('view_dungeonroute.sections.linkpreview.details')),
        300,
        '...',
        true,
    ),
    'image' => $dungeonroute->dungeon->getLinkPreviewImageUrl(),
])
