@if(config('app.type') === 'production' || config('app.type') === 'staging')
    @include('common.thirdparty.playwire.footer')
@else
@endif
