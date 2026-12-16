<?php

namespace App\Modules\Settings\Domain;

/**
 * The sections of the settings page; each is saved on its own.
 */
enum SettingGroup: string
{
    case Collection = 'collection';
    case Ai = 'ai';
    case Discord = 'discord';

    public function title(): string
    {
        return match ($this) {
            self::Collection => 'Job search',
            self::Ai => 'AI summaries (Gemini)',
            self::Discord => 'Discord',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::Collection => 'What is searched for on each board, and how often. Which of the collected jobs match you is set in Presets.',
            self::Ai => 'Used only when AI is switched on and a source policy permits it.',
            self::Discord => 'Channels and alert rules are on the Notifications page.',
        };
    }
}
