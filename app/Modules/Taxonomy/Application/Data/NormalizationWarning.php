<?php

namespace App\Modules\Taxonomy\Application\Data;

/**
 * Something the normalizer could not map or chose not to guess. `code` is one
 * of the NormalizationWarning constants, `field` the facet it concerns and
 * `detail` the raw text or the alias involved.
 */
final readonly class NormalizationWarning
{
    public const AMBIGUOUS_ALIAS_SKIPPED = 'ambiguous_alias_skipped';

    public const UNMAPPED_LABEL = 'unmapped_label';

    public const UNKNOWN_CITY = 'unknown_city';

    public const ADDITIONAL_LOCATIONS_HIDDEN = 'additional_locations_hidden';

    public const SENIORITY_RANGE_COLLAPSED = 'seniority_range_collapsed';

    public const SENIORITY_NOT_FOUND = 'seniority_not_found';

    public const ROLE_NOT_FOUND = 'role_not_found';

    public const ROLE_AMBIGUOUS = 'role_ambiguous';

    public const ROLE_CATEGORY_TITLE_CONFLICT = 'role_category_title_conflict';

    public const WORK_MODE_CONFLICT = 'work_mode_conflict';

    public function __construct(
        public string $code,
        public string $field,
        public string $detail,
    ) {}

    /**
     * @return array{code: string, field: string, detail: string}
     */
    public function toArray(): array
    {
        return ['code' => $this->code, 'field' => $this->field, 'detail' => $this->detail];
    }
}
