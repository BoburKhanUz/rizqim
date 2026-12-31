<?php

namespace App\Domain\StockPhoto;

use App\Domain\PhotoImport\ImportRefused;
use Carbon\CarbonImmutable;

/** What cannot be done with an import of a stock receipt now. */
final class StockImportRefused extends ImportRefused
{
    public static function closed(): self
    {
        return new self('stock_import_closed', "Bu ro'yxat yopilgan: omborga kirim qilingan yoki bekor qilingan.", 409);
    }

    /** A colleague's: to look at and to finish, not to throw away */
    public static function notYours(): self
    {
        return new self('stock_import_not_yours', "Bu ro'yxatni boshqa xodim boshlagan, uni faqat o'zi bekor qila oladi.", 403);
    }

    /**
     * The paper is in the stock already, by the photo of somebody else perhaps
     *
     * @param  array{uuid: string, received_at: string, created_by: string|null}  $receipt
     */
    public static function samePaper(array $receipt): self
    {
        $when = CarbonImmutable::parse($receipt['received_at'])->setTimezone('Asia/Tashkent')->format('d.m.Y H:i');
        $who = $receipt['created_by'] === null ? '' : ", {$receipt['created_by']}";

        return new self('same_paper', "Bu qog'oz omborga kirim qilib bo'lingan ({$when}{$who}). Baribir yana kirim qilish kerak bo'lsa, yana bir marta bosing.", 409, ['same_as' => $receipt]);
    }

    public static function reading(): self
    {
        return new self('stock_import_reading', "Rasmlar hali o'qilmoqda. Tugashini kuting yoki o'qilmayotgan rasmni olib tashlang.", 409);
    }

    public static function lastPhoto(): self
    {
        return new self('stock_import_last_photo', "Bu oxirgi rasm. Uni boshqasiga almashtiring yoki hammasini bekor qiling.", 409);
    }

    public static function storeLimit(int $limit): self
    {
        return new self('stock_photo_limit', "Bugun kirim {$limit} marta rasmdan kiritildi. Ertaga yana mumkin, hozir kirimni qo'lda yozing.", 429);
    }

    public static function platformLimit(): self
    {
        return new self('stock_photo_limit', "Bugun bu xizmatga so'rov juda ko'p. Ertaga qayta urinib ko'ring, hozir kirimni qo'lda yozing.", 429);
    }

    public static function readingLimit(int $limit): self
    {
        return new self('stock_photo_limit', "Bitta kirimda ko'pi bilan {$limit} marta rasm o'qiladi. Qolgan masalliqlarni alohida kirim qilib yozing.", 429);
    }

    /**
     * @param  list<array{key: string, ingredient_id: int|null, name: string, current_price?: string, new_price?: string}>  $lines
     */
    public static function priceJump(array $lines): self
    {
        $names = implode(', ', array_unique(array_column($lines, 'name')));

        return new self('price_jump', "{$names}: narx odatdagidan keskin farq qilyapti. Miqdor va summani tekshiring; to'g'ri bo'lsa, yana bir marta bosing.", 409, ['lines' => $lines]);
    }
}
