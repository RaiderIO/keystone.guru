<?php

namespace Tests\Traits;

use Tests\TestCase;

/**
 * Compares JSON the server sends with the TypeScript interfaces the front-end reads it through, so the interface file
 * is the one place that lists the keys. The rules:
 *
 * - `key` is on every object, `key?` on some objects and not on others;
 * - an object has no key its interface does not name;
 * - null is only sent for a type that says `| null`;
 * - every interface the root leads to is seen at least once, and every list and record that is sent holds something at
 *   least once, so an empty one never passes for a checked one.
 *
 * @mixin TestCase
 */
trait AssertsPayloadTypes
{
    /**
     * @param array<string, array<int, array<string, mixed>>> $payloadsByCase Decoded payloads, per case (with a facade,
     *                                                                        without) that has to show every interface.
     */
    protected function assertPayloadsMatchInterface(string $typesFile, string $rootInterface, array $payloadsByCase): void
    {
        $interfaces = $this->readInterfaces($typesFile);
        $this->assertArrayHasKey($rootInterface, $interfaces, sprintf('%s has no interface %s', $typesFile, $rootInterface));

        $problems = [];
        $keyCount = [];
        foreach ($payloadsByCase as $case => $payloads) {
            $objectCount = [];
            foreach ($payloads as $payload) {
                $this->comparePayload($interfaces, $rootInterface, $payload, $problems, $objectCount, $keyCount);
            }

            foreach (array_diff($this->findReachableInterfaces($interfaces, $rootInterface), array_keys($objectCount)) as $unseen) {
                $problems[sprintf('%s: no payload holds a %s, so it is not checked', $case, $unseen)] = true;
            }
        }

        foreach ($interfaces as $interface => $properties) {
            foreach ($properties as $key => ['optional' => $optional]) {
                $sent = $keyCount[$interface][$key] ?? ['with' => 0, 'without' => 0, 'filled' => 0, 'empty' => 0];
                if ($optional && $sent['with'] === 0 && $sent['without'] > 0) {
                    $problems[sprintf('%s.%s is optional, but never sent', $interface, $key)] = true;
                }
                if ($optional && $sent['with'] > 0 && $sent['without'] === 0) {
                    $problems[sprintf('%s.%s is optional, but always sent', $interface, $key)] = true;
                }
                if ($sent['empty'] > 0 && $sent['filled'] === 0) {
                    $problems[sprintf('%s.%s is always empty, so what it holds is not checked', $interface, $key)] = true;
                }
            }
        }

        $this->assertSame([], array_keys($problems), sprintf('The payload and %s disagree', $typesFile));
    }

    /**
     * @param array<string, array<string, array{optional: bool, types: array<int, string>}>> $interfaces
     * @param array<string, true>                                                            $problems
     * @param array<string, int>                                                             $objectCount
     * @param array<string, array<string, array<string, int>>>                               $keyCount
     */
    private function comparePayload(
        array  $interfaces,
        string $interface,
        mixed  $payload,
        array  &  $problems,
        array  &  $objectCount,
        array  &  $keyCount,
    ): void {
        if (!is_array($payload) || ($payload !== [] && array_is_list($payload))) {
            $problems[sprintf('%s: got %s instead of an object', $interface, get_debug_type($payload))] = true;

            return;
        }

        $objectCount[$interface] = ($objectCount[$interface] ?? 0) + 1;

        foreach (array_diff_key($payload, $interfaces[$interface]) as $key => $value) {
            $problems[sprintf('%s.%s is sent, but not in the interface', $interface, $key)] = true;
        }

        foreach ($interfaces[$interface] as $key => ['optional' => $optional, 'types' => $types]) {
            $isSent = array_key_exists($key, $payload);
            $keyCount[$interface][$key] ??= ['with' => 0, 'without' => 0, 'filled' => 0, 'empty' => 0];
            $keyCount[$interface][$key][$isSent ? 'with' : 'without']++;

            if (!$isSent) {
                if (!$optional) {
                    $problems[sprintf('%s.%s is in the interface, but not sent', $interface, $key)] = true;
                }

                continue;
            }

            $value = $payload[$key];
            $type  = array_find($types, fn(string $type): bool => $this->isOfType($value, $type));
            if ($type === null) {
                $problems[sprintf('%s.%s is %s, not %s', $interface, $key, get_debug_type($value), implode(' | ', $types))] = true;

                continue;
            }

            $values = [$value];
            while (($itemType = $this->getItemType($type)) !== null) {
                $values = array_merge(...array_map(array_values(...), $values));
                $type   = $itemType;
                $keyCount[$interface][$key][$values === [] ? 'empty' : 'filled']++;
            }

            if (isset($interfaces[$type])) {
                foreach ($values as $nestedPayload) {
                    $this->comparePayload($interfaces, $type, $nestedPayload, $problems, $objectCount, $keyCount);
                }
            }
        }
    }

