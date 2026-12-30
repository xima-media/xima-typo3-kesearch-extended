<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Suggestion;

use TYPO3\CMS\Core\Configuration\ExtensionConfiguration;

/**
 * The words of the public search index per starting point and language, which
 * spelling suggestions are taken from.
 *
 * Words are runs of letters, stored in lower case. Shorter words than the
 * minimum length of ke_search are left out, because the search ignores them.
 *
 * @internal
 */
final readonly class Vocabulary
{
    public const TABLE = 'tx_ximatypo3kesearchextended_vocabulary';
    public const WORD_PATTERN = '/\p{L}+/u';
    public const MAX_WORD_LENGTH = 100;

    private const DEFAULT_MIN_WORD_LENGTH = 4;

    public function __construct(
        private ExtensionConfiguration $extensionConfiguration,
    ) {
    }

    public function getMinWordLength(): int
    {
        $configuration = $this->extensionConfiguration->get('ke_search');

        return (int)(is_array($configuration) ? ($configuration['searchWordLength'] ?? self::DEFAULT_MIN_WORD_LENGTH) : self::DEFAULT_MIN_WORD_LENGTH);
    }
}
