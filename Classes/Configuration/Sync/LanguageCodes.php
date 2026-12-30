<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Configuration\Sync;

use TYPO3\CMS\Core\Site\Entity\Site;

/**
 * @internal
 */
final class LanguageCodes
{
    public const ALL_LANGUAGES = -1;

    /**
     * Reads the field "languages" of a definition.
     *
     * @param list<ConfigurationError> $errors
     * @param list<string> $warnings
     * @return list<int> language IDs, all languages without the field
     */
    public static function ofDefinition(Definition $definition, Site $site, array &$errors, array &$warnings): array
    {
        if (!is_array($definition->values) || !array_key_exists('languages', $definition->values)) {
            return [self::ALL_LANGUAGES];
        }
        $codes = $definition->lines('languages') ?? [];
        if ($codes === []) {
            $errors[] = $definition->error('Expected a list of language codes.', 'languages');
        }
        $languageIds = [];
        foreach ($codes as $code) {
            $found = self::resolve($code, $site);
            if ($found === []) {
                $warnings[] = (string)$definition->error('The site has no language "' . $code . '", skipped.', 'languages');
            }
            array_push($languageIds, ...$found);
        }

        return array_values(array_unique($languageIds));
    }

    /**
     * A code is a language code like "de" or a locale like "de-CH".
     *
     * @return list<int> IDs of the site languages with this code
     */
    public static function resolve(string $code, Site $site): array
    {
        $languageIds = [];
        foreach ($site->getAllLanguages() as $language) {
            $locale = $language->getLocale();
            $names = [$locale->getLanguageCode(), str_replace('_', '-', $locale->getName())];
            if (in_array(strtolower($code), array_map(strtolower(...), $names), true)) {
                $languageIds[] = $language->getLanguageId();
            }
        }

        return $languageIds;
    }
}
