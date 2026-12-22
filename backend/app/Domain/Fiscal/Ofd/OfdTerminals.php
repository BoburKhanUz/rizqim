<?php

namespace App\Domain\Fiscal\Ofd;

use App\Domain\Fiscal\Ofd\Emulator\EmulatorCa;
use App\Models\FiscalReceipt;
use App\Models\OfdMarketplaceReceipt;
use App\Models\OfdTerminal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use RuntimeException;

/**
 * The virtual fiscal modules (VFM) of RIZQIM's marketplace receipts (ofd_terminals): which one is active, the next
 * ReceiptSeq, installing a certificate the OFD issued and switching to it.
 *
 * One VFM is active per environment. A new VFM starts its numbers at 1 (technical instruction 4.2.6). Numbers are
 * handed out under the terminal row's lock together with the journal row that takes them, with the query builder
 * only (no RETURNING, no raw write), so a number is never given twice and never lost silently.
 */
class OfdTerminals
{
    public function __construct(private readonly OfdSigner $signer) {}

    /**
     * The active VFM of $environment (the configured one by default), or null.
     */
    public function active(?string $environment = null): ?OfdTerminal
    {
        return OfdTerminal::where('environment', $environment ?? OfdMarketplace::environment())
            ->where('status', OfdTerminal::ACTIVE)
            ->first();
    }

    /**
     * Whether receipts can be issued right now: an active VFM of the configured environment whose certificate is valid.
     */
    public function ready(): bool
    {
        return $this->active()?->isValidAt() ?? false;
    }

    /**
     * Takes the next ReceiptSeq of $terminal and writes the journal row that holds it, in one short transaction:
     * the terminal row is locked, its counter moved, the row inserted. $row gets the number and returns the journal
     * columns that depend on it (request_json, receipt_time, kind, is_refund, cash, card, vat).
     *
     * @param  \Closure(int): array<string, mixed>  $row
     *
     * @throws RuntimeException when the terminal is no longer active or its numbers are used up
     */
    public function allocate(OfdTerminal $terminal, FiscalReceipt $receipt, \Closure $row): OfdMarketplaceReceipt
    {
        return DB::transaction(function () use ($terminal, $receipt, $row) {
            $locked = OfdTerminal::whereKey($terminal->id)->lockForUpdate()->first();
            if ($locked === null || !$locked->isActive()) {
                throw new RuntimeException("VFM {$terminal->terminal_id} endi faol emas.");
            }
            $seq = (int) $locked->last_receipt_seq + 1;
            if ($seq > OfdMarketplace::MAX_RECEIPT_SEQ) {
                throw new RuntimeException("VFM {$terminal->terminal_id} chek raqamlari tugadi: yangi sertifikat kerak.");
            }

            OfdTerminal::whereKey($locked->id)->update(['last_receipt_seq' => $seq, 'updated_at' => now()]);

            return OfdMarketplaceReceipt::create($row($seq) + [
                'store_id' => (int) $receipt->store_id,
                'fiscal_receipt_uuid' => $receipt->uuid,
                'terminal_id' => $locked->terminal_id,
                'receipt_seq' => $seq,
                'status' => OfdMarketplaceReceipt::ALLOCATED,
            ]);
        });
    }

