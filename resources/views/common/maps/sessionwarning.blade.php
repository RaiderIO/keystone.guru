{{-- A warning flashed by the redirect that led to this map page, floating over the top of the map --}}
@if(session('warning'))
    <div id="map_session_warning" class="map_session_warning alert alert-warning alert-dismissible fade show" role="alert">
        <i class="fas fa-exclamation-triangle" aria-hidden="true"></i>
        {{ session('warning') }}
        <button type="button" class="btn-close" data-bs-dismiss="alert"
                aria-label="{{ __('view_common.maps.sessionwarning.close') }}"></button>
    </div>
@endif
