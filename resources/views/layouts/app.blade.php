<?php

use App\Models\User;
use Illuminate\Support\Facades\Auth;

/**
 * @var bool         $isLocal
 * @var bool         $isMapping
 * @var bool         $isProduction
 * @var string       $revision
 * @var string       $theme
 */

// Show ads or not
$showAds ??= true;
$user    = Auth::user();
// Show the legal modal or not if people didn't agree to it yet
$showLegalModal ??= true;
// Setup the title
$title = isset($title) ? $title . ' - ' : '';
// Any additional parameters to pass to the login/register blade
$loginParams    ??= [];
$registerParams ??= [];
// Show cookie consent
$cookieConsent ??= true;
// If user already approved of the cookie..
if ($cookieConsent && isset($_COOKIE['cookieconsent_status']) && $_COOKIE['cookieconsent_status'] === 'dismiss') {
    // Don't bother the user with it anymore
    $cookieConsent = false;
}

$devCacheBuster = config('app.env') === 'local' ? '?t=' . time() : '';
// Analytics or not, default = $isProduction
$analytics ??= $isProduction;

$bodyClass ??= '';
$rootClass ??= '';

$themeStylesheets = [];
foreach (User::THEME_ALL as $availableTheme) {
    $themeStylesheets[$availableTheme] = ksgCompiledAsset(sprintf('css/bootstrap-%s-%s.css', $availableTheme, $revision)) . $devCacheBuster;
}

?><!DOCTYPE html>
<html lang="{{ str_replace('_', '-', str_replace('_ai', '', app()->getLocale())) }}" class="theme {{$theme}}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    @hasSection('linkpreview')
        @yield('linkpreview')
    @endif

    @sectionMissing('linkpreview')
        @include('common.general.linkpreview', [
            'title' => __('view_layouts.app.linkpreview_title'),
        ])
    @endif

    <!-- CSRF Token -->
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <title>{{ $title . config('app.name', 'Laravel') }}</title>

    <!-- Styles -->
    <link id="theme_stylesheet" href="{{ $themeStylesheets[$theme] }}" rel="stylesheet">
    <link href="{{ ksgCompiledAsset(sprintf('css/app-%s.css', $revision)) . $devCacheBuster }}" rel="stylesheet">
    <link href="{{ ksgCompiledAsset(sprintf('css/custom-%s.css', $revision)) . $devCacheBuster }}" rel="stylesheet">
    {{--    <link href="{{ asset(sprintf('css/lib-%s.css', $version)) . $devCacheBuster }}" rel="stylesheet">--}}
    <link href="{{ ksgCompiledAsset(sprintf('css/theme-%s.css', $revision)) . $devCacheBuster }}" rel="stylesheet">
    <link href="{{ ksgCompiledAsset(sprintf('css/custom-compiled-%s.css', $revision)) . $devCacheBuster }}" rel="stylesheet">
    <link href="{{ ksgCompiledAsset(sprintf('css/assets-compiled-%s.css', $revision)) . $devCacheBuster }}" rel="stylesheet">
    <link rel="icon" href="{{ ksgAssetImage('icon/favicon.ico') }}">
    @yield('head')

    @include('common.general.inlinemanager')
    @include('common.general.inline', ['path' => 'layouts/app', 'section' => false, 'options' => ['guest' => Auth::guest(), 'themeStylesheets' => $themeStylesheets]])
    @include('common.general.sitescripts', ['showLegalModal' => $showLegalModal])

    @isset($menuItems)
        @include('common.general.inline', ['path' => 'common/general/menuitemsanchor'])
    @endisset

    @if($cookieConsent)
        @include('common.thirdparty.cookieconsent')
    @endif

    @if(!$adFree && $showAds)
        @include('common.thirdparty.ads')
    @endif
    @if($analytics)
        @include('common.thirdparty.analytics')
    @endif
    @include('common.thirdparty.sentry.browser')
</head>
<body class="{{ $bodyClass }}">
<div id="app">
    @yield('app-content')
</div>

@auth
    @if(!$user->legal_agreed)
        @component('common.general.modal', ['id' => 'legal_modal', 'static' => true])
            @include('common.modal.legal')
        @endcomponent
    @endif
@endauth

@guest
    <!-- Modal login -->
    @component('common.general.modal', ['id' => 'login_modal', 'class' => 'modal-dialog-small auth-modal', 'keyboard' => true, 'labelledBy' => 'modal-login_heading'])
        @include('common.forms.login', array_merge(['modal' => true], $loginParams))
    @endcomponent
    <!-- END modal login -->

    <!-- Modal register -->
    @component('common.general.modal', ['id' => 'register_modal', 'class' => 'modal-dialog-small auth-modal', 'keyboard' => true, 'labelledBy' => 'modal-register_heading'])
        @include('common.forms.register', array_merge(['modal' => true], $registerParams))
    @endcomponent
    <!-- END modal register -->
@endguest

<!-- Scripts -->
<script src="{{ ksgCompiledAsset(sprintf('js/app-%s.js', $revision)) . $devCacheBuster }}"></script>
<script src="{{ ksgCompiledAsset(sprintf('js/lang-%s-%s.js', app()->getLocale(), $revision)) . $devCacheBuster }}"></script>
<?php // Compiled only in production, otherwise include all files as-is to prevent having to recompile everything all the time ?>
<script src="{{ ksgCompiledAsset(sprintf('js/custom-modules-%s.js', $revision)) . $devCacheBuster }}"></script>
<script src="{{ ksgCompiledAsset(sprintf('js/handlebars-%s.js', $revision)) . $devCacheBuster }}"></script>
<script src="{{ ksgCompiledAsset(sprintf('js/lib-%s.js', $revision)) . $devCacheBuster }}"></script>
@yield('scripts')
<script type="application/javascript">
    $(function () {
        // Do this once and not a bunch of times for all different elements
        refreshSelectPickers();
        // All layers have been fetched and everything rebuilt, refresh tooltips for all elements
        refreshTooltips();
    });
</script>

@if(!$adFree && $showAds)
    @include('common.thirdparty.adfooter')
@endif
</body>
</html>
