<?php

use App\Models\Laratrust\Role;

$showLegalModal ??= true;
?>

<script>
    /** Token that should be included in all forms to prevent cross-site request forgery */
    let csrfToken = "{{ csrf_token() }}";

    let correlationId = "{{ correlationId() }}";

    /** APP_DEBUG: turns on development-only checks in the scripts, such as signal loop warnings */
    var appDebug = {{ config('app.debug') ? 'true' : 'false' }};

    /** This is just for some client display - don't bother trying to edit it and gain access - there's server side checks */
    var isUserAdmin = {{ Auth::check() && Auth::user()->hasRole(Role::ROLE_ADMIN) ? 'true' : 'false' }};
</script>

@auth
    {{-- Legal nag so that everyone agrees to the terms, that has registered. --}}
    @if($showLegalModal && !Auth::user()->legal_agreed)
        @include('common.general.inline', ['path' => 'common/modal/legal', 'section' => false, 'options' => [
            'modalSelector' => '#legal_modal',
            'confirmSelector' => '#legal_confirm_btn',
            'agreeUrl' => route('ajax.profile.legal'),
        ]])
    @endif
@endauth
