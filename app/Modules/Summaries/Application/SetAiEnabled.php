<?php

namespace App\Modules\Summaries\Application;

use App\Modules\Summaries\Application\Contracts\AiSettingsRepository;

final readonly class SetAiEnabled
{
    public function __construct(private AiSettingsRepository $settings) {}

    public function __invoke(string $userId, bool $enabled): void
    {
        $this->settings->setEnabled($userId, $enabled);
    }
}
