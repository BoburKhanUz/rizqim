<?php

namespace App\Domain\MenuPhoto\Reader;

/**
 * Whoever reads the dishes and prices off one photo of a menu. Sees the picture and the names of our categories, nothing
 * else. What it answers is not trusted: App\Domain\MenuPhoto\Printed\DishList checks and cuts it.
 */
interface MenuReader
{
    /**
     * @param  array<int, string>  $categories  id => name
     *
     * @throws MenuReadingFailed
     */
    public function read(MenuPicture $picture, array $categories): MenuReading;
}
