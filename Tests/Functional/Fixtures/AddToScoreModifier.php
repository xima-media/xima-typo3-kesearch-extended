<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Tests\Functional\Fixtures;

use Xima\XimaTypo3KesearchExtended\Query\ScoreModifierInterface;

/**
 * Adds to the score before the ranking factor multiplies it, like a boost would.
 */
final class AddToScoreModifier implements ScoreModifierInterface
{
    public const ADDEND = 1;

    public function modifyScore(string $scoreExpression, string $searchwordQuoted): string
    {
        return '(' . $scoreExpression . ') + ' . self::ADDEND;
    }

    public static function getDefaultPriority(): int
    {
        return 200;
    }
}
