<?php

namespace App\Domain\Fiscal;

use App\Domain\Fiscal\Gateways\FiscalGatewayException;
use App\Domain\Fiscal\Gateways\FiscalGatewayManager;
use App\Domain\Fiscal\Gateways\FiscalProviderResponse;
use App\Domain\Fiscal\Gateways\FiscalStatusQuery;
use App\Domain\Pos\Billing\CoveredOrders;
use App\Events\Broadcast\FiscalReceiptUpdatedBroadcast;
use App\Models\FiscalManualMark;
use App\Models\FiscalReceipt;
use App\Models\FiscalReceiptRevision;
use App\Models\OrderBill;
use App\Models\PosRefund;
use App\Models\Store;
use App\Models\User;
use App\Support\Money;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * FiscalIssuer on top of the fiscal_receipts table and the store's FiscalGateway (P3-11).
 *
 * issue(): validates the document, returns the receipt already stored under (store, idempotency key) if there is
 * one, else writes the receipt as `pending` and then asks the driver. The provider is asked only once the caller's
 * transaction (if any) has committed, so a sale that rolls back is never registered; inside a transaction the
 * returned result is therefore `pending` (read the receipt again after the commit). A provider that is unreachable
 * leaves the receipt `pending`: RetryFiscalReceipt tries again with backoff, and the fiscal:retry-pending sweeper
 * picks up whatever a lost job or a dead worker left behind. A provider that refuses the receipt, or retries that
 * run out (config fiscal.retry.max_attempts), make it `failed`; the owner can retry it by hand (retryNow), and the
 * POS asks again for it with reissue() (review P3-35).
 *
 * What is known of a receipt that was not registered is written with every attempt: `failure_kind` (FiscalFailureKind)
 * and `may_be_registered`, true from the write that counts a send until that send is answered, and for good once one
 * was not. On it stand the ways out of a refused receipt (config('fiscal.refused_ways_out'), which decides who may call
 * them; they check nothing of the flag): resend() with corrected lines, withdraw(), recordManual(). None of them
 * trusts silence: a receipt that the provider may hold is only changed or dropped on the provider's own word that it
 * is not there (askProvider), given after its last attempt.
 */
class FiscalService implements FiscalIssuer
{
    /** fiscal_receipts.provider of a receipt made on another device and marked by hand (driver `external`) */
    public const MANUAL_PROVIDER = 'manual';

    /** Why the refund of a sale marked by hand is not sent, and what to do about it */
    private const SALE_MADE_ELSEWHERE = "Sotuv cheki boshqa kassada chiqarilgan: qaytarish chekini ham o'sha kassada chiqaring va shu yerda qo'lda belgilang.";

    /** How far the other device's clock may be from ours */
    private const CLOCK_LEEWAY_MINUTES = 5;

    public function __construct(
        private readonly FiscalGatewayManager $gateways,
        private readonly FiscalDocumentValidator $validator,
    ) {}

    public function issue(FiscalDocument $document): FiscalIssueResult
    {
        return $this->issueThrough($document, null);
    }

    /**
     * Wave F: issue() through a driver the caller names instead of the store's own (POS) driver: a receipt the
     * platform issues itself (config('fiscal.platform_drivers'): `ofd_marketplace`, RIZQIM's marketplace receipt of an
     * online order) must never take the store's till driver. Everything else is issue(): the key registry, the lock,
     * the validation, the lease, the retries. A receipt already stored under the key is returned as it is (its driver
     * is not changed).
     *
     * @throws \InvalidArgumentException when no such driver is configured
     */
    public function issueWith(FiscalDocument $document, string $driver): FiscalIssueResult
    {
        if (!$this->gateways->has($driver)) {
            throw new \InvalidArgumentException("Unknown fiscal driver [{$driver}].");
        }

        return $this->issueThrough($document, $driver);
    }

    private function issueThrough(FiscalDocument $document, ?string $driver): FiscalIssueResult
    {
        $store = $this->store($document);

        $existing = $this->existing($document);
        if ($existing !== null) {
            return $this->repeat($existing, $document);
        }

        $original = $this->original($document);

        // Validated under the lock (M3): two refunds of one sale are checked one after the other
        $receipt = $this->create($document, $store, $original, [
            // P6-16: a smart kassa's receipts go through the provider's virtual kassa bound to it (once it is the store's)
            'driver' => $driver ?? FiscalSettings::of($store)->driverFor($document->deviceId !== null ? \App\Models\Device::find($document->deviceId) : null, $store),
            'status' => FiscalReceiptStatus::PENDING,
            'next_attempt_at' => now(),
            // Wave F: a receipt RIZQIM sends to the OFD emulator or the OFD's test server has no legal force, and says
            // so from the moment it is written (pending and failed too): it is never shown or sent to a customer,
            // whatever the environment is switched to later. The gateway's answer decides for a production receipt
        ] + ($driver === \App\Domain\Fiscal\Ofd\OfdMarketplace::DRIVER && !\App\Domain\Fiscal\Ofd\OfdMarketplace::isFiscal(\App\Domain\Fiscal\Ofd\OfdMarketplace::environment()) ? ['non_fiscal' => true] : []),
            fn () => $this->validator->validate($document, $store, $original));
        if (!$receipt->wasRecentlyCreated) {
            return $this->repeat($receipt, $document);
        }

        $id = (int) $receipt->id;
        DB::afterCommit(fn () => $this->attempt($id));

        return ($receipt->fresh() ?? $receipt)->toResult();
    }

    public function recordExternal(FiscalDocument $document, string $provider, array $providerData): FiscalIssueResult
    {
        $store = $this->store($document);
        $provider = mb_substr(trim($provider), 0, 32);
        if ($provider === '' || trim($document->idempotencyKey) === '') {
            throw FiscalException::invalid("Tashqi chek uchun chek xizmati nomi va chek kaliti kerak.");
        }

        $data = $this->externalFields($providerData);
        $existing = $this->existing($document);
        if ($existing !== null) {
            return $this->recordedAgain($existing, $data, $providerData);
        }

        // The provider has registered this receipt already: it is stored whatever its shape, a problem only noted
        $original = $this->original($document, lenient: true);
        $warning = null;
        try {
            $this->validator->validate($document, $store, $original);
        } catch (FiscalException $e) {
            $warning = $e->getMessage();
            Log::warning('External fiscal receipt recorded despite a document problem', ['store_id' => $store->id, 'provider' => $provider, 'problem' => $warning]);
        }

        $receipt = $this->create($document, $store, $original, [
            'driver' => 'external',
            'provider' => $provider,
            'status' => FiscalReceiptStatus::ISSUED,
            'fiscal_sign' => $data['fiscal_sign'],
            'receipt_number' => $data['receipt_number'],
            'qr_url' => $data['qr_url'],
            'terminal_id' => $data['terminal_id'],
            'provider_payload' => $providerData,
            'error' => $warning,
            'issued_at' => now(),
        ]);
        if (!$receipt->wasRecentlyCreated) {
            // Written meanwhile by a concurrent request with the same key
            return $this->recordedAgain($receipt, $data, $providerData);
        }

        return $receipt->toResult();
    }

