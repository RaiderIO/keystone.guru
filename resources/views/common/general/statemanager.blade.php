<?php

use App\Logic\MapContext\Map\MapContextBase;
use Illuminate\Support\Collection;

/**
 * mapContextStaticData, mapContextDungeonData and mapContextMappingVersionData come from external files, loaded per
 * locale, per dungeon and locale, and per mapping version.
 *
 * @var MapContextBase $mapContext
 */
?>
<script>
    /** Instance that handles the internal state for the dungeon map */
    let _stateManager = new StateManager();
    _stateManager.setMapContext($.extend({}, mapContextStaticData, mapContextDungeonData, mapContextMappingVersionData, @json(new Collection($mapContext->toArray()))));
    _stateManager.setSanitizeAllowedDomains(@json(config('keystoneguru.sanitize_text.allowed_domains')));
    _stateManager.setPatreonBenefits(@json($patreonBenefits));
    @isset($userData)
    _stateManager.setUserData(@json($userData));
    @endisset
    @if($echo)
    _stateManager.enableLaravelEcho(@json(config('reverb.apps.apps.0.key')));
    @endif

    /**
     * Get the current state manager of the app.
     * @return StateManager
     **/
    function getState() {
        return _stateManager;
    }
</script>
