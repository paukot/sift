<?php

namespace App\Modules\Listings\Domain;

/**
 * Compares two canonical content payloads (the arrays ContentHasher builds)
 * field by field. Values are compared through their canonical JSON so list
 * order inside a value is already settled and an int never equals a string.
 */
final class ListingContentDiff
{
    /**
     * @param  array<string, mixed>  $old
     * @param  array<string, mixed>  $new
     * @return list<FieldChange>
     */
    public static function between(array $old, array $new): array
    {
        $changes = [];

        foreach (ChangeField::cases() as $field) {
            $key = $field->contentKey();
            $before = $old[$key] ?? null;
            $after = $new[$key] ?? null;

            if (self::encode($before) !== self::encode($after)) {
                $changes[] = new FieldChange($field, $before, $after);
            }
        }

        return $changes;
    }

    private static function encode(mixed $value): string
    {
        return json_encode(self::sortKeys($value), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    private static function sortKeys(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }

        $value = array_map(self::sortKeys(...), $value);

        if (! array_is_list($value)) {
            ksort($value);
        }

        return $value;
    }
}
