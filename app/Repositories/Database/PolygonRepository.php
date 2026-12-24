<?php

namespace App\Repositories\Database;

use App\Models\Polygon;
use App\Repositories\Interfaces\PolygonRepositoryInterface;

class PolygonRepository extends DatabaseRepository implements PolygonRepositoryInterface
{
    public function __construct()
    {
        parent::__construct(Polygon::class);
    }
}
