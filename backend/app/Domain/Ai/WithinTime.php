<?php

namespace App\Domain\Ai;

use GuzzleHttp\Client;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\TransferException;
use GuzzleHttp\Psr7\Utils;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;

/**
 * The HTTP client of one reading: every try gets only what is left of the reading's time, so a second one never outlives
 * the job. A service that asks to be left alone for long is not asked again. An answer that comes in pieces and breaks off,
 * because the time is over or the line went dead, is handed on as far as it came: it is paid for, and says how much.
 */
final class WithinTime implements ClientInterface
{
    /** Seconds without which another try is pointless */
    private const LEAST = 15;

    /** The longest pause before another try */
    private const LONGEST_PAUSE = 10;

    private readonly float $until;

    public function __construct(private readonly Client $http, float $seconds)
    {
        $this->until = microtime(true) + $seconds;
    }

    public function sendRequest(RequestInterface $request): ResponseInterface
    {
        $left = $this->until - microtime(true);
        if ($left < self::LEAST) {
            throw new ConnectException('No time left for another try.', $request);
        }
        $came = Utils::streamFor(Utils::tryFopen('php://temp', 'w+'));
        $begun = null;
        try {
            // Without Guzzle's `stream`: then the limit is on the whole answer, not on its beginning
            $response = $this->http->send($request, [
                'timeout' => $left, 'http_errors' => false, 'allow_redirects' => false, 'sink' => $came,
                'on_headers' => function (mixed $head) use (&$begun): void {
                    $begun = $head instanceof ResponseInterface ? $head : null;
                },
            ]);
        } catch (TransferException $e) {
            if ($begun?->getStatusCode() !== 200 || !$came->isReadable() || (int) $came->getSize() === 0) {
                throw $e;
            }
            $response = $begun;
        }
        $came->rewind();
        $response = $response->withBody($came);

        $asked = $response->hasHeader('retry-after') || $response->hasHeader('retry-after-ms');
        $pause = $response->hasHeader('retry-after-ms') ? (float) $response->getHeaderLine('retry-after-ms') / 1000 : (float) $response->getHeaderLine('retry-after');

        // A date instead of seconds reads as 0: not asked again either
        return $asked && ($pause <= 0 || $pause > self::LONGEST_PAUSE) ? $response->withHeader('x-should-retry', 'false') : $response;
    }
}