    /**
     * A receipt that was made on another device, written down by a person: ours (the one stored under the document's
     * key, or a new one when none was ever written) becomes `issued` with driver `external` and provider `manual`, and
     * is never sent. The listeners of fiscal.receipt_updated then pay the bill and close the order, as after any
     * registration.
     *
     * The provider is asked first when our receipt was ever sent: one it holds is recorded as ours and the mark is
     * refused (`already_issued`). When it may hold it and gave no word, the person must say yes to that
     * (ManualReceiptMark::$mayBeRegisteredConfirmed; else `may_be_registered`). Never call it inside a transaction.
     *
     * The same mark again returns the receipt. A stored receipt keeps its lines; a new one takes the document's, whatever
     * problem they have (a missing MXIK is why it could not be sent).
     *
     * @param  (\Closure(FiscalReceipt, bool): void)|null  $within  run in the transaction that writes it: the caller's audit
     *                                                             line and idempotency key; false: it was marked before
     *
     * @throws FiscalException 409 already_issued, receipt_withdrawn, receipt_busy, may_be_registered, receipt_already_used,
     *                         platform_receipt; 422 amount_mismatch, issued_at_invalid, invalid_document, idempotency_conflict
     */
    public function recordManual(FiscalDocument $document, ManualReceiptMark $mark, ?\Closure $within = null): FiscalReceipt
    {
        $store = $this->store($document);
        $this->checkMark($document, $mark);

        $existing = $this->existing($document);
        $word = $existing !== null ? $this->askProvider($existing) : null;

        return DB::transaction(function () use ($document, $store, $mark, $within, $existing, $word) {
            if ($existing === null) {
                $receipt = $this->create($document, $store, $this->original($document, lenient: true), self::manualAttributes($mark, null));
                if (!$receipt->wasRecentlyCreated) {
                    // Written, and perhaps sent, by a request of this very moment
                    throw FiscalException::busy();
                }
                $this->writeMark($receipt, $mark, null, false);
                FiscalReceiptUpdatedBroadcast::dispatch($receipt);
                $recorded = true;
            } else {
                $receipt = $existing;
                $recorded = $this->settle($receipt, function (FiscalReceipt $row) use ($document, $mark, $word): ?array {
                    if ($row->type !== $document->type || !$document->total->equals($row->total)) {
                        throw FiscalException::idempotencyConflict($row->uuid);
                    }
                    $earlier = $row->manualMark;
                    if ($row->status === FiscalReceiptStatus::ISSUED && $earlier !== null && $earlier->terminal === $mark->terminal && $earlier->number === $mark->number) {
                        return null;
                    }
                    $doubt = $this->mayStillBeThere($row, $word);
                    if ($doubt && !$mark->mayBeRegisteredConfirmed) {
                        throw FiscalException::mayBeRegistered();
                    }
                    $this->writeMark($row, $mark, $row, $doubt);

                    return self::manualAttributes($mark, $row);
                });
            }
            if ($within !== null) {
                $within($receipt, $recorded);
            }

            return $receipt;
        });
    }

    /**
     * The refund of a sale that was marked by hand (recordManual), written down as `failed` and never sent: our provider
     * does not know that sale. It is there to be marked too once it was made on the other device, so whatever its lines
     * lack (a missing MXIK) is no reason to refuse it. One already stored under the key is returned as it is.
     *
     * @throws FiscalException 422 original_receipt_invalid
     */
    public function recordForHand(FiscalDocument $document): FiscalIssueResult
    {
        $store = $this->store($document);
        $original = $this->original($document);
        if ($document->type !== FiscalReceiptType::REFUND || $original?->markedByHand() !== true) {
            throw FiscalException::originalReceipt("Asl sotuv cheki qo'lda belgilanmagan.");
        }

        $receipt = $this->create($document, $store, $original, [
            'driver' => FiscalSettings::of($store)->driverFor($document->deviceId !== null ? \App\Models\Device::find($document->deviceId) : null, $store),
            'status' => FiscalReceiptStatus::FAILED,
            'failure_kind' => FiscalFailureKind::INTERNAL,
            'error' => self::SALE_MADE_ELSEWHERE,
        ]);
        if ($receipt->wasRecentlyCreated) {
            FiscalReceiptUpdatedBroadcast::dispatch($receipt);
        }

        return $receipt->toResult();
    }

    /**
     * @param  array{fiscal_sign: string|null, receipt_number: string|null, qr_url: string|null, terminal_id: string|null}  $data
     * @param  array<string, mixed>  $providerData
     */
    private function recordedAgain(FiscalReceipt $existing, array $data, array $providerData): FiscalIssueResult
    {
        if ($existing->status !== FiscalReceiptStatus::ISSUED) {
            $this->markIssued($existing, new FiscalProviderResponse(
                fiscalSign: $data['fiscal_sign'], receiptNumber: $data['receipt_number'], qrUrl: $data['qr_url'],
                terminalId: $data['terminal_id'], payload: $providerData,
            ));
        }

        return ($existing->fresh() ?? $existing)->toResult();
    }

    public function hasPending(string $subjectType, int $subjectId): bool
    {
        return FiscalReceipt::forSubject($subjectType, $subjectId)->where('status', FiscalReceiptStatus::PENDING->value)->exists();
    }

