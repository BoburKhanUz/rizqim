<?php

namespace App\Domain\Fiscal\Ofd;

use App\Domain\Fiscal\FiscalDocument;
use App\Domain\Fiscal\Gateways\FiscalGateway;
use App\Domain\Fiscal\Gateways\FiscalGatewayException;
use App\Domain\Fiscal\Gateways\FiscalProviderResponse;
use App\Models\FiscalReceipt;
use App\Models\OfdMarketplaceReceipt;
use App\Models\OfdTerminal;
use App\Models\Store;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Wave F: the fiscal driver `ofd_marketplace` (config('fiscal.platform_drivers')) — RIZQIM's own receipt of a
 * marketplace order, signed with the platform's VFM certificate and sent straight to the OFD (technical instruction
 * v6.5, model 2.1: RIZQIM is the komissioner, every line names the restaurant as komitent). Its only caller is
 * FiscalService (issueWith), whose lease, backoff and sweep do all the retrying; a failure here never reaches a
 * payment, an order or a refund.
 *
 * Identity. At the OFD a receipt is (VFM, ReceiptSeq). The number is taken once (OfdTerminals::allocate) and written
 * to the journal (ofd_marketplace_receipts) with the JSON before the first send; every retry sends the same number.
 * The specification has no status query: status() answers from the journal only (an accepted row), and register()
 * sends the row again.
 *
 * `uncertain`. The row is marked uncertain in the same write that counts the send, before the request leaves: a
 * worker killed while it waits leaves the row saying "the OFD may hold this number". It stays so until an answer for
 * this very receipt says otherwise (accepted, or refused for good) or the request is known never to have left (no
 * address, connection refused, TLS failure). A "send later" answer only undoes this send's own doubt; a code the
 * specification does not name undoes nothing. While a row is uncertain: the very same bytes are sent again (never
 * re-mapped, never re-timed, not even when the OFD answers code 100: that fails the receipt for the team's check); it
 * is never replaced by a number on another VFM: after a rotation it is finished on its own (retired) VFM while that
 * certificate is valid, and fails for manual resolution when it is not; a refusal that follows is reported as "may
 * already be registered" and remembered on the row (`may_be_registered`, cleared only by an acceptance): the row
 * keeps all of the above after the refusal, and the sale is never built again (OfdSaleRebuild).
 *
 * Overlapping attempts. FiscalService's lease keeps two attempts apart, but one that stalls past it (a frozen worker)
 * wakes up beside the attempt that took over. So the journal row is never written as an attempt read it: every write
 * locks the row and reads it again (write()), and the doubt is only ever lowered from what the row says then. Right
 * before the request (claim()) an attempt whose row changed since it read it steps aside without sending, and the
 * question "was the sale built again?" is asked under a lock on the receipt, in the transaction that marks the row
 * uncertain: a rebuild (which holds the receipt FOR UPDATE) either comes first and stops the send, or comes after and
 * finds a number the OFD may hold. An answer never reopens or refuses a row another attempt got accepted.
 *
 * Answers (6.4): 0 accepted (a sale without a FiscalSign, or a wrong TerminalID / ReceiptSeq, is no acceptance);
 * 1, 4, 11, 20, 21, no answer: retried; a code the specification does not name: retried, the send counts as
 * unanswered; 5 (signature / certificate): retried and remembered on the terminal for the certificate alert; 100
 * (`Time` older than 24 h): for a number the OFD cannot hold, re-timed, re-signed with the same number and sent again
 * at once (also done before sending when the time is older than config retime_after_hours); for a number it may hold
 * the receipt fails ("may be registered"): a document with a new time is another document; 12 for a receipt that
 * names another one (a refund, a credit receipt): retried, the named receipt may not be through at the OFD yet; 2, 3,
 * 6, 10, 12, 30, 101: the receipt fails with the OFD's text.
 *
 * Only a receipt of a production VFM whose link points at the tax service (config qr_https_hosts) is fiscal; every
 * other one is answered as non_fiscal: never shown or sent to a customer.
 *
 * A database error while the journal is written never leaves this class as it is: its bindings hold the signed
 * document (the buyer's phone). It becomes a retryable failure with a neutral text.
 */
class OfdMarketplaceGateway implements FiscalGateway
{
    public function __construct(
        private readonly OfdTerminals $terminals,
        private readonly OfdReceiptMapper $mapper,
        private readonly OfdSigner $signer,
        private readonly OfdClient $client,
        private readonly OfdBuyerContact $buyers,
    ) {}

    public function register(FiscalReceipt $receipt, FiscalDocument $document, Store $store): FiscalProviderResponse
    {
        try {
            return $this->registerRow($receipt, $document, $store);
        } catch (QueryException $e) {
            // Never rethrown or chained: the statement's bindings hold request_json
            Log::error('OFD marketplace: a database error while the send journal was written', [
                'store_id' => (int) $receipt->store_id, 'receipt' => $receipt->uuid, 'sqlstate' => (string) $e->getCode(),
            ]);

            throw FiscalGatewayException::unavailable("OFD marketpleys: chek jurnalini yozib bo'lmadi (ma'lumotlar bazasi xatosi), keyinroq qayta uriniladi.");
        }
    }

    private function registerRow(FiscalReceipt $receipt, FiscalDocument $document, Store $store): FiscalProviderResponse
    {
        $accepted = $this->acceptedRow($receipt);
        if ($accepted !== null) {
            return $this->response($accepted);
        }

        // Step D: a sale receipt the team built again ("Qayta tuzib yuborish") is never sent itself any more
        $later = OfdSaleRebuild::supersededBy($receipt);
        if ($later !== null) {
            throw FiscalGatewayException::rejected("Bu chek o'rniga qayta tuzilgan chek bor ({$later->uuid}): eski chek qayta yuborilmaydi.");
        }

        $terminal = $this->terminals->active();

        // A number the OFD may already hold on another VFM (a rotation, a changed environment) is finished there
        $held = $this->unansweredRow($receipt);

        // Review S3: the payment provider reported a receipt of its own for this sale. While the OFD cannot hold a
        // number of ours (none taken, or none that was ever left unanswered) ours is not sent: it fails with the
        // reason and waits for the RIZQIM team's decision. A number the OFD may hold is finished as always
        if ($held === null && OfdMarketplaceOrders::providerReceiptHoldsReceipt($receipt)) {
            throw FiscalGatewayException::rejected(OfdMarketplaceOrders::HOLD_TEXT);
        }
        if ($held !== null && $held->terminal_id !== $terminal?->terminal_id) {
            $own = OfdTerminal::where('terminal_id', $held->terminal_id)->first();
            if ($own === null || !$own->isValidAt()) {
                throw FiscalGatewayException::rejected(
                    "Chek OFD'da ro'yxatdan o'tgan bo'lishi mumkin (VFM {$held->terminal_id}, chek raqami {$held->receipt_seq}): oldingi urinish javobsiz qolgan, "
                    . "bu VFM sertifikati esa endi amal qilmaydi. Ikkinchi chek chiqmasligi uchun yangi raqam berilmadi: RIZQIM jamoasi OFD'da tekshirsin.",
                );
            }

            return $this->send($held, $receipt, $document, $store, $own, retimed: false, mayBeRegistered: true);
        }

        if ($terminal === null) {
            throw FiscalGatewayException::unavailable('OFD marketpleys: faol VFM (sertifikat) yo\'q.');
        }
        if (!$terminal->isValidAt()) {
            throw FiscalGatewayException::unavailable("OFD marketpleys: VFM {$terminal->terminal_id} sertifikati muddati tugagan.");
        }

        $row = $this->row($receipt, $document, $store, $terminal);

        return $this->send($row, $receipt, $document, $store, $terminal, retimed: false, mayBeRegistered: $row->mayHoldNumber());
    }

    public function status(FiscalReceipt $receipt, Store $store): ?FiscalProviderResponse
    {
        $accepted = $this->acceptedRow($receipt);

        return $accepted !== null ? $this->response($accepted) : null;
    }

    public function hasLegalForce(Store $store): bool
    {
        return OfdMarketplace::isFiscal(OfdMarketplace::environment());
    }

    private function acceptedRow(FiscalReceipt $receipt): ?OfdMarketplaceReceipt
    {
        return OfdMarketplaceReceipt::where('store_id', $receipt->store_id)
            ->where('fiscal_receipt_uuid', $receipt->uuid)
            ->where('status', OfdMarketplaceReceipt::ACCEPTED)
            ->orderByDesc('id')
            ->first();
    }

    /**
     * The receipt's row the OFD may hold the number of: an open row whose last send got no answer, or a row refused
     * after such a send (may_be_registered).
     */
    private function unansweredRow(FiscalReceipt $receipt): ?OfdMarketplaceReceipt
    {
        return OfdMarketplaceReceipt::where('store_id', $receipt->store_id)
            ->where('fiscal_receipt_uuid', $receipt->uuid)
            ->where(fn ($query) => $query
                ->where(fn ($open) => $open->where('status', OfdMarketplaceReceipt::ALLOCATED)->where('uncertain', true))
                ->orWhere(fn ($refused) => $refused->whereIn('status', [OfdMarketplaceReceipt::ALLOCATED, OfdMarketplaceReceipt::REJECTED])->where('may_be_registered', true)))
            ->orderByDesc('id')
            ->first();
    }

    /**
     * The journal row this attempt sends: the receipt's open row on the active terminal (the same number again), or a
     * new number. An open row on a retired terminal the OFD answered for (or was never sent) is closed as `replaced`.
     */
    private function row(FiscalReceipt $receipt, FiscalDocument $document, Store $store, OfdTerminal $terminal): OfdMarketplaceReceipt
    {
        $open = OfdMarketplaceReceipt::where('store_id', $receipt->store_id)
            ->where('fiscal_receipt_uuid', $receipt->uuid)
            ->whereIn('status', [OfdMarketplaceReceipt::ALLOCATED, OfdMarketplaceReceipt::REJECTED])
            ->orderByDesc('id')
            ->get();

        $row = null;
        foreach ($open as $candidate) {
            if ($row === null && $candidate->terminal_id === $terminal->terminal_id) {
                $row = $candidate;
            } elseif ($candidate->terminal_id !== $terminal->terminal_id && !$candidate->mayHoldNumber()) {
                // Closed only as it was read (in one statement): a send of another attempt since then keeps the number
                $closed = OfdMarketplaceReceipt::where('store_id', $candidate->store_id)->whereKey($candidate->id)
                    ->whereIn('status', [OfdMarketplaceReceipt::ALLOCATED, OfdMarketplaceReceipt::REJECTED])
                    ->where('uncertain', false)->where('may_be_registered', false)
                    ->update(['status' => OfdMarketplaceReceipt::REPLACED, 'updated_at' => now()]);
                if ($closed === 0) {
                    throw self::overlap();
                }
            }
        }

        $phone = $this->buyers->phoneFor($receipt, $store);

        if ($row === null) {
            $time = $this->fresh($this->receiptTime($receipt, $document));
            try {
                return $this->terminals->allocate($terminal, $receipt, fn (int $seq) => $this->columns($this->mapper->map($receipt, $document, $seq, $time, $phone), $time));
            } catch (RuntimeException $e) {
                // A database error keeps its own way out (register()): its text and bindings hold the document
                if ($e instanceof FiscalGatewayException || $e instanceof QueryException) {
                    throw $e;
                }
                throw FiscalGatewayException::unavailable('OFD marketpleys: ' . $e->getMessage(), $e);
            }
        }

        // A row the OFD may hold (its last send got no answer, or one did and a refusal followed: may_be_registered) is
        // sent byte for byte again (only the same document can bring its answer back, and other bytes under a number
        // the OFD holds would be another receipt), however old it is. Any other row is mapped afresh (a fixed setting
        // or a fixed mapper applies), with a new time when its own grew too old. Decided on the row as it is now, under
        // its lock: another attempt may have sent it since it was read
        $opened = $this->write($row, function (OfdMarketplaceReceipt $now) use ($receipt, $document, $phone): ?array {
            if (!in_array($now->status, [OfdMarketplaceReceipt::ALLOCATED, OfdMarketplaceReceipt::REJECTED], true)) {
                return null;
            }
            if ($now->mayHoldNumber()) {
                return ['status' => OfdMarketplaceReceipt::ALLOCATED];
            }
            $time = CarbonImmutable::instance($now->receipt_time);
            $time = $this->isStale($time) ? CarbonImmutable::now() : $time;

            return ['status' => OfdMarketplaceReceipt::ALLOCATED] + $this->columns($this->mapper->map($receipt, $document, (int) $now->receipt_seq, $time, $phone), $time);
        });
        if (!$opened) {
            // Accepted or replaced by another attempt meanwhile: the next attempt reads it as it is
            throw self::overlap();
        }

        return $row;
    }

    /**
     * Changes the journal row as it is in the database now, never as this attempt read it: the row is locked and read
     * again, $change gets that row and returns the columns to write (null: nothing is written), and $row takes the
     * result. Two attempts can overlap (one stalled past its lease, the next one claimed the receipt): what one of
     * them learned must never undo what the other wrote, the doubt above all. False when $change wrote nothing.
     *
     * @param  Closure(OfdMarketplaceReceipt): (array<string, mixed>|null)  $change
     */
    private function write(OfdMarketplaceReceipt $row, Closure $change): bool
    {
        return DB::transaction(function () use ($row, $change): bool {
            $now = OfdMarketplaceReceipt::where('store_id', $row->store_id)->whereKey($row->id)->lockForUpdate()->first();
            if ($now === null) {
                throw self::overlap();
            }
            $columns = $change($now);
            if ($columns !== null) {
                $now->forceFill($columns)->save();
            }
            $row->setRawAttributes($now->getAttributes(), true);

            return $columns !== null;
        });
    }

    /** Another attempt is working on the same receipt: this one steps aside (retried; the journal says what happened) */
    private static function overlap(): FiscalGatewayException
    {
        return FiscalGatewayException::unavailable("OFD marketpleys: bu chek ustida boshqa urinish ishlamoqda, keyinroq qayta uriniladi.");
    }

    /**
     * Whether the OFD may hold the number of $now (the locked row) apart from the send this attempt got an answer for:
     * an earlier send of this attempt's row got no answer ($mayBeRegistered), the row says so, or another attempt
     * sent it after this one ($sends: the row's count when this attempt's request left).
     */
    private static function doubt(OfdMarketplaceReceipt $now, bool $mayBeRegistered, int $sends): bool
    {
        return $mayBeRegistered || (bool) $now->may_be_registered || (int) $now->sends !== $sends;
    }

    /**
     * The last step before the request: under a lock on the receipt (shared: the rebuild of the sale holds it FOR
     * UPDATE while it decides, OfdSaleRebuild) and then on the journal row, both read again.
     *  - a later receipt was built for the sale: this one is not sent, its number goes back to "refused";
     *  - the row is not as this attempt read it (another attempt sent it, re-mapped it, closed it): not sent either;
     *  - else the send is counted and the row marked uncertain, in the same transaction: once it commits a rebuild
     *    sees a number the OFD may hold and refuses, and a worker killed from here on leaves exactly that behind.
     * The locks are released before the request leaves. Order: fiscal_receipts, then the journal row (the rebuild
     * takes fiscal_receipts only).
     *
     * @return array{0: 'send'|'accepted'|'overlap'|'superseded', 1: FiscalReceipt|null}
     */
    private function claim(OfdMarketplaceReceipt $row, FiscalReceipt $receipt, bool $mayBeRegistered): array
    {
        $read = $row->only(self::READ);

        return DB::transaction(function () use ($row, $receipt, $mayBeRegistered, $read): array {
            FiscalReceipt::where('store_id', $receipt->store_id)->whereKey($receipt->id)->sharedLock()->first(['id']);
            $later = OfdSaleRebuild::supersededBy($receipt);

            $outcome = 'send';
            $this->write($row, function (OfdMarketplaceReceipt $now) use ($later, $mayBeRegistered, $read, &$outcome): ?array {
                if ($now->status === OfdMarketplaceReceipt::ACCEPTED) {
                    $outcome = 'accepted';

                    return null;
                }
                if ($later !== null) {
                    $outcome = 'superseded';

                    // The number goes back to "refused for good" (it was opened for this send); a send that is still
                    // unanswered stays on it as may_be_registered. A row another attempt closed is left alone
                    return $now->status === OfdMarketplaceReceipt::ALLOCATED
                        ? ['status' => OfdMarketplaceReceipt::REJECTED, 'uncertain' => false, 'may_be_registered' => $mayBeRegistered || $now->mayHoldNumber()]
                        : null;
                }
                if ($now->only(self::READ) !== $read) {
                    $outcome = 'overlap';

                    return null;
                }

                // The doubt of an earlier send is written with it and stays on the row until an acceptance
                return ['status' => OfdMarketplaceReceipt::ALLOCATED, 'sends' => (int) $now->sends + 1, 'uncertain' => true, 'may_be_registered' => $mayBeRegistered || $now->mayHoldNumber()];
            });

            return [$outcome, $later];
        });
    }

    /** What an attempt read of its row and signed: a difference at the send means another attempt was there */
    private const READ = ['status', 'sends', 'uncertain', 'may_be_registered', 'request_json', 'terminal_id', 'receipt_seq'];

    /**
     * @param  bool  $mayBeRegistered  an earlier send of this number got no answer
     */
    private function send(OfdMarketplaceReceipt $row, FiscalReceipt $receipt, FiscalDocument $document, Store $store, OfdTerminal $terminal, bool $retimed, bool $mayBeRegistered): FiscalProviderResponse
    {
        try {
            $der = $this->signer->sign($row->request_json, $terminal);
        } catch (OfdSigningException $e) {
            // Not the receipt's fault (a missing key file, a wrong mount): it waits and is sent once this is fixed
            throw FiscalGatewayException::unavailable('OFD marketpleys: ' . $e->getMessage(), $e);
        }
        // Nothing can leave without a usable address: not a send, and the number stays as certain as it was
        $problem = $this->client->baseUrlProblem($terminal->environment);
        if ($problem !== null) {
            throw FiscalGatewayException::unavailable('OFD marketpleys: ' . $problem);
        }

        // Step D review S1: the rebuild is asked about again here, right before anything leaves. An attempt that
        // stalled after the check in registerRow() (past its lease, swept to `failed`, the sale built again meanwhile,
        // or the row sent by the attempt that took over) must not send
        [$outcome, $later] = $this->claim($row, $receipt, $mayBeRegistered);
        if ($outcome === 'accepted') {
            return $this->response($row);
        }
        if ($outcome === 'superseded') {
            throw FiscalGatewayException::rejected("Bu chek o'rniga qayta tuzilgan chek bor ({$later?->uuid}): eski chek qayta yuborilmaydi.");
        }
        if ($outcome === 'overlap') {
            throw self::overlap();
        }
        // Every write from here on is made on the row as it is then (write()): an answer for this send says nothing
        // about a send of another attempt
        $sends = (int) $row->sends;

        try {
            $answer = $this->client->sendReceipt($der, $terminal->environment);
        } catch (OfdTransportException $e) {
            if (!$e->sent) {
                $this->write($row, function (OfdMarketplaceReceipt $now) use ($mayBeRegistered, $sends): ?array {
                    $doubt = self::doubt($now, $mayBeRegistered, $sends);

                    return $now->status === OfdMarketplaceReceipt::ALLOCATED ? ['uncertain' => $doubt, 'may_be_registered' => $doubt] : null;
                });
            }
            throw FiscalGatewayException::unavailable($e->getMessage(), $e);
        }

        if ($answer->accepted()) {
            $problem = match (true) {
                $answer->terminalId !== $row->terminal_id || $answer->receiptSeq !== (int) $row->receipt_seq => "OFD javobidagi VFM yoki chek raqami yuborilganiga mos emas ({$answer->terminalId} / {$answer->receiptSeq}).",
                // A sale is registered by its fiscal sign (advance and credit receipts carry none)
                (int) $row->kind === OfdReceiptMapper::RECEIPT_TYPE_SALE && !$row->is_refund && $answer->fiscalSign === null => "OFD javobida fiskal belgi (FiscalSign) yo'q.",
                default => null,
            };
            if ($problem !== null) {
                // Not an answer this receipt can be closed with: the number stays "may be registered", for good
                if (!$this->write($row, fn (OfdMarketplaceReceipt $now): ?array => $now->status === OfdMarketplaceReceipt::ACCEPTED ? null : ['uncertain' => true, 'may_be_registered' => true, 'response' => $answer->raw])) {
                    return $this->response($row);
                }
                Log::error('OFD marketplace: an "accepted" answer that cannot be this receipt\'s', [
                    'store_id' => $row->store_id, 'receipt' => $receipt->uuid, 'sent' => [$row->terminal_id, (int) $row->receipt_seq],
                    'answered' => [$answer->terminalId, $answer->receiptSeq], 'fiscal_sign' => $answer->fiscalSign !== null,
                ]);
                throw FiscalGatewayException::unavailable($problem);
            }

            // The OFD holds this very number: that ends every doubt about it, whoever sent it
            $this->write($row, fn (): array => ['status' => OfdMarketplaceReceipt::ACCEPTED, 'uncertain' => false, 'may_be_registered' => false, 'response' => $answer->raw]);
            $this->terminals->clearSignatureRejected($terminal);

            return $this->response($row);
        }

        $known = OfdErrorCode::tryFrom($answer->code);
        // "Not found" for a refund or a credit receipt: the receipt it names may not be through at the OFD yet
        $namesAnotherReceipt = $row->is_refund || (int) $row->kind === OfdReceiptMapper::RECEIPT_TYPE_CREDIT;
        $retryable = OfdErrorCode::isRetryableFor($answer->code, $namesAnotherReceipt);
        $retime = $known === OfdErrorCode::TIME_TOO_OLD && !$retimed;
        $phone = $retime ? $this->buyers->phoneFor($receipt, $store) : null;
        $doubt = false;

        // One write for every answer that is not an acceptance, decided on the row as it is now. A row another
        // attempt got accepted meanwhile stays accepted, whatever this send was told
        $written = $this->write($row, function (OfdMarketplaceReceipt $now) use ($answer, $known, $retryable, $retime, $phone, $receipt, $document, $mayBeRegistered, $sends, &$doubt): ?array {
            if ($now->status === OfdMarketplaceReceipt::ACCEPTED) {
                return null;
            }
            $doubt = self::doubt($now, $mayBeRegistered, $sends);

            // A code the specification does not name is no answer about this number: the send stays unanswered
            if ($known === null) {
                return ['uncertain' => true, 'response' => $answer->raw];
            }
            if ($retime && !$doubt) {
                // New bytes that were never sent, under a number the OFD cannot hold: nothing uncertain about them
                $time = CarbonImmutable::now();

                return ['uncertain' => false, 'response' => $answer->raw] + $this->columns($this->mapper->map($receipt, $document, (int) $now->receipt_seq, $time, $phone), $time);
            }
            if ($retryable && !$retime) {
                // An answer for this send: it added no doubt of its own. An earlier unanswered send (or another
                // attempt's) keeps its doubt: "send later" says nothing about what the OFD did with that one
                return ['uncertain' => $doubt, 'may_be_registered' => $doubt, 'response' => $answer->raw];
            }

            // Refused for good, or "too old" for a number the OFD may hold: the row no longer waits for an answer. The
            // doubt of an earlier send stays on the row (may_be_registered)
            return ['status' => OfdMarketplaceReceipt::REJECTED, 'uncertain' => false, 'may_be_registered' => $doubt, 'response' => $answer->raw];
        });
        if (!$written) {
            return $this->response($row);
        }

        if ($known === null) {
            throw FiscalGatewayException::unavailable('OFD: ' . $answer->describe());
        }
        if ($retime && !$doubt) {
            return $this->send($row, $receipt, $document, $store, $terminal, retimed: true, mayBeRegistered: false);
        }
        if ($retime) {
            // Review N1: the OFD asks for a new time, but a document with a new time is another document, and the OFD
            // may hold this number with the old one. Never re-mapped: the number waits for the team's check at the OFD
            throw FiscalGatewayException::rejected(
                "Chek OFD'da ro'yxatdan o'tgan bo'lishi mumkin (VFM {$row->terminal_id}, chek raqami {$row->receipt_seq}): oldingi urinish javobsiz qolgan, "
                . "endi esa OFD chek vaqtini 24 soatdan eski deb qaytardi (kod 100). Shu raqam ostida yangi vaqtli boshqa hujjat yuborilmadi: RIZQIM jamoasi OFD'da tekshirsin.",
            );
        }

        if ($known === OfdErrorCode::SIGNATURE) {
            $this->terminals->flagSignatureRejected($terminal);
            Log::error('OFD marketplace: the signature was refused (code 5)', ['terminal_id' => $terminal->terminal_id, 'message' => $answer->message]);
        }
        if ($retryable) {
            throw FiscalGatewayException::unavailable('OFD: ' . $answer->describe());
        }

        if ($known->isContainerFault()) {
            Log::critical('OFD marketplace: the signed container was refused (a code or configuration fault)', ['terminal_id' => $terminal->terminal_id, 'code' => $answer->code, 'message' => $answer->message]);
        }

        throw FiscalGatewayException::rejected(
            ($doubt ? "Chek OFD'da ro'yxatdan o'tgan bo'lishi mumkin (oldingi urinish javobsiz qolgan): RIZQIM jamoasi tekshirsin. " : '')
            . 'OFD chekni rad etdi, ' . $answer->describe(),
        );
    }

    /**
     * The journal columns of a mapped receipt.
     *
     * @param  array<string, mixed>  $info
     * @return array<string, mixed>
     */
    private function columns(array $info, CarbonImmutable $time): array
    {
        return OfdReceiptMapper::totals($info) + [
            'request_json' => OfdReceiptMapper::encode($info),
            'receipt_time' => $time->utc(),
        ];
    }

    /**
     * The payment's moment: when the sale happened, else when the receipt was written.
     */
    private function receiptTime(FiscalReceipt $receipt, FiscalDocument $document): CarbonImmutable
    {
        $at = $document->soldAt ?? $receipt->created_at;

        return ($at !== null ? CarbonImmutable::instance($at) : CarbonImmutable::now())->startOfSecond();
    }

    private function isStale(CarbonImmutable $time): bool
    {
        $hours = max(1, min(24, (int) config('fiscal.ofd_marketplace.retime_after_hours', 23)));

        return $time->lt(CarbonImmutable::now()->subHours($hours));
    }

    /** $time, or now when the OFD would refuse it as too old (or it lies in the future) */
    private function fresh(CarbonImmutable $time): CarbonImmutable
    {
        return $this->isStale($time) || $time->gt(CarbonImmutable::now()) ? CarbonImmutable::now()->startOfSecond() : $time;
    }

    private function response(OfdMarketplaceReceipt $row): FiscalProviderResponse
    {
        $answer = OfdAnswer::fromArray($row->response ?? []);
        $environment = OfdTerminal::where('terminal_id', $row->terminal_id)->value('environment');
        // Legal force: a production VFM (never one the emulator issued) and a link to the tax service's own site
        $fiscal = is_string($environment) && OfdMarketplace::isFiscal($environment)
            && !OfdTerminals::isEmulatorTerminal($row->terminal_id)
            && self::isTaxLink($answer?->qrCodeUrl);

        $issuedAt = null;
        if ($answer?->dateTime !== null && preg_match('/^\d{14}$/', $answer->dateTime) === 1) {
            $issuedAt = CarbonImmutable::createFromFormat(OfdReceiptMapper::STAMP_FORMAT, $answer->dateTime, OfdMarketplace::timezone())?->utc();
        }

        return new FiscalProviderResponse(
            fiscalSign: $answer?->fiscalSign,
            receiptNumber: (string) $row->receipt_seq,
            qrUrl: self::qrUrl($answer?->qrCodeUrl),
            terminalId: $row->terminal_id,
            nonFiscal: !$fiscal,
            payload: $answer !== null ? $answer->raw : [],
            issuedAt: $issuedAt ?: CarbonImmutable::instance($row->receipt_time),
        );
    }

    /**
     * Whether $url is a receipt link of the tax service (http or https on a host of config qr_https_hosts).
     */
    public static function isTaxLink(?string $url): bool
    {
        $url = trim((string) $url);
        $host = parse_url($url, PHP_URL_HOST);

        return preg_match('#^https?://#i', $url) === 1 && is_string($host)
            && in_array(strtolower($host), array_map('strtolower', (array) config('fiscal.ofd_marketplace.qr_https_hosts', [])), true);
    }

    /**
     * The receipt link as customers may see it: the specification's sample is http://ofd.soliq.uz/…, customers are
     * only shown https links, so the scheme is upgraded for the tax hosts (config qr_https_hosts).
     */
    public static function qrUrl(?string $url): ?string
    {
        if ($url === null || trim($url) === '') {
            return null;
        }
        $url = trim($url);
        $host = parse_url($url, PHP_URL_HOST);
        if (is_string($host) && stripos($url, 'http://') === 0
            && in_array(strtolower($host), array_map('strtolower', (array) config('fiscal.ofd_marketplace.qr_https_hosts', [])), true)) {
            return 'https://' . substr($url, 7);
        }

        return mb_substr($url, 0, 1000);
    }
}
