<?php

use Diglactic\Breadcrumbs\Breadcrumbs;
use Illuminate\Support\Facades\View;

/**
 * @var string            $breadcrumbs
 * @var array<int, mixed> $breadcrumbsParams
 * @var string            $classes
 * @var bool              $titleHidden The page's own hero names it visually, so the h1 is only read by assistive tech
 */
$breadcrumbsParams ??= [];
$classes           ??= '';
$titleHidden       ??= false;

$trail = Breadcrumbs::exists($breadcrumbs) ? trim(Breadcrumbs::render($breadcrumbs, ...$breadcrumbsParams)->render()) : '';
$hasTitle = View::hasSection('header-title');
?>
@if($trail === '' && $hasTitle && $titleHidden)
    <h1 class="visually-hidden">@yield('header-title')</h1>
@elseif($trail !== '' || $hasTitle)
    <div class="page_header d-flex flex-wrap align-items-center column-gap-3 row-gap-2 mt-3 mb-3 {{ $classes }}">
        @if($trail !== '')
            <div class="w-100">
                {!! $trail !!}
            </div>
        @endif
        @if($hasTitle)
            <h1 class="{{ $titleHidden ? 'visually-hidden' : 'h3 mb-0 me-auto' }}">@yield('header-title')</h1>
            @hasSection('header-addition')
                <div>
                    @yield('header-addition')
                </div>
            @endif
        @endif
    </div>
@endif
