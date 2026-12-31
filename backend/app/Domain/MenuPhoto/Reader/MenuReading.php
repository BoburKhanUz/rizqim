<?php

namespace App\Domain\MenuPhoto\Reader;

/** What a reader answered about one photo, unchecked. */
final readonly class MenuReading
{
    /**
     * @param  array<array-key, mixed>  $answer  as the reader's schema asks (ClaudeMenuReader::schema)
     * @param  int  $width  of the picture whose pixels the boxes are in
     * @param  array<string, int>  $usage  tokens
     */
    public function __construct(
        public array $answer,
        public int $width,
        public int $height,
        public array $usage = [],
    ) {}
}
