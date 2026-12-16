<?php

namespace App\Modules\Sources\Domain;

/**
 * What a policy version permits for automation, storage and third parties.
 * Every flag defaults to false: permission must be granted explicitly, and
 * storing a description never implies third-party AI use (docs/02, section 7).
 */
final readonly class SourcePermissions
{
    /**
     * @param  array<string, MetadataPermission>  $metadata  Field name to permission, e.g. title, salary.
     */
    public function __construct(
        public bool $automatedAccess = false,
        public bool $storeRawBody = false,
        public bool $storeDescription = false,
        public bool $displayDescriptionLocally = false,
        public bool $thirdPartyAi = false,
        public array $metadata = [],
    ) {}

    public function allowsMetadata(string $field): bool
    {
        return ($this->metadata[$field] ?? MetadataPermission::PendingReview) === MetadataPermission::Allowed;
    }

    /**
     * True only when the field was reviewed and refused. An unreviewed field is
     * not exported, but is not treated as forbidden either.
     */
    public function forbidsMetadata(string $field): bool
    {
        return ($this->metadata[$field] ?? null) === MetadataPermission::Denied;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $metadata = array_map(static fn (MetadataPermission $permission): string => $permission->value, $this->metadata);
        ksort($metadata);

        return [
            'automated_access' => $this->automatedAccess,
            'store_raw_body' => $this->storeRawBody,
            'store_description' => $this->storeDescription,
            'display_description_locally' => $this->displayDescriptionLocally,
            'third_party_ai' => $this->thirdPartyAi,
            'metadata' => $metadata,
        ];
    }
}
