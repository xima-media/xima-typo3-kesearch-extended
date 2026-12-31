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
    public function theManualListsEveryExtensionSettingWithTypeAndDefault(): void
    {
        $template = (string)file_get_contents(self::ROOT . '/ext_conf_template.txt');
        preg_match_all('/^# .*\btype=(\w+)\+?;.*\n([\w.]+)\s*=(.*)$/m', $template, $matches, PREG_SET_ORDER);
        $settings = [];
        foreach ($matches as [, $type, $name, $default]) {
            $settings[$name] = ['type' => $type, 'default' => trim($default)];
        }
        $documented = array_map(
            static fn (array $setting): array => ['type' => $setting['type'], 'default' => trim($setting['default'], "'")],
            $this->documentedSettings('extconf-'),
        );

        ksort($settings);
        ksort($documented);

        self::assertSame(preg_match_all('/^[\w.]+\s*=/m', $template), count($settings));
        self::assertSame($settings, $documented);
    }

    /**
     * @return array<string, array{type: string, default: string}>
     */
    private function documentedSettings(string $anchorPrefix): array
    {
        $manual = (string)file_get_contents(self::ROOT . '/Documentation/Configuration/Settings.rst');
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
