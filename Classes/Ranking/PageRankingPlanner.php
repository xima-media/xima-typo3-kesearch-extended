<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Ranking;

use TYPO3\CMS\Core\Site\Entity\Site;
use Xima\XimaTypo3KesearchExtended\Configuration\Sync\Change;
use Xima\XimaTypo3KesearchExtended\Configuration\Sync\ConfigurationError;
use Xima\XimaTypo3KesearchExtended\Configuration\Sync\Definition;
use Xima\XimaTypo3KesearchExtended\Configuration\Sync\ManagedRecordRepository;
use Xima\XimaTypo3KesearchExtended\Configuration\Sync\PageReferences;

/**
 * The page ranking factors of the files live in their tracking rows: writing
 * them to the pages would have to follow workspace versions and translations.
 *
 * @internal
 */
final readonly class PageRankingPlanner
{
    public const SECTION = 'ranking';

    private const TABLE = 'pages';

    public function __construct(
        private ManagedRecordRepository $repository,
        private PageReferences $pages,
    ) {
    }

    /**
     * @param list<Definition> $definitions one per page reference
     * @return array{array<int, array{Definition, string}>, list<ConfigurationError>} definition and factor by page uid,
     *         an empty factor for a disabled one; errors
     */
    public function build(array $definitions, Site $site, int $storagePid): array
    {
        // A project file replaces what a set says about a page, however both refer to it.
        usort($definitions, static fn (Definition $a, Definition $b): int => $a->file->isProjectFile <=> $b->file->isProjectFile);
        $definitionsByPage = [];
        $errors = [];
        foreach ($definitions as $definition) {
            $reference = ctype_digit($definition->key) ? (int)$definition->key : $definition->key;
            $pageErrors = [];
            $pageId = $this->pages->resolve($definition, $reference, '', $site, $storagePid, $pageErrors);
            if ($pageErrors !== []) {
                array_push($errors, ...$pageErrors);
                continue;
            }
            $previous = $definitionsByPage[$pageId] ?? null;
            if ($previous !== null && $previous->file->isProjectFile === $definition->file->isProjectFile) {
                $errors[] = $definition->error('The page is also set in ' . $previous->file->name . '.');
                continue;
            }
            $definitionsByPage[$pageId] = $definition;
        }
        // Only what applies is validated: a project can override a broken value of a set.
        $rankings = [];
        foreach ($definitionsByPage as $pageId => $definition) {
            $page = $this->repository->findRecord(self::TABLE, $pageId);
            if ($page !== null && ((int)$page['sys_language_uid'] !== 0 || (int)$page['t3ver_wsid'] !== 0)) {
                $errors[] = $definition->error('Expected a page of the default language in the live workspace.');
                continue;
            }
            $factor = '';
            if ($definition->values !== ['disabled' => true]) {
                $error = RankingField::validate($definition->values, self::TABLE);
                if ($error !== '') {
                    $errors[] = $definition->error($error);
                    continue;
                }
                $factor = number_format((float)$definition->values, 2, '.', '');
            }
            $rankings[$pageId] = [$definition, $factor];
        }

        return [$rankings, $errors];
    }

    /**
     * @param array<int, array{Definition, string}> $rankings as built from the files
     * @param list<string> $releasedSites sites without files whose release can be written
     * @param array<int, string> $plannedOwners site by page uid as the sites before leave it, empty if they give it up;
     *        a dry run has nothing of that in the database
     * @return array{list<Change>, list<ConfigurationError>}
     */
    public function plan(string $site, array $rankings, array $releasedSites, array $plannedOwners): array
    {
        $own = [];
        $owners = [];
        foreach ($this->repository->findTracking(self::TABLE) as $row) {
            if ($row['site'] === $site) {
                $own[(int)$row['record_uid']] = $row;
            } elseif ((string)$row['payload'] !== '' && !in_array($row['site'], $releasedSites, true)) {
                $owners[(int)$row['record_uid']] = (string)$row['site'];
            }
        }
        $elsewhere = array_filter($plannedOwners + $owners, static fn (string $owner): bool => $owner !== '');

        $changes = [];
        $errors = [];
        foreach ($rankings as $pageId => [$definition, $factor]) {
            if ($factor === '') {
                continue;
            }
            if (isset($elsewhere[$pageId])) {
                $errors[] = $definition->error('The site ' . $elsewhere[$pageId] . ' already sets the factor of this page.', retryable: true);
                continue;
            }
            $changes[] = $this->change($site, $pageId, $definition, $factor, $own[$pageId] ?? null);
        }
        foreach ($own as $pageId => $row) {
            [$definition, $factor] = $rankings[$pageId] ?? [null, ''];
            if ($factor === '' && (string)$row['payload'] !== '') {
                $changes[] = new Change(
                    $definition === null ? 'removed' : 'disabled',
                    self::TABLE,
                    self::TABLE . '|' . $pageId,
                    $pageId,
                    [],
                    ['source_file' => '', 'payload' => ''],
                    (int)$row['uid'],
                    affectsIndex: true,
                );
            }
        }

        return [array_values(array_filter($changes)), $errors];
    }

    /**
     * @param array<string, mixed>|null $tracked
     */
    private function change(string $site, int $pageId, Definition $definition, string $factor, ?array $tracked): ?Change
    {
        $tracking = [
            'site' => $site,
            'identity' => (string)$pageId,
            'language' => 0,
            'source_file' => $definition->file->name,
            'file_hash' => (string)hash_file('sha256', $definition->file->path),
        ];
        $payload = ['factor' => $factor];
        $previous = (string)($tracked['payload'] ?? '');
        $isUpdated = $previous !== json_encode($payload);
        if ($tracked !== null && !$isUpdated && array_diff_assoc(array_map(strval(...), $tracking), array_map(strval(...), $tracked)) === []) {
            return null;
        }
        $action = match (true) {
            // The page properties already say what the file says.
            $previous === '' && $this->pageFactor($pageId) === $factor => 'adopted',
            $previous === '' => 'created',
            $isUpdated => 'updated',
            default => '',
        };

        return new Change(
            $action,
            self::TABLE,
            self::TABLE . '|' . $pageId,
            $pageId,
            [],
            $tracking,
            (int)($tracked['uid'] ?? 0),
            affectsIndex: $isUpdated,
            payload: $payload,
        );
    }

    private function pageFactor(int $pageId): string
    {
        $factor = $this->repository->findRecord(self::TABLE, $pageId)[RankingField::FACTOR] ?? null;

        return $factor === null ? '' : number_format((float)$factor, 2, '.', '');
    }
}
