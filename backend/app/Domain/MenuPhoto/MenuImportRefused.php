<?php

namespace App\Domain\MenuPhoto;

use App\Domain\PhotoImport\ImportRefused;

/** What cannot be done with an import of a menu now. */
final class MenuImportRefused extends ImportRefused
{
    public static function closed(): self
    {
        return new self('menu_import_closed', "Bu ro'yxat yopilgan: menyuga qo'shilgan yoki bekor qilingan.", 409);
    }

    public static function reading(): self
    {
        return new self('menu_import_reading', "Rasmlar hali o'qilmoqda. Tugashini kuting yoki o'qilmayotgan rasmni olib tashlang.", 409);
    }

    public static function lastPhoto(): self
    {
        return new self('menu_import_last_photo', "Bu oxirgi rasm. Uni boshqasiga almashtiring yoki hammasini bekor qiling.", 409);
    }

    public static function storeLimit(int $limit): self
    {
        return new self('menu_photo_limit', "Bugun menyu {$limit} marta rasmdan kiritildi. Ertaga yana mumkin, hozir taomlarni bittadan qo'shing.", 429);
    }

    public static function platformLimit(): self
    {
        return new self('menu_photo_limit', "Bugun bu xizmatga so'rov juda ko'p. Ertaga qayta urinib ko'ring, hozir taomlarni bittadan qo'shing.", 429);
    }

    public static function readingLimit(int $limit): self
    {
        return new self('menu_photo_limit', "Bitta ro'yxatda ko'pi bilan {$limit} marta rasm o'qiladi. Qolgan taomlarni bittadan qo'shing.", 429);
    }

    /**
     * @param  list<array{variant_id: int, price: int}>  $prices  what they are now
     */
    public static function priceChanged(array $prices): self
    {
        return new self('price_changed', "Bu orada narx o'zgargan. Hozirgi narxni ko'rib, qayta saqlang.", 409, ['prices' => $prices]);
    }
}