    /**
     * One attempt at registering a pending receipt: claimed atomically (pending, due, or any pending one with
     * $force), so two workers never send it at once; a worker that dies mid-call leaves it claimed until
     * config('fiscal.retry.lease_seconds') passes. Review P3-35: the claim is a lease (`lease_token`, `leased_until`)
     * that even $force respects, and only the attempt holding it writes the answer. Null when there was nothing to do.
     */
    public function attempt(int $receiptId, bool $force = false): ?FiscalReceipt
    {
        $now = now();
        $lease = $now->copy()->addSeconds(max(10, (int) config('fiscal.retry.lease_seconds', 120)));
        $token = (string) Str::uuid();
        // What was known before this attempt: its own doubt goes with a clean answer, an earlier one stays
        $doubt = DB::transaction(function () use ($receiptId, $force, $now, $lease, $token): ?bool {
            $row = FiscalReceipt::whereKey($receiptId)
                ->where('status', FiscalReceiptStatus::PENDING->value)
                ->where(fn ($query) => $query->whereNull('leased_until')->orWhere('leased_until', '<=', $now))
                ->when(!$force, fn ($query) => $query->where(fn ($query) => $query->whereNull('next_attempt_at')->orWhere('next_attempt_at', '<=', $now)))
                ->lockForUpdate()
                ->first(['id', 'status', 'attempts', 'failure_kind', 'may_be_registered']);
            if ($row === null) {
                return null;
            }
            FiscalReceipt::whereKey($receiptId)->update([
                'attempts' => DB::raw('attempts + 1'),
                'next_attempt_at' => $lease,
                'leased_until' => $lease,
                'lease_token' => $token,
                // In the write that counts the send, before anything leaves: a worker that dies after it leaves the doubt
                'may_be_registered' => true,
                'updated_at' => $now,
            ]);

            return $row->mayBeRegistered();
        });
        if ($doubt === null) {
            return null;
        }

        $receipt = FiscalReceipt::with(['store', 'originalReceipt'])->findOrFail($receiptId);
        $store = $receipt->store;
        // M3: no foreign key keeps the original; a month taken offline (archived) takes it out of the table. A refund is
        // never sent without the receipt it refunds
        if (!$store instanceof Store || ($receipt->original_receipt_id !== null && $receipt->originalReceipt === null)) {
            $this->markFailed($receipt, $store instanceof Store
                ? "Asl chek bazada yo'q (arxivga o'tkazilgan): bu chekni tizim orqali yuborib bo'lmaydi."
                : "Restoran topilmadi.", $token, FiscalFailureKind::INTERNAL, $doubt);

            return $receipt->fresh();
        }
        // Our provider does not know a sale made on another device: it is not even asked for the refund of it
        if ($receipt->type === FiscalReceiptType::REFUND && $receipt->originalReceipt?->markedByHand() === true) {
            $this->markFailed($receipt, self::SALE_MADE_ELSEWHERE, $token, FiscalFailureKind::INTERNAL, $doubt);

            return $receipt->fresh();
        }

        $sent = false;
        try {
            $gateway = $this->gateways->driver($receipt->driver);
            // A retry asks first: the provider may have taken the receipt just before an earlier attempt timed out
            $known = $receipt->attempts > 1 ? $gateway->status($receipt, $store) : null;
            if ($known !== null) {
                // It holds the receipt: should the write below fail, that stays known
                $doubt = true;
                $this->markIssued($receipt, $known, (int) $receipt->sent_revision);
            } elseif ($this->isGivenBack($receipt) && (!$doubt || $gateway instanceof FiscalStatusQuery)) {
                // Not there, by its word or because no send was left without an answer; and its money is all back
                $this->settle($receipt, fn (FiscalReceipt $row) => $this->mayAnswer($row, $token) ? [
                    'status' => FiscalReceiptStatus::WITHDRAWN,
                    'next_attempt_at' => null,
                    'may_be_registered' => false,
                ] : null);
            } elseif ($this->sends($receipt, $token)) {
                $sent = true;
                $this->markIssued($receipt, $gateway->register($receipt, $receipt->toDocument(), $store), (int) $receipt->revision);
            } else {
                // Nothing left: written only while the receipt is still this attempt's
                $this->scheduleRetry($receipt, "Soliq cheki xizmati chek holatini juda sekin aytdi, keyinroq qayta uriniladi.", $token, $doubt);
            }
        } catch (FiscalGatewayException $e) {
            $e->retryable
                ? $this->scheduleRetry($receipt, $e->getMessage(), $token, $sent || $doubt)
                : $this->markFailed($receipt, $e->getMessage(), $token, FiscalFailureKind::REFUSED, $doubt);
        } catch (Throwable $e) {
            report($e);
            $this->scheduleRetry($receipt, "Soliq cheki xizmati bilan bog'lanib bo'lmadi.", $token, $sent || $doubt);
        }

        return $receipt->fresh();
    }

    /**
     * A sale whose money went back whole while its answer was awaited (CoveredOrders::givenBackWhole): its refund could not
     * withdraw it then, and it must not be registered now if it was not before.
     */
    private function isGivenBack(FiscalReceipt $receipt): bool
    {
        if ($receipt->type !== FiscalReceiptType::SALE || $receipt->subject_type !== OrderBill::FISCAL_SUBJECT || $receipt->subject_id === null) {
            return false;
        }
        $bill = OrderBill::find($receipt->subject_id);

        return $bill !== null && CoveredOrders::givenBackWhole($bill);
    }

    /**
     * The content that leaves now is the receipt's own: noted before the first send of a corrected content, so that a
     * registration found later is known to be of it and not of the one before (a content that was never corrected needs
     * no note). False when the receipt is not this attempt's any more, or its lease passed while the provider was asked
     * for the status (another attempt may start at any moment): nothing is sent then.
     */
    private function sends(FiscalReceipt $receipt, string $token): bool
    {
        if (!$receipt->isLeased()) {
            return false;
        }
        if ((int) $receipt->sent_revision === (int) $receipt->revision) {
            return true;
        }
        $receipt->sent_revision = $receipt->revision;

        return FiscalReceipt::whereKey($receipt->id)
            ->where('status', FiscalReceiptStatus::PENDING->value)
            ->where('lease_token', $token)
            ->where('revision', $receipt->revision)
            ->update(['sent_revision' => $receipt->revision, 'updated_at' => now()]) === 1;
    }

    /**
     * "Qayta yuborish" from the panel: a failed receipt becomes pending again and is tried at once (unless an attempt
     * is running right now: that one answers).
     */
    public function retryNow(FiscalReceipt $receipt): FiscalReceipt
    {
        $this->reopen($receipt);
        $this->attempt((int) $receipt->id, force: true);

        return $receipt->fresh() ?? $receipt;
    }

    /**
     * Review P3-35: issue(), and a receipt the provider refused under the same key is sent again (the same receipt,
     * never a second one): the till's "retry", the order's close and the shift's close ask through here.
     */
    public function reissue(FiscalDocument $document): FiscalIssueResult
    {
        $existing = $this->existing($document);
        if ($existing === null || $existing->status !== FiscalReceiptStatus::FAILED || $existing->driver === 'external') {
            return $this->issue($document);
        }
        if ($existing->type !== $document->type || !$document->total->equals($existing->total)) {
            throw FiscalException::idempotencyConflict($existing->uuid);
        }

        $this->reopen($existing);
        $id = (int) $existing->id;
        DB::afterCommit(fn () => $this->attempt($id, force: true));

        return ($existing->fresh() ?? $existing)->toResult();
    }

