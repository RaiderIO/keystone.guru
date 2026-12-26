<?php

namespace Tests\Attributes;

/**
 * Why a test that also passes on the light runtime keeps its full declaration: there it passes because something is
 * absent. The over-tier check (Tests\Tier\OverTierCheckExtension) leaves such a test alone, unless the
 * reason is empty.
 */
#[\Attribute(\Attribute::TARGET_CLASS | \Attribute::TARGET_METHOD)]
final readonly class NeedsFullApplication
{
    public function __construct(public string $reason)
    {
    }
}
