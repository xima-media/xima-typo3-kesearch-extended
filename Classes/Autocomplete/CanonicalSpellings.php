<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Autocomplete;

/**
 * Finds the ways Unicode allows to spell the same letter with accents: as one
 * composed character, with combining marks in any allowed order, or with some
 * of the marks composed.
 *
 * @internal
 */
final class CanonicalSpellings
{
    /**
     * Words come from visitors. Real letters have far fewer spellings, stacks
     * of marks could have thousands.
     */
    private const MAX_SPELLINGS = 100;

    private const LAST_COMPOSITION_EXCLUSION = 0x2FA1D;

    /**
     * @var array<string, list<string>>|null
     */
    private ?array $exclusions = null;

    /**
     * @param string $letter one letter with its marks
     * @return non-empty-list<string>
     */
    public function of(string $letter): array
    {
        if (strlen($letter) === 1) {
            return [$letter];
        }

        $spellings = [$this->decompose($letter), (string)\Normalizer::normalize($letter, \Normalizer::FORM_C)];
        for ($i = 0; $i < count($spellings); $i++) {
            foreach ($this->variants(mb_str_split($spellings[$i])) as $variant) {
                if (count($spellings) === self::MAX_SPELLINGS) {
                    break 2;
                }
                if (!in_array($variant, $spellings, true) && $this->decompose($variant) === $spellings[0]) {
                    $spellings[] = $variant;
                }
            }
        }

        return array_values(array_unique($spellings));
    }

    /**
     * One step away from the given spelling. Not all of them are the same letter.
     *
     * @param list<string> $characters
     * @return iterable<string>
     */
    private function variants(array $characters): iterable
    {
        foreach ($characters as $position => $character) {
            foreach ($this->compose($character) as $composed) {
                yield implode('', array_replace($characters, [$position => $composed]));
            }
            foreach (array_slice($characters, $position + 1, null, true) as $markPosition => $mark) {
                yield implode('', array_replace($characters, [$position => $mark, $markPosition => $character]));
                foreach ($this->compose($character . $mark) as $composed) {
                    yield implode('', array_replace($characters, [$position => $composed, $markPosition => '']));
                }
            }
        }
    }

    /**
     * @return list<string> all single characters with this meaning
     */
    private function compose(string $characters): array
    {
        $this->exclusions ??= $this->findCompositionExclusions();
        $composed = (string)\Normalizer::normalize($characters, \Normalizer::FORM_C);

        return [
            ...(mb_strlen($composed) === 1 ? [$composed] : []),
            ...($this->exclusions[$this->decompose($characters)] ?? []),
        ];
    }

    /**
     * Characters the Normalizer never composes, although texts contain them,
     * such as the Hindi letter U+095C.
     *
     * @return array<string, list<string>> by their decomposed spelling
     */
    private function findCompositionExclusions(): array
    {
        $exclusions = [];
        for ($codePoint = 0x80; $codePoint <= self::LAST_COMPOSITION_EXCLUSION; $codePoint++) {
            if (\IntlChar::hasBinaryProperty($codePoint, \IntlChar::PROPERTY_FULL_COMPOSITION_EXCLUSION)) {
                $character = mb_chr($codePoint);
                $exclusions[$this->decompose($character)][] = $character;
            }
        }

        return $exclusions;
    }

    private function decompose(string $characters): string
    {
        return (string)\Normalizer::normalize($characters, \Normalizer::FORM_D);
    }
}
