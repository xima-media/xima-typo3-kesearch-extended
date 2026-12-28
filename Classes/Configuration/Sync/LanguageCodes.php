<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Configuration\Sync;

use TYPO3\CMS\Core\Site\Entity\Site;

final class LanguageCodes
{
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
