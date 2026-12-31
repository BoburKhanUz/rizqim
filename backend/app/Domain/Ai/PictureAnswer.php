<?php

namespace App\Domain\Ai;

/** What was answered about one picture, unchecked. */
final readonly class PictureAnswer
{
    /**
     * @param  array<array-key, mixed>  $answer  in the shape that was asked for
     * @param  int  $width  of the picture as it was seen: places named in pixels are in this one
     * @param  array<string, int>  $usage  tokens
     */
    public function __construct(
        public array $answer,
        public int $width,
        public int $height,
        public array $usage = [],
    ) {}
}
