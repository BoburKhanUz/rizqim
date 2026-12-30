<?php

namespace App\Domain\Fiscal;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;

/**
 * A receipt that cannot be made: `reason` is a stable code callers and clients branch on, the message is Uzbek and
 * fit to show to the cashier. Left uncaught in an API request it answers 422 (or `status`) in the standard error shape
 * ({success: false, message, data: {reason, ...context}}).
 */
class FiscalException extends RuntimeException
{
    /** A menu item (or a charge) has no MXIK code while the store sells fiscally ("MXIK'siz sotilmaydi") */
    public const MXIK_MISSING = 'mxik_missing';
    /** The document does not add up or breaks a receipt type's rules (FiscalDocumentValidator) */
    public const INVALID_DOCUMENT = 'invalid_document';
    /** The idempotency key was already used for a different receipt (another type or total) */
    public const IDEMPOTENCY_CONFLICT = 'idempotency_conflict';
    /** A refund's original receipt is missing, another store's, not a sale, not issued, or already refunded */
    public const ORIGINAL_RECEIPT = 'original_receipt_invalid';
    /** FiscalLineBuilder::forCharge with a charge it does not know */
    public const UNKNOWN_CHARGE = 'unknown_charge';

    // The ways out of a refused receipt (config('fiscal.refused_ways_out')); all of them 409 but the last two (422)
    /** An attempt is at the provider with the receipt now, or was since the provider was asked */
    public const RECEIPT_BUSY = 'receipt_busy';
    /** A send was left without an answer and the provider did not say that it does not hold the receipt */
    public const MAY_BE_REGISTERED = 'may_be_registered';
    /** The receipt is registered already */
    public const ALREADY_ISSUED = 'already_issued';
    /** The sale was given back whole: its receipt is never sent */
    public const RECEIPT_WITHDRAWN = 'receipt_withdrawn';
    /** RIZQIM's own marketplace receipt: it has its own rebuild (OfdSaleRebuild) */
    public const PLATFORM_RECEIPT = 'platform_receipt';
    /** A corrected content with another sum, quantity or price */
    public const SALE_CHANGED = 'sale_changed';
    /** The store's tax regime is not what it was at the sale: asked again with the person's yes (`stored`, `current`) */
    public const TAX_REGIME_CHANGED = 'tax_regime_changed';
    /** The same terminal and number are written down for another receipt of the store (`receipt_uuid`) */
    public const RECEIPT_ALREADY_USED = 'receipt_already_used';
    /** The sum on the paper receipt is not the sale's (`expected`) */
    public const AMOUNT_MISMATCH = 'amount_mismatch';
    /** The paper receipt's time is in the future or before the money was taken */
    public const ISSUED_AT_INVALID = 'issued_at_invalid';

    /**
     * @param  array<string, mixed>  $context  extra machine-readable fields for the response (`data`), next to `reason`
     * @param  int  $status  the HTTP status it answers when nobody catches it
     */
    public function __construct(public readonly string $reason, string $message, public readonly array $context = [], public readonly int $status = 422)
    {
        parent::__construct($message);
    }

    public static function missingMxik(string $name, ?int $productId = null): self
    {
        return new self(
            self::MXIK_MISSING,
            "\"{$name}\" uchun MXIK kodi kiritilmagan. Fiskal rejimda MXIK'siz taom yoki xizmat sotilmaydi: menyuda MXIK kodini kiriting.",
            array_filter(['product_id' => $productId, 'name' => $name], fn ($value) => $value !== null),
        );
    }

    public static function chargeWithoutMxik(string $charge, string $name): self
    {
        return new self(
            self::MXIK_MISSING,
            "\"{$name}\" uchun MXIK kodi sozlanmagan. Fiskal sozlamalarda shu xizmat uchun MXIK kodini kiriting.",
            ['charge' => $charge, 'name' => $name],
        );
    }

    public static function invalid(string $message, array $context = []): self
    {
        return new self(self::INVALID_DOCUMENT, $message, $context);
    }

    public static function idempotencyConflict(string $receiptUuid): self
    {
        return new self(
            self::IDEMPOTENCY_CONFLICT,
            "Bu kalit bilan boshqa chek allaqachon ro'yxatdan o'tgan (turi yoki summasi farq qiladi).",
            ['receipt_uuid' => $receiptUuid],
        );
    }

