<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Ai\Answer;

/**
 * Turns the streamed text of a model into HTML a visitor may see: everything is
 * escaped, and the only links point to sources, created from citations like [2].
 * Markdown links keep their text only, other URLs are removed, so a model cannot
 * send visitors anywhere the sources do not.
 *
 * A chunk can end inside a citation or URL, so the text after the last whitespace
 * is held back until the next chunk or finish().
 *
 * @internal
 */
final class AnswerTextFilter
{
    private const MAX_HELD_BACK_LENGTH = 500;

    private const MARKDOWN_LINK = '\[([^\[\]\n]*)\]\([^)\n]*\)';

    private const MARKDOWN_LINK_PATTERN = '~' . self::MARKDOWN_LINK . '~';

    private const TOKEN_PATTERN = '~' . self::MARKDOWN_LINK . '|\[(\d{1,3})\]|(?:[a-z][a-z0-9+.-]*://|www\.)\S*~i';

    private const UNFINISHED_LINK_PATTERN = '~\[[^\[\]\n]*(?:\](?:\([^)\n]*)?)?$~';

    private const LINKABLE_URL_PATTERN = '~^(?:https?://|/(?!/))~i';

    private string $heldBack = '';

    /**
     * @param list<AnswerSource> $sources
     */
    public function __construct(
        private readonly array $sources,
    ) {
    }

    public function push(string $chunk): string
    {
        $text = $this->heldBack . $chunk;
        $length = $this->completeLength($text);
        $this->heldBack = substr($text, $length);

        return $this->render(substr($text, 0, $length));
    }

    public function finish(): string
    {
        $text = $this->heldBack;
        $this->heldBack = '';

        return $this->render($text);
    }

    private function completeLength(string $text): int
    {
        $complete = $text;
        if (preg_match(self::UNFINISHED_LINK_PATTERN, $complete, $match, PREG_OFFSET_CAPTURE) === 1) {
            $complete = substr($complete, 0, $match[0][1]);
        }
        $length = preg_match('~^.*\s~s', $complete, $match) === 1 ? strlen($match[0]) : 0;
        preg_match_all(self::MARKDOWN_LINK_PATTERN, $complete, $links, PREG_OFFSET_CAPTURE);
        foreach ($links[0] as [$link, $offset]) {
            if ($offset < $length && $length < $offset + strlen($link)) {
                $length = $offset + strlen($link);
            }
        }

        return strlen($text) - $length > self::MAX_HELD_BACK_LENGTH ? strlen($text) : $length;
    }

    private function render(string $text): string
    {
        if (!mb_check_encoding($text, 'UTF-8')) {
            $text = (string)mb_convert_encoding($text, 'UTF-8', 'UTF-8');
        }

        $html = '';
        $offset = 0;
        preg_match_all(self::TOKEN_PATTERN, $text, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE | PREG_UNMATCHED_AS_NULL);
        foreach ($matches as $match) {
            $token = (string)$match[0][0];
            $html .= $this->escape(substr($text, $offset, $match[0][1] - $offset));
            $offset = $match[0][1] + strlen($token);
            if ($match[1][0] !== null) {
                $html .= $this->escape($match[1][0]);
            } elseif ($match[2][0] !== null) {
                $html .= $this->citation((int)$match[2][0]);
            }
        }

        return $html . $this->escape(substr($text, $offset));
    }

    private function citation(int $number): string
    {
        $source = $this->sources[$number - 1] ?? null;
        if ($source === null || preg_match(self::LINKABLE_URL_PATTERN, $source->url) !== 1) {
            return '';
        }

        return sprintf('<a href="%s">[%d]</a>', $this->escape($source->url), $number);
    }

    private function escape(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8');
    }
}
