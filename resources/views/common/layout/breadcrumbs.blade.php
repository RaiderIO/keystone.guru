<?php

use Illuminate\Support\Collection;

/**
 * The breadcrumbs view configured in config/breadcrumbs.php. The page's own title names the current
 * page, so the trail only holds its parents, and a trail of just the home page is not rendered.
 *
 * @var Collection<int, object{title: string, url: string|null}> $breadcrumbs
 */
$parents = $breadcrumbs->slice(0, -1);
?>
@if($parents->count() > 1)
    <nav aria-label="{{ __('view_common.layout.breadcrumbs.aria_label') }}">
        <ol class="breadcrumb mb-0">
            @foreach($parents as $breadcrumb)
                @if($breadcrumb->url)
                    <li class="breadcrumb-item"><a href="{{ $breadcrumb->url }}">{{ $breadcrumb->title }}</a></li>
                @else
                    <li class="breadcrumb-item">{{ $breadcrumb->title }}</li>
                @endif
            @endforeach
        </ol>
    </nav>
@endif
