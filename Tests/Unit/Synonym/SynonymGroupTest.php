<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Tests\Unit\Synonym;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Xima\XimaTypo3KesearchExtended\Synonym\SynonymGroup;

final class SynonymGroupTest extends TestCase
{
    #[Test]
    public function termsAreReadLineByLine(): void
    {
        $group = SynonymGroup::fromRecord("  laptop \r\n\nNotebook\nnotebook\nportable   computer\n", SynonymGroup::MODE_EQUIVALENT);

        self::assertNotNull($group);
        self::assertSame(['laptop', 'Notebook', 'portable computer'], $group->terms);
        self::assertSame($group->terms, $group->getTriggerTerms());
    }

    #[Test]
    public function oneWayGroupIsOnlyTriggeredByTheFirstTerm(): void
    {
        $group = SynonymGroup::fromRecord("cycling\nbicycle", SynonymGroup::MODE_ONE_WAY);

        self::assertNotNull($group);
        self::assertSame(['cycling'], $group->getTriggerTerms());
    }

    #[Test]
    public function groupNeedsTwoDifferentTerms(): void
    {
        self::assertNull(SynonymGroup::fromRecord("laptop\nLaptop\n", SynonymGroup::MODE_EQUIVALENT));
        self::assertNull(SynonymGroup::fromRecord('', SynonymGroup::MODE_EQUIVALENT));
    }
}
