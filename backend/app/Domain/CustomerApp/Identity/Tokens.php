<?php

namespace App\Domain\CustomerApp\Identity;

/**
 * Phase 9, C0-S1: the one-time tokens and public ids of the customer app's sign-in steps.
 */
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;

final class Tokens
{
    /**
     * 256 random bits, base64url (43 characters): the bearer of a step. Only its SHA-256 is kept.
     */
    public static function secret(): string
    {
        return self::base64url(random_bytes(32));
    }

    /**
     * 16 random bytes, base64url (22 characters): names a thing (a bot request, a notice, a listed account), opens nothing.
     */
    public static function publicId(): string
    {
        return self::base64url(random_bytes(16));
    }

    public static function hash(string $token): string
    {
        return hash('sha256', $token);
    }

    /**
     * The entry of a step as the cache keeps it: its phones encrypted with the application key (who reads the cache
     * learns no number; the steps need the number back, so it is not a hash).
     *
     * @param  array<string, mixed>  $entry
     * @param  list<string>  $fields
     * @return array<string, mixed>
     */
    public static function sealed(array $entry, array $fields = ['phone']): array
    {
        foreach ($fields as $field) {
            if (is_string($entry[$field] ?? null)) {
                $entry[$field] = Crypt::encryptString($entry[$field]);
            }
        }

        return $entry;
    }

    /**
     * The entry read back; null when it is none or cannot be read (the key changed meanwhile): an expired step.
     *
     * @param  list<string>  $fields
     * @return array<string, mixed>|null
     */
    public static function opened(mixed $entry, array $fields = ['phone']): ?array
    {
        if (!is_array($entry)) {
            return null;
        }

        try {
            foreach ($fields as $field) {
                if (is_string($entry[$field] ?? null)) {
                    $entry[$field] = Crypt::decryptString($entry[$field]);
                }
            }
        } catch (DecryptException) {
            return null;
        }

        return $entry;
    }

    private static function base64url(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }
}
