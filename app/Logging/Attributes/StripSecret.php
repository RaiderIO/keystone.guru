<?php

namespace App\Logging\Attributes;

use Attribute;

/**
 * Marks a parameter of a Logging class method whose value may contain a `secret` query parameter, in a URL or in text
 * that quotes one: StructuredLogging removes that query parameter before it logs the value, and keeps the rest.
 *
 * Only read from the implementing class, not from its interface. An event declared with #[LogEvent] has no parameters
 * to mark, so write it as a method when one of its values needs this.
 */
#[Attribute(Attribute::TARGET_PARAMETER)]
final readonly class StripSecret
{
}
