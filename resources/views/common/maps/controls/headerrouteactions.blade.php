<?php
/**
 * The route header's secondary actions as dropdown items: the desktop "More" menu and the mobile overflow menu
 * both list them. Every item retargets a modal that the header renders once.
 *
 * @var bool $showShare
 * @var bool $showStartLiveSession
 * @var bool $showMdtImportOverwrite
 */
?>
@if($showShare)
    <li>
        <a class="dropdown-item" href="#" data-bs-toggle="modal" data-bs-target="#share_modal">
            <i class="fas fa-share fa-fw me-1"></i> {{ __('view_common.maps.controls.header.share') }}
        </a>
    </li>
@endif
<li>
    <a class="dropdown-item" href="#" data-bs-toggle="modal" data-bs-target="#simulate_modal">
        <i class="fas fa-atom fa-fw me-1"></i> {{ __('view_common.maps.controls.header.simulate_route') }}
    </a>
</li>
@if($showStartLiveSession)
    <li><hr class="dropdown-divider"></li>
    <li>
        <a class="dropdown-item" href="#" data-bs-toggle="modal" data-bs-target="#start_live_session_modal">
            <i class="fas fa-play fa-fw me-1"></i> {{ __('view_common.maps.controls.header.start_live_session') }}
        </a>
    </li>
@endif
@if($showMdtImportOverwrite)
    <li><hr class="dropdown-divider"></li>
    <li>
        <a class="dropdown-item" href="#" data-bs-toggle="modal" data-bs-target="#mdt_import_overwrite_modal">
            <i class="fas fa-file-import fa-fw me-1"></i> {{ __('view_common.maps.controls.header.import_mdt_string') }}
        </a>
    </li>
@endif