    /**
     * Stores a certificate the OFD issued as a `standby` VFM: the certificate must be valid X.509, belong to the key
     * file $keyName and carry the VFM number in its CN.
     *
     * @throws InvalidArgumentException with an Uzbek text saying what is wrong
     */
    public function install(string $certificatePem, string $environment, string $keyName): OfdTerminal
    {
        if (!in_array($environment, OfdMarketplace::ENVIRONMENTS, true)) {
            throw new InvalidArgumentException("Muhit noto'g'ri: " . implode(' | ', OfdMarketplace::ENVIRONMENTS) . ' dan biri bo\'lsin.');
        }

        $details = self::describe($certificatePem);
        // A certificate of the emulator's own authority means nothing to the tax service: never a production VFM
        if ($environment === OfdMarketplace::ENV_PRODUCTION && ($details['issuer_cn'] === EmulatorCa::COMMON_NAME || self::isEmulatorTerminal($details['terminal_id']))) {
            throw new InvalidArgumentException("VFM {$details['terminal_id']} sertifikatini OFD emulyatori bergan: uni production muhitiga o'rnatib bo'lmaydi (--ofd-env=emulator).");
        }
        if (!$this->signer->keyMatches($details['pem'], $keyName)) {
            throw new InvalidArgumentException("Sertifikat {$keyName}" . OfdSigner::KEY_EXTENSION . " kalitiga mos emas yoki kalit fayli o'qilmadi (" . OfdMarketplace::keyDir() . ').');
        }
        if (OfdTerminal::where('terminal_id', $details['terminal_id'])->orWhere('fingerprint', $details['fingerprint'])->exists()) {
            throw new InvalidArgumentException("VFM {$details['terminal_id']} (yoki shu sertifikat) allaqachon o'rnatilgan.");
        }

        return OfdTerminal::create([
            'environment' => $environment,
            'terminal_id' => $details['terminal_id'],
            'certificate_pem' => $details['pem'],
            'fingerprint' => $details['fingerprint'],
            'key_name' => $keyName,
            'not_before' => $details['not_before'],
            'not_after' => $details['not_after'],
            'last_receipt_seq' => 0,
            'status' => OfdTerminal::STANDBY,
        ]);
    }

    /**
     * Makes the standby VFM $terminalId the active one of its environment, in one transaction: the VFM active until
     * now is retired, the new one starts with ReceiptSeq 1. A receipt that took a number on the retired VFM and was
     * never accepted takes a new number on this one at its next attempt, unless its last send got no answer: that one
     * is finished on the retired VFM (OfdMarketplaceGateway, openReceipts()).
     *
     * @throws InvalidArgumentException with an Uzbek text saying what is wrong
     */
    public function activate(string $terminalId): OfdTerminal
    {
        return DB::transaction(function () use ($terminalId) {
            $terminal = OfdTerminal::where('terminal_id', $terminalId)->lockForUpdate()->first();
            if ($terminal === null) {
                throw new InvalidArgumentException("VFM {$terminalId} topilmadi: avval ofd:cert:install.");
            }
            if ($terminal->status === OfdTerminal::ACTIVE) {
                return $terminal;
            }
            if ($terminal->status !== OfdTerminal::STANDBY) {
                throw new InvalidArgumentException("VFM {$terminalId} iste'moldan chiqarilgan: uni qayta faollashtirib bo'lmaydi.");
            }
            if (!$terminal->isValidAt()) {
                throw new InvalidArgumentException("VFM {$terminalId} sertifikati hozir amal qilmaydi ({$terminal->not_before->toDateString()} — {$terminal->not_after->toDateString()}).");
            }
            if (!$this->signer->keyMatches($terminal->certificate_pem, $terminal->key_name)) {
                throw new InvalidArgumentException("VFM {$terminalId} kaliti ({$terminal->key_name}" . OfdSigner::KEY_EXTENSION . ") o'qilmadi yoki sertifikatga mos emas.");
            }

            $now = now();
            OfdTerminal::where('environment', $terminal->environment)->where('status', OfdTerminal::ACTIVE)->lockForUpdate()->get()
                ->each(fn (OfdTerminal $old) => $old->forceFill(['status' => OfdTerminal::RETIRED, 'retired_at' => $now])->save());
            $terminal->forceFill(['status' => OfdTerminal::ACTIVE, 'activated_at' => $now, 'last_receipt_seq' => 0, 'signature_rejected_at' => null])->save();

            return $terminal;
        });
    }

    /**
     * The VFM numbers the emulator's authority hands out (EmulatorCa): never a production VFM, never a fiscal receipt.
     */
    public static function isEmulatorTerminal(string $terminalId): bool
    {
        return str_starts_with(strtoupper($terminalId), EmulatorCa::TERMINAL_PREFIX);
    }

