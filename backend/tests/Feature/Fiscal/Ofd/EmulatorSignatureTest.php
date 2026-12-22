<?php

namespace Tests\Feature\Fiscal\Ofd;

use Tests\Support\OfdTestPki;

/** Codes 2, 3 and 5: what the emulator accepts as a signed document (spec 5). */
class EmulatorSignatureTest extends EmulatorTestCase
{
    public function test_an_attached_der_document_without_certificates_is_accepted(): void
    {
        $answer = $this->send($this->receipt());

        $this->assertSame(0, $answer['Code'], (string) $answer['Message']);
        $this->assertSame($this->pki->signer()['terminal_id'], $answer['TerminalID']);
        $this->assertMatchesRegularExpression('/^EM\d{12}$/', (string) $answer['TerminalID']);
    }

    public function test_what_is_not_a_der_pkcs7_document_gets_code_2(): void
    {
        $der = $this->pki->sign($this->receipt());

        foreach (['', 'hello', json_encode($this->receipt()), substr($der, 0, -10), $der . "\0",
            "-----BEGIN CMS-----\n" . base64_encode($der) . "\n-----END CMS-----\n", "\x30\x80\x00\x00", "\x30\x03\x02\x01\x01"] as $body) {
            $this->assertSame(2, $this->emulator->receipt((string) $body)['Code'], bin2hex(substr((string) $body, 0, 20)));
        }
    }

    public function test_detached_or_certificate_carrying_documents_get_code_3(): void
    {
        $json = (string) json_encode($this->receipt());

        $withCertificate = $this->pki->sign($json, flags: OPENSSL_CMS_BINARY);
        $detached = $this->pki->sign($json, flags: OPENSSL_CMS_BINARY | OPENSSL_CMS_NOCERTS | OPENSSL_CMS_DETACHED);

        $this->assertSame(3, $this->emulator->receipt($withCertificate)['Code']);
        $this->assertSame(3, $this->emulator->receipt($detached)['Code']);
    }

    public function test_tampered_content_or_signature_gets_code_5(): void
    {
        $der = $this->pki->sign($this->receipt());

        $content = str_replace('"ReceivedCard":4000000', '"ReceivedCard":4000001', $der);
        $this->assertNotSame($der, $content);
        $signature = $der;
        $signature[strlen($signature) - 1] = chr(ord($signature[strlen($signature) - 1]) ^ 1);

        $this->assertSame(5, $this->emulator->receipt($content)['Code']);
        $this->assertSame(5, $this->emulator->receipt($signature)['Code']);
        $this->assertNull($this->emulator->accepted($this->pki->signer()['terminal_id'], 1));
    }

    public function test_a_signer_from_another_ca_or_an_expired_certificate_gets_code_5(): void
    {
        $this->pki->signer();
        $foreign = OfdTestPki::foreign()->issue();
        $expired = $this->pki->issue(notBefore: new \DateTimeImmutable('-2 years'), notAfter: new \DateTimeImmutable('-1 day'));

        foreach ([$foreign, $expired] as $signer) {
            $answer = $this->emulator->receipt($this->pki->sign($this->receipt(), $signer));
            $this->assertSame(5, $answer['Code']);
        }
    }

    public function test_each_certificate_answers_with_its_own_vfm_number(): void
    {
        $other = $this->pki->issue('EM999999999999');

        $this->assertSame($this->pki->signer()['terminal_id'], $this->send($this->receipt())['TerminalID']);
        $answer = $this->emulator->receipt($this->pki->sign($this->receipt(), $other));

        $this->assertSame([0, 'EM999999999999'], [$answer['Code'], $answer['TerminalID']]);
    }
}
