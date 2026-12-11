<?php

namespace App\Modules\Listings\Domain;

/**
 * One changed field between two snapshots of a listing, with the old and new
 * normalized values (JSON-safe) and how much the change matters.
 */
final readonly class FieldChange
{
    public function __construct(
        public ChangeField $field,
        public mixed $oldValue,
        public mixed $newValue,
    ) {}

    public function materiality(): ChangeMateriality
    {
        return $this->field->materiality();
    }
}
