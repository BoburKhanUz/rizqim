<?php

namespace Tests\Unit\MenuPhoto;

use App\Domain\Ai\Picture;
use App\Domain\Ai\PictureAnswer;
use App\Domain\Ai\PictureQuestion;
use App\Domain\Ai\PictureUnanswered;
use App\Domain\MenuPhoto\Printed\DishList;
use App\Domain\MenuPhoto\Reader\ClaudeMenuReader;
use App\Domain\MenuPhoto\Reader\FakeMenuReader;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** The request the Claude API gets and what counts as an answer. A pretended HTTP layer: nothing leaves this machine. */
class ClaudeMenuReaderTest extends TestCase
{
    /** @var array<int, array{request: \Psr\Http\Message\RequestInterface, options: array<string, mixed>}> */
    private array $sent = [];

    /**
     * @param  list<Response|\Throwable>  $answers
     * @param  array<int, string>  $categories
     */
    private function read(array $answers, array $categories = [5 => 'Kaboblar', 9 => 'Ichimliklar'], float $seconds = 120, int $width = 60, int $height = 40): PictureAnswer
    {
        $stack = HandlerStack::create(new MockHandler($answers));
        $stack->push(Middleware::history($this->sent));
        ob_start();
        imagejpeg(imagecreatetruecolor($width, $height));
        $picture = new Picture((string) ob_get_clean(), $width, $height);

        return (new ClaudeMenuReader(new PictureQuestion('test-key', 'test-model', 'medium', 'https://reader.test', $seconds, 32000, fn () => new Client(['handler' => $stack]))))->read($picture, $categories);
    }

    /**
     * @param  array<string, mixed>  $more
     */
    private function answer(string $text, string $stop = 'end_turn', array $more = []): Response
    {
        return new Response(200, ['content-type' => 'application/json'], (string) json_encode($more + [
            'id' => 'msg_1', 'type' => 'message', 'role' => 'assistant', 'model' => 'test-model', 'stop_reason' => $stop, 'stop_sequence' => null,
            'content' => [['type' => 'text', 'text' => $text]],
            'usage' => ['input_tokens' => 5600, 'output_tokens' => 1500, 'cache_creation_input_tokens' => 0, 'cache_read_input_tokens' => 0],
        ]));
    }

    private function error(int $status, string $type, array $headers = []): Response
    {
        return new Response($status, $headers + ['content-type' => 'application/json'], (string) json_encode(['type' => 'error', 'error' => ['type' => $type, 'message' => 'no']]));
    }

    public function test_the_request(): void
    {
        $this->read([$this->answer('{"readable":true,"dishes":[]}')]);

        $this->assertCount(1, $this->sent);
        $request = $this->sent[0]['request'];
        $this->assertSame('POST https://reader.test/v1/messages', $request->getMethod() . ' ' . $request->getUri()->withQuery(''));
        $this->assertSame('Bearer test-key', $request->getHeaderLine('authorization'));
        $this->assertSame('server-side-fallback-2026-07-01', $request->getHeaderLine('anthropic-beta'));
        $this->assertGreaterThan(100, $this->sent[0]['options']['timeout']);

        $body = json_decode((string) $request->getBody(), true);
        $this->assertEqualsCanonicalizing(['model', 'max_tokens', 'messages', 'output_config', 'fallbacks'], array_keys($body), 'no tools, no sampling, nothing about who asks');
        $this->assertSame(['test-model', 32000, 'default', 'medium'], [$body['model'], $body['max_tokens'], $body['fallbacks'], $body['output_config']['effort']]);
        $this->assertCount(1, $body['messages']);

        [$picture, $text] = $body['messages'][0]['content'];
        $this->assertSame(['image', 'base64', 'image/jpeg'], [$picture['type'], $picture['source']['type'], $picture['source']['media_type']]);
        $this->assertSame("\xFF\xD8", substr((string) base64_decode($picture['source']['data'], true), 0, 2));
        $this->assertSame(['oversized_image' => 'error'], $picture['transformations']);
        $this->assertSame('text', $text['type']);
        $this->assertStringEndsWith("Categories (id: name):\n5: Kaboblar\n9: Ichimliklar", $text['text']);
        $this->assertCount(2, $body['messages'][0]['content']);

        $this->assertSame('json_schema', $body['output_config']['format']['type']);
        $this->assertStrictSchema($body['output_config']['format']['schema']);
    }