    /**
     * Asks the provider whether it holds the receipt. One it holds becomes `issued` here and now, with the content that
     * was sent last; when that cannot be written the word is UNKNOWN. An HTTP call: never inside a transaction. The word
     * is what replaceContent() and withdraw() stand on; they check under the lock that nothing was sent since.
     */
    public function askProvider(FiscalReceipt $receipt): ProviderWord
    {
        $row = FiscalReceipt::with('store')->findOrFail($receipt->id);
        $word = fn (ProviderAnswer $answer) => new ProviderWord($row->uuid, $answer, (int) $row->attempts);

        if ($row->status === FiscalReceiptStatus::ISSUED) {
            return $word(ProviderAnswer::FOUND);
        }
        if ($row->isLeased()) {
            return $word(ProviderAnswer::BUSY);
        }
        if ((int) $row->attempts === 0) {
            return $word(ProviderAnswer::NOT_THERE);
        }
        $store = $row->store;
        if ($row->status === FiscalReceiptStatus::WITHDRAWN || $this->isPlatform($row) || !$store instanceof Store) {
            return $word(ProviderAnswer::UNKNOWN);
        }

        try {
            $gateway = $this->gateways->driver($row->driver);
            if (!$gateway instanceof FiscalStatusQuery) {
                return $word(ProviderAnswer::UNKNOWN);
            }
            $known = $gateway->status($row, $store);
        } catch (Throwable $e) {
            if (!$e instanceof FiscalGatewayException) {
                report($e);
            }

            return $word(ProviderAnswer::UNKNOWN);
        }
        if ($known === null) {
            return $word(ProviderAnswer::NOT_THERE);
        }

        // Known from here on, also when the write of the registration fails
        FiscalReceipt::whereKey($row->id)->whereIn('status', [FiscalReceiptStatus::PENDING->value, FiscalReceiptStatus::FAILED->value])
            ->where('may_be_registered', false)->update(['may_be_registered' => true, 'updated_at' => now()]);
        try {
            $this->markIssued($row, $known, (int) $row->sent_revision);
        } catch (Throwable $e) {
            // Its number's lock is held, the database refuses it: as good as no word, and the doubt above stays. Unless
            // only somebody who listens to the change failed
            report($e);
            if (FiscalReceipt::whereKey($row->id)->where('status', FiscalReceiptStatus::ISSUED->value)->doesntExist()) {
                return $word(ProviderAnswer::UNKNOWN);
            }
        }

        return $word(ProviderAnswer::FOUND);
    }

    /**
     * "Tuzatib qayta yuborish": the receipt sent again with $lines, built anew from today's fiscal data; the whole of
     * the rule in one place:
     *
     * - refused, and never a send without an answer: the provider is asked; the new lines are sent, unless it holds the
     *   receipt after all (then that is recorded, with the lines it was sent with);
     * - any send without an answer: the new lines only on the provider's word that it does not hold the receipt; without
     *   that word the SAME lines go again;
     * - an attempt runs right now: nothing changes, that one answers.
     *
     * An issued, external or withdrawn receipt is returned as it is; null $lines, or a platform driver's receipt, is
     * retryNow(). An HTTP call: never inside a transaction.
     *
     * @param  list<FiscalLine>|null  $lines
     *
     * @throws FiscalException 409 sale_changed, 422 mxik_missing, invalid_document: the receipt stays as it was, nothing
     *                         is sent
     */
    public function resend(FiscalReceipt $receipt, ?array $lines, ?User $by = null, bool $acceptRegimeChange = false): FiscalReceipt
    {
        $receipt = $receipt->fresh() ?? $receipt;
        if (in_array($receipt->status, [FiscalReceiptStatus::ISSUED, FiscalReceiptStatus::WITHDRAWN], true) || $receipt->driver === 'external') {
            return $receipt;
        }

        if ($lines !== null && !$this->isPlatform($receipt)) {
            $word = $this->askProvider($receipt);
            if (in_array($word->answer, [ProviderAnswer::FOUND, ProviderAnswer::BUSY], true)) {
                return $receipt->fresh() ?? $receipt;
            }
            try {
                $this->replaceContent($receipt, $lines, $word, $by, $acceptRegimeChange);
            } catch (FiscalException $e) {
                if (!in_array($e->reason, [FiscalException::MAY_BE_REGISTERED, FiscalException::RECEIPT_BUSY, FiscalException::ALREADY_ISSUED, FiscalException::RECEIPT_WITHDRAWN], true)) {
                    throw $e;
                }
                // may_be_registered: the same lines go again below. The others: somebody else was faster; retryNow() finds
                // nothing to send
            }
        }

        return $this->retryNow($receipt);
    }

    /**
     * Puts the content of a receipt that was not registered right: $lines and their VAT, in the tax regime of the sale
     * (FiscalReceipt::regimeToSend; the store's of now only with $acceptRegimeChange), which the caller wrote them in.
     * The same row, uuid, key and driver; the total, the payments and the time of the sale are not even asked for. What
     * is replaced goes to fiscal_receipt_revisions. The receipt is then `pending` and due: the caller sends it
     * (retryNow(); resend() does all of it). The same content as stored writes no revision.
     *
     * @param  list<FiscalLine>  $lines
     *
     * @throws FiscalException 409 already_issued, receipt_withdrawn, platform_receipt, receipt_busy, may_be_registered,
     *                         sale_changed; 422 mxik_missing, invalid_document
     */
    public function replaceContent(FiscalReceipt $receipt, array $lines, ProviderWord $word, ?User $by = null, bool $acceptRegimeChange = false): FiscalReceipt
    {
        $this->settle($receipt, function (FiscalReceipt $row) use ($lines, $word, $by, $acceptRegimeChange): array {
            if ($this->mayStillBeThere($row, $word)) {
                throw FiscalException::mayBeRegistered();
            }
            $store = Store::findOrFail($row->store_id);
            $stored = TaxRegime::ofStore($row->tax_regime);
            $regime = $row->regimeToSend(TaxRegime::ofStore($store->tax_regime), $acceptRegimeChange);

            $document = $row->toDocument();
            if (!ReceiptContent::sameSale($document->lines, $lines)) {
                throw FiscalException::saleChanged();
            }
            $this->validator->validate($document->withLines($lines, $regime), $store, $row->originalReceipt);

            $due = ['status' => FiscalReceiptStatus::PENDING, 'next_attempt_at' => now()];
            $new = FiscalSnapshot::lines($lines, $regime);
            if ($regime === $stored && $new === FiscalSnapshot::lines($document->lines, $stored)) {
                return $due;
            }

            return $due + $this->replaced($row, $new, $this->vatOf($lines), $regime->value, $by);
        }, broadcast: false);

        return $receipt;
    }

    /**
     * The sale was given back whole before the provider ever held its receipt: `withdrawn`, for good. No attempt, sweep,
     * retry or shift close sends it, and it is in no list of failed receipts. A database write only, so it may stand in
     * the transaction of the refund; $word comes from askProvider(), asked before that transaction. Withdrawn already: as
     * it is. Whether a full refund does this at all: RefusedWaysOut::fullRefundWithoutReceipts().
     *
     * @throws FiscalException 409 already_issued, platform_receipt, receipt_busy, may_be_registered; 422 for anything but a sale
     */
    public function withdraw(FiscalReceipt $sale, ProviderWord $word): FiscalReceipt
    {
        $this->settle($sale, function (FiscalReceipt $row) use ($word): ?array {
            if ($row->type !== FiscalReceiptType::SALE) {
                throw FiscalException::invalid("Faqat sotuv chekini bekor qilish mumkin.");
            }
            if ($row->status === FiscalReceiptStatus::WITHDRAWN) {
                return null;
            }
            if ($this->mayStillBeThere($row, $word)) {
                throw FiscalException::mayBeRegistered();
            }

            return ['status' => FiscalReceiptStatus::WITHDRAWN, 'next_attempt_at' => null];
        });

        return $sale->fresh() ?? $sale;
    }

