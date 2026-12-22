<?php

namespace App\Domain\Fiscal\Ofd;

/**
 * The `Code` of an OFD answer (technical instruction v6.5, 6.4). A code this list does not know is treated as
 * retryable (isRetryable()) and as no answer about the receipt's number (OfdMarketplaceGateway: the send stays
 * `uncertain`).
 */
enum OfdErrorCode: int
{
    case ACCEPTED = 0;
    case IO_ERROR = 1;
    case BAD_FORMAT = 2;
    case BAD_STRUCTURE = 3;
    case SERVICE_ERROR = 4;
    case SIGNATURE = 5;
    case JSON_STRUCTURE = 6;
    case FIELD_VALUES = 10;
    case SEND_LATER = 11;
    case NOT_FOUND = 12;
    case EPS_CONNECT = 20;
    case EPS_READ = 21;
    case MXIK = 30;
    case TIME_TOO_OLD = 100;
    case TYPE_NOT_ACCEPTED = 101;

    /**
     * Whether sending the same receipt again can succeed without anybody changing it. Code 5 (signature / certificate)
     * is retryable on purpose: it is the certificate's fault, not the receipt's, and is fixed for all receipts at once.
     */
    public function retryable(): bool
    {
        return match ($this) {
            self::IO_ERROR, self::SERVICE_ERROR, self::SEND_LATER, self::EPS_CONNECT, self::EPS_READ,
            self::SIGNATURE, self::TIME_TOO_OLD => true,
            default => false,
        };
    }

    public static function isRetryable(int $code): bool
    {
        return $code !== 0 && (self::tryFrom($code)?->retryable() ?? true);
    }

    /**
     * As isRetryable(), for a receipt that names another receipt (a refund's RefundInfo, a credit receipt's
     * SaleReceiptInfo): "not found" (12) may only mean the OFD has not finished the named receipt yet, so it is tried
     * again. The caller's attempt limit bounds it: a receipt that is really unknown still ends as failed.
     */
    public static function isRetryableFor(int $code, bool $namesAnotherReceipt): bool
    {
        return self::isRetryable($code) || ($namesAnotherReceipt && $code === self::NOT_FOUND->value);
    }

    /**
     * A fault of our own code or configuration (the PKCS#7 container itself is wrong): worth a critical log line.
     */
    public function isContainerFault(): bool
    {
        return $this === self::BAD_FORMAT || $this === self::BAD_STRUCTURE;
    }

    /**
     * What the code means, for the owner and the RIZQIM team (Uzbek).
     */
    public static function describe(int $code): string
    {
        return match (self::tryFrom($code)) {
            self::ACCEPTED => 'qabul qilindi',
            self::IO_ERROR => "OFD kiritish/chiqarish xatosi, qayta yuboriladi",
            self::BAD_FORMAT => "imzolangan fayl (PKCS#7) formati noto'g'ri",
            self::BAD_STRUCTURE => "imzolangan fayl (PKCS#7) tuzilishi talabga mos emas",
            self::SERVICE_ERROR => 'OFD xizmati xatosi, keyinroq qayta yuboriladi',
            self::SIGNATURE => "imzo tekshiruvidan o'tmadi (sertifikat muddati tugagan yoki yaroqsiz bo'lishi mumkin)",
            self::JSON_STRUCTURE => "chek JSON tuzilishida xato",
            self::FIELD_VALUES => "chek maydonlaridagi qiymatlarda xato",
            self::SEND_LATER => 'OFD keyinroq yuborishni so\'radi',
            self::NOT_FOUND => "yozuv topilmadi (asl chek OFDda yo'q yoki saqlash muddati tugagan)",
            self::EPS_CONNECT => "OFD to'lov tizimi serveriga ulana olmadi",
            self::EPS_READ => "OFD to'lov tizimi serveridan javob o'qiy olmadi",
            self::MXIK => "MXIK kodi noto'g'ri",
            self::TIME_TOO_OLD => 'chek vaqti 24 soatdan eski',
            self::TYPE_NOT_ACCEPTED => 'bu turdagi chek qabul qilinmaydi',
            null => "noma'lum javob kodi",
        };
    }
}