    /**
     * Every object closed and whole, and no keyword the service does not keep.
     *
     * @param  array<string, mixed>  $schema
     */
    private function assertStrictSchema(array $schema): void
    {
        $this->assertSame([], array_diff(array_keys($schema), ['type', 'properties', 'required', 'additionalProperties', 'items', 'enum']));
        if ($schema['type'] === 'object') {
            $this->assertFalse($schema['additionalProperties']);
            $this->assertSame(array_keys($schema['properties']), $schema['required']);
            array_map($this->assertStrictSchema(...), $schema['properties']);
        }
        if ($schema['type'] === 'array') {
            $this->assertStrictSchema($schema['items']);
        }
    }

    /** The fake reader answers in the same shape, so what is tested with it holds for the real one. */
    public function test_the_fake_reader_keeps_the_schema(): void
    {
        foreach ([[900, 1200], [1200, 900], [200, 300]] as [$width, $height]) {
            $answer = (new FakeMenuReader)->read(new Picture('', $width, $height), [5 => 'Kaboblar'])->answer;
            $this->assertFits($answer, ClaudeMenuReader::schema(), 'answer');
        }
    }

    /**
     * @param  array<string, mixed>  $schema
     */
    private function assertFits(mixed $value, array $schema, string $where): void
    {
        $this->assertSame($schema['type'], ['boolean' => 'boolean', 'integer' => 'integer', 'string' => 'string', 'array' => is_array($value) && array_is_list($value) ? 'array' : 'object'][gettype($value)], $where);
        if (isset($schema['enum'])) {
            $this->assertContains($value, $schema['enum'], $where);
        }
        if ($schema['type'] === 'object') {
            $this->assertSame(array_keys($schema['properties']), array_keys($value), $where);
        }
        foreach (is_array($value) ? $value : [] as $key => $part) {
            $this->assertFits($part, $schema['items'] ?? $schema['properties'][$key], "{$where}.{$key}");
        }
    }

    public function test_an_answer(): void
    {
        $dish = ['name' => 'Tovuq', 'heading' => 'KABOBLAR, 1 SIX', 'category_id' => 5, 'box' => ['left' => 6, 'top' => 4, 'right' => 54, 'bottom' => 8],
            'prices' => [['name' => '1 six', 'unit' => 'piece', 'state' => 'clear', 'printed' => '18 000', 'seen' => []]]];
        // A substitute took over: what the first one had begun stands before it
        $reading = $this->read([$this->answer('', more: ['content' => [
            ['type' => 'text', 'text' => 'cut'], ['type' => 'text', 'text' => (string) json_encode(['readable' => true, 'dishes' => [$dish]])],
        ]])]);

        $this->assertSame([60, 40, ['input_tokens' => 5600, 'output_tokens' => 1500]], [$reading->width, $reading->height, $reading->usage]);
        $this->assertSame([['name' => 'Tovuq', 'heading' => 'KABOBLAR, 1 SIX', 'category_id' => 5, 'box' => ['x' => 0.1, 'y' => 0.1, 'w' => 0.8, 'h' => 0.1],
            'variants' => [['name' => '1 six', 'unit' => 'piece', 'price' => 18000, 'reason' => null, 'options' => []]]]], DishList::of($reading, [5 => 'Kaboblar']));
    }

