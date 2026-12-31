<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Tests\Unit;

use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Finder\Finder;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class PublicApiTest extends UnitTestCase
{
    private const ROOT = __DIR__ . '/../..';

    private const NAMESPACE = 'Xima\\XimaTypo3KesearchExtended\\';

    #[Test]
    public function theManualListsExactlyTheClassesThatAreNotInternal(): void
    {
        $manual = (string)file_get_contents(self::ROOT . '/Documentation/Developer/PublicApi.rst');
        $section = strstr((string)strstr($manual, '_public-api-classes:'), '_public-api-events:', true);
        self::assertIsString($section);
        preg_match_all('/`\\\\(' . preg_quote(self::NAMESPACE, '/') . '[\w\\\\]+)`/', $section, $matches);

        self::assertEqualsCanonicalizing($this->classesWithoutInternalMarker(), $matches[1]);
    }

    /**
     * @return list<string>
     */
    private function classesWithoutInternalMarker(): array
    {
        $classes = [];
        foreach (Finder::create()->files()->name('*.php')->in(self::ROOT . '/Classes') as $file) {
            $class = self::NAMESPACE . str_replace(['/', '.php'], ['\\', ''], $file->getRelativePathname());
            self::assertTrue(class_exists($class) || interface_exists($class), $class);
            if (preg_match('/^\s*\/?\*+\s*@internal\b/m', (string)(new \ReflectionClass($class))->getDocComment()) !== 1) {
                $classes[] = $class;
            }
        }

        return $classes;
    }
}
