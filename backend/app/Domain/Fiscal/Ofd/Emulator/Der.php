<?php

namespace App\Domain\Fiscal\Ofd\Emulator;

/**
 * The little ASN.1 DER the emulator needs: reading the structure of a CMS document (and the CA's subject), and writing
 * a certificate. PHP's openssl_csr_sign keeps the request's subject, while the OFD issues CN = VFM number.
 */
final class Der
{
    public const SEQUENCE = 0x30;

    public const SET = 0x31;

    public const OID_SIGNED_DATA = "\x2A\x86\x48\x86\xF7\x0D\x01\x07\x02";

    /**
     * The elements the bytes consist of, one level deep; null when they are not well-formed DER.
     *
     * @return list<array{tag: int, value: string, raw: string}>|null
     */
    public static function elements(string $bytes): ?array
    {
        $elements = [];
        $offset = 0;
        $size = strlen($bytes);

        while ($offset < $size) {
            if ($size - $offset < 2) {
                return null;
            }
            $tag = ord($bytes[$offset]);
            $length = ord($bytes[$offset + 1]);
            $header = 2;
            if ($length >= 0x80) {
                // 0x80 is BER's indefinite length, not DER
                $count = $length & 0x7F;
                if ($count === 0 || $count > 4 || $size - $offset < 2 + $count) {
                    return null;
                }
                $length = 0;
                for ($i = 0; $i < $count; $i++) {
                    $length = ($length << 8) | ord($bytes[$offset + 2 + $i]);
                }
                $header += $count;
            }
            if ($length > $size - $offset - $header) {
                return null;
            }
            $elements[] = [
                'tag' => $tag,
                'value' => substr($bytes, $offset + $header, $length),
                'raw' => substr($bytes, $offset, $header + $length),
            ];
            $offset += $header + $length;
        }

        return $elements;
    }

    public static function encode(int $tag, string $value): string
    {
        $length = strlen($value);
        if ($length < 0x80) {
            return chr($tag) . chr($length) . $value;
        }
        $bytes = ltrim(pack('N', $length), "\0");

        return chr($tag) . chr(0x80 | strlen($bytes)) . $bytes . $value;
    }

    public static function sequence(string ...$parts): string
    {
        return self::encode(self::SEQUENCE, implode('', $parts));
    }

    /** A non-negative INTEGER from its big-endian bytes. */
    public static function integer(string $bytes): string
    {
        $bytes = ltrim($bytes, "\0");
        if ($bytes === '' || ord($bytes[0]) >= 0x80) {
            $bytes = "\0" . $bytes;
        }

        return self::encode(0x02, $bytes);
    }

    public static function pemToDer(string $pem): string
    {
        return (string) base64_decode((string) preg_replace('/-----[^-]+-----|\s+/', '', $pem), true);
    }

    public static function derToPem(string $der, string $label): string
    {
        return "-----BEGIN {$label}-----\n" . chunk_split(base64_encode($der), 64, "\n") . "-----END {$label}-----\n";
    }
}
