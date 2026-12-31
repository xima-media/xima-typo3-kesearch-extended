<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Backend\ManagedRecords;

use TYPO3\CMS\Backend\RecordList\Event\ModifyRecordListRecordActionsEvent;
use TYPO3\CMS\Backend\Template\Components\ActionGroup;
use TYPO3\CMS\Backend\Template\Components\Buttons\ButtonInterface;
use TYPO3\CMS\Core\Domain\RecordInterface;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;

/**
 * Marks file-managed records in the list module.
 *
 * @internal
 */
final readonly class ManagedRecordListListener
{
    private const ACTION = 'kesearchExtendedManaged';

    private const CLASSES = [
        'managed' => 'badge-info',
        'outOfSync' => 'badge-warning',
        'fileRemoved' => 'badge-default',
    ];

    public function __construct(
        private ManagedRecordStates $states,
        private LanguageServiceFactory $languageServiceFactory,
    ) {
    }

    public function __invoke(ModifyRecordListRecordActionsEvent $event): void
    {
        // TYPO3 13.4 passes the row and takes HTML, 14 passes a record and takes a component.
        $record = $this->recordOf($event);
        if ($record instanceof RecordInterface) {
            $this->markRecord($event, $record);

            return;
        }
        $this->markRow($event, (array)$record);
    }

    /**
     * @param object $event untyped, as its methods differ between the supported TYPO3 versions
     */
    private function markRecord(object $event, RecordInterface $record): void
    {
        if (!method_exists($event, 'setAction') || !enum_exists(ActionGroup::class)) {
            return;
        }
        $badge = $this->badge($record->getMainType(), $record->getUid());
        if ($badge === '') {
            return;
        }
        $event->setAction(new class($badge) implements ButtonInterface {
            public function __construct(private readonly string $html)
            {
            }

            public function isValid(): bool
            {
                return true;
            }

            public function getType(): string
            {
                return self::class;
            }

            public function render(): string
            {
                return $this->html;
            }

            public function __toString(): string
            {
                return $this->html;
            }
        }, self::ACTION, ActionGroup::primary);
    }

    /**
     * @param object $event untyped, as its methods differ between the supported TYPO3 versions
     * @param array<mixed> $row
     */
    private function markRow(object $event, array $row): void
    {
        if (!method_exists($event, 'getTable') || !method_exists($event, 'setAction')) {
            return;
        }
        $badge = $this->badge((string)$event->getTable(), (int)($row['uid'] ?? 0));
        if ($badge !== '') {
            $event->setAction($badge, self::ACTION, 'primary');
        }
    }

    private function recordOf(ModifyRecordListRecordActionsEvent $event): mixed
    {
        return $event->getRecord();
    }

    /**
     * @return string empty for a record no file has ever owned
     */
    private function badge(string $table, int $uid): string
    {
        $state = $this->states->find($table, $uid);
        if (!$state instanceof ManagedRecordState) {
            return '';
        }
        $label = $this->languageServiceFactory->createFromUserPreferences($GLOBALS['BE_USER'] ?? null)
            ->sL('LLL:EXT:xima_typo3_kesearch_extended/Resources/Private/Language/locallang_db.xlf:managed.' . $state->status->value);

        return sprintf(
            '<span class="badge %s align-self-center" title="%s">%s</span>',
            self::CLASSES[$state->status->value],
            htmlspecialchars($state->sourceFile),
            htmlspecialchars($label)
        );
    }
}
