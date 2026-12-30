<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Ai\Answer;

use Psr\Log\LoggerInterface;
use TYPO3\CMS\Core\Http\SelfEmittableStreamInterface;
use TYPO3\CMS\Core\Http\Stream;

/**
 * Sends an answer as Server-Sent Events while the model writes it: first the
 * sources, then the escaped text, then `done`, or `error` if the provider fails.
 * The core emits a body like this one itself, after the headers and with every
 * output buffer closed, so each event reaches the visitor when it is flushed.
 *
 * @internal
 */
final class AnswerEventStream extends Stream implements SelfEmittableStreamInterface
{
    /**
     * @param iterable<string> $chunks the raw text of the model
     * @param list<AnswerSource> $sources
     * @param \Closure(string): void $onAnswered receives the raw text once all of it was sent
     */
    public function __construct(
        private readonly iterable $chunks,
        private readonly array $sources,
        private readonly \Closure $onAnswered,
        private readonly LoggerInterface $logger,
    ) {
        parent::__construct('php://temp', 'rw');
    }

    public function emit(): void
    {
        $this->send('sources', array_map(
            static fn (AnswerSource $source): array => ['title' => $source->title, 'url' => $source->url],
            $this->sources,
        ));

        $filter = new AnswerTextFilter($this->sources);
        $text = '';
        $hasText = false;
        try {
            foreach ($this->chunks as $chunk) {
                $text .= $chunk;
                $hasText = $this->sendText($filter->push($chunk)) || $hasText;
            }
        } catch (AnswerFailedException $exception) {
            $this->fail($exception->getMessage(), $exception->getCode());
            return;
        }
        $hasText = $this->sendText($filter->finish()) || $hasText;
        if (!$hasText) {
            $this->fail('The AI provider sent no text.', 1798280002);
            return;
        }
        $this->send('done', new \stdClass());

        ($this->onAnswered)($text);
    }

    private function fail(string $message, int $code): void
    {
        $this->logger->error('An answer failed: {message} {code}', ['message' => $message, 'code' => $code]);
        $this->send('error', ['refusal' => AnswerRefusal::Failed->value]);
    }

    /**
     * @return bool whether the HTML shows any text
     */
    private function sendText(string $html): bool
    {
        if ($html !== '') {
            $this->send('text', $html);
        }

        return trim($html) !== '';
    }

    private function send(string $event, mixed $data): void
    {
        echo 'event: ' . $event . "\n" . 'data: ' . json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n\n";
        flush();
    }
}
