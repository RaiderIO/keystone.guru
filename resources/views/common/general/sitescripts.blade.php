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

    /** Turns on development-time checks in the custom scripts, such as Signalable's declared-signal checks */
    var appDebug = {{ config('app.debug') ? 'true' : 'false' }};

    @auth
    // Legal nag so that everyone agrees to the terms, that has registered.
    @if($showLegalModal && !Auth::user()->legal_agreed)

    document.addEventListener('DOMContentLoaded', function () {
        bootstrap.Modal.getOrCreateInstance(document.getElementById('legal_modal')).show();
        $('#legal_confirm_btn').unbind('click').bind('click', _agreeLegalBtnClicked);
    });

    /**
     * Handler for when the 'I agree' button has been pressed for a returning user.
     **/
    function _agreeLegalBtnClicked() {
        $.ajax({
            type: 'POST',
            url: '/ajax/profile/legal',
            dataType: 'json',
            beforeSend: function () {
                $('#legal_confirm_btn').attr('disabled', 'disabled');
            },
            success: function () {
                bootstrap.Modal.getOrCreateInstance(document.getElementById('legal_modal')).hide();
            },
            complete: function () {
                $('#legal_confirm_btn').removeAttr('disabled');
            }
        });
    }

    @endif
    @endauth

    {{--document.addEventListener('DOMContentLoaded', function (event) {--}}
    {{--    setInterval(function () {--}}
    {{--        var csrfToken = $('[name="csrf-token"]').val();--}}
    {{--        $.ajax({--}}
    {{--            url: '{{ route('api.refresh_csrf') }}',--}}
    {{--            type: 'get'--}}
    {{--        }).done(function (data) {--}}
    {{--            _setCsrfToken(data.token);--}}
    {{--        }).fail(function () {--}}
    {{--            console.error('Unable to refresh session! Site will probably not work anymore now..');--}}
    {{--        });--}}
    {{--    }, {{ config('session.lifetime') * 60000 }});--}}
    {{--});--}}

    /**
     *
     * @param newCsrfToken
     * @private
     */
    function _setCsrfToken(newCsrfToken) {
        $('[name="csrf-token"]').attr('content', newCsrfToken);
        csrfToken = newCsrfToken;

        $.ajaxSetup({
            headers: {
                'X-CSRF-TOKEN': newCsrfToken
            }
        });
    }
</script>
