<?php
/** @var string $url */
/** @var string $title */
/** @var string $description */
/** @var string|null $image */
/** @var bool $descriptionIsComplete Whether $description stands on its own: it is then used as is, and search engines get it as well */

$url          ??= URL::current();
$description  ??= '';
$descriptionIsComplete ??= false;
$image        ??= ksgAssetImage('logo/logo_and_text_big.png');
$imageTwitter = $image ?? ksgAssetImage('external/twitter/logo_and_text_big.png');

$ogDescription      = $descriptionIsComplete ? $description : __('view_common.general.linkpreview.description', ['description' => $description]);
$twitterDescription = $descriptionIsComplete ? $description : __('view_common.general.linkpreview.twitter_description', ['description' => $description]);
?>
@if($descriptionIsComplete)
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
