<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use stdClass;

/**
 * Requires a JSON list of vertices, each an object with a finite, numeric lat and lng.
 */
class VerticesJsonRule implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        // Decoded to objects: as associative arrays, {"0": …, "1": …} and a list look the same
        $vertices = is_string($value) ? json_decode($value) : null;

        if (!is_array($vertices) || !array_all($vertices, $this->isVertex(...))) {
            $fail(__('rules.vertices_json_rule.message'));
        }
    }

    private function isVertex(mixed $vertex): bool
    {
        return $vertex instanceof stdClass
            && $this->isCoordinate($vertex->lat ?? null)
            && $this->isCoordinate($vertex->lng ?? null);
    }

    private function isCoordinate(mixed $coordinate): bool
    {
        return is_int($coordinate) || (is_float($coordinate) && is_finite($coordinate));
    }
}