    /**
     * Can resend() send this receipt with other lines, as far as is known without asking the provider: not registered,
     * ours, of a subject whose lines can be built again, and not one the provider may hold and cannot be asked about.
     */
    public function canRebuild(FiscalReceipt $receipt): bool
    {
        if (!in_array($receipt->status, [FiscalReceiptStatus::FAILED, FiscalReceiptStatus::PENDING], true)
            || $receipt->driver === 'external' || $this->isPlatform($receipt) || !$this->gateways->has($receipt->driver)
            || !in_array($receipt->subject_type, [OrderBill::FISCAL_SUBJECT, PosRefund::FISCAL_SUBJECT], true)) {
            return false;
        }

        return !$receipt->mayBeRegistered() || $this->gateways->driver($receipt->driver) instanceof FiscalStatusQuery;
    }

    /**
     * May the provider hold this receipt, now that it was asked ($word). The row is locked, still ours to change, and
     * no attempt runs.
     *
     * @throws FiscalException 409 already_issued, receipt_withdrawn, platform_receipt, receipt_busy
     */
    private function mayStillBeThere(FiscalReceipt $row, ?ProviderWord $word): bool
    {
        if ($word !== null && $word->receiptUuid !== $row->uuid) {
            throw new \InvalidArgumentException('The word is about another receipt.');
        }
        if ($row->status === FiscalReceiptStatus::ISSUED) {
            throw FiscalException::alreadyIssued();
        }
        if ($row->status === FiscalReceiptStatus::WITHDRAWN) {
            throw FiscalException::withdrawn();
        }
        if ($this->isPlatform($row)) {
            throw FiscalException::platformReceipt();
        }
        // Sent since the provider was asked: that send has its own answer to give
        if ($row->isLeased() || ($word !== null && $word->attempts !== (int) $row->attempts)) {
            throw FiscalException::busy();
        }

        return $word?->answer !== ProviderAnswer::NOT_THERE && $row->mayBeRegistered();
    }

    /** RIZQIM's own marketplace receipts: they have a send journal and a rebuild of their own (OfdSaleRebuild) */
    private function isPlatform(FiscalReceipt $receipt): bool
    {
        return array_key_exists($receipt->driver, (array) config('fiscal.platform_drivers', []));
    }

    /**
     * Keeps the row's content as a revision and returns the attributes that put another in its place.
     *
     * @param  list<array<string, mixed>>  $lines
     * @return array<string, mixed>
     */
    private function replaced(FiscalReceipt $row, array $lines, string $vatTotal, ?string $regime, ?User $by): array
    {
        FiscalReceiptRevision::create([
            'store_id' => $row->store_id,
            'receipt_uuid' => $row->uuid,
            'revision' => $row->revision,
            'lines' => $row->lines,
            'vat_total' => $row->vat_total,
            'tax_regime' => $row->tax_regime,
            'driver' => $row->driver,
            'failure_kind' => $row->failure_kind,
            'error' => $row->error,
            'attempts' => $row->attempts,
            'replaced_by_user' => $by?->id,
            'replaced_at' => now(),
        ]);

        return ['lines' => $lines, 'vat_total' => $vatTotal, 'tax_regime' => $regime, 'revision' => (int) $row->revision + 1];
    }

    /**
     * The provider holds the receipt with the content of $revision, which is not the row's any more: an answer came, or
     * the receipt was found, after its content was put right. The receipt says what is registered; the content that
     * was not goes to the history.
     *
     * @return array<string, mixed>
     */
    private function contentHeld(FiscalReceipt $row, int $revision): array
    {
        if ($revision === (int) $row->revision) {
            return [];
        }
        $context = ['store_id' => $row->store_id, 'receipt' => $row->uuid, 'registered_revision' => $revision, 'stored_revision' => (int) $row->revision];
        $held = $row->revisions->firstWhere('revision', $revision);
        if (!$held instanceof FiscalReceiptRevision) {
            Log::critical('A fiscal receipt was registered with a content that is not kept', $context);

            return [];
        }
        Log::warning('A fiscal receipt was registered with the content it had before it was put right', $context);

        return $this->replaced($row, $held->lines, (string) $held->vat_total, $held->tax_regime, null) + ['sent_revision' => (int) $row->revision + 1];
    }

    private function checkMark(FiscalDocument $document, ManualReceiptMark $mark): void
    {
        foreach ([$mark->terminal, $mark->number, trim($mark->reason), trim($document->idempotencyKey)] as $value) {
            if ($value === '') {
                throw FiscalException::invalid("Boshqa kassadagi chek uchun kassa raqami, chek raqami va sabab kerak.");
            }
        }
        if (!$document->total->isPositive() || !$mark->amount->equals($document->total)) {
            throw FiscalException::amountMismatch($document->total->toString());
        }
        // Two devices, two clocks; the paper shows whole minutes
        if ($mark->issuedAt->isAfter(now()->addMinutes(self::CLOCK_LEEWAY_MINUTES))) {
            throw FiscalException::issuedAtInvalid("Chek vaqti kelajakda bo'lishi mumkin emas.");
        }
        if ($mark->notBefore !== null && $mark->issuedAt->isBefore(\Carbon\CarbonImmutable::instance($mark->notBefore)->subMinutes(self::CLOCK_LEEWAY_MINUTES))) {
            throw FiscalException::issuedAtInvalid("Chek vaqti to'lovdan oldin bo'lishi mumkin emas.");
        }
    }

    /**
     * @return array<string, mixed>
     */
    private static function manualAttributes(ManualReceiptMark $mark, ?FiscalReceipt $before): array
    {
        return [
            'driver' => 'external',
            'provider' => self::MANUAL_PROVIDER,
            'status' => FiscalReceiptStatus::ISSUED,
            // A real receipt of the other device, whatever ours would have been
            'non_fiscal' => false,
            'fiscal_sign' => $mark->sign,
            'receipt_number' => $mark->number,
            'terminal_id' => $mark->terminal,
            'qr_url' => null,
            'provider_payload' => ['manual' => true, 'previous_driver' => $before?->driver],
            'error' => null,
            'failure_kind' => null,
            'next_attempt_at' => null,
            'issued_at' => $mark->issuedAt,
        ];
    }

    /**
     * The paper receipt is not one we registered ourselves for another sale of the store, as the provider wrote its
     * terminal and number (letter case apart). Index: fiscal_receipts_store_id_number_index.
     */
    private function assertNumberFree(int $storeId, ManualReceiptMark $mark, string $uuid): void
    {
        try {
            // A savepoint: a wait that ran out must not spoil the caller's transaction
            DB::transaction(fn () => FiscalReceiptLock::acquireNumber($storeId, $mark->terminal, $mark->number));
        } catch (QueryException $e) {
            // 55P03: a receipt is being registered under this very number, or marked with it
            throw $e->getCode() === '55P03' ? FiscalException::busy() : $e;
        }

        $own = FiscalReceipt::where('store_id', $storeId)->whereNotNull('receipt_number')->whereRaw('upper(receipt_number) = ?', [$mark->number])
            ->whereRaw('upper(terminal_id) = ?', [$mark->terminal])->where('status', FiscalReceiptStatus::ISSUED->value)->where('uuid', '!=', $uuid)->value('uuid');
        if ($own !== null) {
            throw FiscalException::receiptAlreadyUsed((string) $own);
        }
    }

