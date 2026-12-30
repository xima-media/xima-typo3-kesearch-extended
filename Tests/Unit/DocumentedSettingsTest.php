<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Tests\Unit;

use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Yaml\Yaml;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class DocumentedSettingsTest extends UnitTestCase
{
    private const ROOT = __DIR__ . '/../..';

    #[Test]
    public function theManualListsEverySiteSettingWithTypeAndDefault(): void
    {
        $definitions = Yaml::parseFile(self::ROOT . '/Configuration/Sets/KesearchExtended/settings.definitions.yaml');
        $settings = array_map(
            static fn (array $definition): array => ['type' => $definition['type'], 'default' => $definition['default']],
            $definitions['settings'],
        );
        $documented = array_map(
            static fn (array $setting): array => ['type' => $setting['type'], 'default' => Yaml::parse($setting['default'])],
            $this->documentedSettings('setting-'),
        );
        ksort($settings);
        ksort($documented);

        self::assertSame($settings, $documented);
    }

    #[Test]
    public function theManualListsEveryExtensionSettingWithItsDefault(): void
    {
        $template = (string)file_get_contents(self::ROOT . '/ext_conf_template.txt');
        preg_match_all('/^(\w+) =(.*)$/m', $template, $matches, PREG_SET_ORDER);
        $settings = [];
        foreach ($matches as [, $name, $default]) {
            $settings[$name] = trim($default);
        }
        $documented = array_map(
            static fn (array $setting): string => trim($setting['default'], "'"),
            $this->documentedSettings('extconf-'),
        );

        self::assertNotSame([], $settings);
        self::assertEqualsCanonicalizing(array_keys($settings), array_keys($documented));
        foreach ($settings as $name => $default) {
            self::assertSame($default, $documented[$name], $name);
        }
    }

    /**
     * @return array<string, array{type: string, default: string}>
     */
    private function documentedSettings(string $anchorPrefix): array
    {
        $manual = (string)file_get_contents(self::ROOT . '/Documentation/Configuration/Index.rst');
        preg_match_all(
            '/^\.\.  confval:: (\S+)\n    :name: ' . $anchorPrefix . '\S+\n    :type: (.+)\n    :default: (.+)$/m',
            $manual,
            $matches,
            PREG_SET_ORDER,
        );
        $settings = [];
        foreach ($matches as [, $name, $type, $default]) {
            $settings[$name] = ['type' => $type, 'default' => $default];
        }

        return $settings;
    }
}
