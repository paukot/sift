<?php

namespace App\Modules\Matching\Infrastructure\Persistence;

use App\Modules\Matching\Application\Contracts\PresetTemplateSource;
use App\Modules\Matching\Application\Data\PresetTemplate;
use LogicException;

/**
 * Reads the shipped templates from Resources/presets, in file-name order so the
 * installation order is stable.
 */
final class CodePresetTemplateSource implements PresetTemplateSource
{
    public function all(): array
    {
        $files = glob(dirname(__DIR__, 2).'/Resources/presets/*.php');

        if ($files === false) {
            throw new LogicException('The preset template directory cannot be read.');
        }

        sort($files, SORT_STRING);

        return array_map($this->load(...), $files);
    }

    private function load(string $path): PresetTemplate
    {
        $definition = require $path;

        if (! is_array($definition)
            || ! is_string($definition['code'] ?? null)
            || ! is_string($definition['description'] ?? null)
            || ! is_int($definition['priority'] ?? null)
            || ! is_array($definition['configuration'] ?? null)) {
            throw new LogicException("The preset template {$path} must return code, description, priority and configuration.");
        }

        return new PresetTemplate($definition['code'], $definition['description'], $definition['priority'], $definition['configuration']);
    }
}
