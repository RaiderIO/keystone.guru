<?php
/** @var string $url */
/** @var string $title */
/** @var string|null $description What this page has to offer, used as is. Without one, link previews get the text about the site and search engines get none */
/** @var string|null $image */

$url          ??= URL::current();
$description  ??= '';
$image        ??= ksgAssetImage('logo/logo_and_text_big.png');
$imageTwitter = $image ?? ksgAssetImage('external/twitter/logo_and_text_big.png');

$ogDescription      = $description ?: trim(__('view_common.general.linkpreview.description', ['description' => '']));
$twitterDescription = $description ?: trim(__('view_common.general.linkpreview.twitter_description', ['description' => '']));
?>
@if($description !== '')
    <meta name="description" content="{{ $description }}">
@endif
<meta property="og:type" content="website">
<meta property="og:url" content="{{ $url }}">
<meta property="og:title" content="{{ __('view_common.general.linkpreview.title', ['title' => $title])}}">
<meta property="og:description" content="{{ $ogDescription }}">
@isset($image)
    <meta property="og:image" content="{{ $image }}">
@endif

<meta name="twitter:card" content="summary_large_image">
<meta name="twitter:title" content="{{ __('view_common.general.linkpreview.twitter_title', ['title' => $title])}}">
<meta name="twitter:description" content="{{ $twitterDescription }}">
@isset($imageTwitter)
    <meta name="twitter:image" content="{{ $imageTwitter }}">
@endif