    /** The boxes are in the pixels of the picture sent, not of the one kept. */
    public function test_a_large_picture_is_sent_smaller(): void
    {
        $reading = $this->read([$this->answer('{"readable":true,"dishes":[]}')], width: 1950, height: 2576);
        $body = json_decode((string) $this->sent[0]['request']->getBody(), true);
        $size = getimagesizefromstring((string) base64_decode($body['messages'][0]['content'][0]['source']['data'], true));
        $this->assertSame([$reading->width, $reading->height], array_slice((array) $size, 0, 2));
        $this->assertLessThan(1950, $reading->width);
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function notWhole(): array
    {
        return [
            'refused' => ['', 'refusal'],
            'cut short' => ['{"readable":true,"dishes":[{"name":"Os', 'max_tokens'],
            'cut short, though it reads as whole' => ['{"readable":true,"dishes":[]}', 'max_tokens'],
            'not in the shape' => ['{}', 'schema_enforcement_failed'],
            'out of time there' => ['{}', 'server_timeout'],
            'a stop reason of tomorrow' => ['{}', 'something_new'],
            'not JSON' => ['Here is the menu', 'end_turn'],
            'a bare word' => ['"osh"', 'end_turn'],
        ];
    }

    #[DataProvider('notWhole')]
    public function test_an_answer_that_is_not_whole_does_not_count(string $text, string $stop): void
    {
        try {
            $this->read([$this->answer($text, $stop)]);
            $this->fail('taken for an answer');
        } catch (PictureUnanswered $e) {
            $this->assertSame(['input_tokens' => 5600, 'output_tokens' => 1500], $e->usage, 'the tokens were spent all the same');
            $this->assertStringNotContainsString('Here is', $e->getMessage());
            $this->assertStringNotContainsString('Os', $e->getMessage());
        }
        $this->assertCount(1, $this->sent, 'not asked again: it costs the same and says the same');
    }

    /**
     * @return array<string, array{list<\Closure(self): (Response|\Throwable)>, int}>  what the service does, how often it is asked
     */
    public static function failures(): array
    {
        $down = fn () => new ConnectException('refused', new Request('POST', 'https://reader.test'));

        return [
            'a wrong key' => [[fn (self $t) => $t->error(401, 'authentication_error')], 1],
            'a wrong request' => [[fn (self $t) => $t->error(400, 'invalid_request_error')], 1],
            'overloaded twice' => [[fn (self $t) => $t->error(529, 'overloaded_error'), fn (self $t) => $t->error(529, 'overloaded_error')], 2],
            'not there twice' => [[$down, $down], 2],
            'come back in an hour' => [[fn (self $t) => $t->error(429, 'rate_limit_error', ['retry-after' => '3600'])], 1],
        ];
    }

    /**
     * @param  list<\Closure(self): (Response|\Throwable)>  $answers
     */
    #[DataProvider('failures')]
    public function test_a_service_that_fails(array $answers, int $asked): void
    {
        try {
            $this->read(array_map(fn (\Closure $answer) => $answer($this), $answers));
            $this->fail('no failure');
        } catch (PictureUnanswered $e) {
            $this->assertSame([], $e->usage);
            $this->assertStringNotContainsString('test-key', $e->getMessage());
        }
        $this->assertCount($asked, $this->sent);
    }

    public function test_a_hiccup_is_tried_again(): void
    {
        $this->assertSame(['readable' => false, 'dishes' => []], $this->read([$this->error(529, 'overloaded_error'), $this->answer('{"readable":false,"dishes":[]}')])->answer);
        $this->assertCount(2, $this->sent);
        $this->assertLessThan($this->sent[0]['options']['timeout'], $this->sent[1]['options']['timeout'], 'the second try has only what is left');
    }

    public function test_no_second_try_without_time_for_it(): void
    {
        // 15.2 s in all: a try needs 15, and the pause before the second takes the rest
        $this->expectException(PictureUnanswered::class);
        try {
            $this->read([$this->error(529, 'overloaded_error'), $this->answer('{"readable":true,"dishes":[]}')], seconds: 15.2);
        } finally {
            $this->assertCount(1, $this->sent);
        }
    }
}