    /**
     * The receipts that hold a number of $terminal and are not accepted yet: all of them (`open`), and those whose
     * last send got no answer (`uncertain`: the OFD may hold them; they are finished on this VFM even after it is
     * retired, while its certificate is valid). For the warning of ofd:cert:activate.
     *
     * @return array{open: int, uncertain: int}
     */
    public function openReceipts(OfdTerminal $terminal): array
    {
        $open = OfdMarketplaceReceipt::where('terminal_id', $terminal->terminal_id)->where('status', OfdMarketplaceReceipt::ALLOCATED);
        // Also a number refused after an unanswered send (may_be_registered): it too is only ever finished here
        $doubtful = OfdMarketplaceReceipt::where('terminal_id', $terminal->terminal_id)
            ->whereIn('status', [OfdMarketplaceReceipt::ALLOCATED, OfdMarketplaceReceipt::REJECTED])
            ->where(fn ($query) => $query->where('uncertain', true)->orWhere('may_be_registered', true));

        return ['open' => (clone $open)->count(), 'uncertain' => $doubtful->count()];
    }

    /**
     * The OFD refused this VFM's signature (code 5): remembered on the row for the certificate alert.
     */
    public function flagSignatureRejected(OfdTerminal $terminal): void
    {
        OfdTerminal::whereKey($terminal->id)->whereNull('signature_rejected_at')->update(['signature_rejected_at' => now(), 'updated_at' => now()]);
    }

    /**
     * A receipt was accepted: the signature is fine again.
     */
    public function clearSignatureRejected(OfdTerminal $terminal): void
    {
        if ($terminal->signature_rejected_at !== null) {
            OfdTerminal::whereKey($terminal->id)->update(['signature_rejected_at' => null, 'updated_at' => now()]);
            $terminal->signature_rejected_at = null;
            $terminal->syncOriginalAttribute('signature_rejected_at');
        }
    }

    /**
     * What a certificate says: the VFM number (its CN), the user id (UID), its validity and fingerprint.
     *
     * @return array{pem: string, terminal_id: string, uid: string|null, not_before: CarbonImmutable, not_after: CarbonImmutable, fingerprint: string, issuer_cn: string|null}
     *
     * @throws InvalidArgumentException when it is not a usable certificate
     */
    public static function describe(string $certificatePem): array
    {
        $certificate = @openssl_x509_read($certificatePem);
        $parsed = $certificate !== false ? openssl_x509_parse($certificate) : false;
        while (openssl_error_string() !== false) {
        }
        if ($certificate === false || $parsed === false || !openssl_x509_export($certificate, $pem)) {
            throw new InvalidArgumentException("Fayl X.509 sertifikat (PEM) emas.");
        }

        $subject = (array) ($parsed['subject'] ?? []);
        $cn = $subject['CN'] ?? null;
        $cn = is_array($cn) ? reset($cn) : $cn;
        $terminalId = is_string($cn) ? trim($cn) : '';
        if (preg_match('/^[A-Za-z0-9]{1,32}$/', $terminalId) !== 1) {
            throw new InvalidArgumentException("Sertifikatning CN maydonida VFM raqami yo'q (CN: \"{$terminalId}\").");
        }
        $uid = $subject['UID'] ?? null;
        $uid = is_array($uid) ? reset($uid) : $uid;
        $issuer = ((array) ($parsed['issuer'] ?? []))['CN'] ?? null;
        $issuer = is_array($issuer) ? reset($issuer) : $issuer;

        return [
            'pem' => $pem,
            'terminal_id' => $terminalId,
            'uid' => is_string($uid) && $uid !== '' ? $uid : null,
            'not_before' => CarbonImmutable::createFromTimestampUTC((int) $parsed['validFrom_time_t']),
            'not_after' => CarbonImmutable::createFromTimestampUTC((int) $parsed['validTo_time_t']),
            'fingerprint' => (string) openssl_x509_fingerprint($certificate, 'sha256'),
            'issuer_cn' => is_string($issuer) && $issuer !== '' ? $issuer : null,
        ];
    }
}
