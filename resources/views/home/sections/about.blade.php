<?php
?>
<div class="container">
    <div class="row my-4">
        <div class="col-12">
            <h2 class="h4">{{ __('view_home.sections.about.title') }}</h2>
        </div>
    </div>
    <div class="row my-4">
        <div class="col-auto">
            <img alt="Logo" src="{{ ksgAssetImage('logo/logo.webp') }}" style="width: 80px;" loading="lazy"/>
        </div>
        <div class="col">
            <h3 class="h4">{{ __('view_home.sections.about.tagline') }}</h3>
            <p>
                {{ __('view_home.sections.about.tagline_description') }}
            </p>
        </div>
    </div>
</div>
