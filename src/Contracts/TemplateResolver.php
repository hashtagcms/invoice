<?php

namespace HashtagCms\Invoice\Contracts;

interface TemplateResolver
{
    /**
     * Template name to a Blade view name.
     *
     * @param array<string, mixed> $settings resolved settings (reads template.templates)
     */
    public function resolve(string $name, array $settings): string;

    /**
     * @param array<string, mixed> $settings
     * @return array<string, string> name => view
     */
    public function all(array $settings): array;
}