    private function writeMark(FiscalReceipt $receipt, ManualReceiptMark $mark, ?FiscalReceipt $before, bool $doubt): void
    {
        $this->assertNumberFree((int) $receipt->store_id, $mark, $receipt->uuid);
        try {
            // A savepoint: a refused insert must not spoil the caller's transaction
            DB::transaction(fn () => FiscalManualMark::create([
                'store_id' => $receipt->store_id,
                'receipt_uuid' => $receipt->uuid,
                'terminal' => $mark->terminal,
                'number' => $mark->number,
                'issued_at' => $mark->issuedAt,
                'sign' => $mark->sign,
                'photo_path' => $mark->photoPath,
                'reason' => trim($mark->reason),
                'marked_by' => $mark->markedBy,
                'approved_by' => $mark->approvedBy,
                'admin_id' => $mark->adminId,
                'previous_driver' => $before?->driver,
                'previous_error' => $before?->error,
                'may_be_registered' => $doubt,
            ]));
        } catch (UniqueConstraintViolationException $e) {
            $other = FiscalManualMark::where('store_id', $receipt->store_id)->where('terminal', $mark->terminal)->where('number', $mark->number)->value('receipt_uuid');

            throw $other !== null ? FiscalException::receiptAlreadyUsed((string) $other) : $e;
        }
    }

    /**
     * @param  list<FiscalLine>  $lines
     */
    private function vatOf(array $lines): string
    {
        return array_reduce($lines, fn (Money $sum, FiscalLine $line) => $sum->plus($line->vatAmount), Money::zero())->toString();
    }

    /**
     * A failed receipt back to pending, due now.
     */
    private function reopen(FiscalReceipt $receipt): void
    {
        FiscalReceipt::whereKey($receipt->id)->where('status', FiscalReceiptStatus::FAILED->value)
            ->update(['status' => FiscalReceiptStatus::PENDING->value, 'next_attempt_at' => now(), 'leased_until' => null, 'lease_token' => null, 'updated_at' => now()]);
    }

    /**
     * The scheduler's safety net (fiscal:retry-pending): every pending receipt that is due gets an attempt; one that
     * already had all its attempts is failed. Returns how many receipts were attempted.
     *
     * M3: the retry queries look only at months the window config('fiscal.retry.max_age_days') reaches (partition
     * pruning: the sweep runs every minute; the stale query reads the older online months through their (status,
     * created_at) index, one empty probe each). A receipt still pending beyond the window is not left pending for ever:
     * it becomes `failed` with a message (the owner's "Qayta yuborish" asks the provider first), which the failed
     * receipt lists and the fiscal_failures alert show.
     */
    public function sweep(int $limit = 100): int
    {
        $max = $this->maxAttempts();
        $since = now()->subDays($this->maxAgeDays());

        FiscalReceipt::where('status', FiscalReceiptStatus::PENDING->value)
            ->where('created_at', '<', $since)
            ->orderBy('created_at')
            ->limit($limit)
            ->get()
            ->each(fn (FiscalReceipt $receipt) => $this->giveUp($receipt, "{$this->maxAgeDays()} kundan ortiq ro'yxatdan o'tmay turdi: avtomatik urinish to'xtatildi. Qo'lda qayta yuboring." . ($receipt->error !== null ? " Oxirgi xato: {$receipt->error}" : '')));

        FiscalReceipt::where('status', FiscalReceiptStatus::PENDING->value)
            ->where('created_at', '>=', $since)
            ->where('attempts', '>=', $max)
            ->where(fn ($query) => $query->whereNull('next_attempt_at')->orWhere('next_attempt_at', '<=', now()))
            ->orderBy('id')
            ->limit($limit)
            ->get()
            ->each(fn (FiscalReceipt $receipt) => $this->giveUp($receipt, $receipt->error ?? "Urinishlar tugadi."));

        $ids = FiscalReceipt::where('status', FiscalReceiptStatus::PENDING->value)
            ->where('created_at', '>=', $since)
            ->where('attempts', '<', $max)
            ->where(fn ($query) => $query->whereNull('next_attempt_at')->orWhere('next_attempt_at', '<=', now()))
            ->orderBy('next_attempt_at')
            ->orderBy('id')
            ->limit($limit)
            ->pluck('id');

        $attempted = 0;
        foreach ($ids as $id) {
            try {
                if ($this->attempt((int) $id) !== null) {
                    $attempted++;
                }
            } catch (Throwable $e) {
                // One receipt never holds up the others; the next run tries again
                report($e);
            }
        }

        return $attempted;
    }

    /**
     * How far back the sweep looks (days): a pending receipt older than this is failed, not retried.
     */
    public function maxAgeDays(): int
    {
        return max(1, (int) config('fiscal.retry.max_age_days', 30));
    }

    public function maxAttempts(): int
    {
        return max(1, (int) config('fiscal.retry.max_attempts', 12));
    }

    private function store(FiscalDocument $document): Store
    {
        $store = Store::find($document->storeId);
        if (!$store instanceof Store) {
            throw FiscalException::invalid("Restoran topilmadi.");
        }

        return $store;
    }

    /**
     * The receipt stored under the document's (store, key), found through fiscal_receipt_keys: one index probe there
     * and one in the receipt's own month (no probe per partition). A key whose receipt is in an archived month throws
     * (a second receipt is never written under it). $thorough (under the lock, before an insert): a key missing from
     * fiscal_receipt_keys is also looked for in fiscal_receipts itself, for a database where the trigger was missing
     * for a while (PartitionConverter --rollback).
     */
    private function existing(FiscalDocument $document, bool $thorough = false): ?FiscalReceipt
    {
        $key = DB::table('fiscal_receipt_keys')->where('store_id', $document->storeId)->where('idempotency_key', $document->idempotencyKey)->first();
        if ($key !== null) {
            return $this->stored($key) ?? throw FiscalException::keyArchived((string) $key->uuid, $this->month($key));
        }

        return $thorough
            ? FiscalReceipt::where('store_id', $document->storeId)->where('idempotency_key', $document->idempotencyKey)->first()
            : null;
    }

    /**
     * The receipt a fiscal_receipt_keys row names, read in its month only; null when that month is archived.
     */
    private function stored(object $key): ?FiscalReceipt
    {
        return FiscalReceipt::whereKey((int) $key->receipt_id)->where('created_at', $key->receipt_created_at)->first();
    }

    private function month(object $key): string
    {
        return substr((string) $key->receipt_created_at, 0, 7);
    }

