<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Configuration\Sync;

use TYPO3\CMS\Core\Site\Entity\Site;

/**
 * A page of the files is a uid or a token, as uids differ per project.
 *
 * @internal
 */
final readonly class PageReferences
{
    public function __construct(
        private ManagedRecordRepository $repository,
    ) {
    }

    /**
     * @param list<ConfigurationError> $errors
     */
    public function resolve(Definition $definition, mixed $page, string $field, Site $site, int $storagePid, array &$errors): int
    {
        $pageId = match ($page) {
            '@root' => $site->getRootPageId(),
            '@storage' => $storagePid,
            default => $page,
        };
        if (!is_int($pageId) || ($pageId <= 0 && $page !== '@storage')) {
            $errors[] = $definition->error('Expected a page uid, "@root" or "@storage".', $field);

            return 0;
        }
        // A missing storage folder is reported once, for the site.
        if ($page !== '@storage' && !$this->repository->pageExists($pageId)) {
            $errors[] = $definition->error('Page ' . $pageId . ' does not exist.', $field, true);
        }

        return $pageId;
    }
}
