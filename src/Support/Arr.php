<?php

namespace HashtagCms\Invoice\Support;

final class Arr
{
    /**
     * Recursive merge where later values win. Associative arrays merge key by key;
     * lists (address lines, template maps with numeric keys ...) are replaced whole,
     * so an override never gets mixed into the base list by index.
     *
     * @param array<mixed> $base
     * @param array<mixed> $override
     * @return array<mixed>
     */
    public static function merge(array $base, array $override): array
    {
        foreach ($override as $key => $value) {
            if (is_array($value) && isset($base[$key]) && is_array($base[$key])
                && ! array_is_list($value) && ! array_is_list($base[$key])) {
                $base[$key] = self::merge($base[$key], $value);
            } else {
                $base[$key] = $value;
            }
        }

        return $base;
    }

    /** Expand ['a.b' => 1] into ['a' => ['b' => 1]]. */
    public static function undot(array $dotted): array
    {
        $out = [];
        foreach ($dotted as $key => $value) {
            \Illuminate\Support\Arr::set($out, (string) $key, $value);
        }

        return $out;
    }
}
