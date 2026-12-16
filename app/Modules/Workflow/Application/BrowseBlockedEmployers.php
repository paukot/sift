<?php

namespace App\Modules\Workflow\Application;

use App\Modules\Listings\Application\Contracts\EmployerRepository;
use App\Modules\Listings\Application\EmployerNameNormalizer;
use App\Modules\Workflow\Application\Contracts\BlockedEmployers;
use App\Modules\Workflow\Application\Data\BlockedEmployersView;

/**
 * The user's blocked companies, with stored employer names that match what is
 * being typed into the block form.
 */
final readonly class BrowseBlockedEmployers
{
    private const SUGGESTION_LIMIT = 10;

    private const MINIMUM_TERM_LENGTH = 2;

    public function __construct(
        private BlockedEmployers $blocked,
        private EmployerRepository $employers,
        private EmployerNameNormalizer $normalizer,
    ) {}

    public function __invoke(string $userId, string $term = ''): BlockedEmployersView
    {
        $normalized = $this->normalizer->normalize($term);

        return new BlockedEmployersView(
            blocks: $this->blocked->ofUser($userId),
            suggestions: mb_strlen($normalized) < self::MINIMUM_TERM_LENGTH
                ? []
                : $this->employers->suggestNames($normalized, self::SUGGESTION_LIMIT),
        );
    }
}
