<?php

namespace App\Http\Controllers\Ajax;

use App\Exceptions\Model\ModelNotPersistedException;
use App\Http\Controllers\Controller;
use App\Http\Requests\MappingVersion\APIMappingVersionFormRequest;
use App\Models\Mapping\MappingVersion;

class AjaxMappingVersionController extends Controller
{
    /**
     * @throws ModelNotPersistedException
     */
    public function store(APIMappingVersionFormRequest $request, MappingVersion $mappingVersion): MappingVersion
    {
        if (!$mappingVersion->update($request->validated())) {
            throw new ModelNotPersistedException(__('controller.generic.error.unexpected'));
        }

        return $mappingVersion;
    }
}
