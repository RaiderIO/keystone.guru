<?php

namespace App\Repositories\Database;

use App\Models\MapText;
use App\Repositories\Interfaces\MapTextRepositoryInterface;

class MapTextRepository extends DatabaseRepository implements MapTextRepositoryInterface
{
    public function __construct()
    {
        parent::__construct(MapText::class);
    }
}
