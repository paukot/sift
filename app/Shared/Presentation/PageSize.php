<?php

namespace App\Shared\Presentation;

use Illuminate\Validation\Rule;

/**
 * How many rows a list shows per page. The reader picks one of a short, fixed
 * set through the `per_page` query parameter, so a page can never be asked to
 * load an unbounded number of rows; a value outside the set is a validation
 * error on the request and never silently becomes another size.
 */
final class PageSize
{
    public const PARAMETER = 'per_page';

    /**
     * @var list<int>
     */
    public const OPTIONS = [10, 25, 50, 100];

    public const DEFAULT = 25;

    /**
     * The validation rules of the `per_page` parameter.
     *
     * @return list<mixed>
     */
    public static function rules(): array
    {
        return ['nullable', 'integer', Rule::in(self::OPTIONS)];
    }

    /**
     * The size named by a request that passed validation, or the default of the list.
     */
    public static function resolve(mixed $requested, int $default = self::DEFAULT): int
    {
        $size = is_numeric($requested) ? (int) $requested : 0;

        return in_array($size, self::OPTIONS, true) ? $size : $default;
    }
}
