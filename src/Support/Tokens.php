<?php

namespace HashtagCms\Invoice\Support;

final class Tokens
{
    /**
     * Replace `{name}` placeholders. Unknown placeholders are left untouched.
     *
     * @param array<string, scalar|null> $values
     */
    public static function replace(string $template, array $values): string
    {
        $map = [];
        foreach ($values as $key => $value) {
            $map['{' . $key . '}'] = (string) $value;
        }

        return strtr($template, $map);
    }

    /** Make a string safe to use as a file name (no path separators or reserved characters). */
    public static function filename(string $name): string
    {
        $name = preg_replace('/[\\\\\/:*?"<>|\x00-\x1F]+/u', '-', $name) ?? '';
        $name = trim($name, " .-\t\n\r");

        return $name === '' ? 'invoice' : $name;
    }

    /** Same, but for a relative storage path: keeps `/` between segments, drops `..`. */
    public static function path(string $path): string
    {
        $segments = array_filter(
            explode('/', str_replace('\\', '/', $path)),
            fn (string $segment) => $segment !== '' && $segment !== '.' && $segment !== '..'
        );

        return implode('/', array_map(fn (string $s) => self::filename($s), $segments));
    }
}
