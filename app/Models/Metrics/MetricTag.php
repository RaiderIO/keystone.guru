<?php

namespace App\Models\Metrics;

enum MetricTag: string
{
    case MdtCopyView  = 'view';
    case MdtCopyEmbed = 'embed';
}
