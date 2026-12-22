<?php

namespace App\Domain\Fiscal\Ofd\Emulator;

use RuntimeException;

/**
 * Opens what the OFD accepts (spec 5): PKCS#7/CMS attached, DER, without certificates, signed with a certificate the
 * emulator's CA issued. Codes: 2 not a PKCS#7 document, 3 not the required structure, 5 the signature or certificate.
 */
final class SignedDocument
{
    private function __construct(public readonly string $content, public readonly string $terminalId) {}

    /** @throws OfdEmulatorError */
    public static function open(string $der, EmulatorCa $ca): self
    {
        $content = self::structure($der);

        return new self($content, self::verify($der, $content, $ca));
    }

    /** The embedded content, after checking the shape of the ContentInfo. */
    private static function structure(string $der): string
    {
        $outer = Der::elements($der);
        $info = $outer !== null && count($outer) === 1 && $outer[0]['tag'] === Der::SEQUENCE ? Der::elements($outer[0]['value']) : null;
        if ($info === null || count($info) < 1 || $info[0]['tag'] !== 0x06) {
            throw new OfdEmulatorError(2, 'not a DER PKCS#7/CMS document');
        }
        if ($info[0]['value'] !== Der::OID_SIGNED_DATA || ($info[1]['tag'] ?? null) !== 0xA0) {
            throw new OfdEmulatorError(3, 'not signed data');
        }

        $signed = Der::elements(Der::elements($info[1]['value'])[0]['value'] ?? '');
        if ($signed === null || count($signed) < 4 || $signed[2]['tag'] !== Der::SEQUENCE) {
            throw new OfdEmulatorError(3, 'unreadable SignedData');
        }
        foreach (array_slice($signed, 3) as $element) {
            if ($element['tag'] === 0xA0 || $element['tag'] === 0xA1) {
                throw new OfdEmulatorError(3, 'the document must not contain certificates (-nocerts)');
            }
        }
        $signers = $signed[array_key_last($signed)];
        if ($signers['tag'] !== Der::SET || count(Der::elements($signers['value']) ?? []) !== 1) {
            throw new OfdEmulatorError(3, 'exactly one signer is expected');
        }

        $encapsulated = Der::elements($signed[2]['value']) ?? [];
        if (($encapsulated[1]['tag'] ?? null) !== 0xA0) {
            throw new OfdEmulatorError(3, 'the signature is detached (-nodetach)');
        }
        $octets = Der::elements($encapsulated[1]['value'])[0] ?? null;
        if ($octets === null || $octets['tag'] !== 0x04) {
            throw new OfdEmulatorError(3, 'the content must be one DER OCTET STRING');
        }

        return $octets['value'];
    }

    /** The signer's VFM number (CN of the certificate). */
    private static function verify(string $der, string $content, EmulatorCa $ca): string
    {
        $bundle = $ca->issuedBundle();
        if ($bundle === '') {
            throw new OfdEmulatorError(5, 'unknown signer certificate');
        }

        $files = [];
        try {
            foreach (['in', 'bundle', 'out', 'signers'] as $name) {
                $files[$name] = tempnam(sys_get_temp_dir(), 'ofdemu') ?: throw new RuntimeException('Cannot create a temporary file.');
            }
            file_put_contents($files['in'], $der);
            file_put_contents($files['bundle'], $bundle);

            $valid = openssl_cms_verify(
                $files['in'], OPENSSL_CMS_BINARY, $files['signers'], [$ca->certificatePath()], $files['bundle'],
                $files['out'], null, null, OPENSSL_ENCODING_DER,
            );
            while (openssl_error_string() !== false) {
                // drain OpenSSL's error queue: a refused signature is an answer, not this process's error
            }
            if ($valid !== true || file_get_contents($files['out']) !== $content) {
                throw new OfdEmulatorError(5, 'signature check failed, or the certificate is expired or not ours');
            }
            $signer = openssl_x509_parse((string) file_get_contents($files['signers']));
            $terminalId = $signer['subject']['CN'] ?? null;
            if (!is_string($terminalId) || $terminalId === '') {
                throw new OfdEmulatorError(5, 'the signer certificate has no VFM number');
            }

            return $terminalId;
        } finally {
            foreach ($files as $file) {
                @unlink($file);
            }
        }
    }
}
