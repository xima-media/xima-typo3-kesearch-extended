<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Backend\ManagedRecords;

use TYPO3\CMS\Backend\Form\AbstractNode;
use TYPO3\CMS\Core\Localization\LanguageService;

/**
 * Names the file of a managed record above the fields of its form.
 *
 * @internal
 */
final class ManagedRecordNotice extends AbstractNode
{
    public const NODE_NAME = 'kesearchExtendedManagedRecord';

    private const LABELS = 'LLL:EXT:xima_typo3_kesearch_extended/Resources/Private/Language/locallang_db.xlf:managed.notice';

    /**
     * @return array<string, mixed>
     */
    public function render(): array
    {
        /** @var ManagedRecordState $state */
        $state = $this->data['renderData']['fieldInformationOptions']['state'];
        $languageService = $this->getLanguageService();
        $sentences = [
            sprintf($languageService->sL(self::LABELS), $state->sourceFile),
            $languageService->sL(self::LABELS . ($state->columns === null ? '.replaced' : '.overwritten')),
        ];
        if ($state->status === ManagedStatus::OutOfSync) {
            $sentences[] = $languageService->sL(self::LABELS . '.outOfSync');
        }

        $result = $this->initializeResultArray();
        $result['html'] = sprintf(
            '<div class="alert alert-%s">%s</div>',
            $state->status === ManagedStatus::OutOfSync ? 'warning' : 'info',
            htmlspecialchars(implode(' ', $sentences))
        );

        return $result;
    }

    private function getLanguageService(): LanguageService
    {
        return $GLOBALS['LANG'];
    }
}