    /**
     * The same key again: the stored receipt, unless it is a different receipt (type or total). A pending one that
     * is due gets another attempt right away.
     */
    private function repeat(FiscalReceipt $receipt, FiscalDocument $document): FiscalIssueResult
    {
        if ($receipt->type !== $document->type || !$document->total->equals($receipt->total)) {
            throw FiscalException::idempotencyConflict($receipt->uuid);
        }

        if ($receipt->status === FiscalReceiptStatus::PENDING && $receipt->driver !== 'external'
            && ($receipt->next_attempt_at === null || $receipt->next_attempt_at->lte(now()))) {
            $id = (int) $receipt->id;
            DB::afterCommit(fn () => $this->attempt($id));
        }

        return ($receipt->fresh() ?? $receipt)->toResult();
    }

    private function original(FiscalDocument $document, bool $lenient = false): ?FiscalReceipt
    {
        if ($document->originalReceiptUuid === null) {
            return null;
        }

        if (!preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $document->originalReceiptUuid)) {
            return $lenient ? null : throw FiscalException::originalReceipt('Asl chek topilmadi.');
        }

        // M3: through fiscal_receipt_keys (global UNIQUE uuid), then the receipt's own month; the row is gone when its
        // month is archived (a refund needs its status, total and earlier refunds: refused with a clear message)
        $key = DB::table('fiscal_receipt_keys')->where('uuid', $document->originalReceiptUuid)->first();
        if ($key !== null && (int) $key->store_id === $document->storeId) {
            $original = $this->stored($key);
            if ($original === null && !$lenient) {
                throw FiscalException::originalArchived($this->month($key));
            }

            return $original;
        }
        $original = $key === null
            ? FiscalReceipt::where('store_id', $document->storeId)->where('uuid', $document->originalReceiptUuid)->first()
            : null;
        if ($original === null && !$lenient) {
            throw FiscalException::originalReceipt('Asl chek topilmadi.');
        }

