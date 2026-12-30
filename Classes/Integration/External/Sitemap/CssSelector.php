<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Integration\External\Sitemap;

use Xima\XimaTypo3KesearchExtended\Integration\External\InvalidSourceConfigurationException;

/**
 * Translates the CSS selectors of the sitemap options to XPath: type and *,
 * #id, .class, [attribute] and [attribute=value], the descendant and the child
 * combinator and comma separated lists. Other selectors are rejected, so a
 * selector never matches something else than it says.
 *
 * @internal
 */
final class CssSelector
{
    private const IDENTIFIER = '-?[_a-zA-Z][_a-zA-Z0-9-]*';

    private const VALUE = '"[^"]*"|\'[^\']*\'|' . self::IDENTIFIER;

    private const SIMPLE_SELECTOR = '#' . self::IDENTIFIER . '|\.' . self::IDENTIFIER . '|\[\s*' . self::IDENTIFIER . '\s*(?:=\s*(?:' . self::VALUE . ')\s*)?\]';

    private const COMPOUND_SELECTOR = '(?:' . self::IDENTIFIER . '|\*)(?:' . self::SIMPLE_SELECTOR . ')*|(?:' . self::SIMPLE_SELECTOR . ')+';

    /**
     * @throws InvalidSourceConfigurationException
     */
    public static function toXPath(string $selectorList, string $option): string
    {
        $selectorList = trim($selectorList);
        $paths = [];
        $path = '';
        $axis = '//';
        $position = 0;
        while (true) {
            if (preg_match('/\G(' . self::COMPOUND_SELECTOR . ')/', $selectorList, $match, 0, $position) !== 1) {
                throw self::invalid($selectorList, $option);
            }
            $path .= $axis . self::compoundToXPath($match[1]);
            $position += strlen($match[0]);
            if ($position === strlen($selectorList)) {
                $paths[] = $path;

                return implode(' | ', $paths);
            }
            if (preg_match('/\G(?:\s*([,>])\s*|\s+)/', $selectorList, $match, 0, $position) !== 1) {
                throw self::invalid($selectorList, $option);
            }
            $position += strlen($match[0]);
            $combinator = $match[1] ?? '';
            $axis = $combinator === '>' ? '/' : '//';
            if ($combinator === ',') {
                $paths[] = $path;
                $path = '';
            }
        }
    }

    private static function compoundToXPath(string $compound): string
    {
        preg_match_all('/^(' . self::IDENTIFIER . '|\*)|#(' . self::IDENTIFIER . ')|\.(' . self::IDENTIFIER . ')|\[\s*(' . self::IDENTIFIER . ')\s*(?:=\s*(' . self::VALUE . ')\s*)?\]/', $compound, $matches, PREG_SET_ORDER | PREG_UNMATCHED_AS_NULL);
        $element = '*';
        $conditions = '';
        foreach ($matches as $match) {
            $conditions .= match (true) {
                $match[1] !== null => '',
                $match[2] !== null => '[@id=' . self::literal($match[2]) . ']',
                $match[3] !== null => '[contains(concat(" ", normalize-space(@class), " "), ' . self::literal(' ' . $match[3] . ' ') . ')]',
                ($match[5] ?? null) !== null => '[@' . strtolower((string)$match[4]) . '=' . self::literal(self::unquote($match[5])) . ']',
                default => '[@' . strtolower((string)$match[4]) . ']',
            };
            if ($match[1] !== null) {
                $element = strtolower($match[1]);
            }
        }

        return $element . $conditions;
    }

    private static function unquote(string $value): string
    {
        return in_array($value[0], ['"', "'"], true) ? substr($value, 1, -1) : $value;
    }

    private static function literal(string $value): string
    {
        return str_contains($value, '"') ? "'" . $value . "'" : '"' . $value . '"';
    }

    private static function invalid(string $selectorList, string $option): InvalidSourceConfigurationException
    {
        return new InvalidSourceConfigurationException(sprintf('Option "%s" has the unsupported selector "%s".', $option, $selectorList), 1798300301);
    }
}
