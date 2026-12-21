<?php

namespace App\Models\WalkGraph;

/**
 * How a map draws the walk graph layer: where players walked, built from combat logs.
 */
enum WalkGraphLayerStyle: string
{
    /** Every walked segment, shaded by how many runs walked it */
    case Segments = 'segments';

    /** The outline of the area players walk through */
    case Area = 'area';
}
