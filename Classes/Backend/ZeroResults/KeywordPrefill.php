<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Backend\ZeroResults;

use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Backend\Form\FormDataProviderInterface;

/**
 * Appends the keyword of the zero-result report to the keywords of the page
 * shown in the form. Nothing is stored until the editor saves the form.
 *
 * @internal
 */
final class KeywordPrefill implements FormDataProviderInterface
{
    public const PARAMETER = 'tx_ximatypo3kesearchextended_keyword';

    /**
     * @param array<string, mixed> $result
     * @return array<string, mixed>
     */
    public function addData(array $result): array
    {
        $request = $result['request'] ?? null;
        $keyword = $request instanceof ServerRequestInterface ? trim((string)($request->getQueryParams()[self::PARAMETER] ?? '')) : '';
        if ($keyword === '' || $result['tableName'] !== 'pages' || $result['command'] !== 'edit') {
            return $result;
        }

        $keywords = trim((string)($result['databaseRow']['keywords'] ?? ''));
        $existing = array_map(static fn (string $entry): string => mb_strtolower(trim($entry)), explode(',', $keywords));
        if (!in_array(mb_strtolower($keyword), $existing, true)) {
            $result['databaseRow']['keywords'] = $keywords === '' ? $keyword : $keywords . ', ' . $keyword;
        }

        return $result;
    }
}