    public static function originalReceipt(string $message): self
    {
        return new self(self::ORIGINAL_RECEIPT, $message);
    }

    /**
     * Wave M3: the original receipt is in a month taken offline (archived after config partitions.tables
     * .fiscal_receipts.online_months): its row, status and earlier refunds are not in the database any more.
     */
    public static function originalArchived(string $month): self
    {
        return new self(
            self::ORIGINAL_RECEIPT,
            "Asl chek {$month} oyida berilgan va arxivga o'tkazilgan: uni tizim orqali qaytarib bo'lmaydi. Qaytarishni fiskal provayder kabinetida yoki buxgalter bilan qo'lda rasmiylashtiring.",
            ['archived_month' => $month],
        );
    }

    /**
     * Wave M3: the idempotency key belongs to a receipt in an archived month; a second receipt is never written under
     * it.
     */
    public static function keyArchived(string $receiptUuid, string $month): self
    {
        return new self(
            self::IDEMPOTENCY_CONFLICT,
            "Bu kalit bilan chek {$month} oyida berilgan va arxivga o'tkazilgan: ikkinchi chek yozilmaydi.",
            ['receipt_uuid' => $receiptUuid, 'archived_month' => $month],
        );
    }

    public static function unknownCharge(string $charge): self
    {
        return new self(self::UNKNOWN_CHARGE, "Noma'lum xizmat turi: {$charge}.", ['charge' => $charge]);
    }

    public static function busy(): self
    {
        return new self(self::RECEIPT_BUSY, "Chek hozir yuborilmoqda. Bir daqiqadan so'ng natijasini ko'ring.", status: 409);
    }

    public static function mayBeRegistered(): self
    {
        return new self(self::MAY_BE_REGISTERED, "Bu chek soliqqa allaqachon ketgan bo'lishi mumkin: provayder javob bermagan.", status: 409);
    }

    public static function alreadyIssued(): self
    {
        return new self(self::ALREADY_ISSUED, "Chek allaqachon ro'yxatdan o'tgan.", status: 409);
    }

    public static function withdrawn(): self
    {
        return new self(self::RECEIPT_WITHDRAWN, "Sotuv puli to'liq qaytarilgan: uning cheki endi yuborilmaydi.", status: 409);
    }

    public static function platformReceipt(): self
    {
        return new self(self::PLATFORM_RECEIPT, "Bu chekni RIZQIM chiqaradi: uni bu yerda o'zgartirib bo'lmaydi.", status: 409);
    }

    public static function saleChanged(): self
    {
        return new self(self::SALE_CHANGED, "Tuzatilgan chekda summa, miqdor yoki narx o'zgargan: faqat soliq ma'lumotlarini tuzatish mumkin.", status: 409);
    }

    public static function taxRegimeChanged(TaxRegime $stored, TaxRegime $current): self
    {
        return new self(
            self::TAX_REGIME_CHANGED,
            "Sotuvdan keyin soliq rejimi o'zgargan ({$stored->label()} → {$current->label()}). Chekni yangi rejimda yuborishni tasdiqlang.",
            ['stored' => $stored->value, 'current' => $current->value],
            409,
        );
    }

    public static function receiptAlreadyUsed(string $receiptUuid): self
    {
        return new self(self::RECEIPT_ALREADY_USED, "Bu kassa va raqamdagi chek boshqa sotuvga yozilgan.", ['receipt_uuid' => $receiptUuid], 409);
    }

    public static function amountMismatch(string $expected): self
    {
        return new self(self::AMOUNT_MISMATCH, "Chek summasi sotuv summasiga ({$expected}) teng bo'lishi kerak.", ['expected' => $expected]);
    }

    public static function issuedAtInvalid(string $message): self
    {
        return new self(self::ISSUED_AT_INVALID, $message);
    }

    /**
     * @return array<string, mixed>
     */
    public function data(): array
    {
        return ['reason' => $this->reason] + $this->context;
    }

    /**
     * Laravel renders the exception with this: `status` for API requests, the default page otherwise.
     */
    public function render(Request $request): ?JsonResponse
    {
        if (!$request->is('api/*') && !$request->expectsJson()) {
            return null;
        }

        return response()->json(['success' => false, 'message' => $this->getMessage(), 'data' => $this->data()], $this->status);
    }
}
