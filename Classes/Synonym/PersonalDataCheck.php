<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Synonym;

/**
 * Recognises search phrases that may contain personal data by their form.
 *
 * The rules rather reject a harmless phrase than let a doubtful one pass. They
 * cannot recognise names of people.
 *
 * @internal
 */
final class PersonalDataCheck
{
    private const MAX_DIGITS = 4;
    private const MAX_WORDS = 4;

    private const PATTERNS = [
        // E-mail addresses and account names, also masked or URL-encoded
        '/[@\x{FF20}]|\(at\)|\[at\]|%40/iu',
        // URLs, domains and file names, and names like first.last
        '~://|[\p{L}\p{M}\p{N}][.\x{3002}\x{FF0E}\x{FF61}]\p{L}\p{M}*\p{L}~u',
        // Phone, account and customer numbers, dates and postcodes, however they are grouped
        '/(?:\p{N}\P{N}*){' . (self::MAX_DIGITS + 1) . '}/u',
        // Sentences
        '/(?:\S+\s+){' . self::MAX_WORDS . '}\S/u',
    ];

    public static function isSuspicious(string $phrase): bool
    {
        foreach (self::PATTERNS as $pattern) {
            // A pattern that fails, for example on invalid UTF-8, counts as a match.
            if (preg_match($pattern, $phrase) !== 0) {
                return true;
            }
        }

        return false;
    }
}