        return $original;
    }

    /**
     * Writes the receipt, or returns the one stored under the same key (wasRecentlyCreated false). M3: in one
     * transaction (its own, or a savepoint of the caller's): the advisory lock on (store, key) (FiscalReceiptLock),
     * for a refund also on the refunded receipt (two refunds of one sale are validated one after the other), then the
     * lookup, then $validate, then the insert. The lock is held until the caller's outer transaction ends; a unique
     * violation (fiscal_receipt_keys) rolls back only the savepoint, never the caller's transaction.
     *
     * @param  array<string, mixed>  $attributes
     * @param  (\Closure(): void)|null  $validate
     */
    private function create(FiscalDocument $document, Store $store, ?FiscalReceipt $original, array $attributes, ?\Closure $validate = null): FiscalReceipt
    {
        $regime = $document->taxRegime ?? TaxRegime::ofStore($store->tax_regime);
        $vatTotal = $this->vatOf($document->lines);
        $storeId = (int) $store->id;

        try {
            return DB::transaction(function () use ($document, $store, $original, $attributes, $validate, $regime, $vatTotal, $storeId) {
                FiscalReceiptLock::acquire($storeId, $document->idempotencyKey);
                if ($original !== null && $document->type === FiscalReceiptType::REFUND) {
                    FiscalReceiptLock::acquireRefundsOf((int) $original->id);
                }

                $existing = $this->existing($document, thorough: true);
                if ($existing !== null) {
                    return $existing;
                }
                if ($validate !== null) {
                    $validate();
                }

                $receipt = FiscalReceiptLock::writing($storeId, $document->idempotencyKey, fn () => FiscalReceipt::create($attributes + [
                    'store_id' => $store->id,
                    'branch_id' => $document->branchId,
                    'device_id' => $document->deviceId,
                    'type' => $document->type,
                    'payment_form' => FiscalSnapshot::paymentForm($document->payments),
                    'idempotency_key' => $document->idempotencyKey,
                    'subject_type' => $document->subjectType,
                    'subject_id' => $document->subjectId,
                    'tax_regime' => $regime->value,
                    'total' => $document->total->toString(),
                    'vat_total' => $vatTotal,
                    'lines' => FiscalSnapshot::lines($document->lines, $regime),
                    'payments' => FiscalSnapshot::payments($document->payments),
                    'original_receipt_id' => $original?->id,
                    'sold_at' => $document->soldAt,
                ]));
                // Registered already (recordExternal); a mark by hand checks its number itself (writeMark)
                if ($receipt->status === FiscalReceiptStatus::ISSUED && $receipt->provider !== self::MANUAL_PROVIDER) {
                    $this->ownNumber($storeId, $receipt->uuid, $receipt->terminal_id, $receipt->receipt_number);
                }

                return $receipt;
            });
        } catch (UniqueConstraintViolationException $e) {
            // Only a path without the lock (or a uuid collision) gets here: the receipt that holds the key
            return $this->existing($document, thorough: true) ?? throw $e;
        }
    }

    /**
     * The provider registered it: written over anything but an answer that is final (issued, withdrawn), whoever holds
     * the receipt by now. An attempt that hung past its lease says what is true all the same, and the one that took over
     * has nothing to add: its refusal is not written over an issued receipt. $revision: the content it was registered
     * with (null: the row's); the content of an earlier one is put back (contentHeld).
     *
     * Where it cannot be written any more, and says something else than what is stored, only a person can settle it.
     */
    private function markIssued(FiscalReceipt $receipt, FiscalProviderResponse $response, ?int $revision = null): void
    {
        $response = $response->storable();
        $written = $this->settle($receipt, function (FiscalReceipt $row) use ($response, $revision): ?array {
            if (!in_array($row->status, [FiscalReceiptStatus::FAILED, FiscalReceiptStatus::PENDING], true)) {
                return null;
            }
            $this->ownNumber((int) $row->store_id, $row->uuid, $response->terminalId, $response->receiptNumber);

            return [
                'status' => FiscalReceiptStatus::ISSUED,
                'fiscal_sign' => $response->fiscalSign,
                'receipt_number' => $response->receiptNumber,
                'qr_url' => $response->qrUrl,
                'terminal_id' => $response->terminalId,
                'non_fiscal' => $response->nonFiscal,
                'provider_payload' => $response->payload ?: null,
                'error' => null,
                'next_attempt_at' => null,
                'issued_at' => $response->issuedAt ?? now(),
                'failure_kind' => null,
                'may_be_registered' => false,
            ] + ($revision !== null ? $this->contentHeld($row, $revision) : []);
        });
        if ($written) {
            return;
        }

        $now = FiscalReceipt::whereKey($receipt->id)->first();
        if ($now === null) {
            return;
        }
        $differs = fn (?string $stored, ?string $answered) => $stored !== null && $answered !== null && $stored !== $answered;
        $problem = match (true) {
            // A person decided without it: two receipts of one sale, or one of a sale that was given back
            $now->status === FiscalReceiptStatus::WITHDRAWN,
            $now->driver === 'external' && $now->provider === self::MANUAL_PROVIDER => 'The provider registered a fiscal receipt that was withdrawn or marked by hand meanwhile',
            // Issued with another number, or with another content than the one this answer is about
            $differs($now->receipt_number, $response->receiptNumber), $differs($now->fiscal_sign, $response->fiscalSign),
            $revision !== null && $revision !== (int) $now->revision => 'The provider registered a fiscal receipt otherwise than it is stored',
            default => null,
        };
        if ($problem !== null) {
            Log::critical($problem, [
                'store_id' => $now->store_id, 'receipt' => $now->uuid, 'status' => $now->status->value,
                'receipt_number' => $response->receiptNumber, 'terminal_id' => $response->terminalId, 'fiscal_sign' => $response->fiscalSign,
                'stored_number' => $now->receipt_number, 'registered_revision' => $revision, 'stored_revision' => (int) $now->revision,
            ]);
        }
    }

    /**
     * A receipt of ours is registered under this terminal and number: from now on no hand-made mark takes them
     * (writeMark), and one that already did is said aloud, since a registration is never refused. The lock makes the two
     * wait for each other; it is held until the caller's transaction ends.
     */
    private function ownNumber(int $storeId, string $uuid, ?string $terminal, ?string $number): void
    {
        $terminal = ManualReceiptMark::normalise((string) $terminal);
        $number = ManualReceiptMark::normalise((string) $number);
        if ($terminal === '' || $number === '') {
            return;
        }

        FiscalReceiptLock::acquireNumber($storeId, $terminal, $number);
        $marked = FiscalManualMark::where('store_id', $storeId)->where('terminal', $terminal)->where('number', $number)->where('receipt_uuid', '!=', $uuid)->value('receipt_uuid');
        if ($marked !== null) {
            Log::critical('A fiscal receipt was registered under a number that is marked by hand for another sale', [
                'store_id' => $storeId, 'receipt' => $uuid, 'terminal_id' => $terminal, 'receipt_number' => $number, 'marked_receipt' => (string) $marked,
            ]);
        }
    }

    /**
     * Refused, or out of attempts: only a pending receipt, by the attempt holding the lease ($token). $doubt: may the
     * provider hold it all the same.
     */
    private function markFailed(FiscalReceipt $receipt, string $error, string $token, FiscalFailureKind $kind, bool $doubt): void
    {
        $this->settle($receipt, fn (FiscalReceipt $row) => $this->mayAnswer($row, $token) ? [
            'status' => FiscalReceiptStatus::FAILED,
            'error' => mb_substr($error, 0, 2000),
            'next_attempt_at' => null,
            'failure_kind' => $kind,
            'may_be_registered' => $doubt,
        ] : null);
    }

    /**
     * The sweeper stops trying: a pending receipt no attempt holds now becomes `failed`, with what its attempts left
     * known.
     */
    private function giveUp(FiscalReceipt $receipt, string $error): void
    {
        $this->settle($receipt, fn (FiscalReceipt $row) => $this->mayAnswer($row, null) ? [
            'status' => FiscalReceiptStatus::FAILED,
            'error' => mb_substr($error, 0, 2000),
            'next_attempt_at' => null,
            'failure_kind' => $row->failure_kind ?? ((int) $row->attempts > 0 ? FiscalFailureKind::UNANSWERED : FiscalFailureKind::INTERNAL),
            'may_be_registered' => $row->mayBeRegistered(),
        ] : null);
    }

    private function scheduleRetry(FiscalReceipt $receipt, string $error, string $token, bool $doubt): void
    {
        $attempts = (int) $receipt->attempts;
        if ($attempts >= $this->maxAttempts()) {
            $this->markFailed($receipt, "{$attempts} marta urinildi: {$error}", $token, FiscalFailureKind::UNANSWERED, $doubt);

            return;
        }

        $backoff = array_values(array_map('intval', (array) config('fiscal.retry.backoff_seconds', [60])));
        $delay = max(1, $backoff[min($attempts, count($backoff)) - 1] ?? 60);
        $next = now()->addSeconds($delay);

        $written = $this->settle($receipt, fn (FiscalReceipt $row) => $this->mayAnswer($row, $token) ? [
            'error' => mb_substr($error, 0, 2000),
            'next_attempt_at' => $next,
            'failure_kind' => FiscalFailureKind::UNANSWERED,
            'may_be_registered' => $doubt,
        ] : null, broadcast: false);
        if (!$written) {
            return;
        }

        RetryFiscalReceipt::dispatch((int) $receipt->id)
            ->delay($next)
            ->onQueue((string) config('fiscal.retry.queue', 'default'))
            ->afterCommit();
    }

    private function mayAnswer(FiscalReceipt $row, ?string $token): bool
    {
        if ($row->status !== FiscalReceiptStatus::PENDING) {
            return false;
        }

        return $token !== null
            ? $row->lease_token === $token
            : $row->leased_until === null || $row->leased_until->lte(now());
    }

    /**
     * Writes what $decide returns for the row, locked (and drops the lease); null: this writer has nothing to say any
     * more. The receipt model then holds the row. Announces the change (fiscal.receipt_updated) after it is written.
     *
     * @param  \Closure(FiscalReceipt): (array<string, mixed>|null)  $decide
     */
    private function settle(FiscalReceipt $receipt, \Closure $decide, bool $broadcast = true): bool
    {
        $written = DB::transaction(function () use ($receipt, $decide) {
            $row = FiscalReceipt::whereKey($receipt->id)->lockForUpdate()->first();
            $attributes = $row !== null ? $decide($row) : null;
            if ($row === null || $attributes === null) {
                return false;
            }

            $row->forceFill($attributes + ['lease_token' => null, 'leased_until' => null])->save();
            $receipt->setRawAttributes($row->getAttributes(), true);

            return true;
        });

        if ($written && $broadcast) {
            FiscalReceiptUpdatedBroadcast::dispatch($receipt);
        }

        return $written;
    }

    /**
     * The fiscal sign, receipt number, QR link and terminal of a Payme (SetFiscalData: fiscal_data) or Click answer,
     * whichever spelling it uses.
     *
     * @param  array<string, mixed>  $data
     * @return array{fiscal_sign: string|null, receipt_number: string|null, qr_url: string|null, terminal_id: string|null}
     */
    private function externalFields(array $data): array
    {
        $flat = $data;
        foreach (['fiscal_data', 'fiscalData', 'receipt'] as $nested) {
            if (is_array($data[$nested] ?? null)) {
                $flat = $data[$nested] + $flat;
            }
        }

        $pick = function (array $keys, int $max) use ($flat): ?string {
            foreach ($keys as $key) {
                $value = Arr::get($flat, $key);
                if (is_scalar($value) && (string) $value !== '') {
                    return mb_substr((string) $value, 0, $max);
                }
            }

            return null;
        };

        return [
            'fiscal_sign' => $pick(['fiscal_sign', 'fiscalSign', 'FiscalSign', 'sign'], 64),
            'receipt_number' => $pick(['receipt_number', 'receipt_id', 'receiptId', 'ReceiptId', 'receipt_seq'], 64),
            'qr_url' => $pick(['qr_code_url', 'qr_url', 'qrCodeURL', 'qrCodeUrl', 'QRCodeURL'], 1000),
            'terminal_id' => $pick(['terminal_id', 'terminalId', 'TerminalID', 'fiscal_module_id'], 64),
        ];
    }
}
