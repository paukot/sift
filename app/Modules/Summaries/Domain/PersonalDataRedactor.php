<?php

namespace App\Modules\Summaries\Domain;

/**
 * Removes contact details before text leaves the application (docs/02,
 * section 7). Lines that introduce a contact person are dropped whole; email
 * addresses, links, handles and phone numbers are cut out of other lines.
 *
 * It cannot recognise a person's name written in running prose. That limit is
 * recorded in ADR-0008.
 */
final class PersonalDataRedactor
{
    private const CONTACT_LINE = '/\b(contact\s+(person|us|me)|recruiter|hiring\s+manager|osoba\s+kontaktowa|kontakt|rekruter(ka)?|skontaktuj)\b/iu';

    private const PATTERNS = [
        '/[\p{L}\p{N}._%+\-]+@[\p{L}\p{N}.\-]+\.\p{L}{2,}/u',
        '/\b(?:https?:\/\/|www\.)\S+/iu',
        '/\b(?:linkedin|github|facebook|t)\.(?:com|me)\/\S*/iu',
        '/(?<![\p{L}\p{N}])@[\p{L}\p{N}_]{3,}/u',
        // International numbers, then Polish 9-digit ones. A group of 000 is
        // left alone so salary figures such as 120 000 150 000 survive.
        '/\+\d{1,3}(?:[ .\-]?\(?\d{2,4}\)?){2,4}/u',
        '/(?<![\d ][ .\-])(?<!\d)\d{3}[ .\-](?!000)\d{3}[ .\-](?!000)\d{3}(?![ .\-]?\d)/u',
        '/(?<!\d)\d{9}(?!\d)/u',
    ];

    /**
     * The line without contact details, or an empty string when nothing worth
     * sending is left.
     */
    public function redact(string $line): string
    {
        if (preg_match(self::CONTACT_LINE, $line) === 1) {
            return '';
        }

        $clean = trim((string) preg_replace('/\s+/u', ' ', (string) preg_replace(self::PATTERNS, '', $line)));

        return preg_match('/[\p{L}\p{N}]/u', $clean) === 1 ? $clean : '';
    }
}
