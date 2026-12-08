<?php

namespace App\Models\Metrics;

/**
 * The tags the application writes. metrics.tag is not cast to this enum: MetricCategory::ApiCall rows store the
 * request path as their tag.
 */
enum MetricTag: string
{
    case MdtCopyView  = 'view';
    case MdtCopyEmbed = 'embed';
}
