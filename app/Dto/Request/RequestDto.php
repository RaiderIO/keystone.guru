<?php

namespace App\Dto\Request;

use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use ReflectionNamedType;
use ReflectionProperty;
use UnexpectedValueException;

abstract class RequestDto
{
    /**
     * You MUST be able to make an instance without any parameters!
     */
    abstract public function __construct();

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $result = [];

        foreach (get_object_vars($this) as $key => $value) {
            if ($value instanceof RequestDto) {
                // Recursively call toArray for nested RequestDto
                $result[$key] = $value->toArray();
            } elseif ($value instanceof Collection) {
                // Map each item in the collection to its array representation
                $result[$key] = $value->map(fn($item) => $item instanceof RequestDto ? $item->toArray() : $item)->toArray();
            } else {
                // Directly assign scalar or non-nested types
                $result[$key] = $value;
            }
        }

        return $result;
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function createFromArray(array $data): static
    {
        $object = new static();

        foreach ($data as $key => $value) {
            if (property_exists($object, $key)) {
                $propertyReflection = new ReflectionProperty($object, $key);
                $type               = $propertyReflection->getType();

                if ($type instanceof ReflectionNamedType) {
                    $typeName = $type->getName();

                    // Handle Laravel Collection
                    if ($typeName === Collection::class) {
                        // Determine the class of the collection items using a naming convention or custom logic
                        $collection = collect();
                        $itemType   = static::getCollectionItemType($key);

                        if ($itemType && is_subclass_of($itemType, RequestDto::class) && is_array($value)) {
                            foreach ($value as $item) {
                                $collection->push($itemType::createFromArray(is_array($item) ? $item : []));
                            }
                        } else {
                            // If no item type is defined, just populate the collection directly
                            /** @var array<int, mixed> $valueArray */
                            $valueArray = is_array($value) ? $value : [];
                            $collection = collect($valueArray);
                        }

                        $object->$key = $collection;
                    } // Handle nested RequestDto
                    elseif (!$type->isBuiltin() && is_subclass_of($typeName, RequestDto::class)) {
                        $object->$key = $typeName::createFromArray(is_array($value) ? $value : []);
                    } else {
                        // Direct assignment for other types
                        $object->$key = $value;
                    }
                } else {
                    // No type hint, assign directly
                    $object->$key = $value;
                }
            }
        }

        return $object;
    }

    /**
     * @template T
     *
     * @param T|null $value
     *
     * @return T
     */
    protected function requireValue(mixed $value, string $property): mixed
    {
        if ($value === null) {
            throw new UnexpectedValueException(sprintf('%s::$%s is not set', static::class, $property));
        }

        return $value;
    }

    protected function parseDateTime(string $format, ?string $value, string $property): Carbon
    {
        $result = Carbon::createFromFormat(
            $format,
            $this->requireValue($value, $property),
        );

        if ($result === null) {
            throw new UnexpectedValueException(sprintf('%s::$%s is not a valid date time', static::class, $property));
        }

        return $result;
    }

    /**
     * Get the item type for a collection property.
     * Override this method in child classes to define the item type for specific keys.
     */
    protected static function getCollectionItemType(string $key): ?string
    {
        return null; // Default implementation returns null
    }
}
