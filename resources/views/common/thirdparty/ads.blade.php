@if(config('app.type') === 'production' || config('app.type') === 'staging')
    @include('common.thirdparty.playwire.playwire')
    @include('common.thirdparty.pubnation.pubnation')
@else
@endif
