<?php

namespace HashtagCms\Invoice\Rendering;

use HashtagCms\Invoice\Contracts\TemplateResolver;
use HashtagCms\Invoice\Exceptions\InvalidConfigurationException;

final class ConfigTemplateResolver implements TemplateResolver
{
    public function resolve(string $name, array $settings): string
    {
        $templates = $this->all($settings);

        if (! isset($templates[$name])) {
            throw InvalidConfigurationException::unknown('template', $name, array_keys($templates));
        }

        return $templates[$name];
    }

    public function all(array $settings): array
    {
        return array_map('strval', (array) ($settings['template']['templates'] ?? []));
    }
}
