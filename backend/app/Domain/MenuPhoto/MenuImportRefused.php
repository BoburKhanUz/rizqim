<?php

namespace App\Domain\MenuPhoto;

use Illuminate\Http\JsonResponse;
use RuntimeException;

/** What cannot be done with an import now. Answers for itself: the status, a sentence for the person and `data.reason`. */
final class MenuImportRefused extends RuntimeException
{
    /**
     * @param  array<string, mixed>  $data
     */
    private function __construct(public readonly string $reason, string $message, public readonly int $status, public readonly array $data = [])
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
