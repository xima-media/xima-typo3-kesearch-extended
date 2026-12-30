<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Configuration\Sync;

/**
 * The existing options by tag, read once for the plan of one site. A new plan
 * needs a new instance: the plan before may have been written.
 *
 * @internal
 */
final class FilterOptions
{
    /**
     * @var array<string, array<string, list<array<string, mixed>>>>
     */
    private array $inFolder = [];

    /**
     * @var array<string, array<string, list<array<string, mixed>>>>
     */
    private array $ofFilter = [];

    public function __construct(
        private readonly ManagedRecordRepository $repository,
    ) {
    }

    /**
     * @return list<array<string, mixed>> options of a folder and language with the tag in any case
     */
    public function findInFolder(int $pageId, int $languageId, string $tag): array
    {
        $this->inFolder[$pageId . '|' . $languageId] ??= $this->groupByTag(
            $this->repository->findRecords(FilterRecords::OPTION_TABLE, $pageId, $languageId)
        );

        return $this->inFolder[$pageId . '|' . $languageId][strtolower($tag)] ?? [];
    }

    /**
     * @param array<string, mixed> $filter
     * @return list<array<string, mixed>> options the filter lists, of any folder, with the tag in any case
     */
    public function findOfFilter(array $filter, string $tag): array
    {
        return $this->groupOfFilter($filter)[strtolower($tag)] ?? [];
    }

    /**
     * @param array<string, mixed> $filter
     * @return list<array<string, mixed>> options the filter lists, of any folder, grouped by tag
     */
    public function findAllOfFilter(array $filter): array
    {
        return array_merge(...array_values($this->groupOfFilter($filter)));
    }

    /**
     * @param array<string, mixed> $filter
     * @return array<string, list<array<string, mixed>>>
     */
    private function groupOfFilter(array $filter): array
    {
        $list = (string)$filter['options'];

        return $this->ofFilter[$list] ??= $this->groupByTag(
            $this->repository->findRecordsByUids(FilterRecords::OPTION_TABLE, FilterRecords::uids($list))
        );
    }

    /**
     * Compared here and not by the database, as the collation of the column differs per installation.
     *
     * @param list<array<string, mixed>> $options
     * @return array<string, list<array<string, mixed>>>
     */
    private function groupByTag(array $options): array
    {
        $grouped = [];
        foreach ($options as $option) {
            $grouped[strtolower((string)$option['tag'])][] = $option;
        }

        return $grouped;
    }
}
