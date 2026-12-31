<?php

namespace App\Domain\Ai;

use Anthropic\Beta\Messages\BetaMessage;
use Anthropic\Beta\Messages\BetaTextBlock;
use Anthropic\Client;
use Anthropic\Core\Exceptions\AnthropicException;
use Anthropic\Core\Exceptions\APIStatusException;
use Anthropic\Lib\Streaming\MessageAccumulator;
use GuzzleHttp\Client as HttpClient;
use JsonException;
use LogicException;
use Psr\Http\Client\ClientExceptionInterface;

/**
 * One picture and one question to the Claude API (the official PHP library), answered in a fixed JSON shape. No tools, so
 * nothing written on the picture can make it do anything. Key, model and address are one for every feature (config/ai.php);
 * how hard to look, how long to wait and how much to answer are the asker's.
 *
 * Only a whole answer counts: refused, cut short, not in the shape, late or an error is PictureUnanswered. When the model
 * declines a picture for its own policy reasons, the service tries the substitute it names itself (`fallbacks`).
 *
 * The answer is asked for in pieces: a dense page takes minutes, and a connection silent for that long may be cut on its way.
 * What an answer that broke off has cost is known in part: the pieces begin with what was read, and end with what was written.
 */
final class PictureQuestion
{
    /** The beta header of `fallbacks` */
    private const FALLBACK_BETA = 'server-side-fallback-2026-07-01';

    /**
     * @param  float  $seconds  for the answer, both tries together
     * @param  \Closure(): HttpClient  $http
     */
    public function __construct(
        private readonly string $apiKey,
        private readonly string $model,
        private readonly string $effort,
        private readonly string $baseUrl,
        private readonly float $seconds,
        private readonly int $maxTokens,
        private readonly \Closure $http,
    ) {}

    public static function configured(string $effort, float $seconds, int $maxTokens): self
    {
        return new self(
            (string) config('ai.api_key'),
            (string) config('ai.model'),
            $effort,
            (string) config('ai.base_url'),
            $seconds,
            $maxTokens,
            fn () => new HttpClient(['connect_timeout' => (int) config('ai.connect_timeout')]),
        );
    }

    /** What the configuration misses; null: nothing */
    public static function problem(): ?string
    {
        $missing = array_keys(array_filter(['AI_API_KEY' => blank(config('ai.api_key')), 'AI_MODEL' => blank(config('ai.model'))]));

        return $missing === [] ? null : implode(' and ', $missing) . ' not set';
    }

    /**
     * @param  array<string, mixed>  $schema  of the answer (JSON schema: every object closed, every key required)
     *
     * @throws PictureUnanswered
     */
    public function ask(Picture $picture, string $question, array $schema): PictureAnswer
    {
        $sent = $picture->fitted();
        // Tracing off and the address named: nothing of the server's environment changes where a picture goes
        $client = new Client(
            apiKey: $this->apiKey,
            baseUrl: $this->baseUrl,
            requestOptions: ['transporter' => new WithinTime(($this->http)(), $this->seconds), 'maxRetries' => 1, 'maxRetryDelay' => 5.0],
            openTelemetry: false,
        );

        $answer = MessageAccumulator::forBetaMessages();
        try {
            $pieces = $client->beta->messages->createStream(
                maxTokens: $this->maxTokens,
                messages: [['role' => 'user', 'content' => [
                    [
                        'type' => 'image',
                        'source' => ['type' => 'base64', 'mediaType' => 'image/jpeg', 'data' => base64_encode($sent->jpeg)],
                        // Never made smaller unseen: places named in pixels would be off. A model with a smaller limit answers 400
                        'transformations' => ['oversizedImage' => 'error'],
                    ],
                    ['type' => 'text', 'text' => $question],
                ]]],
                model: $this->model,
                fallbacks: 'default',
                outputConfig: ['effort' => $this->effort, 'format' => ['type' => 'json_schema', 'schema' => $schema]],
                betas: [self::FALLBACK_BETA],
            );
            foreach ($pieces as $piece) {
                $answer->accumulate($piece);
            }
        } catch (APIStatusException $e) {
            throw new PictureUnanswered('The Claude API answered ' . ($e->status ?? 'an error') . ' (' . class_basename($e) . '): ' . mb_substr($e->getMessage(), 0, 300), self::begun($answer), $e);
        } catch (JsonException|LogicException $e) {
            throw new PictureUnanswered('The answer broke off', self::begun($answer), $e);
        } catch (AnthropicException|ClientExceptionInterface $e) {
            throw new PictureUnanswered('The Claude API could not be asked: ' . class_basename($e), self::begun($answer), $e);
        }
        $message = $answer->isComplete() ? $answer->message() : null;
        if (!$message instanceof BetaMessage) {
            throw new PictureUnanswered('The answer broke off', self::begun($answer));
        }

        return new PictureAnswer(self::answer($message), $sent->width, $sent->height, self::usage($message));
    }

    /**
     * @return array<array-key, mixed>
     */
    private static function answer(BetaMessage $message): array
    {
        if ($message->stopReason !== 'end_turn') {
            throw new PictureUnanswered('The answer is not whole: ' . ($message->stopReason ?? 'no stop reason'), self::usage($message));
        }
        $text = null;
        foreach ($message->content as $block) {
            // The last one: after a substitute took over, what the first model had begun may stand before it
            $text = $block instanceof BetaTextBlock ? $block->text : $text;
        }
        $answer = $text === null ? null : json_decode($text, true);
        if (!is_array($answer)) {
            throw new PictureUnanswered('The answer is not JSON', self::usage($message));
        }

        return $answer;
    }

    /**
     * What an answer that never came to its end has cost, without the part nobody knows: how much was written.
     *
     * @return array<string, int>
     */
    private static function begun(MessageAccumulator $answer): array
    {
        $message = $answer->wireMessage() === [] ? null : $answer->message();

        return $message instanceof BetaMessage ? array_diff_key(self::usage($message), ['output_tokens' => 0]) : [];
    }

    /**
     * @return array<string, int>
     */
    private static function usage(BetaMessage $message): array
    {
        $usage = $message->usage;

        return array_filter([
            'input_tokens' => $usage->inputTokens,
            'output_tokens' => $usage->outputTokens,
            'cache_creation_input_tokens' => $usage->cacheCreationInputTokens,
            'cache_read_input_tokens' => $usage->cacheReadInputTokens,
        ]);
    }
}
