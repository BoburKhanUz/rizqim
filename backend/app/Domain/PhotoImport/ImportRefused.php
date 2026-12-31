<?php

namespace App\Domain\PhotoImport;

use Illuminate\Http\JsonResponse;
use RuntimeException;

/**
 * What cannot be done with an import of photos now. Answers for itself: the status, a sentence for the person and
 * `data.reason`. Each kind of import says it in its own words.
 *
 * @phpstan-consistent-constructor
 */
abstract class ImportRefused extends RuntimeException
{
    /**
     * @param  array<string, mixed>  $data
     */
    protected function __construct(public readonly string $reason, string $message, public readonly int $status, public readonly array $data = [])
    {
        parent::__construct($message);
    }

    public function render(): JsonResponse
    {
        return response()->json(['success' => false, 'message' => $this->getMessage(), 'data' => ['reason' => $this->reason] + $this->data], $this->status);
    }

    /** Nothing broke: not for the error log */
    public function report(): bool
    {
        return true;
    }

    /** It is applied or discarded */
    abstract public static function closed(): self;

    /** A photo is still being read */
    abstract public static function reading(): self;

    /** An import has at least one photo */
    abstract public static function lastPhoto(): self;

    abstract public static function storeLimit(int $limit): self;

    abstract public static function platformLimit(): self;

    abstract public static function readingLimit(int $limit): self;
}
