<?php

use Diglactic\Breadcrumbs\Breadcrumbs;
use Illuminate\Support\Facades\View;

/**
 * @var string            $breadcrumbs
 * @var array<int, mixed> $breadcrumbsParams
 * @var string            $classes
 */
$breadcrumbsParams ??= [];
$classes           ??= '';

$trail = Breadcrumbs::exists($breadcrumbs) ? trim(Breadcrumbs::render($breadcrumbs, ...$breadcrumbsParams)->render()) : '';
$hasTitle = View::hasSection('header-title');
?>
@if($trail !== '' || $hasTitle)
    <div class="page_header d-flex flex-wrap align-items-center column-gap-3 row-gap-2 mt-3 mb-3 {{ $classes }}">
        @if($trail !== '')
            <div class="w-100">
                {!! $trail !!}
            </div>
        @endif
        @if($hasTitle)
            <h1 class="h3 mb-0 me-auto">@yield('header-title')</h1>
            @hasSection('header-addition')
                <div>
                    @yield('header-addition')
                </div>
            @endif
        @endif
    </div>
@endif
