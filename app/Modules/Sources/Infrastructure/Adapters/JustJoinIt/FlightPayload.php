<?php

namespace App\Modules\Sources\Infrastructure\Adapters\JustJoinIt;

/**
 * The React flight stream of a Just Join IT offer page: the chunks pushed by
 * `self.__next_f.push([1,"..."])` joined into one text. It carries the offer
 * object under an `"offer":{...}` key, on active and expired pages alike, and
 * keeps long strings such as the description in separate `<id>:T<hex length>,<text>`
 * rows that the offer object points to with `"$<id>"`.
 */
final readonly class FlightPayload
{
    private const PUSH_MARKER = 'self.__next_f.push([1,';

    private const PUSH_END = '])</script>';

    private const OFFER_KEY = '"offer":{';

    private function __construct(private string $text) {}

    public static function fromHtml(string $html): self
    {
        $text = '';

        foreach (array_slice(explode(self::PUSH_MARKER, $html), 1) as $chunk) {
            $end = strpos($chunk, self::PUSH_END);

            if ($end === false) {
                continue;
            }

            $decoded = json_decode(substr($chunk, 0, $end), true);

            if (is_string($decoded)) {
                $text .= $decoded;
            }
        }

        return new self($text);
    }

    /**
     * The offer object of the page, or null when the stream has none.
     *
     * @return array<string, mixed>|null
     */
    public function offer(): ?array
    {
        $offset = 0;

        while (($position = strpos($this->text, self::OFFER_KEY, $offset)) !== false) {
            $start = $position + strlen(self::OFFER_KEY) - 1;
            $json = $this->balancedJson($start);
            $decoded = $json === null ? null : json_decode($json, true);

            if (is_array($decoded) && array_key_exists('isOfferActive', $decoded)) {
                /** @var array<string, mixed> $decoded */
                return $decoded;
            }

            $offset = $start + 1;
        }

        return null;
    }

    /**
     * The cities of the `"multilocation":[...]` list of the offer object.
     *
     * @return list<string>
     */
    public function multilocationCities(): array
    {
        $offer = $this->offer();
        $places = is_array($offer['multilocation'] ?? null) ? $offer['multilocation'] : [];
        $cities = [];

        foreach ($places as $place) {
            $city = is_array($place) && is_string($place['city'] ?? null) ? trim($place['city']) : '';

            if ($city !== '' && ! in_array($city, $cities, true)) {
                $cities[] = $city;
            }
        }

        return $cities;
    }

    /**
     * The text of the row a `"$<id>"` reference points to, or null for a value
     * that is no reference or whose row is absent. The row length is a count of
     * bytes, not characters.
     */
    public function textRow(mixed $reference): ?string
    {
        if (! is_string($reference) || preg_match('/^\$([0-9a-f]+)$/i', $reference, $id) !== 1) {
            return null;
        }

        $pattern = '/(?:^|\n)'.preg_quote($id[1], '/').':T([0-9a-f]+),/i';

        if (preg_match($pattern, $this->text, $row, PREG_OFFSET_CAPTURE) !== 1) {
            return null;
        }

        $start = $row[0][1] + strlen($row[0][0]);
        $text = substr($this->text, $start, (int) hexdec($row[1][0]));

        return $text === '' ? null : $text;
    }

    /**
     * The JSON array or object that starts at `$offset`, matched by brackets
     * outside of strings.
     */
    private function balancedJson(int $offset): ?string
    {
        $depth = 0;
        $inString = false;
        $escaped = false;
        $length = strlen($this->text);

        for ($index = $offset; $index < $length; $index++) {
            $char = $this->text[$index];

            if ($inString) {
                if ($escaped) {
                    $escaped = false;
                } elseif ($char === '\\') {
                    $escaped = true;
                } elseif ($char === '"') {
                    $inString = false;
                }

                continue;
            }

            if ($char === '"') {
                $inString = true;
            } elseif ($char === '[' || $char === '{') {
                $depth++;
            } elseif ($char === ']' || $char === '}') {
                $depth--;

                if ($depth === 0) {
                    return substr($this->text, $offset, $index - $offset + 1);
                }
            }
        }

        return null;
    }
}
