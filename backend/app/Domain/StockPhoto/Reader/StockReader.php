<?php

namespace App\Domain\StockPhoto\Reader;

use App\Domain\Ai\Picture;
use App\Domain\Ai\PictureAnswer;
use App\Domain\Ai\PictureUnanswered;

/**
 * Whoever reads one photo of a supplier's paper or a list from the market. Sees the picture and the names of the store's
 * ingredients, nothing else: no price, no stock. It copies and never computes; what it answers is not trusted:
 * App\Domain\StockPhoto\Printed\Paper checks and cuts it.
 */
interface StockReader
{
    /**
     * @param  array<int, string>  $ingredients  id => name
     *
     * @throws PictureUnanswered
     */
    public function read(Picture $picture, array $ingredients): PictureAnswer;
}
