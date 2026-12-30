<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Configuration\Export;

use TYPO3\CMS\Core\Charset\CharsetConverter;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use Xima\XimaTypo3KesearchExtended\Configuration\Sync\LanguageCodes;
use Xima\XimaTypo3KesearchExtended\Pinned\PinnedRecordType;

/**
 * What the exporters of one site share: the records no file owns yet, the keys
 * and option tags the files already use, and what gets written.
 *
 * @internal
 */
final class ExportContext
{
    private const KEY_LENGTH = 60;

    /**
     * @var list<string>
     */
    public array $warnings = [];

    /**
     * @var list<array{string, int, string}> table, uid and identity of every written record
     */
    public array $exported = [];

    /**
     * @param array<string, array<int, true>> $linked uids of records a file owns, by table
     * @param array<string, true> $takenKeys keys of the files and of records they owned
     * @param array<string, true> $tags lowercased tags of the filter options the files define
     * @param array<int, mixed> $rankedPages pages whose factor the files set, by uid
     */
    public function __construct(
        public readonly Site $site,
        public readonly int $storagePid,
        private readonly array $linked,
        private array $takenKeys,
        public array $tags,
        private readonly array $rankedPages,
    ) {
    }

    public function isRankedByFile(int $pageId): bool
    {
        return isset($this->rankedPages[$pageId]);
    }

    public function isLinked(string $table, int $uid): bool
    {
        return isset($this->linked[$table][$uid]);
    }

    public function uniqueKey(string $label, string $fallback): string
    {
        $ascii = GeneralUtility::makeInstance(CharsetConverter::class)->utf8_char_mapping($label);
        $slug = trim((string)preg_replace('/[^a-z0-9_]+/', '-', strtolower($ascii)), '-');
        $slug = trim(substr($slug, 0, self::KEY_LENGTH), '-');
        // A mapping with the key "0" would be read as a list.
        if ($slug === '' || ctype_digit($slug)) {
            $slug = rtrim($fallback . '-' . $slug, '-');
        }
        $key = $slug;
        for ($number = 2; isset($this->takenKeys[$key]); ++$number) {
            $key = $slug . '-' . $number;
        }
        $this->takenKeys[$key] = true;

        return $key;
    }

    public function page(int $pageId): int|string
    {
        return match ($pageId) {
            $this->site->getRootPageId() => '@root',
            $this->storagePid => '@storage',
            default => $pageId,
        };
    }

    /**
     * @param string $record table and uid, like "pages_12"
     * @return int|string a page as in page(), other records as they are
     */
    public function record(string $record): int|string
    {
        $prefix = PinnedRecordType::Page->value . '_';

        return str_starts_with($record, $prefix) ? $this->page((int)substr($record, strlen($prefix))) : $record;
    }

    /**
     * @return string|null the code that means exactly this language, null if the site has none
     */
    public function languageCode(int $languageId): ?string
    {
        foreach ($this->site->getAllLanguages() as $language) {
            if ($language->getLanguageId() !== $languageId) {
                continue;
            }
            $locale = $language->getLocale();
            foreach ([$locale->getLanguageCode(), str_replace('_', '-', $locale->getName())] as $code) {
                if (LanguageCodes::resolve($code, $this->site) === [$languageId]) {
                    return $code;
                }
            }
        }

        return null;
    }

    public function exported(string $table, int $uid, string $identity): void
    {
        $this->exported[] = [$table, $uid, $identity];
    }

    public function skip(string $record, string $reason): void
    {
        $this->warnings[] = $record . ' skipped: ' . $reason;
    }

    public function warn(string $warning): void
    {
        $this->warnings[] = $warning;
    }
}