    private function isOfType(mixed $value, string $type): bool
    {
        $itemType = $this->getItemType($type);
        if ($itemType !== null) {
            // PHP sends a record without keys as an empty list
            return is_array($value)
                && ($value === [] || array_is_list($value) === str_ends_with($type, '[]'))
                && array_all($value, fn(mixed $item): bool => $this->isOfType($item, $itemType));
        }

        return match ($type) {
            'number'  => is_int($value) || is_float($value),
            'string'  => is_string($value),
            'boolean' => is_bool($value),
            'null'    => $value === null,
            default   => is_array($value),
        };
    }

    /**
     * @return string|null Null for a type that is neither a list nor a record.
     */
    private function getItemType(string $type): ?string
    {
        if (str_ends_with($type, '[]')) {
            return substr($type, 0, -2);
        }

        return preg_match('/^Record<(?:number|string), (.+)>$/', $type, $record) === 1 ? $record[1] : null;
    }

    private function getInnermostType(string $type): string
    {
        $itemType = $this->getItemType($type);

        return $itemType === null ? $type : $this->getInnermostType($itemType);
    }

    /**
     * @param  array<string, array<string, array{optional: bool, types: array<int, string>}>> $interfaces
     * @return array<int, string>
     */
    private function findReachableInterfaces(array $interfaces, string $rootInterface): array
    {
        $reachable = [$rootInterface];
        for ($i = 0; $i < count($reachable); $i++) {
            foreach ($interfaces[$reachable[$i]] as ['types' => $types]) {
                foreach ($types as $type) {
                    $nestedInterface = $this->getInnermostType($type);
                    if (isset($interfaces[$nestedInterface]) && !in_array($nestedInterface, $reachable, true)) {
                        $reachable[] = $nestedInterface;
                    }
                }
            }
        }

        return $reachable;
    }

    /**
     * Reads the interfaces of a file that holds nothing else, with one property per line.
     *
     * @return array<string, array<string, array{optional: bool, types: array<int, string>}>>
     */
    private function readInterfaces(string $typesFile): array
    {
        $source = preg_replace('#/\*.*?\*/#s', '', (string)file_get_contents(base_path($typesFile)));
        preg_match_all('/^export interface (\w+)(?: extends (\w+))? \{\n(.*?)^\}$/ms', (string)$source, $matches, PREG_SET_ORDER);
        $this->assertCount(substr_count((string)$source, 'interface '), $matches, sprintf('%s holds an interface this test cannot read', $typesFile));

        $names      = array_column($matches, 1);
        $interfaces = [];
        foreach ($matches as [, $name, $parent, $body]) {
            $properties = $parent === '' ? [] : ($interfaces[$parent] ?? $this->fail(sprintf('%s extends %s, which is not above it in %s', $name, $parent, $typesFile)));

            foreach (array_filter(array_map('trim', explode("\n", $body))) as $line) {
                if (preg_match('/^(\w+)(\??): ([^;]+);$/', $line, $property) !== 1) {
                    $this->fail(sprintf('%s: cannot read "%s"', $name, $line));
                }

                $types = explode(' | ', $property[3]);
                foreach ($types as $type) {
                    $this->assertContains(
                        $this->getInnermostType($type),
                        ['number', 'string', 'boolean', 'null', ...$names],
                        sprintf('%s.%s has a type this test cannot check: %s', $name, $property[1], $type),
                    );
                }

                $properties[$property[1]] = ['optional' => $property[2] === '?', 'types' => $types];
            }

            $interfaces[$name] = $properties;
        }

        return $interfaces;
    }
}
